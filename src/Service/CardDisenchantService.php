<?php

namespace App\Service;

use App\Entity\Card;
use App\Entity\User;
use App\Repository\UserCardRepository;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;

final readonly class CardDisenchantService
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private UserCardRepository $userCardRepository,
    ) {}

    /**
     * Recycle un exemplaire en double de la carte et crédite sa valeur de rareté au joueur.
     * Le joueur conserve toujours au moins un exemplaire.
     *
     * @return int Nouveau solde de pièces du joueur
     *
     * @throws CannotDisenchantCardException
     */
    public function disenchant(User $user, Card $card): int
    {
        return $this->entityManager->wrapInTransaction(function (EntityManagerInterface $entityManager) use ($user, $card): int {
            $entityManager->refresh($user, LockMode::PESSIMISTIC_WRITE);

            $userCard = $this->userCardRepository->findOneBy([
                'user' => $user,
                'card' => $card,
            ]);
            if ($userCard === null) {
                throw new CannotDisenchantCardException('Tu ne possèdes pas cette carte.');
            }

            // Relecture verrouillée : la quantité vue est celle de la base, pas celle du cache Doctrine.
            $entityManager->refresh($userCard, LockMode::PESSIMISTIC_WRITE);
            $quantity = (int) $userCard->getQuantite();
            if ($quantity <= 1) {
                throw new CannotDisenchantCardException('Tu dois conserver au moins un exemplaire de cette carte.');
            }

            $rarity = $card->getRarity()
                ?? throw new \LogicException('La carte n’a pas de rareté associée.');

            $userCard->setQuantite($quantity - 1);
            $user->setPieces($user->getPieces() + $rarity->getDisenchantValue());
            $entityManager->flush();

            return $user->getPieces();
        });
    }
}
