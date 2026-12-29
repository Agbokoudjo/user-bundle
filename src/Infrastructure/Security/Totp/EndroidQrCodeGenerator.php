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

namespace Wlindabla\UserBundle\Infrastructure\Security\Totp;

use Endroid\QrCode\Builder\Builder;
use Endroid\QrCode\Writer\PngWriter;
use Wlindabla\UserBundle\Domain\TwoFactorAuth\Application\Service\QrCodeGeneratorInterface;

/**
 * @author AGBOKOUDJO Franck <internationaleswebservices@gmail.com>
 */
final class EndroidQrCodeGenerator implements QrCodeGeneratorInterface
{
    public function generateDataUri(string $content, int $size = 300): string
    {
         $result = (new Builder())->build(
            writer: new PngWriter(),
            data: $content,
            size: $size,
            margin: 10,
        );

        // getDataUri() returns "data:image/png;base64,...." directly —
        // no temp file, no filesystem write, nothing to clean up.
        return $result->getDataUri();
    }
}