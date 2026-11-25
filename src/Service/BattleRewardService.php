<?php

namespace App\Service;

use App\Entity\BattleMatch;
use App\Entity\User;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;

final class BattleRewardService
{
    public function __construct(private EntityManagerInterface $entityManager) {}

    public function start(User $user, string $difficulty): int
    {
        $match = (new BattleMatch())
            ->setUser($user)
            ->setDifficulty($this->normalizeDifficulty($difficulty));

        $this->entityManager->persist($match);
        $this->entityManager->flush();

        return $match->getId() ?? throw new \LogicException('Le combat n’a pas reçu d’identifiant.');
    }

    public function complete(int $matchId, User $user, string $result): int
    {
        if (!in_array($result, ['victory', 'defeat'], true)) {
            throw new \InvalidArgumentException('Résultat de combat invalide.');
        }

        return $this->entityManager->wrapInTransaction(function (EntityManagerInterface $entityManager) use ($matchId, $user, $result): int {
            $match = $entityManager->find(BattleMatch::class, $matchId, LockMode::PESSIMISTIC_WRITE);
            if (!$match instanceof BattleMatch || $match->getUser()?->getId() !== $user->getId()) {
                throw new \InvalidArgumentException('Combat introuvable pour ce joueur.');
            }

            if ($match->getStatus() !== 'ongoing') {
                return 0;
            }

            $entityManager->refresh($user, LockMode::PESSIMISTIC_WRITE);
            $reward = $result === 'victory' ? $this->rewardFor($match->getDifficulty()) : 0;

            $user->setPieces($user->getPieces() + $reward);
            $match->finish($result, $reward);
            $entityManager->flush();

            return $reward;
        });
    }

    private function normalizeDifficulty(string $difficulty): string
    {
        return match (mb_strtolower(trim($difficulty))) {
            'normal' => 'Normal',
            'boss' => 'Boss',
            default => 'Facile',
        };
    }

    private function rewardFor(string $difficulty): int
    {
        return match ($difficulty) {
            'Normal' => 50,
            'Boss' => 75,
            default => 25,
        };
    }
}
