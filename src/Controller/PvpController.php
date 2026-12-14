<?php

namespace App\Controller;

use App\Dto\PvpActionPayload;
use App\Entity\Deck;
use App\Entity\Potion;
use App\Entity\PvpMatch;
use App\Entity\User;
use App\Repository\DeckRepository;
use App\Repository\GameSettingsRepository;
use App\Repository\PotionRepository;
use App\Repository\PvpMatchRepository;
use App\Service\PvpActionException;
use App\Service\PvpBattleService;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/pvp')]
#[IsGranted('ROLE_USER')]
final class PvpController extends AbstractController
{
    private const DECK_SIZE = 4;

    #[Route('', name: 'app_pvp_lobby', methods: ['GET'])]
    public function lobby(
        DeckRepository $deckRepository,
        PvpMatchRepository $pvpMatchRepository,
        GameSettingsRepository $gameSettingsRepository,
    ): Response {
        $user = $this->currentUser();
        $settings = $gameSettingsRepository->getCurrent();

        $playableDecks = array_values(array_filter(
            $deckRepository->findBy(['user' => $user], ['createdAt' => 'DESC']),
            static fn (Deck $deck): bool => $deck->getCards()->count() === self::DECK_SIZE,
        ));

        return $this->render('pvp/lobby.html.twig', [
            'decks' => $playableDecks,
            'activeMatch' => $pvpMatchRepository->findActiveForUser($user),
            'recentMatches' => $pvpMatchRepository->findRecentFinishedForUser($user, 5),
            'victoryReward' => $settings->getPvpVictoryReward(),
            'defeatReward' => $settings->getPvpDefeatReward(),
            'turnTimeoutSeconds' => PvpBattleService::TURN_TIMEOUT_SECONDS,
        ]);
    }

    #[Route('/room/create', name: 'app_pvp_create', methods: ['POST'])]
    public function createRoom(
        Request $request,
        DeckRepository $deckRepository,
        PvpBattleService $pvpBattleService,
    ): Response {
        $user = $this->currentUser();

        if (!$this->isCsrfTokenValid('pvp_create', $request->request->getString('_token'))) {
            $this->addFlash('error', 'Jeton de sécurité invalide.');

            return $this->redirectToRoute('app_pvp_lobby');
        }

        $deckId = $request->request->getInt('deck');
        $deck = $deckId > 0 ? $deckRepository->find($deckId) : null;
        if (!$deck instanceof Deck || $deck->getUser()?->getId() !== $user->getId()) {
            $this->addFlash('error', 'Choisis un de tes decks valides.');

            return $this->redirectToRoute('app_pvp_lobby');
        }

        try {
            $match = $pvpBattleService->createRoom($user, $deck);
        } catch (PvpActionException $exception) {
            $this->addFlash('error', $exception->getMessage());

            return $this->redirectToRoute('app_pvp_lobby');
        }

        $this->addFlash('success', 'Partie créée. Partage le code affiché avec ton adversaire.');

        return $this->redirectToRoute('app_pvp_lobby');
    }

    #[Route('/room/join', name: 'app_pvp_join', methods: ['POST'])]
    public function joinRoom(
        Request $request,
        DeckRepository $deckRepository,
        PvpBattleService $pvpBattleService,
    ): Response {
        $user = $this->currentUser();

        if (!$this->isCsrfTokenValid('pvp_join', $request->request->getString('_token'))) {
            $this->addFlash('error', 'Jeton de sécurité invalide.');

            return $this->redirectToRoute('app_pvp_lobby');
        }

        $deckId = $request->request->getInt('deck');
        $deck = $deckId > 0 ? $deckRepository->find($deckId) : null;
        if (!$deck instanceof Deck || $deck->getUser()?->getId() !== $user->getId()) {
            $this->addFlash('error', 'Choisis un de tes decks valides.');

            return $this->redirectToRoute('app_pvp_lobby');
        }

        try {
            $match = $pvpBattleService->joinRoom($user, $deck, $request->request->getString('code'));
        } catch (PvpActionException $exception) {
            $this->addFlash('error', $exception->getMessage());

            return $this->redirectToRoute('app_pvp_lobby');
        }

        return $this->redirectToRoute('app_pvp_arena', ['id' => $match->getId()]);
    }

    #[Route('/match/{id<\d+>}/cancel', name: 'app_pvp_cancel', methods: ['POST'])]
    public function cancel(
        PvpMatch $match,
        Request $request,
        PvpBattleService $pvpBattleService,
    ): Response {
        $user = $this->currentUser();
        $this->assertParticipant($match, $user, $pvpBattleService);

        if (!$this->isCsrfTokenValid('pvp_cancel_' . $match->getId(), $request->request->getString('_token'))) {
            $this->addFlash('error', 'Jeton de sécurité invalide.');

            return $this->redirectToRoute('app_pvp_lobby');
        }

        try {
            $pvpBattleService->cancel($match, $user);
            $this->addFlash('success', 'Recherche annulée.');
        } catch (PvpActionException $exception) {
            $this->addFlash('error', $exception->getMessage());

            if ($match->getStatus() === PvpBattleService::STATUS_ONGOING) {
                return $this->redirectToRoute('app_pvp_arena', ['id' => $match->getId()]);
            }
        }

        return $this->redirectToRoute('app_pvp_lobby');
    }

    #[Route('/match/{id<\d+>}', name: 'app_pvp_arena', methods: ['GET'])]
    public function arena(PvpMatch $match, PvpBattleService $pvpBattleService): Response
    {
        $user = $this->currentUser();
        $this->assertParticipant($match, $user, $pvpBattleService);

        if ($match->getStatus() === PvpBattleService::STATUS_WAITING) {
            return $this->redirectToRoute('app_pvp_lobby');
        }
        if ($match->getStatus() === PvpBattleService::STATUS_CANCELLED) {
            $this->addFlash('error', 'Ce duel a été annulé.');

            return $this->redirectToRoute('app_pvp_lobby');
        }

        return $this->render('pvp/arena.html.twig', [
            'match' => $match,
            'initialView' => $pvpBattleService->buildView($match, $user),
        ]);
    }

    #[Route('/match/{id<\d+>}/state', name: 'app_pvp_state', methods: ['GET'], format: 'json')]
    public function state(PvpMatch $match, PvpBattleService $pvpBattleService): JsonResponse
    {
        $user = $this->currentUser();
        if (!$pvpBattleService->isParticipant($match, $user)) {
            return $this->json(['error' => 'Tu ne participes pas à ce duel.'], Response::HTTP_FORBIDDEN);
        }

        $pvpBattleService->heartbeat($match, $user);

        return $this->json($pvpBattleService->buildView($match, $user));
    }

    #[Route('/match/{id<\d+>}/action', name: 'app_pvp_action', methods: ['POST'], format: 'json')]
    public function action(
        PvpMatch $match,
        Request $request,
        #[MapRequestPayload] PvpActionPayload $payload,
        PotionRepository $potionRepository,
        PvpBattleService $pvpBattleService,
    ): JsonResponse {
        $user = $this->currentUser();
        if (!$pvpBattleService->isParticipant($match, $user)) {
            return $this->json(['error' => 'Tu ne participes pas à ce duel.'], Response::HTTP_FORBIDDEN);
        }

        if (!$this->isCsrfTokenValid('pvp_action_' . $match->getId(), (string) $request->headers->get('X-CSRF-TOKEN'))) {
            return $this->json(['error' => 'Jeton de sécurité invalide.'], Response::HTTP_FORBIDDEN);
        }

        $potion = null;
        if ($payload->action === 'use_potion') {
            if ($payload->potionId === null) {
                return $this->json(['error' => 'Potion invalide.'], Response::HTTP_BAD_REQUEST);
            }

            $potion = $potionRepository->find($payload->potionId);
            if (!$potion instanceof Potion) {
                return $this->json(['error' => 'Cette potion n’existe plus.'], Response::HTTP_BAD_REQUEST);
            }
        }

        try {
            $match = $pvpBattleService->executeAction(
                $match,
                $user,
                $payload->action,
                $payload->targetIndex,
                $potion,
            );
        } catch (PvpActionException $exception) {
            return $this->json(['error' => $exception->getMessage()], Response::HTTP_BAD_REQUEST);
        }

        return $this->json($pvpBattleService->buildView($match, $user));
    }

    #[Route('/match/{id<\d+>}/forfeit', name: 'app_pvp_forfeit', methods: ['POST'])]
    public function forfeit(PvpMatch $match, Request $request, PvpBattleService $pvpBattleService): Response
    {
        return $this->handleEndOfMatchRequest(
            $match,
            $request,
            $pvpBattleService,
            static fn (PvpMatch $m, User $u): PvpMatch => $pvpBattleService->forfeit($m, $u),
            'Tu as abandonné le duel.',
        );
    }

    #[Route('/match/{id<\d+>}/claim-timeout', name: 'app_pvp_claim_timeout', methods: ['POST'])]
    public function claimTimeout(PvpMatch $match, Request $request, PvpBattleService $pvpBattleService): Response
    {
        return $this->handleEndOfMatchRequest(
            $match,
            $request,
            $pvpBattleService,
            static fn (PvpMatch $m, User $u): PvpMatch => $pvpBattleService->claimTimeout($m, $u),
            'Victoire par forfait : ton adversaire n’a pas joué à temps.',
        );
    }

    /**
     * @param callable(PvpMatch, User): PvpMatch $operation
     */
    private function handleEndOfMatchRequest(
        PvpMatch $match,
        Request $request,
        PvpBattleService $pvpBattleService,
        callable $operation,
        string $successMessage,
    ): Response {
        $user = $this->currentUser();
        $wantsJson = $this->wantsJson($request);

        if (!$pvpBattleService->isParticipant($match, $user)) {
            if ($wantsJson) {
                return $this->json(['error' => 'Tu ne participes pas à ce duel.'], Response::HTTP_FORBIDDEN);
            }

            throw $this->createAccessDeniedException('Tu ne participes pas à ce duel.');
        }

        $token = $request->headers->get('X-CSRF-TOKEN') ?? $request->request->getString('_token');
        if (!$this->isCsrfTokenValid('pvp_action_' . $match->getId(), (string) $token)) {
            if ($wantsJson) {
                return $this->json(['error' => 'Jeton de sécurité invalide.'], Response::HTTP_FORBIDDEN);
            }

            $this->addFlash('error', 'Jeton de sécurité invalide.');

            return $this->redirectToRoute('app_pvp_arena', ['id' => $match->getId()]);
        }

        try {
            $match = $operation($match, $user);
        } catch (PvpActionException $exception) {
            if ($wantsJson) {
                return $this->json(['error' => $exception->getMessage()], Response::HTTP_BAD_REQUEST);
            }

            $this->addFlash('error', $exception->getMessage());

            return $this->redirectToRoute('app_pvp_arena', ['id' => $match->getId()]);
        }

        if ($wantsJson) {
            return $this->json($pvpBattleService->buildView($match, $user));
        }

        $this->addFlash('success', $successMessage);

        return $this->redirectToRoute('app_pvp_arena', ['id' => $match->getId()]);
    }

    private function wantsJson(Request $request): bool
    {
        return in_array('application/json', $request->getAcceptableContentTypes(), true);
    }

    private function assertParticipant(PvpMatch $match, User $user, PvpBattleService $pvpBattleService): void
    {
        if (!$pvpBattleService->isParticipant($match, $user)) {
            throw $this->createAccessDeniedException('Tu ne participes pas à ce duel.');
        }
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
