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

namespace Wlindabla\UserBundle\Infrastructure\Doctrine\Repository;

use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;
use Wlindabla\UserBundle\Domain\TwoFactorAuth\Model\Persistance\TwoFactorBackupCodeRepositoryInterface;
use Wlindabla\UserBundle\Domain\TwoFactorAuth\Model\TwoFactorBackupCodeInterface;

/**
 * Backup-code persistence. Extend it in your application on your own
 * TwoFactorBackupCode entity — the bundle ships no migration; running
 * doctrine:migrations:diff for this new table is the host application's
 * responsibility, same as every other entity this bundle defines.
 *
 * @author AGBOKOUDJO Franck <internationaleswebservices@gmail.com>
 * @package <https://github.com/Agbokoudjo/>
 */
abstract class AbstractTwoFactorBackupCodeRepository extends ServiceEntityRepository implements TwoFactorBackupCodeRepositoryInterface
{
    public function __construct(ManagerRegistry $registry, string $entityClass)
    {
        parent::__construct($registry, $entityClass);
    }

    /**
     * All of a user's codes not yet consumed. tryConsume() needs the
     * full set, not just one — the hash is one-way, so each candidate
     * must be checked individually against the submitted code.
     *
     * @return list<TwoFactorBackupCodeInterface>
     */
    public function findUnusedByUserIdentifier(string $userIdentifier): array
    {
        return $this->findBy([
            'userIdentifier' => $userIdentifier,
            'usedAt' => null,
        ]);
    }

    public function save(TwoFactorBackupCodeInterface $code, bool $flush = true): void
    {
        $entityManager = $this->getEntityManager();
        $entityManager->persist($code);

        if ($flush) {
            $entityManager->flush();
        }
    }

    /**
     * Fetch-then-remove, not a bulk DQL DELETE — mirrors the style
     * AbstractTwoFactorCodeRepository::invalidatePending() already uses for
     * a near-identical case. At most DEFAULT_CODE_COUNT (10) rows per user,
     * so the performance cost is negligible, and going through Doctrine's
     * normal entity lifecycle keeps this consistent with the rest of the
     * bundle (and leaves room for a future removal listener, if one is ever
     * added).
     */
    public function deleteAllForUser(string $userIdentifier): void
    {
        $codes = $this->findBy(['userIdentifier' => $userIdentifier]);

        if ([] === $codes) {
            return;
        }

        $entityManager = $this->getEntityManager();

        foreach ($codes as $code) {
            $entityManager->remove($code);
        }

        $entityManager->flush();
    }

    public function countUnused(string $userIdentifier): int
    {
        return (int) $this->createQueryBuilder('c')
            ->select('COUNT(c.id)')
            ->where('c.userIdentifier = :uid')
            ->andWhere('c.usedAt IS NULL')
            ->setParameter('uid', $userIdentifier)
            ->getQuery()
            ->getSingleScalarResult();
    }

    public function getClass(): string
    {
        return $this->getClassName();
    }
}