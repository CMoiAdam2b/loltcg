<?php

namespace App\Service;

use App\Entity\StoryAct;
use App\Entity\StoryStage;
use App\Entity\User;
use App\Entity\UserStoryProgress;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Calcule la frise chronologique du Mode Histoire et le verrouillage séquentiel des étapes.
 *
 * Règle : les étapes des actes actifs forment une chaîne unique (acte par ordre, puis étape par ordre).
 * Une étape est disponible si l'étape précédente de la chaîne a été remportée au moins une fois.
 * La première étape de la chaîne est toujours disponible.
 */
final readonly class StoryProgressService
{
    public const STATUS_LOCKED = 'locked';
    public const STATUS_AVAILABLE = 'available';
    public const STATUS_COMPLETED = 'completed';

    public function __construct(
        private EntityManagerInterface $entityManager,
    ) {}

    /**
     * @return list<array{
     *     act: StoryAct,
     *     stages: list<array{stage: StoryStage, status: string, progress: ?UserStoryProgress}>
     * }>
     */
    public function getTimeline(User $user): array
    {
        $progressByStage = [];
        foreach ($this->entityManager->getRepository(UserStoryProgress::class)->findBy(['user' => $user]) as $progress) {
            $stageId = $progress->getStage()?->getId();
            if ($stageId !== null) {
                $progressByStage[$stageId] = $progress;
            }
        }

        $timeline = [];
        $previousCompleted = true;

        foreach ($this->findActiveActs() as $act) {
            $stages = [];
            foreach ($this->findStagesOf($act) as $stage) {
                $progress = $progressByStage[$stage->getId()] ?? null;

                if ($progress !== null) {
                    $status = self::STATUS_COMPLETED;
                } elseif ($previousCompleted) {
                    $status = self::STATUS_AVAILABLE;
                } else {
                    $status = self::STATUS_LOCKED;
                }

                $stages[] = [
                    'stage' => $stage,
                    'status' => $status,
                    'progress' => $progress,
                ];
                $previousCompleted = $progress !== null;
            }

            $timeline[] = [
                'act' => $act,
                'stages' => $stages,
            ];
        }

        return $timeline;
    }

    /**
     * Statut d'une étape pour un joueur. Une étape d'un acte inactif est toujours verrouillée.
     */
    public function getStageStatus(User $user, StoryStage $stage): string
    {
        foreach ($this->getTimeline($user) as $entry) {
            foreach ($entry['stages'] as $stageEntry) {
                if ($stageEntry['stage']->getId() === $stage->getId()) {
                    return $stageEntry['status'];
                }
            }
        }

        return self::STATUS_LOCKED;
    }

    public function isStageUnlocked(User $user, StoryStage $stage): bool
    {
        return $this->getStageStatus($user, $stage) !== self::STATUS_LOCKED;
    }

    /**
     * @return list<StoryAct>
     */
    private function findActiveActs(): array
    {
        return $this->entityManager->getRepository(StoryAct::class)->findBy(
            ['estActif' => true],
            ['ordre' => 'ASC', 'numero' => 'ASC', 'id' => 'ASC'],
        );
    }

    /**
     * @return list<StoryStage>
     */
    private function findStagesOf(StoryAct $act): array
    {
        return $this->entityManager->getRepository(StoryStage::class)->findBy(
            ['act' => $act],
            ['ordre' => 'ASC', 'id' => 'ASC'],
        );
    }
}
