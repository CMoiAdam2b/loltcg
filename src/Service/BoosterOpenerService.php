<?php

namespace App\Service;

use App\Entity\Booster;
use App\Entity\Card;
use App\Entity\GameSettings;
use App\Entity\Rarity;
use App\Entity\User;
use App\Entity\UserCard;
use App\Repository\CardRepository;
use App\Repository\GameSettingsRepository;
use App\Repository\RarityRepository;
use App\Repository\UserCardRepository;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;

final readonly class BoosterOpenerService
{
    public function __construct(
        private CardRepository $cardRepository,
        private RarityRepository $rarityRepository,
        private UserCardRepository $userCardRepository,
        private GameSettingsRepository $gameSettingsRepository,
        private EntityManagerInterface $entityManager,
    ) {}

    /**
     * Tire les cartes du booster, met à jour la collection du joueur et renvoie le détail en tableau.
     *
     * @return array<int, array<string, mixed>>
     */
    public function open(User $user, Booster $booster): array
    {
        return $this->entityManager->wrapInTransaction(function (EntityManagerInterface $entityManager) use ($user, $booster): array {
            $entityManager->refresh($user, LockMode::PESSIMISTIC_WRITE);

            if (!$booster->isEstActif()) {
                throw new BoosterUnavailableException('Ce booster est indisponible.');
            }

            $price = $booster->getPrice();
            if ($user->getPieces() < $price) {
                throw new InsufficientPiecesException(sprintf(
                    'Il te faut %d pièces pour ouvrir ce booster.',
                    $price,
                ));
            }

            $user->setPieces($user->getPieces() - $price);

            return $this->drawCards($user, $booster, $this->gameSettingsRepository->getCurrent());
        });
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function drawCards(User $user, Booster $booster, GameSettings $settings): array
    {
        $region = $booster->getRegion();
        $regionCards = $this->cardRepository->findBy(['region' => $region]);

        if (empty($regionCards)) {
            throw new BoosterUnavailableException('Aucune carte disponible pour cette région.');
        }

        // Regroupe les cartes de la région par ID de rareté (1 seule requête SQL)
        $cardsByRarity = [];
        foreach ($regionCards as $card) {
            $rarityId = $card->getRarity()->getId();
            $cardsByRarity[$rarityId][] = $card;
        }

        // Ne garde que les raretés réellement présentes dans cette région
        $allRarities = $this->rarityRepository->findBy([], ['ordre' => 'ASC']);
        $availableRarities = array_values(array_filter(
            $allRarities,
            static fn (Rarity $r): bool => !empty($cardsByRarity[$r->getId()])
        ));

        // La dernière carte respecte le seuil de rareté configuré si celui-ci est disponible.
        $guaranteedRarities = array_values(array_filter(
            $availableRarities,
            static fn (Rarity $r): bool => $r->getOrdre() >= $settings->getGuaranteedLastCardMinRarityOrder()
        ));
        if (empty($guaranteedRarities)) {
            $guaranteedRarities = $availableRarities;
        }

        $nbCartes = $booster->getNbCartes() ?? 5;
        $drawnCards = [];

        for ($i = 0; $i < $nbCartes; $i++) {
            $pool = ($i === $nbCartes - 1) ? $guaranteedRarities : $availableRarities;
            $chosenRarity = $this->pickWeightedRarity($pool);

            $candidates = $cardsByRarity[$chosenRarity->getId()];
            $drawnCards[] = $candidates[array_rand($candidates)];
        }

        // Tri croissant de rareté pour garder le suspense sur la dernière carte
        usort(
            $drawnCards,
            static fn (Card $a, Card $b): int => $a->getRarity()->getOrdre() <=> $b->getRarity()->getOrdre()
        );

        // Enregistrement en base avec cache local anti-doublons sur le même tirage
        $sessionUserCards = [];
        $result = [];

        foreach ($drawnCards as $card) {
            $cardId = $card->getId();
            $isNew = false;

            if (isset($sessionUserCards[$cardId])) {
                $userCard = $sessionUserCards[$cardId];
                $userCard->setQuantite($userCard->getQuantite() + 1);
            } else {
                $userCard = $this->userCardRepository->findOneBy([
                    'user' => $user,
                    'card' => $card,
                ]);

                if ($userCard) {
                    $userCard->setQuantite($userCard->getQuantite() + 1);
                } else {
                    $userCard = new UserCard();
                    $userCard->setUser($user)
                        ->setCard($card)
                        ->setQuantite(1);
                    $this->entityManager->persist($userCard);
                    $isNew = true;
                }

                $sessionUserCards[$cardId] = $userCard;
            }

            $result[] = [
                'id' => $card->getId(),
                'nom' => $card->getNom(),
                'titre' => $card->getTitre(),
                'image' => $card->getImage(),
                'attaque' => $card->getAttaque(),
                'pv' => $card->getPv(),
                'region' => $card->getRegion()->getNom(),
                'rarity' => [
                    'nom' => $card->getRarity()->getNom(),
                    'ordre' => $card->getRarity()->getOrdre(),
                    'couleurHex' => $card->getRarity()->getCouleurHex(),
                ],
                'isNew' => $isNew,
                'quantite' => $userCard->getQuantite(),
            ];
        }

        $this->entityManager->flush();

        return $result;
    }

    /**
     * Tirage aléatoire pondéré sur le champ tauxDrop.
     *
     * @param Rarity[] $rarities
     */
    private function pickWeightedRarity(array $rarities): Rarity
    {
        $positiveRarities = array_values(array_filter(
            $rarities,
            static fn (Rarity $rarity): bool => $rarity->getTauxDrop() > 0
        ));
        if ($positiveRarities === []) {
            throw new BoosterUnavailableException('Aucune rareté avec un taux de drop positif n’est disponible.');
        }

        $totalWeight = array_sum(array_map(
            static fn (Rarity $rarity): float => $rarity->getTauxDrop(),
            $positiveRarities
        ));

        $roll = random_int(1, 1_000_000) / 1_000_000 * $totalWeight;
        $cumulative = 0.0;

        foreach ($positiveRarities as $rarity) {
            $cumulative += $rarity->getTauxDrop();
            if ($roll <= $cumulative) {
                return $rarity;
            }
        }

        return $positiveRarities[array_key_last($positiveRarities)];
    }
}