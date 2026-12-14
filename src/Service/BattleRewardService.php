<?php

namespace App\Service;

use App\Entity\BattleMatch;
use App\Entity\GameSettings;
use App\Entity\StoryStage;
use App\Entity\User;
use App\Entity\UserStoryProgress;
use App\Repository\GameSettingsRepository;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;

final class BattleRewardService
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private GameSettingsRepository $gameSettingsRepository,
    ) {}

    public function start(User $user, string $difficulty, ?StoryStage $storyStage = null): int
    {
        $match = (new BattleMatch())
            ->setUser($user)
            ->setDifficulty($this->normalizeDifficulty($storyStage?->getDifficulte() ?? $difficulty));

        if ($storyStage !== null) {
            $match->setStoryStage($storyStage);
        }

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
            $storyStage = $match->getStoryStage();
            if ($result !== 'victory') {
                $reward = 0;
            } elseif ($storyStage !== null) {
                $reward = $this->recordStoryVictory($entityManager, $user, $storyStage);
            } else {
                $reward = $this->rewardFor($match->getDifficulty(), $this->gameSettingsRepository->getCurrent());
            }

            $user->setPieces($user->getPieces() + $reward);
            $match->finish($result, $reward);
            $entityManager->flush();

            return $reward;
        });
    }

    /**
     * Première victoire : firstWinReward + création de la progression. Victoires suivantes : replayReward.
     */
    private function recordStoryVictory(EntityManagerInterface $entityManager, User $user, StoryStage $stage): int
    {
        $progress = $entityManager->getRepository(UserStoryProgress::class)->findOneBy([
            'user' => $user,
            'stage' => $stage,
        ]);

        if ($progress === null) {
            $progress = (new UserStoryProgress())
                ->setUser($user)
                ->setStage($stage)
                ->setCompletedAt(new \DateTimeImmutable())
                ->setVictoriesCount(1);
            $entityManager->persist($progress);

            return max(0, (int) $stage->getFirstWinReward());
        }

        $progress->setVictoriesCount($progress->getVictoriesCount() + 1);

        return max(0, (int) $stage->getReplayReward());
    }

    private function normalizeDifficulty(string $difficulty): string
    {
        return match (mb_strtolower(trim($difficulty))) {
            'normal' => 'Normal',
            'boss' => 'Boss',
            default => 'Facile',
        };
    }

    private function rewardFor(string $difficulty, GameSettings $settings): int
    {
        return match ($difficulty) {
            'Normal' => $settings->getNormalVictoryReward(),
            'Boss' => $settings->getBossVictoryReward(),
            default => $settings->getEasyVictoryReward(),
        };
    }
}
