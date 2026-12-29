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

namespace Wlindabla\UserBundle\UI\Http\EventSubscriber;

use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\KernelEvents;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;
use Wlindabla\UserBundle\Infrastructure\Security\Token\TwoFactorToken;

/**
 * Pure second-factor gate.
 *
 * Asks exactly one question on every request: is the token currently held
 * by TokenStorage a TwoFactorToken? If so, access to anything outside the
 * allowed routes is denied via a native AccessDeniedException — Symfony's
 * own exception machinery (AccessDeniedHandlerInterface /
 * AuthenticationEntryPointInterface, already wired on the firewall)
 * produces the actual HTTP response, HTML or AJAX alike. This listener
 * builds no response of its own.
 *
 * This class owns no business logic about WHEN a TwoFactorToken should
 * exist — that decision belongs to LoginSubscriber (at login) and
 * TwoFactorFreshnessListener (mid-session re-challenge). This listener
 * only enforces a state that was already decided elsewhere.
 *
 * Priority 7, BEFORE TwoFactorFreshnessListener (priority 6) and
 * SessionControlListener: while a TwoFactorToken is active, no
 * UserSession (single-session policy) should be created for this browser,
 * and freshness is irrelevant since access is already blocked.
 *
 * @author AGBOKOUDJO Franck <internationaleswebservices@gmail.com>
 * @package <https://github.com/Agbokoudjo/>
 */
#[AsEventListener(event: KernelEvents::REQUEST, priority: 7)]
final readonly class TwoFactorAccessListener
{
    public function __construct(
        private TokenStorageInterface $tokenStorage,
        private Security $security,
        private string $firewallName,
        /** @var list<string> */
        private array $allowedRoutesWhilePending = []
    ) {
    }

    public function __invoke(RequestEvent $event): void
    {
        if (!$event->isMainRequest()) {
            return;
        }

        $request = $event->getRequest();

         $firewallConfig = $this->security->getFirewallConfig($request);

        if (null === $firewallConfig || $this->firewallName !== $firewallConfig->getName()) {
            // Outside the protected firewall's perimeter — not our concern
            // (e.g. a separate stateless API firewall on the same host app).
            return;
        }

        $token = $this->tokenStorage->getToken();

        if (!$token instanceof TwoFactorToken) {
            // No pending second factor: either the user never enabled 2FA,
            // already validated it, or isn't authenticated at all.
            return;
        }

        $route = $request->attributes->get('_route');

        if (\in_array($route, $this->allowedRoutesWhilePending, true)) {
            // The verify / resend / logout routes must stay reachable —
            // otherwise the user could never clear the pending state.
            return;
        }

        throw new AccessDeniedException(\sprintf(
            'Two-factor authentication is pending for user "%s".',
            $token->getUserIdentifier(),
        ));
    }
}