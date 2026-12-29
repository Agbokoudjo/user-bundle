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

namespace Wlindabla\UserBundle\Domain\TwoFactorAuth\Model;

/**
 * Business contract of a single-use two-factor backup code.
 *
 * @author AGBOKOUDJO Franck <internationaleswebservices@gmail.com>
 */
interface TwoFactorBackupCodeInterface
{
    public const int DEFAULT_CODE_COUNT = 10;

    public function getId(): int|string|null;

    public function getUserIdentifier(): string;

    public function setUserIdentifier(string $userIdentifier): void;

    /** Hash (hash_hmac sha256) of the code — never the plain code. */
    public function getCodeHash(): ?string;

    public function setCodeHash(string $codeHash): void;

    public function getUsedAt(): ?\DateTimeInterface;

    public function setUsedAt(?\DateTimeInterface $usedAt): void;

    public function isUsed(): bool;

    /** Marks this code consumed — irreversible, a used code can never be reused. */
    public function markUsed(): void;

    public function getCreatedAt(): ?\DateTimeInterface;

    public function setCreatedAt(\DateTimeInterface $createdAt): void;
}