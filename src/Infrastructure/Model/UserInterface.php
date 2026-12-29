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

namespace Wlindabla\UserBundle\Infrastructure\Model;

use Symfony\Component\Security\Core\User\EquatableInterface;
use Symfony\Component\Security\Core\User\LegacyPasswordAuthenticatedUserInterface;
use Symfony\Component\Security\Core\User\PasswordAuthenticatedUserInterface;
use Symfony\Component\Security\Core\User\UserInterface as SecurityUserInterface;
use Wlindabla\UserBundle\Domain\User\Model\TwoFactorCodeForUserInterface;
use Wlindabla\UserBundle\Domain\TwoFactorAuth\Model\TotpCodeForUserInterface;
use Wlindabla\UserBundle\Infrastructure\Model\UserIdentityNormalizerInterface;

/**
 * Contract of a user managed by the bundle.
 *
 * @author AGBOKOUDJO Franck <internationaleswebservices@gmail.com>
 * @package <https://github.com/Agbokoudjo/>
 */
interface UserInterface extends SecurityUserInterface,TotpCodeForUserInterface, PasswordAuthenticatedUserInterface,UserIdentityNormalizerInterface , TwoFactorCodeForUserInterface, LegacyPasswordAuthenticatedUserInterface,EquatableInterface
{
    
}