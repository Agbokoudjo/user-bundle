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

namespace Wlindabla\UserBundle\Infrastructure\Security\Token;

use Symfony\Component\Security\Core\Authentication\Token\AbstractToken;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\User\UserInterface as SecurityUserInterface;

/**
* Intermediate token: represents a user whose password (or "remember-me"
* cookie) has been validated, but whose second factor remains to be
* validated. It wraps the actual authenticated token without ever
* altering it. 
*
* getRoleNames() intentionally returns []: as long as this token is active
* in the TokenStorage, the user has NO roles in the eyes of Symfony—
* consequently, any access_control rule or #[IsGranted] attribute will
* block them by default, with no need to maintain a whitelist of routes. 
*
* @author AGBOKOUDJO Franck <internationaleswebservices@gmail.com>
* @package <https://github.com/Agbokoudjo/>
*/
final class TwoFactorToken extends AbstractToken
{
    /**
    * @param list<string> $pendingProviders list of factors yet to be validated
    *                                        (e.g., ['email'], or ['email', 'totp']
    *                                        if multiple factors are required)
    */
    public function __construct(
        private readonly TokenInterface $authenticatedToken,
        private readonly string $firewallName,
        private array $pendingProviders,
    ) {
        if (null === $authenticatedToken->getUser()) {
            throw new \InvalidArgumentException(
                'The wrapped token must already carry an authenticated user.',
            );
        }

        parent::__construct();
    }

    public function getUser(): ?SecurityUserInterface
    {
        return $this->authenticatedToken->getUser();
    }

    public function getUserIdentifier(): string
    {
        return $this->authenticatedToken->getUserIdentifier();
    }

    /**
    * No roles assigned until 2FA is completed — see the class docblock for
    * an explanation of why this is the core of the mechanism. 
    */
    public function getRoleNames(): array
    {
        return [];
    }

    public function getAuthenticatedToken(): TokenInterface
    {
        return $this->authenticatedToken;
    }

    public function getFirewallName(): string
    {
        return $this->firewallName;
    }

    /** @return list<string> */
    public function getPendingProviders(): array
    {
        return array_values($this->pendingProviders);
    }

    public function getCurrentProvider(): ?string
    {
        return $this->pendingProviders[0] ?? null;
    }

    /**
    * Removes a factor from the queue. Throws an exception if an attempt is
    * made to mark a factor as complete when it was not pending — a safeguard
    * against a bug that might validate a factor that was never actually presented. 
    */
    public function markProviderComplete(string $provider): void
    {
        $key = array_search($provider, $this->pendingProviders, true);

        if (false === $key) {
            throw new \LogicException(sprintf(
                'Cannot complete two-factor provider "%s": it is not pending for this token.',
                $provider,
            ));
        }

        unset($this->pendingProviders[$key]);
        $this->pendingProviders = array_values($this->pendingProviders);
    }

    public function allProvidersComplete(): bool
    {
        return [] === $this->pendingProviders;
    }

    public function __serialize(): array
    {
        return [
            $this->authenticatedToken,
            $this->firewallName,
            $this->pendingProviders,
            parent::__serialize(),
        ];
    }

    public function __unserialize(array $data): void
    {
        [$this->authenticatedToken, $this->firewallName, $this->pendingProviders, $parentData] = $data;
        parent::__unserialize($parentData);
    }
}