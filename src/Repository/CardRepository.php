<?php

namespace App\Repository;

use App\Entity\Card;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Card>
 */
class CardRepository extends ServiceEntityRepository
{
    /**
 * Retourne toutes les cartes existantes triées de Commune à Mythique, avec filtre optionnel par région.
 *
 * @return Card[]
 */
    public function findAllWithFilters(?string $regionSlug = null): array
    {
        $qb = $this->createQueryBuilder('c')
            ->innerJoin('c.rarity', 'ra')->addSelect('ra')
            ->innerJoin('c.region', 're')->addSelect('re')
            ->orderBy('ra.ordre', 'ASC')
            ->addOrderBy('c.nom', 'ASC');

        if ($regionSlug) {
            $qb->andWhere('re.slug = :slug')
                ->setParameter('slug', $regionSlug);
        }

        return $qb->getQuery()->getResult();
}
    
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Card::class);
    }

//    /**
//     * @return Card[] Returns an array of Card objects
//     */
//    public function findByExampleField($value): array
//    {
//        return $this->createQueryBuilder('c')
//            ->andWhere('c.exampleField = :val')
//            ->setParameter('val', $value)
//            ->orderBy('c.id', 'ASC')
//            ->setMaxResults(10)
//            ->getQuery()
//            ->getResult()
//        ;
//    }

//    public function findOneBySomeField($value): ?Card
//    {
//        return $this->createQueryBuilder('c')
//            ->andWhere('c.exampleField = :val')
//            ->setParameter('val', $value)
//            ->getQuery()
//            ->getOneOrNullResult()
//        ;
//    }
}
