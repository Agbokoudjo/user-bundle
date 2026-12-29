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

namespace Wlindabla\UserBundle\Domain\TwoFactorAuth\Model;

/**
 * Contract of a user's TOTP (authenticator app) enrollment state.
 *
 * @author AGBOKOUDJO Franck <internationaleswebservices@gmail.com>
 * @package <https://github.com/Agbokoudjo/>
 */
interface TotpCodeForUserInterface
{
    public function getTotpProvisioningUriEncrypted(): ?string;

    public function setTotpProvisioningUriEncrypted(?string $encrypted): void;

    /** True once enrollment has been confirmed — not merely generated. */
    public function isTotpEnrolled(): bool;

    public function getTotpPendingProvisioningUriEncrypted(): ?string;

    public function setTotpPendingProvisioningUriEncrypted(?string $encrypted): void;

    public function getTotpPendingCreatedAt(): ?\DateTimeInterface;

    public function setTotpPendingCreatedAt(?\DateTimeInterface $createdAt): void;

    public function getTotpLastUsedCounter(): ?int;

    public function setTotpLastUsedCounter(?int $counter): void;

    public function getTotpPendingAttempts(): int;

    public function incrementTotpPendingAttempts(): void;

    public function resetTotpPendingAttempts(): void;
    
}


