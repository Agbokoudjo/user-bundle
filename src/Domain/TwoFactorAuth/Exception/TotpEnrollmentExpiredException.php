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

namespace Wlindabla\UserBundle\Domain\TwoFactorAuth\Exception;

/**
 * Thrown when confirmEnrollment() is called but no pending enrollment
 * exists, it has expired (10-minute TTL), or it was locked out after too
 * many failed confirmation attempts. In every case the remedy is the
 * same — call startEnrollment() again — nothing to distinguish or
 * unlock, enrollment is self-service by nature.
 *
 * @author AGBOKOUDJO Franck <internationaleswebservices@gmail.com>
 * @package <https://github.com/Agbokoudjo/>
 */
final class TotpEnrollmentExpiredException extends \RuntimeException
{
    public function __construct(
        string $message = 'The enrollment session has expired. Please scan the QR code again.',
        private readonly string $translationKey = 'two_factor.totp.enrollment_expired',
        /** @var array<string, string> */
        private readonly array $translationParameters = [],
        ?\Throwable $previous = null,
    ) {
        parent::__construct($message, 0, $previous);
    }

    public function getTranslationKey(): string
    {
        return $this->translationKey;
    }

    /** @return array<string, string> */
    public function getTranslationParameters(): array
    {
        return $this->translationParameters;
    }
}