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
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Card::class);
    }

    /**
     * Catalogue paginé, filtrable par région et par statut de possession.
     *
     * Le filtre « owned » / « missing » n'est appliqué que pour un joueur connecté :
     * sans utilisateur, il est ignoré et toutes les cartes sont retournées.
     *
     * @return Paginator<Card>
     */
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
            ->addOrderBy('c.nom', 'ASC')
            ->addOrderBy('c.id', 'ASC');

        if ($regionSlug !== null && $regionSlug !== '') {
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
            ->setFirstResult((max(1, $page) - 1) * $pageSize)
            ->setMaxResults($pageSize);

        // Toutes les jointures sont de type *to-one* : pas besoin du mode fetchJoinCollection.
        return new Paginator($query, false);
    }
}
