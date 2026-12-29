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

namespace Wlindabla\UserBundle\Infrastructure\Persistance;

use Psr\Log\LoggerInterface;
use Wlindabla\ShareServiceBundle\Security\Hash\TokenHasherInterface;
use Wlindabla\UserBundle\Domain\TwoFactorAuth\Application\Manager\TwoFactorBackupCodeManagerInterface;
use Wlindabla\UserBundle\Domain\TwoFactorAuth\Model\Persistance\TwoFactorBackupCodeRepositoryInterface;
use Wlindabla\UserBundle\Domain\TwoFactorAuth\Model\TwoFactorBackupCodeInterface;

/**
 * Orchestrates the backup-code lifecycle: generation, hashing,
 * persistence, consumption.
 *
 * @author AGBOKOUDJO Franck <internationaleswebservices@gmail.com>
 * @package <https://github.com/Agbokoudjo/>
 */
final class TwoFactorBackupCodeManager implements TwoFactorBackupCodeManagerInterface
{
    // No 0/O/1/I/L — characters easily confused when hand-copied from a
    // printed sheet or a password manager's note field.
    private const string ALPHABET = '23456789ABCDEFGHJKMNPQRSTUVWXYZ';
    private const int CODE_LENGTH = 10;

    public function __construct(
        private readonly TwoFactorBackupCodeRepositoryInterface $repository,
        private readonly TokenHasherInterface $tokenHasher,
        private readonly LoggerInterface $logger,
    ) {
    }

    public function regenerate(string $userIdentifier): array
    {
        $this->repository->deleteAllForUser($userIdentifier);

        $plainCodes = [];
        $count = TwoFactorBackupCodeInterface::DEFAULT_CODE_COUNT;

        for ($i = 0; $i < $count; ++$i) {
            $plainCode = $this->generateOneCode();
            $plainCodes[] = $plainCode;

            $entity = new ($this->repository->getClass())();
            $entity->setUserIdentifier($userIdentifier);
            $entity->setCodeHash($this->tokenHasher->hash($plainCode));
            $entity->setCreatedAt(new \DateTimeImmutable('now', new \DateTimeZone('UTC')));

            // Flush only once, on the last insert — ten round-trips to
            // the database for one user action would be wasteful.
            $this->repository->save($entity, $i === $count - 1);
        }

        $this->logger->info('Backup codes regenerated.', [
            'user' => $userIdentifier,
            'count' => $count,
        ]);

        return $plainCodes;
    }

    public function tryConsume(string $userIdentifier, string $submittedCode): bool
    {
        $normalized = strtoupper(str_replace(['-', ' '], '', $submittedCode));

        foreach ($this->repository->findUnusedByUserIdentifier($userIdentifier) as $candidate) {
            if ($this->tokenHasher->verify($normalized, $candidate->getCodeHash())) {
                $candidate->markUsed();
                $this->repository->save($candidate);

                $this->logger->info('Backup code consumed.', ['user' => $userIdentifier]);

                return true;
            }
        }

        return false;
    }

    public function countRemaining(string $userIdentifier): int
    {
        return $this->repository->countUnused($userIdentifier);
    }

    private function generateOneCode(): string
    {
        $raw = '';

        for ($i = 0; $i < self::CODE_LENGTH; ++$i) {
            $raw .= self::ALPHABET[random_int(0, \strlen(self::ALPHABET) - 1)];
        }

        // Grouped for readability when copied by hand: "XK7P3-QRM9W2".
        return substr($raw, 0, 5).'-'.substr($raw, 5);
    }
}