<?php

namespace App\Repository;

use App\Entity\User;
use App\Entity\UserPotion;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<UserPotion>
 */
final class UserPotionRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, UserPotion::class);
    }

    /**
     * @return list<UserPotion>
     */
    public function findInventoryForUser(User $user): array
    {
        return $this->findBy(['user' => $user], ['id' => 'ASC']);
    }
}
