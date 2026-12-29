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


namespace Wlindabla\UserBundle\Infrastructure\Doctrine;

use Doctrine\ORM\Mapping as ORM;
use Wlindabla\UserBundle\Domain\TwoFactorAuth\Model\AbstractTwoFactorBackupCode;

/**
 * One row per issued backup code — full audit trail of which code was
 * consumed, and when. regenerate() invalidates (deletes) every previous
 * row for the user before issuing a fresh batch.
 *
 * @author AGBOKOUDJO Franck <internationaleswebservices@gmail.com>
 */
#[ORM\MappedSuperclass]
abstract class BaseTwoFactorBackupCode extends AbstractTwoFactorBackupCode
{
    #[ORM\Column(type: 'string', length: 255)]
    protected string $userIdentifier;

    #[ORM\Column(type: 'string', length: 255)]
    protected string $codeHash;

    #[ORM\Column(type: 'datetime_immutable', nullable: true)]
    protected ?\DateTimeInterface $usedAt = null;

    #[ORM\Column(type: 'datetime_immutable')]
    protected \DateTimeInterface $createdAt;
}