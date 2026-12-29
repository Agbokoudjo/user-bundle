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

/**
 * Renders arbitrary text content (here, a TOTP provisioning URI) as a
 * locally-generated QR code image, returned as a base64 data URI.
 *
 * Deliberately NEVER sends the content to a third-party image service:
 * the TOTP secret embedded in the provisioning URI must never leave
 * this server. See OTPHP's own getQrCodeUri() documentation, which
 * this interface replaces for exactly that reason.
 *
 * @author AGBOKOUDJO Franck <internationaleswebservices@gmail.com>
 */
interface QrCodeGeneratorInterface
{
    /**
     * @param string $content The raw text to encode (e.g. an otpauth:// URI).
     * @param int    $size    Image width/height in pixels.
     *
     * @return string A "data:image/png;base64,..." URI, ready for an <img src="">.
     */
    public function generateDataUri(string $content, int $size = 300): string;
}