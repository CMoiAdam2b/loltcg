<?php

namespace App\Controller;

use App\Entity\Deck;
use App\Entity\User;
use App\Repository\BotDeckRepository;
use App\Repository\RegionRepository;
use App\Service\BattleService;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/battle')]
#[IsGranted('ROLE_USER')]
final class BattleController extends AbstractController
{
    private const SESSION_KEY = 'active_battle_state';

    #[Route('/prepare/{id}', name: 'app_battle_prepare', methods: ['GET'])]
    public function prepare(Deck $deck, RegionRepository $regionRepository, BotDeckRepository $botDeckRepository): Response
    {

        /** @var User $user */
        $user = $this->getUser();
        if ($deck->getUser() !== $user) {
            throw $this->createAccessDeniedException('Ce deck ne t\'appartient pas.');
        }

        return $this->render('battle/prepare.html.twig', [
            'deck' => $deck,
            'regions' => $regionRepository->findBy([], ['nom' => 'ASC']),
            'botDecks' => $botDeckRepository->findBy(['estActif' => true], ['nom' => 'ASC']),
        ]);
    }

    #[Route('/start/{id}', name: 'app_battle_start', methods: ['POST'])]
    public function start(
        Deck $deck,
        Request $request,
        RegionRepository $regionRepository,
        BattleService $battleService,
        BotDeckRepository $botDeckRepository
    ): Response {
        /** @var User $user */
        $user = $this->getUser();
        if ($deck->getUser() !== $user) {
            throw $this->createAccessDeniedException('Ce deck ne t\'appartient pas.');
        }

        if (!$this->isCsrfTokenValid('battle_start_' . $deck->getId(), $request->request->get('_token'))) {
            $this->addFlash('error', 'Jeton de sécurité invalide.');
            return $this->redirectToRoute('app_battle_prepare', ['id' => $deck->getId()]);
        }

        $botDeckId = $request->request->get('bot_deck');
        $botDeck = $botDeckId
            ? $botDeckRepository->findOneBy(['id' => (int) $botDeckId, 'estActif' => true])
            : null;

        $regionId = $request->request->get('bot_region');
        $botRegion = $regionId ? $regionRepository->find((int) $regionId) : null;

        try {
            $state = $battleService->createBattleState($deck, $botRegion, $botDeck);
        } catch (\RuntimeException $e) {
            $this->addFlash('error', $e->getMessage());
            return $this->redirectToRoute('app_deck_index');
        }

        $request->getSession()->set(self::SESSION_KEY, $state);

        return $this->redirectToRoute('app_battle_arena');
    }

    #[Route('/arena', name: 'app_battle_arena', methods: ['GET'])]
    public function arena(Request $request): Response
    {
        $state = $request->getSession()->get(self::SESSION_KEY);
        if (!$state) {
            return $this->redirectToRoute('app_deck_index');
        }

        return $this->render('battle/arena.html.twig', [
            'initialState' => $state,
        ]);
    }

    #[Route('/action', name: 'app_battle_action', methods: ['POST'])]
    public function action(Request $request, BattleService $battleService): JsonResponse
    {
        if (!$this->isCsrfTokenValid('battle_action', $request->headers->get('X-CSRF-TOKEN'))) {
            return $this->json(['error' => 'Jeton de sécurité invalide.'], Response::HTTP_FORBIDDEN);
        }

        $session = $request->getSession();
        $state = $session->get(self::SESSION_KEY);

        if (!$state) {
            return $this->json(['error' => 'Aucun combat en cours.'], Response::HTTP_BAD_REQUEST);
        }

        $payload = json_decode($request->getContent(), true) ?? [];
        $action = (string) ($payload['action'] ?? '');
        $targetIndex = isset($payload['targetIndex']) ? (int) $payload['targetIndex'] : null;

        try {
            $newState = $battleService->executePlayerAction($state, $action, $targetIndex);
        } catch (\InvalidArgumentException $e) {
            return $this->json(['error' => $e->getMessage()], Response::HTTP_BAD_REQUEST);
        }

        $session->set(self::SESSION_KEY, $newState);

        return $this->json($newState);
    }
}
