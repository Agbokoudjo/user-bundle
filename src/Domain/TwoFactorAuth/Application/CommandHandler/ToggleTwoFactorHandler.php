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

namespace Wlindabla\UserBundle\Domain\TwoFactorAuth\Application\CommandHandler;

use Wlindabla\ShareServiceBundle\Bus\EventBusInterface;
use Wlindabla\UserBundle\Domain\TwoFactorAuth\Event\TwoFactorToggledEvent;
use Wlindabla\UserBundle\Domain\User\Application\Manager\UserManagerInterface;
use Wlindabla\UserBundle\Domain\User\Model\BaseUserInterface;
use Wlindabla\UserBundle\Domain\User\Model\TwoFactorCodeForUserInterface;

/**
 * Self-service use case: the authenticated user turns their own two-factor
 * authentication on or off from their own backoffice settings. Never
 * callable on behalf of another user — the caller supplies the user it
 * already resolved from the current security context, not an identifier
 * to look up.
 *
 * @author AGBOKOUDJO Franck <internationaleswebservices@gmail.com>
 * @package <https://github.com/Agbokoudjo/>
 */
final class ToggleTwoFactorHandler
{
    public function __construct(
        private readonly UserManagerInterface $userManager,
        private readonly EventBusInterface $eventBus,
    ) {
    }

    public function handle(TwoFactorCodeForUserInterface&BaseUserInterface $_user, bool $enabled): void
    {
        /**
         * @var TwoFactorCodeForUserInterface&BaseUserInterface|null $user 
         */
        $user=$this->userManager->find($_user->getId()) ;
        if(!$user ){ return ;}

        if ($user->isTwoFactorEnabled() === $enabled) {
            return; // no-op, nothing changed
        }

        $user->setTwoFactorEnabled($enabled);
        $user->setUpdatedAt(new \DateTime('now', new \DateTimeZone('UTC')));
        $this->userManager->save($user);

        $this->eventBus->dispatch(new TwoFactorToggledEvent($user, $enabled));
    }
}