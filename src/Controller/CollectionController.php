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
        $regionSlug = $request->query->get('region') ?: null;

        $userCards = $userCardRepository->findByUserWithFilters($user, $regionSlug);
        $regions = $regionRepository->findBy([], ['nom' => 'ASC']);
        $ownedMap = $userCardRepository->findOwnedCardQuantities($user);

        $totalCards = $cardRepository->count([]);
        $ownedCount = count($ownedMap);
        $completionPercent = $totalCards > 0 ? (int) round(($ownedCount / $totalCards) * 100) : 0;

        return $this->render('collection/index.html.twig', [
            'userCards' => $userCards,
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
        $regionSlug = $request->query->get('region') ?: null;
        $status = $request->query->get('status') ?: 'all'; // all | owned | missing

        $cards = $cardRepository->findAllWithFilters($regionSlug);
        $regions = $regionRepository->findBy([], ['nom' => 'ASC']);

        $user = $this->getUser();
        $ownedQuantities = $user instanceof User
            ? $userCardRepository->findOwnedCardQuantities($user)
            : [];

        // Filtre Possédées / Manquantes si le joueur est connecté
        if ($user instanceof User && in_array($status, ['owned', 'missing'], true)) {
            $cards = array_values(array_filter(
                $cards,
                static function ($card) use ($ownedQuantities, $status): bool {
                    $isOwned = isset($ownedQuantities[$card->getId()]);
                    return $status === 'owned' ? $isOwned : !$isOwned;
                }
            ));
        }

        return $this->render('collection/catalogue.html.twig', [
            'cards' => $cards,
            'regions' => $regions,
            'currentRegion' => $regionSlug,
            'currentStatus' => $status,
            'ownedQuantities' => $ownedQuantities,
            'totalAllCards' => $cardRepository->count([]),
            'ownedCount' => count($ownedQuantities),
        ]);
    }
}