<?php

namespace App\Controller;

use App\Entity\User;
use App\Repository\CardRepository;
use App\Repository\RegionRepository;
use App\Repository\UserCardRepository;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

final class CollectionController extends AbstractController
{
    #[Route('/collection', name: 'app_collection')]
    #[IsGranted('ROLE_USER')]
    public function myCollection(
        Request $request,
        UserCardRepository $userCardRepository,
        RegionRepository $regionRepository,
        CardRepository $cardRepository,
    ): Response {
        /** @var User $user */
        $user = $this->getUser();
        $regionSlug = $request->query->getString('region') ?: null;
        $requestedPage = max(1, $request->query->getInt('page', 1));
        $currentPage = $requestedPage;

        $userCardsPaginator = $userCardRepository->paginateByUserWithFilters($user, $regionSlug, $currentPage, 24);
        $totalPages = max(1, (int) ceil(count($userCardsPaginator) / 24));
        $currentPage = min($currentPage, $totalPages);
        if ($currentPage !== $requestedPage) {
            $userCardsPaginator = $userCardRepository->paginateByUserWithFilters($user, $regionSlug, $currentPage, 24);
        }
        $userCards = $userCardsPaginator->getIterator()->getArrayCopy();
        $regions = $regionRepository->findBy([], ['nom' => 'ASC']);
        $ownedCount = $userCardRepository->countOwnedCards($user);

        $totalCards = $cardRepository->count([]);
        $completionPercent = $totalCards > 0 ? (int) round(($ownedCount / $totalCards) * 100) : 0;

        return $this->render('collection/index.html.twig', [
            'userCards' => $userCards,
            'displayedCount' => count($userCards),
            'currentPage' => $currentPage,
            'totalPages' => $totalPages,
            'regions' => $regions,
            'currentRegion' => $regionSlug,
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
        UserCardRepository $userCardRepository,
    ): Response {
        $regionSlug = $request->query->getString('region') ?: null;
        $status = $request->query->getString('status') ?: 'all'; // all | owned | missing
        if (!in_array($status, ['all', 'owned', 'missing'], true)) {
            $status = 'all';
        }
        $user = $this->getUser();
        $user = $user instanceof User ? $user : null;
        $requestedPage = max(1, $request->query->getInt('page', 1));
        $currentPage = $requestedPage;

        $cardPaginator = $cardRepository->paginateCatalogue(
            $regionSlug,
            $currentPage,
            24,
            $user,
            $status,
        );
        $matchingCardsCount = count($cardPaginator);
        $totalPages = max(1, (int) ceil($matchingCardsCount / 24));
        $currentPage = min($currentPage, $totalPages);
        if ($currentPage !== $requestedPage) {
            $cardPaginator = $cardRepository->paginateCatalogue($regionSlug, $currentPage, 24, $user, $status);
        }
        $cards = $cardPaginator->getIterator()->getArrayCopy();
        $regions = $regionRepository->findBy([], ['nom' => 'ASC']);

        $pageCardIds = array_map(static fn ($card): int => (int) $card->getId(), $cards);
        $ownedQuantities = $user !== null
            ? $userCardRepository->findOwnedCardQuantities($user, $pageCardIds)
            : [];

        return $this->render('collection/catalogue.html.twig', [
            'cards' => $cards,
            'currentPage' => $currentPage,
            'totalPages' => $totalPages,
            'regions' => $regions,
            'currentRegion' => $regionSlug,
            'currentStatus' => $status,
            'ownedQuantities' => $ownedQuantities,
            'totalAllCards' => $cardRepository->count([]),
            'ownedCount' => $user !== null ? $userCardRepository->countOwnedCards($user) : 0,
            'matchingCardsCount' => $matchingCardsCount,
        ]);
    }
}