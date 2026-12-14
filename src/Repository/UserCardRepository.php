<?php

namespace App\Repository;

use App\Entity\User;
use App\Entity\UserCard;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\ORM\QueryBuilder;
use Doctrine\ORM\Tools\Pagination\Paginator;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<UserCard>
 */
class UserCardRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, UserCard::class);
    }

    /**
     * Collection paginée du joueur, triée de Commune à Mythique,
     * avec filtres optionnels par région, rareté et nom.
     *
     * @return Paginator<UserCard>
     */
    public function paginateByUserWithFilters(
        User $user,
        ?string $regionSlug,
        int $page,
        int $pageSize,
        ?int $rarityId = null,
        ?string $search = null,
    ): Paginator {
        $query = $this->createOwnedCardsQueryBuilder($user, $regionSlug, $rarityId, $search)
            ->getQuery()
            ->setFirstResult((max(1, $page) - 1) * $pageSize)
            ->setMaxResults($pageSize);

        // Toutes les jointures sont de type *to-one* : pas besoin du mode fetchJoinCollection.
        return new Paginator($query, false);
    }

    /**
     * Retourne la collection du joueur triée de Commune à Mythique,
     * avec filtres optionnels par région, rareté et nom.
     *
     * @return list<UserCard>
     */
    public function findByUserWithFilters(
        User $user,
        ?string $regionSlug = null,
        ?int $rarityId = null,
        ?string $search = null,
    ): array
    {
        return $this->createOwnedCardsQueryBuilder($user, $regionSlug, $rarityId, $search)
            ->getQuery()
            ->getResult();
    }

    /**
     * Retourne un tableau [cardId => quantité] des cartes possédées par le joueur.
     *
     * @param list<int>|null $cardIds Restreint le résultat à ces cartes (liste vide : aucun résultat).
     *
     * @return array<int, int>
     */
    public function findOwnedCardQuantities(User $user, ?array $cardIds = null): array
    {
        if ($cardIds === []) {
            return [];
        }

        $qb = $this->createQueryBuilder('uc')
            ->select('IDENTITY(uc.card) AS cardId, uc.quantite')
            ->andWhere('uc.user = :user')
            ->setParameter('user', $user);

        if ($cardIds !== null) {
            $qb->andWhere('IDENTITY(uc.card) IN (:cardIds)')
                ->setParameter('cardIds', $cardIds);
        }

        $map = [];
        foreach ($qb->getQuery()->getArrayResult() as $row) {
            $cardId = (int) $row['cardId'];
            $map[$cardId] = ($map[$cardId] ?? 0) + (int) $row['quantite'];
        }

        return $map;
    }

    public function countOwnedCards(User $user): int
    {
        return (int) $this->createQueryBuilder('uc')
            ->select('COUNT(DISTINCT uc.card)')
            ->andWhere('uc.user = :user')
            ->setParameter('user', $user)
            ->getQuery()
            ->getSingleScalarResult();
    }

    private function createOwnedCardsQueryBuilder(
        User $user,
        ?string $regionSlug,
        ?int $rarityId = null,
        ?string $search = null,
    ): QueryBuilder
    {
        $qb = $this->createQueryBuilder('uc')
            ->innerJoin('uc.card', 'c')->addSelect('c')
            ->innerJoin('c.rarity', 'ra')->addSelect('ra')
            ->innerJoin('c.region', 're')->addSelect('re')
            ->andWhere('uc.user = :user')
            ->setParameter('user', $user)
            ->orderBy('ra.ordre', 'ASC')
            ->addOrderBy('c.nom', 'ASC')
            ->addOrderBy('c.id', 'ASC');

        CardRepository::applyCardFilters($qb, 'c', 'ra', 're', $regionSlug, $rarityId, $search);

        return $qb;
    }
}
