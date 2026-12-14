<?php

namespace App\Tests\Service;

use App\Entity\BattleMatch;
use App\Entity\StoryAct;
use App\Entity\StoryStage;
use App\Entity\User;
use App\Entity\UserStoryProgress;
use App\Service\BattleRewardService;
use App\Tests\DatabaseTestCase;
use App\Tests\StoryTestDataTrait;

final class StoryBattleRewardServiceTest extends DatabaseTestCase
{
    use StoryTestDataTrait;

    public function testFirstStoryVictoryAwardsFirstWinRewardThenReplayReward(): void
    {
        [$user, $stage] = $this->createUserAndStage();
        $service = self::getContainer()->get(BattleRewardService::class);

        $firstMatchId = $service->start($user, 'Facile', $stage);
        self::assertSame(100, $service->complete($firstMatchId, $user, 'victory'));
        self::assertSame(300, $user->getPieces());

        $secondMatchId = $service->start($user, 'Facile', $stage);
        self::assertSame(20, $service->complete($secondMatchId, $user, 'victory'));
        self::assertSame(320, $user->getPieces());

        // Pas de double versement sur un combat déjà terminé.
        self::assertSame(0, $service->complete($secondMatchId, $user, 'victory'));
        self::assertSame(320, $user->getPieces());

        $progress = $this->entityManager->getRepository(UserStoryProgress::class)->findOneBy([
            'user' => $user,
            'stage' => $stage,
        ]);
        self::assertSame(2, $progress?->getVictoriesCount());

        $match = $this->entityManager->find(BattleMatch::class, $firstMatchId);
        self::assertSame($stage->getId(), $match?->getStoryStage()?->getId());
        self::assertSame('Boss', $match?->getDifficulty(), 'La difficulté du combat suit celle de l’étape.');
    }

    public function testStoryDefeatAwardsNothingAndDoesNotUnlockProgress(): void
    {
        [$user, $stage] = $this->createUserAndStage();
        $service = self::getContainer()->get(BattleRewardService::class);

        $matchId = $service->start($user, 'Facile', $stage);
        self::assertSame(0, $service->complete($matchId, $user, 'defeat'));
        self::assertSame(200, $user->getPieces());
        self::assertNull($this->entityManager->getRepository(UserStoryProgress::class)->findOneBy([
            'user' => $user,
            'stage' => $stage,
        ]));
    }

    /**
     * @return array{User, StoryStage}
     */
    private function createUserAndStage(): array
    {
        $user = (new User())
            ->setEmail('story@example.com')
            ->setUsername('StoryPlayer')
            ->setPassword('not-a-real-password')
            ->setPieces(200);
        $act = $this->buildStoryAct(1, 'Acte I', 'Aube', 1);
        $stage = $this->buildStoryStage($act, 1, 'Première étape', 'Boss', 100, 20);

        foreach ([$user, $act, $stage] as $entity) {
            $this->entityManager->persist($entity);
        }
        $this->entityManager->flush();

        return [$user, $stage];
    }
}
