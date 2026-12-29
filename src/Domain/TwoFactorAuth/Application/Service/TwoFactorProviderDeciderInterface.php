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

namespace Wlindabla\UserBundle\Domain\TwoFactorAuth\Application\Service;

use Wlindabla\UserBundle\Domain\TwoFactorAuth\Model\TotpCodeForUserInterface;

/**
 * Decides which provider(s) a login must satisfy, from what this
 * specific user actually has available — not blindly from the global
 * configuration. A provider listed in wlindabla_user.two_factor.providers
 * that the user never enrolled (TOTP without having scanned a QR code,
 * say) is never required of them.
 *
 * @author AGBOKOUDJO Franck <internationaleswebservices@gmail.com>
 * @package <https://github.com/Agbokoudjo/>
 */
interface TwoFactorProviderDeciderInterface
{
    /**
     * @param list<string> $configuredProviders wlindabla_user.two_factor.providers, in order
     * @return list<string> providers to actually require for this login
     */
    public function decide(TotpCodeForUserInterface $user, array $configuredProviders, bool $multiFactor): array;
}