<?php

namespace App\Controller;

use App\Entity\Card;
use App\Entity\Deck;
use App\Entity\User;
use App\Repository\CardRepository;
use App\Repository\DeckRepository;
use App\Repository\GameSettingsRepository;
use App\Repository\RegionRepository;
use App\Repository\UserCardRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/decks')]
#[IsGranted('ROLE_USER')]
final class DeckController extends AbstractController
{
    private const DECK_SIZE = 4;

    #[Route('', name: 'app_deck_index', methods: ['GET'])]
    public function index(
        DeckRepository $deckRepository,
        UserCardRepository $userCardRepository,
        GameSettingsRepository $gameSettingsRepository,
    ): Response {
        $user = $this->currentUser();
        $settings = $gameSettingsRepository->getCurrent();

        return $this->render('deck/index.html.twig', [
            'decks' => $deckRepository->findBy(['user' => $user], ['createdAt' => 'DESC']),
            'ownedCount' => $userCardRepository->countOwnedCards($user),
            'synergyBonusPercent' => $settings->getSynergyAttackBonusPercent(),
            'synergyMinChampionCount' => $settings->getSynergyMinChampionCount(),
        ]);
    }

    #[Route('/new', name: 'app_deck_new', methods: ['GET', 'POST'])]
    public function new(
        Request $request,
        UserCardRepository $userCardRepository,
        CardRepository $cardRepository,
        RegionRepository $regionRepository,
        GameSettingsRepository $gameSettingsRepository,
        EntityManagerInterface $entityManager,
    ): Response {
        $user = $this->currentUser();
        $deck = (new Deck())->setUser($user);

        return $this->handleDeckForm(
            $request,
            $deck,
            $user,
            $userCardRepository,
            $cardRepository,
            $regionRepository,
            $gameSettingsRepository,
            $entityManager,
            isNew: true,
        );
    }

    #[Route('/{id}/edit', name: 'app_deck_edit', methods: ['GET', 'POST'])]
    public function edit(
        Deck $deck,
        Request $request,
        UserCardRepository $userCardRepository,
        CardRepository $cardRepository,
        RegionRepository $regionRepository,
        GameSettingsRepository $gameSettingsRepository,
        EntityManagerInterface $entityManager,
    ): Response {
        $user = $this->currentUser();
        $this->assertOwnsDeck($deck, $user);

        return $this->handleDeckForm(
            $request,
            $deck,
            $user,
            $userCardRepository,
            $cardRepository,
            $regionRepository,
            $gameSettingsRepository,
            $entityManager,
            isNew: false,
        );
    }

    #[Route('/{id}/delete', name: 'app_deck_delete', methods: ['POST'])]
    public function delete(
        Deck $deck,
        Request $request,
        EntityManagerInterface $entityManager,
    ): Response {
        $this->assertOwnsDeck($deck, $this->currentUser());

        if (!$this->isCsrfTokenValid('delete_deck_' . $deck->getId(), $request->request->getString('_token'))) {
            $this->addFlash('error', 'Jeton de sécurité invalide.');

            return $this->redirectToRoute('app_deck_index');
        }

        $entityManager->remove($deck);
        $entityManager->flush();
        $this->addFlash('success', 'Deck supprimé.');

        return $this->redirectToRoute('app_deck_index');
    }

    private function handleDeckForm(
        Request $request,
        Deck $deck,
        User $user,
        UserCardRepository $userCardRepository,
        CardRepository $cardRepository,
        RegionRepository $regionRepository,
        GameSettingsRepository $gameSettingsRepository,
        EntityManagerInterface $entityManager,
        bool $isNew,
    ): Response {
        $error = null;

        if ($request->isMethod('POST')) {
            $error = $this->applySubmission($request, $deck, $user, $userCardRepository, $cardRepository);

            if ($error === null) {
                $entityManager->persist($deck);
                $entityManager->flush();

                return $this->redirectToRoute('app_deck_index');
            }
        }

        $selectedIds = array_values(array_map(
            static fn (Card $card): ?int => $card->getId(),
            $deck->getCards()->toArray(),
        ));
        $settings = $gameSettingsRepository->getCurrent();

        return $this->render('deck/form.html.twig', [
            'deck' => $deck,
            'isNew' => $isNew,
            'userCards' => $userCardRepository->findByUserWithFilters($user),
            'regions' => $regionRepository->findBy([], ['nom' => 'ASC']),
            'selectedIds' => $selectedIds,
            'error' => $error,
            'synergyBonusPercent' => $settings->getSynergyAttackBonusPercent(),
            'synergyMinChampionCount' => $settings->getSynergyMinChampionCount(),
        ]);
    }

    /**
     * Valide la soumission côté serveur et applique les modifications au deck.
     *
     * @return string|null Message d'erreur, ou null si le deck est valide
     */
    private function applySubmission(
        Request $request,
        Deck $deck,
        User $user,
        UserCardRepository $userCardRepository,
        CardRepository $cardRepository,
    ): ?string {
        if (!$this->isCsrfTokenValid('deck_form', $request->request->getString('_token'))) {
            return 'Jeton de sécurité invalide. Réessaie.';
        }

        $nom = trim($request->request->getString('nom'));
        if (mb_strlen($nom) < 2 || mb_strlen($nom) > 100) {
            return 'Le nom du deck doit contenir entre 2 et 100 caractères.';
        }

        $cardIds = array_values(array_unique(array_map('intval', $request->request->all('cards'))));
        if (count($cardIds) !== self::DECK_SIZE) {
            return 'Tu dois sélectionner exactement 4 champions différents.';
        }

        // Vérification de propriété limitée aux cartes envoyées (requête IN paramétrée).
        $ownedMap = $userCardRepository->findOwnedCardQuantities($user, $cardIds);
        if (count($ownedMap) !== self::DECK_SIZE) {
            return 'Tu ne peux ajouter que des cartes présentes dans ta collection.';
        }

        $cards = $cardRepository->findBy(['id' => $cardIds]);
        if (count($cards) !== self::DECK_SIZE) {
            return 'Certaines cartes sélectionnées sont introuvables.';
        }

        $deck->setNom($nom);
        foreach ($deck->getCards()->toArray() as $oldCard) {
            $deck->removeCard($oldCard);
        }
        foreach ($cards as $card) {
            $deck->addCard($card);
        }

        return null;
    }

    private function currentUser(): User
    {
        $user = $this->getUser();
        if (!$user instanceof User) {
            throw $this->createAccessDeniedException();
        }

        return $user;
    }

    private function assertOwnsDeck(Deck $deck, User $user): void
    {
        if ($deck->getUser()?->getId() !== $user->getId()) {
            throw $this->createAccessDeniedException('Ce deck ne t\'appartient pas.');
        }
    }
}
