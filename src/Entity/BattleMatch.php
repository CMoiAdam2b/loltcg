<?php

namespace App\Entity;

use App\Repository\BattleMatchRepository;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: BattleMatchRepository::class)]
#[ORM\Index(name: 'idx_battle_match_user', columns: ['user_id'])]
#[ORM\Index(name: 'IDX_BATTLE_MATCH_STORY_STAGE', columns: ['story_stage_id'])]
class BattleMatch
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private ?User $user = null;

    /** Étape du mode Histoire jouée (null = Arène libre). */
    #[ORM\ManyToOne(targetEntity: StoryStage::class)]
    #[ORM\JoinColumn(name: 'story_stage_id', nullable: true, onDelete: 'SET NULL')]
    private ?StoryStage $storyStage = null;

    #[ORM\Column(length: 30)]
    private string $difficulty = 'Facile';

    #[ORM\Column(length: 20)]
    private string $status = 'ongoing';

    #[ORM\Column]
    private int $reward = 0;

    #[ORM\Column]
    private \DateTimeImmutable $createdAt;

    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $completedAt = null;

    public function __construct()
    {
        $this->createdAt = new \DateTimeImmutable();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getUser(): ?User
    {
        return $this->user;
    }

    public function setUser(User $user): static
    {
        $this->user = $user;

        return $this;
    }

    public function getStoryStage(): ?StoryStage
    {
        return $this->storyStage;
    }

    public function setStoryStage(?StoryStage $storyStage): static
    {
        $this->storyStage = $storyStage;

        return $this;
    }

    public function getDifficulty(): string
    {
        return $this->difficulty;
    }

    public function setDifficulty(string $difficulty): static
    {
        $this->difficulty = $difficulty;

        return $this;
    }

    public function getStatus(): string
    {
        return $this->status;
    }

    public function getReward(): int
    {
        return $this->reward;
    }

    public function finish(string $status, int $reward): static
    {
        $this->status = $status;
        $this->reward = $reward;
        $this->completedAt = new \DateTimeImmutable();

        return $this;
    }
}
