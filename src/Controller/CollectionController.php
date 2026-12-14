<?php

namespace App\Controller;

use App\Entity\Card;
use App\Entity\Rarity;
use App\Entity\Region;
use App\Entity\User;
use App\Repository\CardRepository;
use App\Repository\RarityRepository;
use App\Repository\RegionRepository;
use App\Repository\UserCardRepository;
use App\Service\CannotDisenchantCardException;
use App\Service\CardDisenchantService;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

final class CollectionController extends AbstractController
{
    private const PAGE_SIZE = 24;
    private const SEARCH_MAX_LENGTH = 100;
    private const SLUG_PATTERN = '/^[a-z0-9]+(?:-[a-z0-9]+)*$/';
    private const STATUSES = ['all', 'owned', 'missing'];

    #[Route('/collection', name: 'app_collection')]
    #[IsGranted('ROLE_USER')]
    public function myCollection(
        Request $request,
        UserCardRepository $userCardRepository,
        RegionRepository $regionRepository,
        RarityRepository $rarityRepository,
        CardRepository $cardRepository,
    ): Response {
        $user = $this->currentUser();
        $regions = $regionRepository->findBy([], ['nom' => 'ASC']);
        $rarities = $rarityRepository->findBy([], ['ordre' => 'ASC']);

        $query = $request->query->all();
        $regionSlug = $this->resolveRegionSlug(self::scalarString($query, 'region'), $regions);
        $rarityId = $this->resolveRarityId(self::scalarString($query, 'rarity'), $rarities);
        $search = $this->normalizeSearch(self::scalarString($query, 'q'));
        $requestedPage = $this->resolvePage(self::scalarString($query, 'page'));
        $currentPage = $requestedPage;

        $paginator = $userCardRepository->paginateByUserWithFilters(
            $user,
            $regionSlug,
            $currentPage,
            self::PAGE_SIZE,
            rarityId: $rarityId,
            search: $search,
        );
        $matchingCount = count($paginator);
        $totalPages = max(1, (int) ceil($matchingCount / self::PAGE_SIZE));
        $currentPage = min($currentPage, $totalPages);
        if ($currentPage !== $requestedPage) {
            $paginator = $userCardRepository->paginateByUserWithFilters(
                $user,
                $regionSlug,
                $currentPage,
                self::PAGE_SIZE,
                rarityId: $rarityId,
                search: $search,
            );
        }
        $userCards = $paginator->getIterator()->getArrayCopy();

        $ownedCount = $userCardRepository->countOwnedCards($user);
        $totalCards = $cardRepository->count([]);
        $completionPercent = $totalCards > 0 ? (int) round(($ownedCount / $totalCards) * 100) : 0;

        return $this->render('collection/index.html.twig', [
            'userCards' => $userCards,
            'displayedCount' => count($userCards),
            'matchingCount' => $matchingCount,
            'currentPage' => $currentPage,
            'totalPages' => $totalPages,
            'regions' => $regions,
            'rarities' => $rarities,
            'currentRegion' => $regionSlug,
            'currentRarity' => $rarityId,
            'currentSearch' => $search,
            'ownedCount' => $ownedCount,
            'totalCards' => $totalCards,
            'completionPercent' => $completionPercent,
        ]);
    }

    #[Route('/catalogue', name: 'app_catalogue')]
    public function catalogue(
        Request $request,
        CardRepository $cardRepository,
        RegionRepository $regionRepository,
        RarityRepository $rarityRepository,
        UserCardRepository $userCardRepository,
    ): Response {
        $regions = $regionRepository->findBy([], ['nom' => 'ASC']);
        $rarities = $rarityRepository->findBy([], ['ordre' => 'ASC']);

        $query = $request->query->all();
        $regionSlug = $this->resolveRegionSlug(self::scalarString($query, 'region'), $regions);
        $rarityId = $this->resolveRarityId(self::scalarString($query, 'rarity'), $rarities);
        $search = $this->normalizeSearch(self::scalarString($query, 'q'));
        $status = self::scalarString($query, 'status');
        if (!in_array($status, self::STATUSES, true)) {
            $status = 'all';
        }

        $user = $this->getUser();
        $user = $user instanceof User ? $user : null;
        $requestedPage = $this->resolvePage(self::scalarString($query, 'page'));
        $currentPage = $requestedPage;

        $cardPaginator = $cardRepository->paginateCatalogue(
            $regionSlug,
            $currentPage,
            self::PAGE_SIZE,
            $user,
            $status,
            rarityId: $rarityId,
            search: $search,
        );
        $matchingCardsCount = count($cardPaginator);
        $totalPages = max(1, (int) ceil($matchingCardsCount / self::PAGE_SIZE));
        $currentPage = min($currentPage, $totalPages);
        if ($currentPage !== $requestedPage) {
            $cardPaginator = $cardRepository->paginateCatalogue(
                $regionSlug,
                $currentPage,
                self::PAGE_SIZE,
                $user,
                $status,
                rarityId: $rarityId,
                search: $search,
            );
        }
        $cards = $cardPaginator->getIterator()->getArrayCopy();

        $pageCardIds = array_map(static fn (Card $card): int => (int) $card->getId(), $cards);
        $ownedQuantities = $user !== null
            ? $userCardRepository->findOwnedCardQuantities($user, $pageCardIds)
            : [];

        return $this->render('collection/catalogue.html.twig', [
            'cards' => $cards,
            'currentPage' => $currentPage,
            'totalPages' => $totalPages,
            'regions' => $regions,
            'rarities' => $rarities,
            'currentRegion' => $regionSlug,
            'currentRarity' => $rarityId,
            'currentSearch' => $search,
            'currentStatus' => $status,
            'ownedQuantities' => $ownedQuantities,
            'totalAllCards' => $cardRepository->count([]),
            'ownedCount' => $user !== null ? $userCardRepository->countOwnedCards($user) : 0,
            'matchingCardsCount' => $matchingCardsCount,
        ]);
    }

    #[Route('/collection/card/{id<\d+>}/disenchant', name: 'app_collection_disenchant', methods: ['POST'])]
    #[IsGranted('ROLE_USER')]
    public function disenchant(
        int $id,
        Request $request,
        CardRepository $cardRepository,
        UserCardRepository $userCardRepository,
        CardDisenchantService $cardDisenchantService,
    ): Response {
        $user = $this->currentUser();
        $wantsJson = $this->wantsJson($request);
        $redirectParams = $this->readReturnParams($request);

        if (!$this->isCsrfTokenValid('disenchant_card_' . $id, $request->request->getString('_token'))) {
            return $this->disenchantFailure(
                'Jeton de sécurité invalide.',
                Response::HTTP_FORBIDDEN,
                $wantsJson,
                $redirectParams,
            );
        }

        $card = $cardRepository->find($id);
        if (!$card instanceof Card) {
            if ($wantsJson) {
                return $this->json(['error' => 'Cette carte n’existe pas.'], Response::HTTP_NOT_FOUND);
            }

            throw $this->createNotFoundException('Cette carte n’existe pas.');
        }

        try {
            $balance = $cardDisenchantService->disenchant($user, $card);
        } catch (CannotDisenchantCardException $exception) {
            return $this->disenchantFailure(
                $exception->getMessage(),
                Response::HTTP_BAD_REQUEST,
                $wantsJson,
                $redirectParams,
            );
        }

        $credited = $card->getRarity()?->getDisenchantValue() ?? 0;
        $remaining = $userCardRepository->findOwnedCardQuantities($user, [$id])[$id] ?? 0;

        if ($wantsJson) {
            return $this->json([
                'cardId' => $id,
                'credited' => $credited,
                'pieces' => $balance,
                'quantity' => $remaining,
                'canDisenchant' => $remaining > 1,
            ]);
        }

        $this->addFlash('success', sprintf(
            '%s recyclé : +%d pièces (il te reste x%d).',
            $card->getNom(),
            $credited,
            $remaining,
        ));

        return $this->redirectToRoute('app_collection', $redirectParams);
    }

    /**
     * @param array<string, int|string> $redirectParams
     */
    private function disenchantFailure(string $message, int $status, bool $wantsJson, array $redirectParams): Response
    {
        if ($wantsJson) {
            return $this->json(['error' => $message], $status);
        }

        $this->addFlash('error', $message);

        return $this->redirectToRoute('app_collection', $redirectParams);
    }

    /**
     * Filtres à restaurer après un recyclage (champs cachés « return_* » du formulaire),
     * revalidés côté serveur avant de reconstruire l'URL via le routeur.
     *
     * @return array<string, int|string>
     */
    private function readReturnParams(Request $request): array
    {
        $body = $request->request->all();
        $params = [];

        $region = self::scalarString($body, 'return_region');
        if ($region !== '' && preg_match(self::SLUG_PATTERN, $region) === 1) {
            $params['region'] = $region;
        }

        $rarity = self::scalarString($body, 'return_rarity');
        if (ctype_digit($rarity) && (int) $rarity > 0) {
            $params['rarity'] = (int) $rarity;
        }

        $search = $this->normalizeSearch(self::scalarString($body, 'return_q'));
        if ($search !== null) {
            $params['q'] = $search;
        }

        $page = self::scalarString($body, 'return_page');
        if (ctype_digit($page) && (int) $page > 1) {
            $params['page'] = (int) $page;
        }

        return $params;
    }

    private function wantsJson(Request $request): bool
    {
        return str_contains(strtolower((string) $request->headers->get('Accept', '')), 'application/json');
    }

    /**
     * @param list<Region> $regions
     */
    private function resolveRegionSlug(string $slug, array $regions): ?string
    {
        if ($slug === '') {
            return null;
        }

        foreach ($regions as $region) {
            if ($region->getSlug() === $slug) {
                return $slug;
            }
        }

        return null;
    }

    /**
     * @param list<Rarity> $rarities
     */
    private function resolveRarityId(string $raw, array $rarities): ?int
    {
        if (!ctype_digit($raw) || (int) $raw <= 0) {
            return null;
        }

        $rarityId = (int) $raw;
        foreach ($rarities as $rarity) {
            if ($rarity->getId() === $rarityId) {
                return $rarityId;
            }
        }

        return null;
    }

    private function normalizeSearch(string $search): ?string
    {
        $search = trim($search);
        if ($search === '') {
            return null;
        }

        return mb_substr($search, 0, self::SEARCH_MAX_LENGTH);
    }

    private function resolvePage(string $raw): int
    {
        return ctype_digit($raw) ? max(1, (int) $raw) : 1;
    }

    /**
     * Lit une valeur scalaire sans lever d'exception si le paramètre est un tableau.
     *
     * @param array<string, mixed> $bag
     */
    private static function scalarString(array $bag, string $key): string
    {
        $value = $bag[$key] ?? '';

        return is_scalar($value) ? trim((string) $value) : '';
    }

    private function currentUser(): User
    {
        $user = $this->getUser();
        if (!$user instanceof User) {
            throw $this->createAccessDeniedException();
        }

        return $user;
    }
}
