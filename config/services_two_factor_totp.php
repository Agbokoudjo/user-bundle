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

use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Wlindabla\UserBundle\Domain\TwoFactorAuth\Application\Manager\TotpManagerInterface;
use Wlindabla\UserBundle\Domain\TwoFactorAuth\Application\Service\QrCodeGeneratorInterface;
use Wlindabla\UserBundle\Infrastructure\Persistance\TotpManager;
use Wlindabla\UserBundle\Infrastructure\Security\Totp\EndroidQrCodeGenerator;

return static function (ContainerConfigurator $container): void {
    $services = $container->services()
        ->defaults()
            ->autowire()
            ->autoconfigure();

    $services->set(TotpManager::class)
        ->arg('$periodSeconds', '%wlindabla_user.two_factor.totp.period_seconds%')
        ->arg('$windowSeconds', '%wlindabla_user.two_factor.totp.window_seconds%')
        ->arg('$secretSizeBytes', '%wlindabla_user.two_factor.totp.secret_size_bytes%')
        ->arg('$pendingTtlMinutes', '%wlindabla_user.two_factor.totp.pending_ttl_minutes%')
        ->arg('$pendingMaxAttempts', '%wlindabla_user.two_factor.totp.pending_max_attempts%');

    $services->alias(TotpManagerInterface::class, TotpManager::class);

    $services->set(EndroidQrCodeGenerator::class);
    $services->alias(QrCodeGeneratorInterface::class, EndroidQrCodeGenerator::class);
};