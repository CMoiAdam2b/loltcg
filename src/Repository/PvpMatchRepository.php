<?php

namespace App\Repository;

use App\Entity\PvpMatch;
use App\Entity\User;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\QueryBuilder;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<PvpMatch>
 */
class PvpMatchRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, PvpMatch::class);
    }

    /**
     * Duel « en attente » ou « en cours » auquel participe le joueur (au plus un).
     */
    public function findActiveForUser(User $user): ?PvpMatch
    {
        return $this->createParticipantQueryBuilder($user)
            ->andWhere('m.status IN (:statuses)')
            ->setParameter('statuses', ['waiting', 'ongoing'])
            ->orderBy('m.id', 'DESC')
            ->setMaxResults(1)
            ->getQuery()
            ->getOneOrNullResult();
    }

    /**
     * Recherche un salon par son code et le verrouille pendant son attribution.
     * Doit être appelé dans une transaction.
     */
    public function findWaitingByInviteCodeForUpdate(string $inviteCode): ?PvpMatch
    {
        return $this->createQueryBuilder('m')
            ->andWhere('m.status = :waiting')
            ->andWhere('m.inviteCode = :inviteCode')
            ->setParameter('waiting', PvpMatch::STATUS_WAITING)
            ->setParameter('inviteCode', $inviteCode)
            ->getQuery()
            ->setLockMode(LockMode::PESSIMISTIC_WRITE)
            ->getOneOrNullResult();
    }

    /**
     * Derniers duels terminés du joueur, du plus récent au plus ancien.
     *
     * @return list<PvpMatch>
     */
    public function findRecentFinishedForUser(User $user, int $limit = 5): array
    {
        return $this->createParticipantQueryBuilder($user)
            ->andWhere('m.status = :finished')
            ->setParameter('finished', 'finished')
            ->orderBy('m.completedAt', 'DESC')
            ->addOrderBy('m.id', 'DESC')
            ->setMaxResults(max(1, $limit))
            ->getQuery()
            ->getResult();
    }

    private function createParticipantQueryBuilder(User $user): QueryBuilder
    {
        return $this->createQueryBuilder('m')
            ->andWhere('m.player1 = :user OR m.player2 = :user')
            ->setParameter('user', $user);
    }

}
