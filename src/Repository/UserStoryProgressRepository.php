<?php

namespace App\Repository;

use App\Entity\User;
use App\Entity\UserStoryProgress;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<UserStoryProgress>
 */
class UserStoryProgressRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, UserStoryProgress::class);
    }

    /**
     * Progression du joueur indexée par identifiant d'étape.
     *
     * @return array<int, UserStoryProgress>
     */
    public function findProgressMapForUser(User $user): array
    {
        /** @var list<UserStoryProgress> $rows */
        $rows = $this->createQueryBuilder('p')
            ->andWhere('p.user = :user')
            ->setParameter('user', $user)
            ->getQuery()
            ->getResult();

        $map = [];
        foreach ($rows as $progress) {
            $stageId = $progress->getStage()?->getId();
            if ($stageId !== null) {
                $map[$stageId] = $progress;
            }
        }

        return $map;
    }
}
