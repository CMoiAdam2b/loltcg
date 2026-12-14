<?php

namespace App\Entity;

use App\Repository\GameSettingsRepository;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Validator\Constraints as Assert;

#[ORM\Entity(repositoryClass: GameSettingsRepository::class)]
#[ORM\Table(name: 'game_settings')]
#[Assert\Expression(
    expression: 'this.getDamageVarianceMinPercent() <= this.getDamageVarianceMaxPercent()',
    message: 'La variation minimale des dégâts doit être inférieure ou égale à la variation maximale.',
)]
class GameSettings
{
    public const ID = 1;

    #[ORM\Id]
    #[ORM\Column]
    private int $id = self::ID;

    #[ORM\Column]
    #[Assert\Range(min: 0, max: 100000)]
    private int $startingPieces = 200;

    #[ORM\Column]
    #[Assert\Range(min: 0, max: 100000)]
    private int $easyVictoryReward = 25;

    #[ORM\Column]
    #[Assert\Range(min: 0, max: 100000)]
    private int $normalVictoryReward = 50;

    #[ORM\Column]
    #[Assert\Range(min: 0, max: 100000)]
    private int $bossVictoryReward = 75;

    #[ORM\Column]
    #[Assert\Range(min: 0, max: 100000)]
    private int $pvpVictoryReward = 50;

    #[ORM\Column]
    #[Assert\Range(min: 0, max: 100000)]
    private int $pvpDefeatReward = 10;

    #[ORM\Column]
    #[Assert\Range(min: 0, max: 100)]
    private int $manaRegenerationPercent = 10;

    #[ORM\Column]
    #[Assert\Range(min: 0, max: 100000)]
    private int $manaOnKill = 20;

    #[ORM\Column]
    #[Assert\Range(min: 1, max: 50)]
    private int $ultimateCooldownTurns = 3;

    #[ORM\Column]
    #[Assert\Range(min: 0, max: 1000)]
    private int $fallbackBasicSkillCostPercent = 20;

    #[ORM\Column]
    #[Assert\Range(min: 0, max: 1000)]
    private int $fallbackUltimateCostPercent = 50;

    #[ORM\Column]
    #[Assert\Range(min: 0, max: 1000)]
    private int $basicSkillDamagePercent = 150;

    #[ORM\Column]
    #[Assert\Range(min: 0, max: 1000)]
    private int $ultimateDamagePercent = 200;

    #[ORM\Column]
    #[Assert\Range(min: 0, max: 100)]
    private int $botUltimateChancePercent = 25;

    #[ORM\Column]
    #[Assert\Range(min: 0, max: 100)]
    private int $botSkillChancePercent = 45;

    #[ORM\Column]
    #[Assert\Range(min: 1, max: 300)]
    private int $damageVarianceMinPercent = 92;

    #[ORM\Column]
    #[Assert\Range(min: 1, max: 300)]
    private int $damageVarianceMaxPercent = 108;

    #[ORM\Column]
    #[Assert\Range(min: 0, max: 100)]
    private int $criticalChancePercent = 12;

    #[ORM\Column]
    #[Assert\Range(min: 100, max: 1000)]
    private int $criticalDamagePercent = 135;

    #[ORM\Column]
    #[Assert\Range(min: 0, max: 1000)]
    private int $synergyAttackBonusPercent = 10;

    #[ORM\Column]
    #[Assert\Range(min: 2, max: 4)]
    private int $synergyMinChampionCount = 2;

    #[ORM\Column]
    #[Assert\Range(min: 1, max: 100000)]
    private int $defaultMaxMana = 100;

    #[ORM\Column]
    #[Assert\Range(min: 1, max: 100)]
    private int $guaranteedLastCardMinRarityOrder = 2;

    public function getId(): int
    {
        return $this->id;
    }

    /**
     * @return array{
     *     manaRegenerationPercent: int,
     *     manaOnKill: int,
     *     ultimateCooldownTurns: int,
     *     basicSkillDamagePercent: int,
     *     ultimateDamagePercent: int,
     *     botUltimateChancePercent: int,
     *     botSkillChancePercent: int,
     *     damageVarianceMinPercent: int,
     *     damageVarianceMaxPercent: int,
     *     criticalChancePercent: int,
     *     criticalDamagePercent: int,
     *     synergyAttackBonusPercent: int,
     *     synergyMinChampionCount: int
     * }
     */
    public function toCombatRules(): array
    {
        return [
            'manaRegenerationPercent' => $this->manaRegenerationPercent,
            'manaOnKill' => $this->manaOnKill,
            'ultimateCooldownTurns' => $this->ultimateCooldownTurns,
            'basicSkillDamagePercent' => $this->basicSkillDamagePercent,
            'ultimateDamagePercent' => $this->ultimateDamagePercent,
            'botUltimateChancePercent' => $this->botUltimateChancePercent,
            'botSkillChancePercent' => $this->botSkillChancePercent,
            'damageVarianceMinPercent' => $this->damageVarianceMinPercent,
            'damageVarianceMaxPercent' => $this->damageVarianceMaxPercent,
            'criticalChancePercent' => $this->criticalChancePercent,
            'criticalDamagePercent' => $this->criticalDamagePercent,
            'synergyAttackBonusPercent' => $this->synergyAttackBonusPercent,
            'synergyMinChampionCount' => $this->synergyMinChampionCount,
        ];
    }

    public function getStartingPieces(): int
    {
        return $this->startingPieces;
    }

    public function setStartingPieces(int $startingPieces): static
    {
        $this->startingPieces = $startingPieces;

        return $this;
    }

    public function getEasyVictoryReward(): int
    {
        return $this->easyVictoryReward;
    }

    public function setEasyVictoryReward(int $easyVictoryReward): static
    {
        $this->easyVictoryReward = $easyVictoryReward;

        return $this;
    }

    public function getNormalVictoryReward(): int
    {
        return $this->normalVictoryReward;
    }

    public function setNormalVictoryReward(int $normalVictoryReward): static
    {
        $this->normalVictoryReward = $normalVictoryReward;

        return $this;
    }

    public function getBossVictoryReward(): int
    {
        return $this->bossVictoryReward;
    }

    public function setBossVictoryReward(int $bossVictoryReward): static
    {
        $this->bossVictoryReward = $bossVictoryReward;

        return $this;
    }

    public function getPvpVictoryReward(): int
    {
        return $this->pvpVictoryReward;
    }

    public function setPvpVictoryReward(int $pvpVictoryReward): static
    {
        $this->pvpVictoryReward = $pvpVictoryReward;

        return $this;
    }

    public function getPvpDefeatReward(): int
    {
        return $this->pvpDefeatReward;
    }

    public function setPvpDefeatReward(int $pvpDefeatReward): static
    {
        $this->pvpDefeatReward = $pvpDefeatReward;

        return $this;
    }

    public function getManaRegenerationPercent(): int
    {
        return $this->manaRegenerationPercent;
    }

    public function setManaRegenerationPercent(int $manaRegenerationPercent): static
    {
        $this->manaRegenerationPercent = $manaRegenerationPercent;

        return $this;
    }

    public function getManaOnKill(): int
    {
        return $this->manaOnKill;
    }

    public function setManaOnKill(int $manaOnKill): static
    {
        $this->manaOnKill = $manaOnKill;

        return $this;
    }

    public function getUltimateCooldownTurns(): int
    {
        return $this->ultimateCooldownTurns;
    }

    public function setUltimateCooldownTurns(int $ultimateCooldownTurns): static
    {
        $this->ultimateCooldownTurns = $ultimateCooldownTurns;

        return $this;
    }

    public function getFallbackBasicSkillCostPercent(): int
    {
        return $this->fallbackBasicSkillCostPercent;
    }

    public function setFallbackBasicSkillCostPercent(int $fallbackBasicSkillCostPercent): static
    {
        $this->fallbackBasicSkillCostPercent = $fallbackBasicSkillCostPercent;

        return $this;
    }

    public function getFallbackUltimateCostPercent(): int
    {
        return $this->fallbackUltimateCostPercent;
    }

    public function setFallbackUltimateCostPercent(int $fallbackUltimateCostPercent): static
    {
        $this->fallbackUltimateCostPercent = $fallbackUltimateCostPercent;

        return $this;
    }

    public function getBasicSkillDamagePercent(): int
    {
        return $this->basicSkillDamagePercent;
    }

    public function setBasicSkillDamagePercent(int $basicSkillDamagePercent): static
    {
        $this->basicSkillDamagePercent = $basicSkillDamagePercent;

        return $this;
    }

    public function getUltimateDamagePercent(): int
    {
        return $this->ultimateDamagePercent;
    }

    public function setUltimateDamagePercent(int $ultimateDamagePercent): static
    {
        $this->ultimateDamagePercent = $ultimateDamagePercent;

        return $this;
    }

    public function getBotUltimateChancePercent(): int
    {
        return $this->botUltimateChancePercent;
    }

    public function setBotUltimateChancePercent(int $botUltimateChancePercent): static
    {
        $this->botUltimateChancePercent = $botUltimateChancePercent;

        return $this;
    }

    public function getBotSkillChancePercent(): int
    {
        return $this->botSkillChancePercent;
    }

    public function setBotSkillChancePercent(int $botSkillChancePercent): static
    {
        $this->botSkillChancePercent = $botSkillChancePercent;

        return $this;
    }

    public function getDamageVarianceMinPercent(): int
    {
        return $this->damageVarianceMinPercent;
    }

    public function setDamageVarianceMinPercent(int $damageVarianceMinPercent): static
    {
        $this->damageVarianceMinPercent = $damageVarianceMinPercent;

        return $this;
    }

    public function getDamageVarianceMaxPercent(): int
    {
        return $this->damageVarianceMaxPercent;
    }

    public function setDamageVarianceMaxPercent(int $damageVarianceMaxPercent): static
    {
        $this->damageVarianceMaxPercent = $damageVarianceMaxPercent;

        return $this;
    }

    public function getCriticalChancePercent(): int
    {
        return $this->criticalChancePercent;
    }

    public function setCriticalChancePercent(int $criticalChancePercent): static
    {
        $this->criticalChancePercent = $criticalChancePercent;

        return $this;
    }

    public function getCriticalDamagePercent(): int
    {
        return $this->criticalDamagePercent;
    }

    public function setCriticalDamagePercent(int $criticalDamagePercent): static
    {
        $this->criticalDamagePercent = $criticalDamagePercent;

        return $this;
    }

    public function getSynergyAttackBonusPercent(): int
    {
        return $this->synergyAttackBonusPercent;
    }

    public function setSynergyAttackBonusPercent(int $synergyAttackBonusPercent): static
    {
        $this->synergyAttackBonusPercent = $synergyAttackBonusPercent;

        return $this;
    }

    public function getSynergyMinChampionCount(): int
    {
        return $this->synergyMinChampionCount;
    }

    public function setSynergyMinChampionCount(int $synergyMinChampionCount): static
    {
        $this->synergyMinChampionCount = $synergyMinChampionCount;

        return $this;
    }

    public function getDefaultMaxMana(): int
    {
        return $this->defaultMaxMana;
    }

    public function setDefaultMaxMana(int $defaultMaxMana): static
    {
        $this->defaultMaxMana = $defaultMaxMana;

        return $this;
    }

    public function getGuaranteedLastCardMinRarityOrder(): int
    {
        return $this->guaranteedLastCardMinRarityOrder;
    }

    public function setGuaranteedLastCardMinRarityOrder(int $guaranteedLastCardMinRarityOrder): static
    {
        $this->guaranteedLastCardMinRarityOrder = $guaranteedLastCardMinRarityOrder;

        return $this;
    }
}
