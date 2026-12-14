<?php

namespace App\Controller;

use App\Entity\BotDeck;
use App\Entity\Deck;
use App\Entity\StoryStage;
use App\Entity\User;
use App\Repository\DeckRepository;
use App\Service\BattleRewardService;
use App\Service\BattleService;
use App\Service\PotionShopService;
use App\Service\StoryProgressService;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/story')]
#[IsGranted('ROLE_USER')]
final class StoryController extends AbstractController
{
    private const TEAM_SIZE = 4;

    #[Route('', name: 'app_story_index', methods: ['GET'])]
    public function index(StoryProgressService $storyProgressService, DeckRepository $deckRepository): Response
    {
        $user = $this->currentUser();

        return $this->render('story/index.html.twig', [
            'timeline' => $storyProgressService->getTimeline($user),
            'decks' => $this->findPlayableDecks($user, $deckRepository),
        ]);
    }

    #[Route('/stage/{id<\d+>}/start', name: 'app_story_stage_start', methods: ['POST'])]
    public function start(
        StoryStage $stage,
        Request $request,
        DeckRepository $deckRepository,
        StoryProgressService $storyProgressService,
        BattleService $battleService,
        BattleRewardService $battleRewardService,
        PotionShopService $potionShopService,
    ): Response {
        $user = $this->currentUser();

        if (!$this->isCsrfTokenValid('story_start_' . $stage->getId(), $request->request->getString('_token'))) {
            $this->addFlash('error', 'Jeton de sécurité invalide.');

            return $this->redirectToRoute('app_story_index');
        }

        // Vérification serveur du déblocage séquentiel (inclut les actes désactivés).
        if (!$storyProgressService->isStageUnlocked($user, $stage)) {
            $this->addFlash('error', 'Cette étape est encore verrouillée : remporte d’abord l’étape précédente.');

            return $this->redirectToRoute('app_story_index');
        }

        if ($stage->getCards()->count() !== self::TEAM_SIZE) {
            $this->addFlash('error', 'Cette étape n’est pas encore jouable (équipe adverse incomplète).');

            return $this->redirectToRoute('app_story_index');
        }

        // Contrôle IDOR : le deck doit appartenir au joueur connecté.
        $deck = $deckRepository->findOneBy([
            'id' => $request->request->getInt('deck'),
            'user' => $user,
        ]);
        if (!$deck instanceof Deck || $deck->getCards()->count() !== self::TEAM_SIZE) {
            $this->addFlash('error', 'Choisis un de tes decks complets (4 champions).');

            return $this->redirectToRoute('app_story_index');
        }

        // Équipe adverse : BotDeck transitoire, jamais persisté (aucune cascade depuis Card).
        // Le moteur de combat existant est ainsi réutilisé sans modifier ses formules.
        $opponent = (new BotDeck())
            ->setNom((string) $stage->getTitre())
            ->setDifficulte((string) $stage->getDifficulte())
            ->setEstActif(true);
        foreach ($stage->getCards() as $card) {
            $opponent->addCard($card);
        }

        try {
            $state = $battleService->createBattleState($deck, null, $opponent);
        } catch (\InvalidArgumentException $e) {
            $this->addFlash('error', $e->getMessage());

            return $this->redirectToRoute('app_story_index');
        }

        $state['player']['userId'] = $user->getId();
        $state['inventory'] = $potionShopService->getBattleInventory($user);
        $state['storyStageId'] = $stage->getId();
        $state['storyStageTitle'] = $stage->getTitre();
        $state['battleId'] = $battleRewardService->start($user, (string) $stage->getDifficulte(), $stage);

        $request->getSession()->set(BattleController::SESSION_KEY, $state);

        return $this->redirectToRoute('app_battle_arena');
    }

    /**
     * @return list<Deck>
     */
    private function findPlayableDecks(User $user, DeckRepository $deckRepository): array
    {
        return array_values(array_filter(
            $deckRepository->findBy(['user' => $user], ['createdAt' => 'DESC']),
            static fn (Deck $deck): bool => $deck->getCards()->count() === self::TEAM_SIZE,
        ));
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
