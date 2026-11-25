<?php

namespace App\Controller;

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
    #[Route('', name: 'app_deck_index', methods: ['GET'])]
    public function index(
        DeckRepository $deckRepository,
        UserCardRepository $userCardRepository,
        GameSettingsRepository $gameSettingsRepository,
    ): Response {
        /** @var User $user */
        $user = $this->getUser();
        $decks = $deckRepository->findBy(['user' => $user], ['createdAt' => 'DESC']);
        $ownedCount = count($userCardRepository->findOwnedCardQuantities($user));
        $settings = $gameSettingsRepository->getCurrent();

        return $this->render('deck/index.html.twig', [
            'decks' => $decks,
            'ownedCount' => $ownedCount,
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
        /** @var User $user */
        $user = $this->getUser();
        $deck = new Deck();
        $deck->setUser($user);

        return $this->handleDeckForm(
            $request,
            $deck,
            $user,
            $userCardRepository,
            $cardRepository,
            $regionRepository,
            $gameSettingsRepository,
            $entityManager,
            isNew: true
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
        /** @var User $user */
        $user = $this->getUser();
        if ($deck->getUser() !== $user) {
            throw $this->createAccessDeniedException('Ce deck ne t\'appartient pas.');
        }

        return $this->handleDeckForm(
            $request,
            $deck,
            $user,
            $userCardRepository,
            $cardRepository,
            $regionRepository,
            $gameSettingsRepository,
            $entityManager,
            isNew: false
        );
    }

    #[Route('/{id}/delete', name: 'app_deck_delete', methods: ['POST'])]
    public function delete(
        Deck $deck,
        Request $request,
        EntityManagerInterface $entityManager,
    ): Response {
        if ($deck->getUser() !== $this->getUser()) {
            throw $this->createAccessDeniedException();
        }

        if ($this->isCsrfTokenValid('delete_deck_' . $deck->getId(), $request->request->get('_token'))) {
            $entityManager->remove($deck);
            $entityManager->flush();
            $this->addFlash('success', 'Deck supprimé.');
        }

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
        $userCards = $userCardRepository->findByUserWithFilters($user);
        $regions = $regionRepository->findBy([], ['nom' => 'ASC']);
        $error = null;

        if ($request->isMethod('POST')) {
            if (!$this->isCsrfTokenValid('deck_form', $request->request->get('_token'))) {
                $error = 'Jeton de sécurité invalide. Réessaie.';
            } else {
                $nom = trim((string) $request->request->get('nom', ''));
                $rawIds = $request->request->all('cards');
                $cardIds = array_values(array_unique(array_map('intval', $rawIds)));

                $ownedMap = $userCardRepository->findOwnedCardQuantities($user);

                if (mb_strlen($nom) < 2 || mb_strlen($nom) > 100) {
                    $error = 'Le nom du deck doit contenir entre 2 et 100 caractères.';
                } elseif (count($cardIds) !== 4) {
                    $error = 'Tu dois sélectionner exactement 4 champions différents.';
                } else {
                    $allOwned = true;
                    foreach ($cardIds as $cid) {
                        if (!isset($ownedMap[$cid])) {
                            $allOwned = false;
                            break;
                        }
                    }

                    if (!$allOwned) {
                        $error = 'Tu ne peux ajouter que des cartes présentes dans ta collection.';
                    } else {
                        $cards = $cardRepository->findBy(['id' => $cardIds]);
                        if (count($cards) !== 4) {
                            $error = 'Certaines cartes sélectionnées sont introuvables.';
                        } else {
                            $deck->setNom($nom);

                            foreach ($deck->getCards()->toArray() as $oldCard) {
                                $deck->removeCard($oldCard);
                            }
                            foreach ($cards as $card) {
                                $deck->addCard($card);
                            }

                            $entityManager->persist($deck);
                            $entityManager->flush();

                            return $this->redirectToRoute('app_deck_index');
                        }
                    }
                }
            }
        }

        $selectedIds = [];
        foreach ($deck->getCards() as $c) {
            $selectedIds[] = $c->getId();
        }
        $settings = $gameSettingsRepository->getCurrent();

        return $this->render('deck/form.html.twig', [
            'deck' => $deck,
            'isNew' => $isNew,
            'userCards' => $userCards,
            'regions' => $regions,
            'selectedIds' => $selectedIds,
            'error' => $error,
            'synergyBonusPercent' => $settings->getSynergyAttackBonusPercent(),
            'synergyMinChampionCount' => $settings->getSynergyMinChampionCount(),
        ]);
    }
}