<?php

namespace App\Repository;

use App\Entity\Card;
use App\Entity\User;
use App\Entity\UserCard;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\ORM\QueryBuilder;
use Doctrine\ORM\Tools\Pagination\Paginator;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Card>
 */
class CardRepository extends ServiceEntityRepository
{
    /** Caractère d'échappement des motifs LIKE (identique sous MySQL et SQLite). */
    private const LIKE_ESCAPE_CHAR = '!';

    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Card::class);
    }

    /**
     * Catalogue paginé, filtrable par région, rareté, nom et statut de possession.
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
        ?int $rarityId = null,
        ?string $search = null,
    ): Paginator {
        $qb = $this->createQueryBuilder('c')
            ->innerJoin('c.rarity', 'ra')->addSelect('ra')
            ->innerJoin('c.region', 're')->addSelect('re')
            ->orderBy('ra.ordre', 'ASC')
            ->addOrderBy('c.nom', 'ASC')
            ->addOrderBy('c.id', 'ASC');

        self::applyCardFilters($qb, 'c', 'ra', 're', $regionSlug, $rarityId, $search);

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

    /**
     * Applique les filtres communs aux listes de cartes (catalogue et collection du joueur).
     *
     * Tous les filtres sont paramétrés ; la recherche est insensible à la casse et
     * neutralise les jokers SQL (%, _) saisis par l'utilisateur.
     */
    public static function applyCardFilters(
        QueryBuilder $qb,
        string $cardAlias,
        string $rarityAlias,
        string $regionAlias,
        ?string $regionSlug,
        ?int $rarityId,
        ?string $search,
    ): void {
        if ($regionSlug !== null && $regionSlug !== '') {
            $qb->andWhere(sprintf('%s.slug = :slug', $regionAlias))
                ->setParameter('slug', $regionSlug);
        }

        if ($rarityId !== null && $rarityId > 0) {
            $qb->andWhere(sprintf('%s.id = :rarityId', $rarityAlias))
                ->setParameter('rarityId', $rarityId);
        }

        $search = $search !== null ? trim($search) : '';
        if ($search !== '') {
            $qb->andWhere(sprintf(
                "LOWER(%s.nom) LIKE :search ESCAPE '%s'",
                $cardAlias,
                self::LIKE_ESCAPE_CHAR,
            ))
                ->setParameter('search', '%' . self::escapeLikePattern(mb_strtolower($search)) . '%');
        }
    }

    private static function escapeLikePattern(string $value): string
    {
        $escape = self::LIKE_ESCAPE_CHAR;

        return str_replace(
            [$escape, '%', '_'],
            [$escape . $escape, $escape . '%', $escape . '_'],
            $value,
        );
    }
}
