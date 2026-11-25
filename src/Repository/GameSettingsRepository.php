<?php

namespace App\Repository;

use App\Entity\GameSettings;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<GameSettings>
 */
class GameSettingsRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, GameSettings::class);
    }

    public function getCurrent(): GameSettings
    {
        return $this->find(GameSettings::ID)
            ?? throw new \LogicException('Les paramètres du jeu sont absents. Exécute les migrations ou les fixtures.');
    }
}
