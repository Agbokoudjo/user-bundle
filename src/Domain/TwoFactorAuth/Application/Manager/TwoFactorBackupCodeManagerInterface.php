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

/**
 * @author AGBOKOUDJO Franck <internationaleswebservices@gmail.com>
 */
interface TwoFactorBackupCodeManagerInterface
{
    /**
     * Invalidates every previous backup code and issues a fresh batch.
     * The plain codes are returned ONCE — never persisted or logged in
     * clear text, only their hashes are stored.
     *
     * @return list<string> plain codes, shown to the user exactly once
     */
    public function regenerate(string $userIdentifier): array;

    /**
     * Attempts to consume one unused backup code. Marks it used on
     * success — a consumed code can never be reused.
     */
    public function tryConsume(string $userIdentifier, string $submittedCode): bool;

    public function countRemaining(string $userIdentifier): int;
}