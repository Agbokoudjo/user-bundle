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

namespace Wlindabla\UserBundle\Domain\User\Model;

/**
 * Contract of a user managed by the bundle.
 *
 * @author AGBOKOUDJO Franck <internationaleswebservices@gmail.com>
 * @package <https://github.com/Agbokoudjo/>
 */
interface TwoFactorCodeForUserInterface{
     /**
    * Sets both fields to "now" (UTC) in a single operation — called
    * exclusively by TwoFactorAuthController::verify() upon successful
    * validation of a code. 
    */
    public function markTwoFactorValidated(): void ;

    public function getTwoFactorValidatedAt(): ?\DateTimeInterface ;
    public function setTwoFactorValidatedAt(?\DateTimeInterface $twoFactorValidatedAt): void ;

    public function getTwoFactorLastCheckedAt(): ?\DateTimeInterface ;
    
    public function setTwoFactorLastCheckedAt(?\DateTimeInterface $twoFactorLastCheckedAt): void ;


    /**
     * Whether this user has two-factor authentication active. Secure by
     * default (true for every new account) — the user opts OUT from their
     * own backoffice settings, they never opt in. The bundle only exposes
     * the contract; the host application implements the actual
     * enable/disable UI and endpoint.
     */
    public function isTwoFactorEnabled(): bool;

    public function setTwoFactorEnabled(bool $twoFactorEnabled): void;
}