<?php

namespace App\Repository;

use App\Entity\Potion;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Potion>
 */
final class PotionRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Potion::class);
    }

    /**
     * @return list<Potion>
     */
    public function findActiveForSale(): array
    {
        return $this->findBy(['active' => true], ['name' => 'ASC']);
    }
}
