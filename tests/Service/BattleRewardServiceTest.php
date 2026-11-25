<?php

namespace App\Tests\Service;

use App\Entity\BattleMatch;
use App\Entity\User;
use App\Service\BattleRewardService;
use App\Tests\DatabaseTestCase;

final class BattleRewardServiceTest extends DatabaseTestCase
{
    public function testVictoryAwardsDifficultyRewardOnlyOnce(): void
    {
        $user = $this->createUser();
        $service = self::getContainer()->get(BattleRewardService::class);
        $matches = [
            'Facile' => [25, $service->start($user, 'Facile')],
            'Normal' => [50, $service->start($user, 'Normal')],
            'Boss' => [75, $service->start($user, 'Boss')],
        ];

        foreach ($matches as [$expectedReward, $matchId]) {
            self::assertSame($expectedReward, $service->complete($matchId, $user, 'victory'));
        }
        self::assertSame(0, $service->complete($matches['Boss'][1], $user, 'victory'));
        self::assertSame(350, $user->getPieces());

        $match = $this->entityManager->find(BattleMatch::class, $matches['Boss'][1]);
        self::assertSame('victory', $match->getStatus());
        self::assertSame(75, $match->getReward());
    }

    public function testDefeatDoesNotAwardPieces(): void
    {
        $user = $this->createUser();
        $service = self::getContainer()->get(BattleRewardService::class);
        $matchId = $service->start($user, 'Normal');

        self::assertSame(0, $service->complete($matchId, $user, 'defeat'));
        self::assertSame(200, $user->getPieces());
    }

    private function createUser(): User
    {
        $user = (new User())
            ->setEmail('test@example.com')
            ->setUsername('TestUser')
            ->setPassword('not-a-real-password');

        $this->entityManager->persist($user);
        $this->entityManager->flush();

        return $user;
    }
}
