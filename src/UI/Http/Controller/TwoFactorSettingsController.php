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

use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\AsController;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Contracts\Translation\TranslatorInterface;
use Wlindabla\UserBundle\Domain\TwoFactorAuth\Application\CommandHandler\ToggleTwoFactorHandler;
use Wlindabla\UserBundle\Domain\TwoFactorAuth\Application\Manager\TotpManagerInterface;
use Wlindabla\UserBundle\Domain\TwoFactorAuth\Application\Manager\TwoFactorBackupCodeManagerInterface;
use Wlindabla\UserBundle\Domain\TwoFactorAuth\Application\Service\QrCodeGeneratorInterface;
use Wlindabla\UserBundle\Domain\TwoFactorAuth\Exception\InvalidTotpCodeException;
use Wlindabla\UserBundle\Domain\TwoFactorAuth\Exception\TotpEnrollmentExpiredException;
use Wlindabla\UserBundle\Infrastructure\Model\UserInterface;
use Wlindabla\UserBundle\Infrastructure\Templating\TemplateRegistryInterface;

/**
 * Self-service 2FA settings screen. Deliberately NOT listed in
 * wlindabla_user.two_factor.allowed_routes_while_pending: toggling 2FA
 * off while a challenge is already pending would be a bypass of the very
 * mechanism being challenged, so TwoFactorAccessListener blocks this
 * route like any other protected page until the pending code is verified.
 *
 * @author AGBOKOUDJO Franck <internationaleswebservices@gmail.com>
 * @package <https://github.com/Agbokoudjo/>
 */
#[AsController]
final class TwoFactorSettingsController extends AbstractController
{
    public function __construct(
        private readonly UserPasswordHasherInterface $passwordHasher,
        private readonly TemplateRegistryInterface $templateRegistry,
        private readonly TranslatorInterface $translator,
        private readonly ?TwoFactorBackupCodeManagerInterface $backupCodeManager=null,
        private readonly  ?TotpManagerInterface $totpManager=null
    ) {
    }

    #[Route('/account/2fa/settings', name: 'wlindabla_user_two_factor_settings', methods: ['GET'])]
    public function show(): Response
    {
        /** @var UserInterface $user */
        $user = $this->getUser();

        return $this->render($this->templateRegistry->get('two_factor_settings'), [
            'two_factor_enabled' => $user->isTwoFactorEnabled(),
            'totp_enrolled' => $user->isTotpEnrolled(),
            'backup_codes_remaining' => null !== $this->backupCodeManager
                ? $this->backupCodeManager->countRemaining($user->getUserIdentifier())
                : null, // null = module not configured on this host-app at all
        ]);
    }

    #[Route('/account/2fa/enable', name: 'wlindabla_user_two_factor_enable', methods: ['POST'])]
    public function enable(Request $request,ToggleTwoFactorHandler $toggleTwoFactorHandler): Response
    {
        /** @var UserInterface $user */
        $user = $this->getUser();

        if (!$this->isCsrfTokenValid('two_factor_enable', $request->request->get('_csrf_token'))) {
            throw $this->createAccessDeniedException();
        }

        // No password re-confirmation here: turning 2FA ON never lowers
        // the account's security, so there is nothing to protect against.
        $toggleTwoFactorHandler->handle($user, true);

        $this->addFlash('success', $this->trans('two_factor.settings.enabled'));

        return $this->redirectToRoute('wlindabla_user_two_factor_settings');
    }

    #[Route('/account/2fa/disable', name: 'wlindabla_user_two_factor_disable', methods: ['POST'])]
    public function disable(Request $request,ToggleTwoFactorHandler $toggleTwoFactorHandler): Response
    {
        /** @var UserInterface $user */
        $user = $this->getUser();

        if (!$this->isCsrfTokenValid('two_factor_disable', $request->request->get('_csrf_token'))) {
            throw $this->createAccessDeniedException();
        }

        if (!$user->hasPassword()) {
            $this->addFlash('danger', $this->trans('two_factor.settings.disable_requires_admin'));

            return $this->redirectToRoute('wlindabla_user_two_factor_settings');
        }

        // Turning 2FA OFF reduces the account's security — re-confirm the
        // password even though the session is already authenticated, the
        // same way Google re-prompts before disabling 2-Step Verification.
        $currentPassword = (string) $request->request->get('current_password', '');

        if ('' === $currentPassword || !$this->passwordHasher->isPasswordValid($user, $currentPassword)) {
            $this->addFlash('danger', $this->trans('two_factor.settings.wrong_password'));

            return $this->redirectToRoute('wlindabla_user_two_factor_settings');
        }

        $toggleTwoFactorHandler->handle($user, false);

        $this->addFlash('success', $this->trans('two_factor.settings.disabled'));

        return $this->redirectToRoute('wlindabla_user_two_factor_settings');
    }

    #[Route(path: '/account/2fa/backup-codes/regenerate', 
            name: 'wlindabla_user_two_factor_backup_codes_regenerate', 
            methods: ['POST'])
    ]
    public function generateBackupCodes(
        Request $request,
        TwoFactorBackupCodeManagerInterface $backupCodeManager): Response
    {
        if (null === $backupCodeManager) {
            throw $this->createNotFoundException();
        }

        /** @var UserInterface $user */
        $user = $this->getUser();

        if (!$this->isCsrfTokenValid('two_factor_backup_codes_regenerate', $request->request->get('_csrf_token'))) {
            throw $this->createAccessDeniedException();
        }

        if (!$user->hasPassword()) {
            $this->addFlash('danger', $this->trans('two_factor.settings.backup_codes_require_admin'));

            return $this->redirectToRoute('wlindabla_user_two_factor_settings');
        }

        $currentPassword = (string) $request->request->get('current_password', '');

        if ('' === $currentPassword || !$this->passwordHasher->isPasswordValid($user, $currentPassword)) {
            $this->addFlash('danger', $this->trans('two_factor.settings.wrong_password'));

            return $this->redirectToRoute('wlindabla_user_two_factor_settings');
        }

        $plainCodes = $backupCodeManager->regenerate($user->getUserIdentifier());

        // Shown exactly once — nothing beyond this response ever holds the
        // plain codes again, neither in the session nor in a flash message
        // (a flash would survive a page reload and leak into the next GET).
        return $this->render($this->templateRegistry->get('two_factor_backup_codes_generated'), [
            'codes' => $plainCodes,
        ]);
    }


    #[Route('/account/2fa/totp/enroll', name: 'wlindabla_user_two_factor_totp_enroll', methods: ['POST'])]
    public function totpEnroll(
        Request $request,
        QrCodeGeneratorInterface $qrCodeGenerator,
    ): Response {
        if (null === $this->totpManager) {
            throw $this->createNotFoundException();
        }

        /** @var UserInterface $user */
        $user = $this->getUser();

        if (!$this->isCsrfTokenValid('two_factor_totp_enroll', $request->request->get('_csrf_token'))) {
            $this->addFlash('danger', $this->trans('two_factor.settings.csrf_invalid'));
            return $this->redirectToRoute('wlindabla_user_two_factor_settings');
        }

        $provisioningUri = $this->totpManager->startEnrollment($user);

        $response = $this->render($this->templateRegistry->get('two_factor_totp_enroll'), [
            'qr_code_data_uri' => $qrCodeGenerator->generateDataUri($provisioningUri),
            'provisioning_uri' => $provisioningUri, // manual entry fallback for apps that can't scan
        ]);

        // This page embeds a live TOTP secret in its HTML body (the data: URI
        // image AND the raw manual-entry string). It must never be cached by a
        // proxy, CDN, or the browser's back/forward cache.
        $response->headers->set('Cache-Control', 'no-store, no-cache, must-revalidate');
        $response->headers->set('Pragma', 'no-cache');

        return $response;
    }

    #[Route('/account/2fa/totp/confirm', name: 'wlindabla_user_two_factor_totp_confirm', methods: ['POST'])]
    public function totpConfirm(Request $request): Response
    {
        if (null === $this->totpManager) {
            throw $this->createNotFoundException();
        }

        if (!$this->isCsrfTokenValid('two_factor_totp_confirm', $request->request->get('_csrf_token'))) {
            throw $this->createAccessDeniedException();
        }

        /** @var UserInterface $user */
        $user = $this->getUser();

        $submittedCode = trim((string) $request->request->get('code', ''));

        try {
            $this->totpManager->confirmEnrollment($user, $submittedCode);
        } catch (TotpEnrollmentExpiredException|InvalidTotpCodeException $e) {
            $this->addFlash('danger', $this->translator->trans($e->getTranslationKey(), $e->getTranslationParameters(), 'WlindablaUserBundle'));

            return $this->redirectToRoute('wlindabla_user_two_factor_settings');
        }

        $this->addFlash('success', $this->trans('two_factor.totp.enrolled'));

        return $this->redirectToRoute('wlindabla_user_two_factor_settings');
    }

    #[Route('/account/2fa/totp/disable', name: 'wlindabla_user_two_factor_totp_disable', methods: ['POST'])]
    public function totpDisable(Request $request): Response
    {
        if (null === $this->totpManager) {
            throw $this->createNotFoundException();
        }

        if (!$this->isCsrfTokenValid('two_factor_totp_disable', $request->request->get('_csrf_token'))) {
            throw $this->createAccessDeniedException();
        }

        /** @var UserInterface $user */
        $user = $this->getUser();

        // Same protection as in disable() for email: removing an active factor
        // lowers account security, so re-confirmation of the password is required
        // (or an admin-only block for accounts without a password).
        if (!$user->hasPassword()) {
            $this->addFlash('danger', $this->trans('two_factor.settings.disable_requires_admin'));

            return $this->redirectToRoute('wlindabla_user_two_factor_settings');
        }

        $currentPassword = (string) $request->request->get('current_password', '');

        if ('' === $currentPassword || !$this->passwordHasher->isPasswordValid($user, $currentPassword)) {
            $this->addFlash('danger', $this->trans('two_factor.settings.wrong_password'));

            return $this->redirectToRoute('wlindabla_user_two_factor_settings');
        }

        $this->totpManager->disable($user);

        $this->addFlash('success', $this->trans('two_factor.totp.disabled'));

        return $this->redirectToRoute('wlindabla_user_two_factor_settings');
    }

    private function trans(string $key): string
    {
        return $this->translator->trans($key, [], 'WlindablaUserBundle');
    }
}