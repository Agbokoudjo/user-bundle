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

namespace Wlindabla\UserBundle\Domain\TwoFactorAuth\Model\Persistance;

use Wlindabla\UserBundle\Domain\TwoFactorAuth\Model\TwoFactorBackupCodeInterface;

/**
 * @author AGBOKOUDJO Franck <internationaleswebservices@gmail.com>
 */
interface TwoFactorBackupCodeRepositoryInterface
{
    /** @return list<TwoFactorBackupCodeInterface> */
    public function findUnusedByUserIdentifier(string $userIdentifier): array;

    public function save(TwoFactorBackupCodeInterface $code, bool $flush = true): void;

    public function deleteAllForUser(string $userIdentifier): void;

    public function countUnused(string $userIdentifier): int;

    /** @return class-string<TwoFactorBackupCodeInterface> */
    public function getClass(): string;
}