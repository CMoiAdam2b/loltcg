<?php

namespace App\Tests;

use App\Entity\StoryAct;
use App\Entity\StoryStage;
use App\Entity\User;
use App\Entity\UserStoryProgress;

trait StoryTestDataTrait
{
    protected function buildStoryAct(int $numero, string $titre, string $eraLabel, int $ordre): StoryAct
    {
        return (new StoryAct())
            ->setNumero($numero)
            ->setTitre($titre)
            ->setEraLabel($eraLabel)
            ->setDescription('Description')
            ->setOrdre($ordre)
            ->setEstActif(true);
    }

    protected function buildStoryStage(
        StoryAct $act,
        int $ordre,
        string $titre,
        string $difficulte,
        int $firstWinReward,
        int $replayReward,
    ): StoryStage {
        return (new StoryStage())
            ->setAct($act)
            ->setOrdre($ordre)
            ->setTitre($titre)
            ->setLoreIntro('Lore')
            ->setDifficulte($difficulte)
            ->setFirstWinReward($firstWinReward)
            ->setReplayReward($replayReward);
    }

    protected function buildStoryProgress(User $user, StoryStage $stage, int $victoriesCount = 1): UserStoryProgress
    {
        return (new UserStoryProgress())
            ->setUser($user)
            ->setStage($stage)
            ->setCompletedAt(new \DateTimeImmutable())
            ->setVictoriesCount($victoriesCount);
    }
}
