<?php

namespace App\Entity;

use App\Repository\UserStoryProgressRepository;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Validator\Constraints as Assert;

#[ORM\Entity(repositoryClass: UserStoryProgressRepository::class)]
#[ORM\Table(name: 'user_story_progress')]
#[ORM\Index(name: 'IDX_USER_STORY_PROGRESS_USER', columns: ['user_id'])]
#[ORM\Index(name: 'IDX_USER_STORY_PROGRESS_STAGE', columns: ['stage_id'])]
#[ORM\UniqueConstraint(name: 'UNIQ_USER_STORY_PROGRESS', fields: ['user', 'stage'])]
class UserStoryProgress
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne(targetEntity: User::class)]
    #[ORM\JoinColumn(name: 'user_id', nullable: false, onDelete: 'CASCADE')]
    private ?User $user = null;

    #[ORM\ManyToOne(targetEntity: StoryStage::class)]
    #[ORM\JoinColumn(name: 'stage_id', nullable: false, onDelete: 'CASCADE')]
    private ?StoryStage $stage = null;

    /** Date de la première victoire sur l'étape. */
    #[ORM\Column]
    private \DateTimeImmutable $completedAt;

    #[ORM\Column]
    #[Assert\PositiveOrZero]
    private int $victoriesCount = 0;

    public function __construct()
    {
        $this->completedAt = new \DateTimeImmutable();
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

    public function getStage(): ?StoryStage
    {
        return $this->stage;
    }

    public function setStage(StoryStage $stage): static
    {
        $this->stage = $stage;

        return $this;
    }

    public function getCompletedAt(): \DateTimeImmutable
    {
        return $this->completedAt;
    }

    public function setCompletedAt(\DateTimeImmutable $completedAt): static
    {
        $this->completedAt = $completedAt;

        return $this;
    }

    public function getVictoriesCount(): int
    {
        return $this->victoriesCount;
    }

    public function setVictoriesCount(int $victoriesCount): static
    {
        $this->victoriesCount = $victoriesCount;

        return $this;
    }

    public function recordVictory(): static
    {
        ++$this->victoriesCount;

        return $this;
    }
}
