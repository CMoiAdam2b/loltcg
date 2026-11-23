<?php

namespace App\Repository;

use App\Entity\User;
use App\Entity\UserCard;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<UserCard>
 */
class UserCardRepository extends ServiceEntityRepository
{
    /**
 * Retourne la collection du joueur triée de Commune à Mythique, avec filtre optionnel par région.
 *
 * @return UserCard[]
 */
public function findByUserWithFilters(User $user, ?string $regionSlug = null): array
{
    $qb = $this->createQueryBuilder('uc')
        ->innerJoin('uc.card', 'c')->addSelect('c')
        ->innerJoin('c.rarity', 'ra')->addSelect('ra')
        ->innerJoin('c.region', 're')->addSelect('re')
        ->andWhere('uc.user = :user')
        ->setParameter('user', $user)
        ->orderBy('ra.ordre', 'ASC')
        ->addOrderBy('c.nom', 'ASC');

    if ($regionSlug) {
        $qb->andWhere('re.slug = :slug')
           ->setParameter('slug', $regionSlug);
    }

    return $qb->getQuery()->getResult();
}

/**
 * Retourne un tableau [cardId => quantite] des cartes possédées par le joueur.
 *
 * @return array<int, int>
 */
    public function findOwnedCardQuantities(User $user): array
    {
        $rows = $this->createQueryBuilder('uc')
            ->select('IDENTITY(uc.card) AS cardId, uc.quantite')
            ->andWhere('uc.user = :user')
            ->setParameter('user', $user)
            ->getQuery()
            ->getArrayResult();

        $map = [];
        foreach ($rows as $row) {
            $map[(int) $row['cardId']] = (int) $row['quantite'];
        }

        return $map;
    }
    
public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, UserCard::class);
    }

//    /**
//     * @return UserCard[] Returns an array of UserCard objects
//     */
//    public function findByExampleField($value): array
//    {
//        return $this->createQueryBuilder('u')
//            ->andWhere('u.exampleField = :val')
//            ->setParameter('val', $value)
//            ->orderBy('u.id', 'ASC')
//            ->setMaxResults(10)
//            ->getQuery()
//            ->getResult()
//        ;
//    }

//    public function findOneBySomeField($value): ?UserCard
//    {
//        return $this->createQueryBuilder('u')
//            ->andWhere('u.exampleField = :val')
//            ->setParameter('val', $value)
//            ->getQuery()
//            ->getOneOrNullResult()
//        ;
//    }
}
