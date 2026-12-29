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

namespace Wlindabla\UserBundle\Infrastructure\Security\Provider;

use Wlindabla\UserBundle\Domain\TwoFactorAuth\Application\Service\TwoFactorProviderDeciderInterface;
use Wlindabla\UserBundle\Domain\TwoFactorAuth\Model\TotpCodeForUserInterface;

final class TwoFactorProviderDecider implements TwoFactorProviderDeciderInterface
{
    public function decide(TotpCodeForUserInterface $user, array $configuredProviders, bool $multiFactor): array
    {
        // Narrow the globally configured list down to what THIS user can
        // actually satisfy today.
        $available = array_values(array_filter(
            $configuredProviders,
            fn (string $provider): bool => match ($provider) {
                'email' => true, // every account has an email address — always available
                'totp' => $user->isTotpEnrolled(),
                default => false,
            },
        ));

        if ([] === $available) {
            // Nothing usable (e.g. only "totp" configured, user never
            // enrolled it) — fail closed to email rather than let the
            // user through unchallenged.
            return ['email'];
        }

        if ($multiFactor) {
            return $available; // chain mode: everything usable, in order
        }

        // Single mode: prefer the device-bound factor over an inbox that
        // could itself be the thing an attacker already compromised.
        if (in_array('totp', $available, true)) {
            return ['totp'];
        }

        return [$available[0]];
    }
}