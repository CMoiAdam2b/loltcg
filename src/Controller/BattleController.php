<?php

namespace App\Controller;

use App\Entity\Deck;
use App\Entity\Potion;
use App\Entity\User;
use App\Repository\BotDeckRepository;
use App\Repository\PotionRepository;
use App\Repository\RegionRepository;
use App\Service\BattleService;
use App\Service\BattleRewardService;
use App\Service\InsufficientPotionException;
use App\Service\PotionShopService;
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
        BotDeckRepository $botDeckRepository,
        BattleRewardService $battleRewardService,
        PotionShopService $potionShopService,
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
        } catch (\InvalidArgumentException $e) {
            $this->addFlash('error', $e->getMessage());
            return $this->redirectToRoute('app_deck_index');
        }

        $state['player']['userId'] = $user->getId();
        $state['player']['pieces'] = $user->getPieces();
        $state['inventory'] = $potionShopService->getBattleInventory($user);
        $state['battleId'] = $battleRewardService->start(
            $user,
            $botDeck !== null && $botDeck->getCards()->count() === 4 ? $botDeck->getDifficulte() : 'Facile',
        );

        $request->getSession()->set(self::SESSION_KEY, $state);

        return $this->redirectToRoute('app_battle_arena');
    }

    #[Route('/arena', name: 'app_battle_arena', methods: ['GET'])]
    public function arena(Request $request, PotionShopService $potionShopService): Response
    {
        /** @var User $user */
        $user = $this->getUser();
        $state = $request->getSession()->get(self::SESSION_KEY);
        if (
            !is_array($state)
            || ($state['player']['userId'] ?? null) !== $user->getId()
            || !isset(
                $state['player']['team'][0]['basicSkill'],
                $state['bot']['team'][0]['ultimate'],
                $state['inventory'],
                $state['combatRules']['basicSkillDamagePercent'],
                $state['combatRules']['ultimateDamagePercent'],
                $state['combatRules']['synergyAttackBonusPercent'],
            )
        ) {
            $request->getSession()->remove(self::SESSION_KEY);

            return $this->redirectToRoute('app_deck_index');
        }

        $state['inventory'] = $potionShopService->getBattleInventory($user);
        $request->getSession()->set(self::SESSION_KEY, $state);

        return $this->render('battle/arena.html.twig', [
            'initialState' => $state,
        ]);
    }

    #[Route('/action', name: 'app_battle_action', methods: ['POST'])]
    public function action(
        Request $request,
        BattleService $battleService,
        BattleRewardService $battleRewardService,
        PotionShopService $potionShopService,
        PotionRepository $potionRepository,
    ): JsonResponse {
        /** @var User $user */
        $user = $this->getUser();

        if (!$this->isCsrfTokenValid('battle_action', $request->headers->get('X-CSRF-TOKEN'))) {
            return $this->json(['error' => 'Jeton de sécurité invalide.'], Response::HTTP_FORBIDDEN);
        }

        $session = $request->getSession();
        $state = $session->get(self::SESSION_KEY);

        if (
            !is_array($state)
            || ($state['player']['userId'] ?? null) !== $user->getId()
            || !isset(
                $state['player']['team'][0]['basicSkill'],
                $state['bot']['team'][0]['ultimate'],
                $state['inventory'],
                $state['combatRules']['basicSkillDamagePercent'],
                $state['combatRules']['ultimateDamagePercent'],
                $state['combatRules']['synergyAttackBonusPercent'],
            )
        ) {
            $session->remove(self::SESSION_KEY);

            return $this->json(['error' => 'Aucun combat en cours.'], Response::HTTP_BAD_REQUEST);
        }

        $payload = json_decode($request->getContent(), true);
        if (!is_array($payload) || !is_string($payload['action'] ?? null)) {
            return $this->json(['error' => 'Format d’action invalide.'], Response::HTTP_BAD_REQUEST);
        }

        $targetIndex = $payload['targetIndex'] ?? null;
        if ($targetIndex !== null && !is_int($targetIndex)) {
            return $this->json(['error' => 'Cible invalide.'], Response::HTTP_BAD_REQUEST);
        }

        $potionId = $payload['potionId'] ?? null;
        if ($potionId !== null && !is_int($potionId)) {
            return $this->json(['error' => 'Potion invalide.'], Response::HTTP_BAD_REQUEST);
        }

        $potion = null;
        if ($payload['action'] === 'use_potion') {
            if ($potionId === null) {
                return $this->json(['error' => 'Potion invalide.'], Response::HTTP_BAD_REQUEST);
            }

            $potion = $potionRepository->find($potionId);
            if (!$potion instanceof Potion) {
                return $this->json(['error' => 'Cette potion n’existe plus.'], Response::HTTP_BAD_REQUEST);
            }
        }

        if (($state['status'] ?? null) !== 'ongoing') {
            return $this->json($state);
        }

        try {
            $newState = $battleService->executePlayerAction($state, $payload['action'], $targetIndex, $potion);
        } catch (\InvalidArgumentException $e) {
            return $this->json(['error' => $e->getMessage()], Response::HTTP_BAD_REQUEST);
        }

        if ($payload['action'] === 'use_potion' && $potion !== null) {
            try {
                $potionShopService->consume($user, $potion);
            } catch (InsufficientPotionException $e) {
                return $this->json(['error' => $e->getMessage()], Response::HTTP_BAD_REQUEST);
            }
        }

        $newState['inventory'] = $potionShopService->getBattleInventory($user);

        if (($state['status'] ?? null) === 'ongoing' && in_array($newState['status'] ?? null, ['victory', 'defeat'], true)) {
            $newState['reward'] = $battleRewardService->complete(
                (int) $state['battleId'],
                $user,
                $newState['status'],
            );
            $newState['playerPieces'] = $user->getPieces();
        }

        $session->set(self::SESSION_KEY, $newState);

        return $this->json($newState);
    }
}
