<?php

namespace App\Repository;

use App\Entity\Card;
use App\Entity\User;
use App\Entity\UserCard;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\ORM\Tools\Pagination\Paginator;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Card>
 */
class CardRepository extends ServiceEntityRepository
{
    public function paginateCatalogue(
        ?string $regionSlug,
        int $page,
        int $pageSize,
        ?User $user = null,
        string $status = 'all',
    ): Paginator {
        $qb = $this->createQueryBuilder('c')
            ->innerJoin('c.rarity', 'ra')->addSelect('ra')
            ->innerJoin('c.region', 're')->addSelect('re')
            ->orderBy('ra.ordre', 'ASC')
            ->addOrderBy('c.nom', 'ASC');

        if ($regionSlug !== null) {
            $qb->andWhere('re.slug = :slug')
                ->setParameter('slug', $regionSlug);
        }

        if ($user !== null && in_array($status, ['owned', 'missing'], true)) {
            $subquery = $this->getEntityManager()->createQueryBuilder()
                ->select('uc.id')
                ->from(UserCard::class, 'uc')
                ->where('uc.card = c')
                ->andWhere('uc.user = :user');

            $exists = $qb->expr()->exists($subquery->getDQL());
            $qb->andWhere($status === 'owned' ? $exists : $qb->expr()->not($exists))
                ->setParameter('user', $user);
        }

        $query = $qb->getQuery()
            ->setFirstResult(($page - 1) * $pageSize)
            ->setMaxResults($pageSize);

        return new Paginator($query);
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
