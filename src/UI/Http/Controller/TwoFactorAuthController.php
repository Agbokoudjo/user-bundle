<?php

declare(strict_types=1);

/*
 * This file is part of the project by AGBOKOUDJO Franck.
 *
 * (c) AGBOKOUDJO Franck <internationaleswebservices@gmail.com>
 * Phone: +229 01 67 25 18 86
 * LinkedIn: https://www.linkedin.com/in/internationales-web-apps-services-120520193/
 * Github: https://github.com/Agbokoudjo/
 * Company: INTERNATIONALES WEB APPS & SERVICES
 *
 * For more information, please feel free to contact the author.
 */

namespace Wlindabla\UserBundle\UI\Http\Controller;

use Psr\Log\LoggerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\DependencyInjection\Attribute\Target;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\AsController;
use Symfony\Component\HttpKernel\Exception\TooManyRequestsHttpException;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;
use Symfony\Component\Security\Http\Util\TargetPathTrait;
use Symfony\Contracts\Translation\TranslatorInterface;
use Wlindabla\UserBundle\Domain\TwoFactorAuth\Application\Manager\TotpManagerInterface;
use Wlindabla\UserBundle\Domain\TwoFactorAuth\Application\Manager\TwoFactorCodeManagerInterface;
use Wlindabla\UserBundle\Domain\TwoFactorAuth\Exception\InvalidTotpCodeException;
use Wlindabla\UserBundle\Domain\TwoFactorAuth\Exception\InvalidTwoFactorCodeException;
use Wlindabla\UserBundle\Domain\TwoFactorAuth\Exception\TwoFactorCodeLockedException;
use Wlindabla\UserBundle\Domain\TwoFactorAuth\Exception\TwoFactorSendThrottledException;
use Wlindabla\UserBundle\Domain\User\Application\Manager\UserManagerInterface;
use Wlindabla\UserBundle\Infrastructure\Model\UserInterface;
use Wlindabla\UserBundle\Infrastructure\Routing\GeneratesOptionalRouteUrlTrait;
use Wlindabla\UserBundle\Infrastructure\Security\Provider\CacheUserProviderInterface;
use Wlindabla\UserBundle\Infrastructure\Security\Token\TwoFactorToken;
use Wlindabla\UserBundle\Infrastructure\Templating\TemplateRegistryInterface;
use Wlindabla\UserBundle\UI\Http\Controller\Trait\ResolvesManagedCurrentUserTrait;

/**
 * Second-factor entry screen (digits + letters, sent by email). These
 * three routes are deliberately excluded from SessionControlListener and
 * explicitly allowed by TwoFactorAuthListener while 2FA is pending (see
 * wlindabla_user.two_factor.allowed_routes_while_pending).
 *
 * @author AGBOKOUDJO Franck <internationaleswebservices@gmail.com>
 * @package <https://github.com/Agbokoudjo/>
 */
#[AsController]
final class TwoFactorAuthController extends AbstractController
{
    use ResolvesManagedCurrentUserTrait;
    use GeneratesOptionalRouteUrlTrait;
    use TargetPathTrait;
    
    public function __construct(
        private readonly TwoFactorCodeManagerInterface $twoFactorCodeManager,
        private readonly UserManagerInterface $userManager,
        private readonly CacheUserProviderInterface $userProvider,
        private readonly TemplateRegistryInterface $templateRegistry,
        private readonly TranslatorInterface $translator,
        private readonly \Symfony\Component\Routing\Generator\UrlGeneratorInterface $urlGenerator,
        private readonly LoggerInterface $logger,
        private readonly TokenStorageInterface $tokenStorage,
        private readonly ?TotpManagerInterface $totpManager = null,
        private readonly ?string $loginRouteName = null,
        private readonly ?string $homeRouteName = null,
        private readonly ?string $logoutRouteName = null,
        private readonly ?string $firewallName = null
    ) {}

    /**
     * Second-factor challenge screen, provider-agnostic.
     *
     * Renders the form matching whichever provider TwoFactorToken currently
     * has active (getCurrentProvider()) — email code input, or TOTP 6-digit
     * input — without this controller knowing provider-specific details
     * itself; the template picks the right partial from the `provider`
     * variable alone.
     *
     * Guard is based on TwoFactorToken presence in TokenStorage, not a
     * database lookup: deliberately provider-agnostic, since a TOTP
     * challenge has no database row to query (see the commit that replaced
     * findActivePending() here).
     */
    #[Route('/admin/2fa/show', name: 'wlindabla_user_two_factor_show', methods: ['GET'])]
    public function show(): Response
    {
        /** @var UserInterface|null $user */
        $user = $this->getUser();

        if (null === $user) {
            return $this->redirect($this->safeGenerateUrl($this->loginRouteName, $this->urlGenerator, $this->logger) ?? '/');
        }

        $currentToken = $this->tokenStorage->getToken();

        // Generic, provider-agnostic guard: nothing pending (already
        // validated, or a direct hit without going through login first).
        // Deliberately NOT based on findActivePending() — that query is
        // specific to the email provider and would miss a future TOTP
        // challenge, which has no database row at all.
        if (!$currentToken instanceof TwoFactorToken) {
            return $this->redirect($this->safeGenerateUrl($this->homeRouteName, $this->urlGenerator, $this->logger) ?? '/');
        }

        return $this->render($this->templateRegistry->get('two_factor_show'), [
            'username' => $user->getUsername(),
            'provider' => $currentToken->getCurrentProvider(),
            'logout_url' => $this->safeGenerateUrl($this->logoutRouteName, $this->urlGenerator, $this->logger),
        ]);
    }

    #[Route('/admin/2fa/verify', name: 'wlindabla_user_two_factor_verify', methods: ['POST'])]
    public function verify(Request $request): Response
    {
        /** @var UserInterface|null $user */
        $user = $this->getUser();

        if (null === $user) {
            return $this->jsonOrRedirectToLogin($request, $this->trans('two_factor.session_expired_login'));
        }

        if (!$this->isCsrfTokenValid('two_factor_verify', $request->request->get('_csrf_token'))) {
            return $this->respondInvalid($request, $this->trans('two_factor.session_expired_retry'));
        }

        $submittedCode = trim((string) $request->request->get('code', ''));

        if ('' === $submittedCode) {
            return $this->respondInvalid($request, $this->trans('two_factor.code_required'));
        }

        try {
            $this->twoFactorCodeManager->verify($user->getUserIdentifier(), $submittedCode);
        } catch (TwoFactorCodeLockedException $e) {
            return $this->respondInvalid(
                $request,
                $this->translator->trans($e->getTranslationKey(), $e->getTranslationParameters(), 'WlindablaUserBundle'),
                Response::HTTP_LOCKED,
            );
        } catch (InvalidTwoFactorCodeException $e) {
            return $this->respondInvalid(
                $request,
                $this->translator->trans($e->getTranslationKey(), $e->getTranslationParameters(), 'WlindablaUserBundle'),
            );
        }

        // Session ID regeneration: a new one is issued once the second
        // factor is validated (classic trap: never keep the sessionId
        // that predates validation).
        $request->getSession()->migrate(true);

        // The actual unblock: swap the TwoFactorToken back for the real,
        // fully-privileged token. This alone is what TwoFactorAccessListener
        // reads — nothing session-based left to clear. Guarded defensively:
        // reaching this line with anything other than a TwoFactorToken in
        // TokenStorage would mean the user hit this route without ever being
        // blocked (direct POST, stale tab) — unusual, but not fatal.
        $currentToken = $this->tokenStorage->getToken();

        if ($currentToken instanceof TwoFactorToken) {
            // Today only "email" exists as an implemented provider — the code
            // just verified (directly or via a backup code) always completes it.
            // When a second provider (e.g. totp) exists, its own verify action
            // will call markProviderComplete('totp') the same way.
            $currentToken->markProviderComplete('email');

            if ($currentToken->allProvidersComplete()) {
                $this->tokenStorage->setToken($currentToken->getAuthenticatedToken());
            } else {
                // Chain mode, more providers pending: stay wrapped, keep the
                // user on the challenge screen for the next factor.
                $this->tokenStorage->setToken($currentToken);
            }
        } else {
            $this->logger->warning('Two-factor code verified but no TwoFactorToken was pending — nothing to unwrap.', [
                'user' => $user->getUserIdentifier(),
            ]);
        }

        // MFA freshness persisted on the ACCOUNT (not the PHP session) —
        // this is what TwoFactorFreshnessListener rechecks on subsequent
        // requests, including ones authenticated by remember-me.
        //
        // resolveManagedCurrentUser() reloads $user as an entity actually
        // managed by Doctrine — see its own docblock for the pitfall this
        // avoids. Deliberately non-blocking here: a reload failure at this
        // exact moment must never break a login flow that just succeeded
        // its code verification — the real token is already restored above,
        // so access itself is not at risk even if this part fails.
        try {
            $managedUser = $this->resolveManagedCurrentUser($this->userManager, $user);
            $managedUser->markTwoFactorValidated();
            $this->userManager->save($managedUser);

            // Required: UserProvider::refreshUser() serves a cached copy
            // on every subsequent request, including the redirect to the
            // dashboard right after. Without this invalidation,
            // TwoFactorFreshnessListener would keep seeing the old (often
            // null) twoFactorValidatedAt and re-open the challenge, despite
            // the successful save above.
            $this->userProvider->invalidateUserCache($managedUser->getId());
        } catch (\Throwable $e) {
            $this->logger->error('Failed to reload the current user to persist MFA freshness.', [
                'user' => $user->getUserIdentifier(),
                'error' => $e->getMessage(),
            ]);
        }

        $this->logger->info('2FA validated, session regenerated.', ['user' => $user->getUserIdentifier()]);

        $targetUrl = null;
        if (null !== $this->firewallName) {
            $targetUrl = $this->getTargetPath($request->getSession(), $this->firewallName);
            if (null !== $targetUrl) {
                $this->removeTargetPath($request->getSession(), $this->firewallName);
            }
        }

        return $this->jsonOrRedirectTo($request, $this->trans('two_factor.verified'), $targetUrl);
    }

    #[Route('/admin/2fa/resend', name: 'wlindabla_user_two_factor_resend', methods: ['POST'])]
    public function resend(
        Request $request,
        #[Target('two_factor_resend')]
        RateLimiterFactoryInterface $resendLimiter,
    ): Response {
        /** @var UserInterface|null $user */
        $user = $this->getUser();

        if (null === $user) {
            return $this->jsonOrRedirectToLogin($request, $this->trans('two_factor.session_expired_login'));
        }

        if (!$this->isCsrfTokenValid('two_factor_resend', $request->headers->get('X-CSRF-Token'))) {
            return $this->jsonOrRedirect($request, false, $this->trans('two_factor.session_expired_retry'), 'wlindabla_user_two_factor_show');
        }

        $limiter = $resendLimiter->create($request->getClientIp());

        if (!$limiter->consume(1)->isAccepted()) {
            throw new TooManyRequestsHttpException(retryAfter: 60, message: $this->trans('two_factor.rate_limited'));
        }

        try {
            $code = $this->twoFactorCodeManager->generateAndSend($user->getUserIdentifier(), $request->getClientIp(), 'resend');

            if (null === $code) {
                return $this->respondInvalid($request, $this->trans('two_factor.send_failed'), Response::HTTP_SERVICE_UNAVAILABLE);
            }
        } catch (TwoFactorSendThrottledException $e) {
            return $this->respondInvalid(
                $request,
                $this->translator->trans($e->getTranslationKey(), $e->getTranslationParameters(), 'WlindablaUserBundle'),
                Response::HTTP_TOO_MANY_REQUESTS,
            );
        }

        // (the PENDING_2FA session flag line is gone — resending a code changes
        // nothing about the TwoFactorToken already sitting in TokenStorage)

        $message = $this->trans('two_factor.resend_success');

        if ($request->isXmlHttpRequest()) {
            return new JsonResponse(['success' => true, 'message' => $message]);
        }

        $this->addFlash('success', $message);

        return $this->redirectToRoute('wlindabla_user_two_factor_show');
    }

    private function trans(string $key): string
    {
        return $this->translator->trans($key, [], 'WlindablaUserBundle');
    }

    private function respondInvalid(Request $request, string $message, int $status = Response::HTTP_UNPROCESSABLE_ENTITY): Response
    {
        if ($request->isXmlHttpRequest()) {
            return new JsonResponse(['success' => false, 'errorMessage' => $message], $status);
        }

        $this->addFlash('danger', $message);

        return $this->redirectToRoute('wlindabla_user_two_factor_show');
    }

    private function jsonOrRedirectToLogin(Request $request, string $message): Response
    {
        $url = $this->safeGenerateUrl($this->loginRouteName, $this->urlGenerator,$this->logger) ?? '/';

        if ($request->isXmlHttpRequest()) {
            return new JsonResponse(['success' => false, 'message' => $message, 'redirect' => $url], Response::HTTP_UNAUTHORIZED);
        }

        $this->addFlash('danger', $message);

        return $this->redirect($url);
    }

    private function jsonOrRedirectHome(Request $request, string $message): Response
    {
        $url = $this->safeGenerateUrl($this->homeRouteName, $this->urlGenerator,$this->logger) ?? '/';

        if ($request->isXmlHttpRequest()) {
            return new JsonResponse(['success' => true, 'message' => $message, 'redirect' => $url], Response::HTTP_OK);
        }

        return $this->redirect($url);
    }

    private function jsonOrRedirectTo(Request $request, string $message, ?string $url): Response
    {
        $url ??= $this->safeGenerateUrl($this->homeRouteName, $this->urlGenerator, $this->logger) ?? '/';

        if ($request->isXmlHttpRequest()) {
            return new JsonResponse(['success' => true, 'message' => $message, 'redirect' => $url], Response::HTTP_OK);
        }

        return $this->redirect($url);
    }

    private function jsonOrRedirect(Request $request, bool $success, string $message, string $route): Response
    {
        if ($request->isXmlHttpRequest()) {
            return new JsonResponse([
                'success' => $success,
                'message' => $message,
                'redirect' => $this->generateUrl($route),
            ], $success ? Response::HTTP_OK : Response::HTTP_UNAUTHORIZED);
        }

        if (!$success) {
            $this->addFlash('danger', $message);
        }

        return $this->redirectToRoute($route);
    }

    /**
     * Deliberately duplicates verify()'s structure rather than sharing it
     * through a common helper. An earlier attempt to extract a shared
     * completeProviderChallenge() helper looked safe at first glance, but
     * verify() has a try/catch block in its middle (reloading the managed
     * user, markTwoFactorValidated(), persisting it, invalidating the user
     * cache) that a naive "shared tail" helper would have silently dropped
     * for this provider — a real bug, not a stylistic one: TOTP validation
     * would never reset the freshness clock TwoFactorFreshnessListener
     * reads, reopening the challenge on the very next request.
     *
     * The two methods differ in more than the manager they call: a
     * different exception type is caught (InvalidTotpCodeException only —
     * no TwoFactorCodeLockedException equivalent, since the ongoing TOTP
     * secret is protected by the per-user RateLimiter above instead of a
     * DB-backed attempts/lock counter), a different CSRF token id, and a
     * different provider name passed to markProviderComplete(). Forcing
     * these into one shared method would trade a small amount of repeated
     * code for a layer of indirection on a security-critical path, with a
     * real risk of the same silent-drop mistake recurring the next time
     * either one changes. Explicit duplication, kept in sync by hand,
     * reviewed in full on every change to either method.
     */
    #[Route('/admin/2fa/totp/verify', name: 'wlindabla_user_two_factor_totp_verify', methods: ['POST'])]
    public function verifyTotp(
        Request $request,
        #[Target('two_factor_totp_verify')]
        RateLimiterFactoryInterface $totpVerifyLimiter,
    ): Response {
        // The TOTP module is optional (wlindabla_user.two_factor.totp.enabled):
        // this route always exists on the core two-factor controller, but
        // without the module configured there is nothing to verify against.
        if (null === $this->totpManager) {
            throw $this->createNotFoundException();
        }

        /** @var UserInterface|null $user */
        $user = $this->getUser();

        if (null === $user) {
            return $this->jsonOrRedirectToLogin($request, $this->trans('two_factor.session_expired_login'));
        }

        if (!$this->isCsrfTokenValid('two_factor_totp_verify', $request->request->get('_csrf_token'))) {
            return $this->respondInvalid($request, $this->trans('two_factor.session_expired_retry'));
        }

        // Per-USER rate limiting, not per-IP: the TOTP secret is permanent,
        // with no TTL like the email code — this is the only thing standing
        // between an already-authenticated attacker and unlimited guesses
        // against it, forever, across every IP they might rotate through.
        $limiter = $totpVerifyLimiter->create($user->getUserIdentifier());

        if (!$limiter->consume(1)->isAccepted()) {
            throw new TooManyRequestsHttpException(retryAfter: 60, message: $this->trans('two_factor.rate_limited'));
        }

        $submittedCode = trim((string) $request->request->get('code', ''));

        if ('' === $submittedCode) {
            return $this->respondInvalid($request, $this->trans('two_factor.code_required'));
        }

        try {
            $this->totpManager->verify($user, $submittedCode);
        } catch (InvalidTotpCodeException $e) {
            return $this->respondInvalid(
                $request,
                $this->translator->trans($e->getTranslationKey(), $e->getTranslationParameters(), 'WlindablaUserBundle'),
            );
        }

        $request->getSession()->migrate(true);

        $currentToken = $this->tokenStorage->getToken();

        if ($currentToken instanceof TwoFactorToken) {
            $currentToken->markProviderComplete('totp');

            if ($currentToken->allProvidersComplete()) {
                $this->tokenStorage->setToken($currentToken->getAuthenticatedToken());
            } else {
                $this->tokenStorage->setToken($currentToken);
            }
        } else {
            $this->logger->warning('TOTP code verified but no TwoFactorToken was pending — nothing to unwrap.', [
                'user' => $user->getUserIdentifier(),
            ]);
        }

        // Same freshness persistence as verify() — provider-agnostic: a
        // successful TOTP validation resets the clock TwoFactorFreshnessListener
        // reads, exactly like a successful email code does.
        try {
            $managedUser = $this->resolveManagedCurrentUser($this->userManager, $user);
            $managedUser->markTwoFactorValidated();
            $this->userManager->save($managedUser);
            $this->userProvider->invalidateUserCache($managedUser->getId());
        } catch (\Throwable $e) {
            $this->logger->error('Failed to reload the current user to persist MFA freshness.', [
                'user' => $user->getUserIdentifier(),
                'error' => $e->getMessage(),
            ]);
        }

        $this->logger->info('TOTP validated, session regenerated.', ['user' => $user->getUserIdentifier()]);

        $targetUrl = null;
        if (null !== $this->firewallName) {
            $targetUrl = $this->getTargetPath($request->getSession(), $this->firewallName);
            if (null !== $targetUrl) {
                $this->removeTargetPath($request->getSession(), $this->firewallName);
            }
        }

        return $this->jsonOrRedirectTo($request, $this->trans('two_factor.verified'), $targetUrl);
    }
}