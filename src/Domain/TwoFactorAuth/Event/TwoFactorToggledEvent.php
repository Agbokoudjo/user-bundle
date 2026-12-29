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

namespace Wlindabla\UserBundle\Domain\TwoFactorAuth\Event;

use Wlindabla\UserBundle\Domain\User\Model\BaseUserInterface;

/**
 * Dispatched after a user turns their own two-factor authentication on or
 * off. The bundle only announces the fact — notifying the account owner
 * ("2FA was just disabled on your account, wasn't you?") is a host
 * application concern, wired onto this event.
 *
 * @author AGBOKOUDJO Franck <internationaleswebservices@gmail.com>
 * @package <https://github.com/Agbokoudjo/>
 */
final class TwoFactorToggledEvent
{
    public function __construct(
        public readonly BaseUserInterface $user,
        public readonly bool $enabled,
    ) {
    }
}