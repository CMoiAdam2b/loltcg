<?php

namespace App\Tests\Service;

use App\Entity\StoryAct;
use App\Entity\StoryStage;
use App\Entity\User;
use App\Entity\UserStoryProgress;
use App\Service\StoryProgressService;
use App\Tests\DatabaseTestCase;
use App\Tests\StoryTestDataTrait;

final class StoryProgressServiceTest extends DatabaseTestCase
{
    use StoryTestDataTrait;

    public function testStagesUnlockSequentiallyAcrossActs(): void
    {
        $user = $this->createUser();
        $act1 = $this->createAct(1);
        $act2 = $this->createAct(2);
        $stage11 = $this->createStage($act1, 1);
        $stage12 = $this->createStage($act1, 2);
        $stage21 = $this->createStage($act2, 1);
        $this->entityManager->flush();

        $service = self::getContainer()->get(StoryProgressService::class);

        self::assertSame(StoryProgressService::STATUS_AVAILABLE, $service->getStageStatus($user, $stage11));
        self::assertSame(StoryProgressService::STATUS_LOCKED, $service->getStageStatus($user, $stage12));
        self::assertSame(StoryProgressService::STATUS_LOCKED, $service->getStageStatus($user, $stage21));

        $this->completeStage($user, $stage11);
        self::assertSame(StoryProgressService::STATUS_COMPLETED, $service->getStageStatus($user, $stage11));
        self::assertSame(StoryProgressService::STATUS_AVAILABLE, $service->getStageStatus($user, $stage12));
        self::assertFalse($service->isStageUnlocked($user, $stage21), 'La 1re étape de l’acte II exige la dernière de l’acte I.');

        $this->completeStage($user, $stage12);
        self::assertTrue($service->isStageUnlocked($user, $stage21));
    }

    public function testInactiveActIsExcludedFromTheChain(): void
    {
        $user = $this->createUser();
        $act1 = $this->createAct(1);
        $hiddenAct = $this->createAct(2)->setEstActif(false);
        $act3 = $this->createAct(3);
        $stage11 = $this->createStage($act1, 1);
        $hiddenStage = $this->createStage($hiddenAct, 1);
        $stage31 = $this->createStage($act3, 1);
        $this->entityManager->flush();
        $this->completeStage($user, $stage11);

        $service = self::getContainer()->get(StoryProgressService::class);

        self::assertFalse($service->isStageUnlocked($user, $hiddenStage));
        self::assertTrue($service->isStageUnlocked($user, $stage31));
        self::assertCount(2, $service->getTimeline($user));
    }

    private function createUser(): User
    {
        $user = (new User())
            ->setEmail('story@example.com')
            ->setUsername('StoryPlayer')
            ->setPassword('not-a-real-password')
            ->setPieces(200);
        $this->entityManager->persist($user);
        $this->entityManager->flush();

        return $user;
    }

    private function createAct(int $numero): StoryAct
    {
        $act = $this->buildStoryAct($numero, 'Acte ' . $numero, 'Ère ' . $numero, $numero);
        $this->entityManager->persist($act);

        return $act;
    }

    private function createStage(StoryAct $act, int $ordre): StoryStage
    {
        $stage = $this->buildStoryStage($act, $ordre, sprintf('Étape %d-%d', $act->getNumero(), $ordre), 'Facile', 100, 20);
        $this->entityManager->persist($stage);

        return $stage;
    }

    private function completeStage(User $user, StoryStage $stage): void
    {
        $progress = $this->buildStoryProgress($user, $stage);
        $this->entityManager->persist($progress);
        $this->entityManager->flush();
    }
}
