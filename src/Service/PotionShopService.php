<?php

namespace App\Service;

use App\Entity\User;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;

final class PotionShopService
{
    public const HEALTH_POTION = 'health';
    public const MANA_POTION = 'mana';
    public const POTION_COST = 50;

    public function __construct(private EntityManagerInterface $entityManager) {}

    public function purchase(User $user, string $type): void
    {
        $this->assertValidType($type);

        $this->entityManager->wrapInTransaction(function (EntityManagerInterface $entityManager) use ($user, $type): void {
            $entityManager->refresh($user, LockMode::PESSIMISTIC_WRITE);
            if ($user->getPieces() < self::POTION_COST) {
                throw new InsufficientPiecesException(sprintf(
                    'Il te faut %d pièces pour acheter une potion.',
                    self::POTION_COST,
                ));
            }

            $user->setPieces($user->getPieces() - self::POTION_COST);
            $this->setPotionCount($user, $type, $this->getPotionCount($user, $type) + 1);
            $entityManager->flush();
        });
    }

    public function consume(User $user, string $type): void
    {
        $this->assertValidType($type);

        $this->entityManager->wrapInTransaction(function (EntityManagerInterface $entityManager) use ($user, $type): void {
            $entityManager->refresh($user, LockMode::PESSIMISTIC_WRITE);
            $count = $this->getPotionCount($user, $type);
            if ($count < 1) {
                throw new InsufficientPotionException('Tu ne possèdes pas cette potion.');
            }

            $this->setPotionCount($user, $type, $count - 1);
            $entityManager->flush();
        });
    }

    public function getPotionCount(User $user, string $type): int
    {
        return match ($type) {
            self::HEALTH_POTION => $user->getHealthPotions(),
            self::MANA_POTION => $user->getManaPotions(),
            default => throw new \InvalidArgumentException('Type de potion invalide.'),
        };
    }

    private function setPotionCount(User $user, string $type, int $count): void
    {
        match ($type) {
            self::HEALTH_POTION => $user->setHealthPotions($count),
            self::MANA_POTION => $user->setManaPotions($count),
            default => throw new \InvalidArgumentException('Type de potion invalide.'),
        };
    }

    private function assertValidType(string $type): void
    {
        if (!in_array($type, [self::HEALTH_POTION, self::MANA_POTION], true)) {
            throw new \InvalidArgumentException('Type de potion invalide.');
        }
    }
}
