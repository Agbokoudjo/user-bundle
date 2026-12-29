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

namespace Wlindabla\UserBundle\UI\Http\EventSubscriber;

use Psr\Log\LoggerInterface;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\KernelEvents;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;
use Wlindabla\ShareServiceBundle\Messenger\QueueHandler\AsyncMethodDispatcherInterface;
use Wlindabla\UserBundle\Domain\TwoFactorAuth\Application\Manager\TwoFactorCodeManagerInterface;
use Wlindabla\UserBundle\Domain\TwoFactorAuth\Application\Service\TwoFactorProviderDeciderInterface;
use Wlindabla\UserBundle\Domain\User\Application\Manager\UserManagerInterface;
use Wlindabla\UserBundle\Domain\User\Model\TwoFactorCodeForUserInterface;
use Wlindabla\UserBundle\Infrastructure\Model\UserInterface;
use Wlindabla\UserBundle\Infrastructure\Security\Token\TwoFactorToken;

/**
 * Sliding re-challenge: decides WHEN an already-validated session stops
 * being trusted and must go through a second factor again.
 *
 * Runs only against a "real" (non-TwoFactorToken) token — i.e. a session
 * that TwoFactorAccessListener currently lets through. Two independent
 * rules, either one failing re-opens the challenge:
 *   - sliding inactivity window (getTwoFactorLastCheckedAt());
 *   - absolute cap since the last full validation (getTwoFactorValidatedAt()).
 *
 * On expiry, the real token is wrapped in a new TwoFactorToken and pushed
 * back into TokenStorage — re-entering the pending state mid-session, not
 * only at login — and the current request is denied the same way
 * TwoFactorAccessListener would deny it on the next one.
 *
 * Does NOT exist to compensate for remember-me silently skipping
 * INTERACTIVE_LOGIN — on Symfony 7.4+, RememberMeAuthenticator is
 * interactive by design and already goes through LoginSubscriber. This
 * listener's only job is time-based re-expiry of an otherwise valid
 * session.
 *
 * Priority 6, AFTER TwoFactorAccessListener (priority 7): if a
 * TwoFactorToken is already pending, access is already denied and
 * freshness is irrelevant for this request.
 *
 * @author AGBOKOUDJO Franck <internationaleswebservices@gmail.com>
 * @package <https://github.com/Agbokoudjo/>
 */
#[AsEventListener(event: KernelEvents::REQUEST, priority: 6)]
final readonly class TwoFactorFreshnessListener
{
    public function __construct(
        private TokenStorageInterface $tokenStorage,
        private Security $security,
        private AsyncMethodDispatcherInterface $asyncMethodDispatcher,
        private UserManagerInterface $userManager,
        private LoggerInterface $logger,
        private TwoFactorProviderDeciderInterface $providerDecider,
        private string $firewallName,
        private readonly bool $multiFactor,
        /** @var list<string> */
        private array $twoFactorProviders,
        private int $inactivityThresholdSeconds,
        private int $absoluteCapSeconds,
        private int $activityTouchThrottleSeconds,
    ) {
    }

    /**
     * Order matters here: the state mutation must happen BEFORE the throw.
     *
     * reopenChallenge() only mutates state (swaps the real token for a
     * TwoFactorToken in TokenStorage, queues a fresh code) — it builds no
     * HTTP response and doesn't stop the current request by itself. Without
     * an immediate throw right after it, this request would still reach the
     * controller and serve the protected page once more: TokenStorage is
     * only persisted back to the session on kernel.response, so the new
     * pending state would only start being enforced on the NEXT request,
     * leaving a one-request security gap.
     *
     * Throwing AccessDeniedException here denies THIS request too, the same
     * way TwoFactorAccessListener denies a request where the token was
     * already a TwoFactorToken before it started — both funnel into the same
     * native Symfony exception handling (AccessDeniedHandlerInterface /
     * AuthenticationEntryPointInterface), so there is a single place that
     * builds the actual HTTP response.
     *
     * Throwing BEFORE reopenChallenge() would be a dead end: control leaves
     * this method the instant the exception is thrown, so the token swap and
     * the code dispatch would never run — the user would be denied with no
     * fresh code ever sent and no way to clear the challenge.
    */
    public function __invoke(RequestEvent $event): void
    {
        if (!$event->isMainRequest()) {
            return;
        }

        $request = $event->getRequest();

        $firewallConfig = $this->security->getFirewallConfig($request);

        if (null === $firewallConfig || $this->firewallName !== $firewallConfig->getName()) {
            return;
        }

        $token = $this->tokenStorage->getToken();

        if (null === $token || $token instanceof TwoFactorToken) {
            // No session at all, or already pending — TwoFactorAccessListener
            // owns that case, nothing for freshness to decide here.
            return;
        }

        $user = $token->getUser();

        if (!$user instanceof TwoFactorCodeForUserInterface || !$user instanceof UserInterface) {
            return;
        }

        if (!$user->isTwoFactorEnabled()) {
            // Self-service opt-out: freshness simply doesn't apply.
            return;
        }

        if ($this->isTwoFactorFresh($user)) {
            $this->touchTwoFactorActivity($user);

            return;
        }

        $this->logger->info('Re-challenging: MFA freshness expired (inactivity or absolute cap).', [
            'user' => $user->getUserIdentifier(),
            'route' => $request->attributes->get('_route'),
        ]);

        $this->reopenChallenge($request, $token, $user);

        throw new AccessDeniedException(\sprintf(
            'Two-factor freshness expired for user "%s".',
            $user->getUserIdentifier(),
        ));
    }

    /**
     * Missing either timestamp (never validated, or an account created
     * before this mechanism existed) is always considered stale — fail
     * closed rather than silently trust an unverified account.
     */
    private function isTwoFactorFresh(TwoFactorCodeForUserInterface $user): bool
    {
        $validatedAt = $user->getTwoFactorValidatedAt();
        $lastCheckedAt = $user->getTwoFactorLastCheckedAt();

        if (null === $validatedAt || null === $lastCheckedAt) {
            return false;
        }

        $now = new \DateTimeImmutable('now', new \DateTimeZone('UTC'));

        if (($now->getTimestamp() - $lastCheckedAt->getTimestamp()) > $this->inactivityThresholdSeconds) {
            return false;
        }

        return ($now->getTimestamp() - $validatedAt->getTimestamp()) <= $this->absoluteCapSeconds;
    }

    /**
     * Wraps the still-valid real token into a new TwoFactorToken and
     * dispatches a fresh code, same as LoginSubscriber::onRequireTwoFactor()
     * but triggered mid-session by staleness rather than by a fresh login.
     */
    private function reopenChallenge(
        \Symfony\Component\HttpFoundation\Request $request,
        TokenInterface $realToken,
        TwoFactorCodeForUserInterface&UserInterface $user,
    ): void {
        $pendingProviders = $this->providerDecider->decide($user, $this->twoFactorProviders, $this->multiFactor);

        $twoFactorToken = new TwoFactorToken(
            authenticatedToken: $realToken,
            firewallName: $this->firewallName,
            pendingProviders: $pendingProviders, 
        );

        $this->tokenStorage->setToken($twoFactorToken);

        try {
            $this->asyncMethodDispatcher->dispatch(
                TwoFactorCodeManagerInterface::class,
                'generateAndSendAsync',
                [$user->getUserIdentifier(), $request->getClientIp(), 'freshness_refresh'],
            );
        } catch (\Throwable $e) {
            $this->logger->critical('Failed to generate/send the MFA code (freshness re-challenge).', [
                'user' => $user->getUserIdentifier(),
                'error' => $e->getMessage(),
            ]);
        }
    }

    /**
     * Updates the activity heartbeat, throttled. Deliberately silent on
     * save failure: an error here must never block an already-legitimate
     * request.
     */
    private function touchTwoFactorActivity(TwoFactorCodeForUserInterface&UserInterface $user): void
    {
        $lastCheckedAt = $user->getTwoFactorLastCheckedAt();
        $now = new \DateTimeImmutable('now', new \DateTimeZone('UTC'));

        if (null !== $lastCheckedAt
            && ($now->getTimestamp() - $lastCheckedAt->getTimestamp()) < $this->activityTouchThrottleSeconds
        ) {
            return;
        }

        try {
            $managedUser = $this->userManager->find($user->getId());

            if (!$managedUser instanceof TwoFactorCodeForUserInterface) {
                $this->logger->error('Failed to update the MFA activity heartbeat: user no longer exists.', [
                    'user' => $user->getUserIdentifier(),
                ]);

                return;
            }

            $managedUser->setTwoFactorLastCheckedAt($now);
            $this->userManager->save($managedUser);
        } catch (\Throwable $e) {
            $this->logger->error('Failed to update the MFA activity heartbeat (non-blocking).', [
                'user' => $user->getUserIdentifier(),
                'error' => $e->getMessage(),
            ]);
        }
    }
}