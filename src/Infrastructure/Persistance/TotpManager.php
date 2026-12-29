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

namespace Wlindabla\UserBundle\Infrastructure\Persistance;

use OTPHP\Factory;
use OTPHP\TOTP;
use Psr\Clock\ClockInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\ParameterBag\ParameterBagInterface;
use Wlindabla\ShareServiceBundle\Security\Encryption\IdEncryptionInterface;
use Wlindabla\UserBundle\Domain\TwoFactorAuth\Application\Manager\TotpManagerInterface;
use Wlindabla\UserBundle\Domain\TwoFactorAuth\Exception\InvalidTotpCodeException;
use Wlindabla\UserBundle\Domain\TwoFactorAuth\Exception\TotpEnrollmentExpiredException;
use Wlindabla\UserBundle\Domain\User\Application\Manager\UserManagerInterface;
use Wlindabla\UserBundle\Domain\User\Model\BaseUserInterface;
use Wlindabla\UserBundle\Domain\TwoFactorAuth\Model\TotpCodeForUserInterface;

final class TotpManager implements TotpManagerInterface
{
    public function __construct(
        private readonly UserManagerInterface $userManager,
        private readonly IdEncryptionInterface $encryption,
        private readonly ClockInterface $clock,
        private readonly LoggerInterface $logger,
        private readonly ParameterBagInterface $params,
        private readonly int $periodSeconds,
        private readonly int $windowSeconds,
        private readonly int $secretSizeBytes,
        private readonly int $pendingTtlMinutes,
        private readonly int $pendingMaxAttempts
    ) {}

    public function startEnrollment(TotpCodeForUserInterface&BaseUserInterface $user): string
    {
        $totp = TOTP::generate($this->clock, $this->secretSizeBytes);
        $totp->setPeriod($this->periodSeconds);

        /** @var string $siteName */
        $siteName = $this->params->get('app.site_name');

        $totp->setLabel($user->getUserIdentifier());
        $totp->setIssuer($siteName);

        $provisioningUri = $totp->getProvisioningUri();

        // Encrypted the instant it exists — the plaintext URI (it embeds
        // the raw secret) is held only in local variables, never logged,
        // never persisted, returned to the caller exactly once.
        $user->setTotpPendingProvisioningUriEncrypted(
            (string) $this->encryption->encryptId($provisioningUri),
        );
        $user->setTotpPendingCreatedAt(new \DateTimeImmutable('now', new \DateTimeZone('UTC')));
        $user->resetTotpPendingAttempts();

        $this->userManager->save($user);

        $this->logger->info('TOTP enrollment started.', ['user' => $user->getUserIdentifier()]);

        return $provisioningUri;
    }

    public function confirmEnrollment(TotpCodeForUserInterface&BaseUserInterface $user, string $submittedCode): void
    {
        $encrypted = $user->getTotpPendingProvisioningUriEncrypted();
        $createdAt = $user->getTotpPendingCreatedAt();

        if (null === $encrypted || null === $createdAt) {
            throw new TotpEnrollmentExpiredException();
        }

        $now = new \DateTimeImmutable('now', new \DateTimeZone('UTC'));
        $ttl = $this->pendingTtlMinutes * 60;

        if (($now->getTimestamp() - $createdAt->getTimestamp()) > $ttl) {
            $this->clearPending($user);
            $this->userManager->save($user);

            throw new TotpEnrollmentExpiredException();
        }

        if ($user->getTotpPendingAttempts() >= $this->pendingMaxAttempts) {
            $this->clearPending($user);
            $this->userManager->save($user);

            $this->logger->warning('TOTP enrollment locked out after too many failed confirmations.', [
                'user' => $user->getUserIdentifier(),
            ]);

            throw new TotpEnrollmentExpiredException();
        }

        $provisioningUri = (string) $this->encryption->decryptId($encrypted);
        $totp = Factory::loadFromProvisioningUri($provisioningUri, $this->clock);

        if (!$totp->verify($submittedCode, null, $this->windowSeconds)) {
            $user->incrementTotpPendingAttempts();
            $this->userManager->save($user);

            $this->logger->warning('Incorrect TOTP confirmation attempt.', [
                'user' => $user->getUserIdentifier(),
                'attempts' => $user->getTotpPendingAttempts(),
            ]);

            throw new InvalidTotpCodeException();
        }

        // Promote pending → active. The counter consumed by THIS
        // confirmation code is recorded immediately, so the same code
        // can never be replayed at the very next login attempt.
        $user->setTotpProvisioningUriEncrypted($encrypted);
        $user->setTotpLastUsedCounter($this->currentCounter());
        $this->clearPending($user);

        $this->userManager->save($user);

        $this->logger->info('TOTP enrollment confirmed.', ['user' => $user->getUserIdentifier()]);
    }

    public function verify(TotpCodeForUserInterface&BaseUserInterface $user, string $submittedCode): void
    {
        $encrypted = $user->getTotpProvisioningUriEncrypted();

        if (null === $encrypted) {
            throw new InvalidTotpCodeException();
        }

        $currentCounter = $this->currentCounter();
        $lastUsedCounter = $user->getTotpLastUsedCounter();

        if (null !== $lastUsedCounter && $currentCounter <= $lastUsedCounter) {
            $this->logger->warning('Rejected TOTP code: replay of an already-consumed time step.', [
                'user' => $user->getUserIdentifier(),
            ]);

            throw new InvalidTotpCodeException();
        }

        $provisioningUri = (string) $this->encryption->decryptId($encrypted);
        $totp = Factory::loadFromProvisioningUri($provisioningUri, $this->clock);

        if (!$totp->verify($submittedCode, null, $this->windowSeconds)) {
            throw new InvalidTotpCodeException();
        }

        $user->setTotpLastUsedCounter($currentCounter);
        $this->userManager->save($user);
    }

    public function disable(TotpCodeForUserInterface&BaseUserInterface  $user): void
    {
        $user->setTotpProvisioningUriEncrypted(null);
        $user->setTotpLastUsedCounter(null);
        $this->clearPending($user);

        $this->userManager->save($user);

        $this->logger->info('TOTP disabled.', ['user' => $user->getUserIdentifier()]);
    }

    private function clearPending(TotpCodeForUserInterface $user): void
    {
        $user->setTotpPendingProvisioningUriEncrypted(null);
        $user->setTotpPendingCreatedAt(null);
        $user->resetTotpPendingAttempts();
    }

    private function currentCounter(): int
    {
        return intdiv($this->clock->now()->getTimestamp(),$this->periodSeconds);
    }
}