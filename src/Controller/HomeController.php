<?php

namespace App\Controller;

use App\Entity\Booster;
use App\Entity\User;
use App\Repository\BoosterRepository;
use App\Service\BoosterOpenerService;
use App\Service\BoosterUnavailableException;
use App\Service\InsufficientPiecesException;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

final class HomeController extends AbstractController
{
    #[Route('/', name: 'app_home')]
    public function index(BoosterRepository $boosterRepository): Response
    {
        $boosters = $boosterRepository->findBy(['estActif' => true], ['id' => 'ASC']);

        return $this->render('home/index.html.twig', [
            'boosters' => $boosters,
            'boosterCost' => BoosterOpenerService::COST_IN_PIECES,
        ]);
    }

    #[Route('/booster/{id}/open', name: 'app_booster_open', methods: ['POST'])]
    public function openBooster(
        Booster $booster,
        Request $request,
        BoosterOpenerService $openerService,
    ): JsonResponse {
        $user = $this->getUser();
        if (!$user instanceof User) {
            return $this->json(['error' => 'Veuillez vous connecter pour ouvrir un booster.'], Response::HTTP_UNAUTHORIZED);
        }

        if (!$this->isCsrfTokenValid('open_booster', $request->headers->get('X-CSRF-TOKEN'))) {
            return $this->json(['error' => 'Jeton de sécurité invalide.'], Response::HTTP_FORBIDDEN);
        }

        if (!$booster->isEstActif()) {
            return $this->json(['error' => 'Ce booster est indisponible.'], Response::HTTP_BAD_REQUEST);
        }

        try {
            $cards = $openerService->open($user, $booster);
        } catch (InsufficientPiecesException $e) {
            return $this->json([
                'error' => $e->getMessage(),
                'pieces' => $user->getPieces(),
            ], Response::HTTP_PAYMENT_REQUIRED);
        } catch (BoosterUnavailableException $e) {
            return $this->json(['error' => $e->getMessage()], Response::HTTP_BAD_REQUEST);
        }

        return $this->json([
            'booster' => $booster->getNom(),
            'cards' => $cards,
            'pieces' => $user->getPieces(),
        ]);
    }
}
