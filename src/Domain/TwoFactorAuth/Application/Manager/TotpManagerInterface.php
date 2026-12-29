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

namespace Wlindabla\UserBundle\Domain\TwoFactorAuth\Application\Manager;

use Wlindabla\UserBundle\Domain\User\Model\BaseUserInterface;
use Wlindabla\UserBundle\Domain\TwoFactorAuth\Model\TotpCodeForUserInterface;

interface TotpManagerInterface
{
    public const int DEFAULT_SECRET_SIZE_BYTES = 32;   // 256-bit secret
    public const int DEFAULT_PERIOD_SECONDS = 30;
    public const int DEFAULT_WINDOW_SECONDS = 10;       // must stay < period
    public const int DEFAULT_PENDING_TTL_MINUTES = 10;
    public const int DEFAULT_PENDING_MAX_ATTEMPTS = 5;

    /**
     * Starts (or restarts) enrollment: generates a fresh secret, persists
     * it ENCRYPTED as pending, returns the plain provisioning URI for the
     * QR code — this plaintext value is returned ONCE and never stored.
     */
    public function startEnrollment(TotpCodeForUserInterface&BaseUserInterface $user): string;

    /**
     * Confirms enrollment: validates the submitted code against the
     * PENDING secret and, on success, promotes it to the active secret.
     *
     * @throws \Wlindabla\UserBundle\Domain\TwoFactorAuth\Exception\TotpEnrollmentExpiredException
     * @throws \Wlindabla\UserBundle\Domain\TwoFactorAuth\Exception\InvalidTotpCodeException
     */
    public function confirmEnrollment(TotpCodeForUserInterface&BaseUserInterface $user, string $submittedCode): void;

    /**
     * Verifies a code against the ACTIVE secret — used at login. Callers
     * are expected to have already rate-limited the caller/IP themselves
     * (see RateLimiterFactoryInterface wiring in the controller).
     */
    public function verify(TotpCodeForUserInterface&BaseUserInterface $user, string $submittedCode): void;

    public function disable(TotpCodeForUserInterface&BaseUserInterface  $user): void;
}