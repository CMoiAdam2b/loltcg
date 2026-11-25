<?php

namespace App\Service;

use App\Entity\Potion;
use App\Entity\User;
use App\Entity\UserPotion;
use App\Repository\UserPotionRepository;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;

final class PotionShopService
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private UserPotionRepository $userPotionRepository,
    ) {}

    public function purchase(User $user, Potion $potion): void
    {
        if (!$potion->isActive()) {
            throw new \InvalidArgumentException('Cette potion n’est plus disponible.');
        }

        $this->entityManager->wrapInTransaction(function (EntityManagerInterface $entityManager) use ($user, $potion): void {
            $entityManager->refresh($user, LockMode::PESSIMISTIC_WRITE);
            if ($user->getPieces() < $potion->getPrice()) {
                throw new InsufficientPiecesException(sprintf(
                    'Il te faut %d pièces pour acheter cette potion.',
                    $potion->getPrice(),
                ));
            }

            $inventoryItem = $this->userPotionRepository->findOneBy([
                'user' => $user,
                'potion' => $potion,
            ]);
            if ($inventoryItem === null) {
                $inventoryItem = (new UserPotion())
                    ->setUser($user)
                    ->setPotion($potion);
                $entityManager->persist($inventoryItem);
            }

            $user->setPieces($user->getPieces() - $potion->getPrice());
            $inventoryItem->setQuantity($inventoryItem->getQuantity() + 1);
            $entityManager->flush();
        });
    }

    public function consume(User $user, Potion $potion): void
    {
        $this->entityManager->wrapInTransaction(function (EntityManagerInterface $entityManager) use ($user, $potion): void {
            $entityManager->refresh($user, LockMode::PESSIMISTIC_WRITE);
            $inventoryItem = $this->userPotionRepository->findOneBy([
                'user' => $user,
                'potion' => $potion,
            ]);

            if ($inventoryItem === null) {
                throw new InsufficientPotionException('Tu ne possèdes pas cette potion.');
            }

            $entityManager->refresh($inventoryItem, LockMode::PESSIMISTIC_WRITE);
            if ($inventoryItem->getQuantity() < 1) {
                throw new InsufficientPotionException('Tu ne possèdes pas cette potion.');
            }

            $inventoryItem->setQuantity($inventoryItem->getQuantity() - 1);
            $entityManager->flush();
        });
    }

    /**
     * @return list<array{
     *     id: int,
     *     name: string,
     *     description: ?string,
     *     effectType: string,
     *     effectLabel: string,
     *     effectPercent: int,
     *     quantity: int
     * }>
     */
    public function getBattleInventory(User $user): array
    {
        $inventory = [];
        foreach ($this->userPotionRepository->findInventoryForUser($user) as $inventoryItem) {
            $potion = $inventoryItem->getPotion();
            if ($potion === null || $inventoryItem->getQuantity() < 1 || $potion->getId() === null) {
                continue;
            }

            $inventory[] = [
                'id' => $potion->getId(),
                'name' => (string) $potion->getName(),
                'description' => $potion->getDescription(),
                'effectType' => $potion->getEffectType(),
                'effectLabel' => $potion->getEffectLabel(),
                'effectPercent' => $potion->getEffectPercent(),
                'quantity' => $inventoryItem->getQuantity(),
            ];
        }

        return $inventory;
    }
}
