<?php

namespace App\Repository;

use App\Entity\StoryAct;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<StoryAct>
 */
class StoryActRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, StoryAct::class);
    }

    /**
     * Actes actifs avec leurs étapes et champions, dans l'ordre chronologique (une seule requête).
     *
     * @return list<StoryAct>
     */
    public function findActiveWithStages(): array
    {
        return $this->createQueryBuilder('a')
            ->leftJoin('a.stages', 's')->addSelect('s')
            ->leftJoin('s.cards', 'c')->addSelect('c')
            ->leftJoin('c.rarity', 'ra')->addSelect('ra')
            ->leftJoin('c.region', 're')->addSelect('re')
            ->andWhere('a.estActif = :active')
            ->setParameter('active', true)
            ->orderBy('a.ordre', 'ASC')
            ->addOrderBy('a.numero', 'ASC')
            ->addOrderBy('a.id', 'ASC')
            ->addOrderBy('s.ordre', 'ASC')
            ->addOrderBy('s.id', 'ASC')
            ->getQuery()
            ->getResult();
    }
}
