<?php

namespace App\Entity;

use App\Repository\PvpMatchRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: PvpMatchRepository::class)]
#[ORM\Table(name: 'pvp_match')]
#[ORM\Index(name: 'IDX_PVP_MATCH_PLAYER1', columns: ['player1_id'])]
#[ORM\Index(name: 'IDX_PVP_MATCH_PLAYER2', columns: ['player2_id'])]
#[ORM\Index(name: 'IDX_PVP_MATCH_DECK1', columns: ['deck1_id'])]
#[ORM\Index(name: 'IDX_PVP_MATCH_DECK2', columns: ['deck2_id'])]
#[ORM\Index(name: 'IDX_PVP_MATCH_WINNER', columns: ['winner_id'])]
#[ORM\Index(name: 'IDX_PVP_MATCH_STATUS', columns: ['status', 'created_at'])]
#[ORM\UniqueConstraint(name: 'UNIQ_PVP_MATCH_INVITE_CODE', columns: ['invite_code'])]
class PvpMatch
{
    public const STATUS_WAITING = 'waiting';
    public const STATUS_ONGOING = 'ongoing';
    public const STATUS_FINISHED = 'finished';
    public const STATUS_CANCELLED = 'cancelled';

    public const SIDE_PLAYER1 = 'player1';
    public const SIDE_PLAYER2 = 'player2';

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne(targetEntity: User::class)]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private ?User $player1 = null;

    #[ORM\ManyToOne(targetEntity: User::class)]
    #[ORM\JoinColumn(nullable: true, onDelete: 'CASCADE')]
    private ?User $player2 = null;

    #[ORM\ManyToOne(targetEntity: Deck::class)]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private ?Deck $deck1 = null;

    #[ORM\ManyToOne(targetEntity: Deck::class)]
    #[ORM\JoinColumn(nullable: true, onDelete: 'CASCADE')]
    private ?Deck $deck2 = null;

    #[ORM\Column(length: 20)]
    private string $status = self::STATUS_WAITING;

    #[ORM\Column(length: 8, nullable: true)]
    private ?string $inviteCode = null;

    /**
     * État complet du duel 4v4 (camps player1/player2, journal, règles de combat figées au lancement).
     *
     * @var array<string, mixed>|null
     */
    #[ORM\Column(type: Types::JSON, nullable: true)]
    private ?array $state = null;

    #[ORM\Column(nullable: true)]
    private ?int $currentTurnUserId = null;

    #[ORM\ManyToOne(targetEntity: User::class)]
    #[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
    private ?User $winner = null;

    #[ORM\Column]
    private int $rewardWinner = 0;

    #[ORM\Column]
    private \DateTimeImmutable $createdAt;

    #[ORM\Column]
    private \DateTimeImmutable $lastActionAt;

    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $completedAt = null;

    public function __construct()
    {
        $this->createdAt = new \DateTimeImmutable();
        $this->lastActionAt = $this->createdAt;
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getPlayer1(): ?User
    {
        return $this->player1;
    }

    public function setPlayer1(User $player1): static
    {
        $this->player1 = $player1;

        return $this;
    }

    public function getPlayer2(): ?User
    {
        return $this->player2;
    }

    public function setPlayer2(?User $player2): static
    {
        $this->player2 = $player2;

        return $this;
    }

    public function getDeck1(): ?Deck
    {
        return $this->deck1;
    }

    public function setDeck1(Deck $deck1): static
    {
        $this->deck1 = $deck1;

        return $this;
    }

    public function getDeck2(): ?Deck
    {
        return $this->deck2;
    }

    public function setDeck2(?Deck $deck2): static
    {
        $this->deck2 = $deck2;

        return $this;
    }

    public function getStatus(): string
    {
        return $this->status;
    }

    public function setStatus(string $status): static
    {
        $this->status = $status;

        return $this;
    }

    public function getInviteCode(): ?string
    {
        return $this->inviteCode;
    }

    public function setInviteCode(?string $inviteCode): static
    {
        $this->inviteCode = $inviteCode;

        return $this;
    }

    public function isWaiting(): bool
    {
        return $this->status === self::STATUS_WAITING;
    }

    public function isOngoing(): bool
    {
        return $this->status === self::STATUS_ONGOING;
    }

    public function isFinished(): bool
    {
        return $this->status === self::STATUS_FINISHED;
    }

    /**
     * @return array<string, mixed>|null
     */
    public function getState(): ?array
    {
        return $this->state;
    }

    /**
     * @param array<string, mixed>|null $state
     */
    public function setState(?array $state): static
    {
        $this->state = $state;

        return $this;
    }

    public function getCurrentTurnUserId(): ?int
    {
        return $this->currentTurnUserId;
    }

    public function setCurrentTurnUserId(?int $currentTurnUserId): static
    {
        $this->currentTurnUserId = $currentTurnUserId;

        return $this;
    }

    public function getWinner(): ?User
    {
        return $this->winner;
    }

    public function setWinner(?User $winner): static
    {
        $this->winner = $winner;

        return $this;
    }

    public function getRewardWinner(): int
    {
        return $this->rewardWinner;
    }

    public function setRewardWinner(int $rewardWinner): static
    {
        $this->rewardWinner = $rewardWinner;

        return $this;
    }

    public function getCreatedAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function getLastActionAt(): ?\DateTimeImmutable
    {
        return $this->lastActionAt;
    }

    public function setLastActionAt(\DateTimeImmutable $lastActionAt): static
    {
        $this->lastActionAt = $lastActionAt;

        return $this;
    }

    public function touch(): static
    {
        $this->lastActionAt = new \DateTimeImmutable();

        return $this;
    }

    public function getCompletedAt(): ?\DateTimeImmutable
    {
        return $this->completedAt;
    }

    public function setCompletedAt(?\DateTimeImmutable $completedAt): static
    {
        $this->completedAt = $completedAt;

        return $this;
    }

    /**
     * Passe le match de « waiting » à « ongoing » avec le second joueur et l'état initial.
     *
     * @param array<string, mixed> $state
     */
    public function start(User $player2, Deck $deck2, array $state, int $firstTurnUserId): static
    {
        if (!$this->isWaiting()) {
            throw new \LogicException('Seul un duel en attente peut démarrer.');
        }

        $this->setPlayer2($player2);
        $this->setDeck2($deck2);
        $this->setState($state);
        $this->setCurrentTurnUserId($firstTurnUserId);
        $this->setStatus(self::STATUS_ONGOING);
        $this->touch();

        return $this;
    }

    public function finish(User $winner, int $rewardWinner): static
    {
        $this->setStatus(self::STATUS_FINISHED);
        $this->setWinner($winner);
        $this->setRewardWinner($rewardWinner);
        $this->setCurrentTurnUserId(null);
        $now = new \DateTimeImmutable();
        $this->setCompletedAt($now);
        $this->setLastActionAt($now);

        return $this;
    }

    public function cancel(): static
    {
        $this->setStatus(self::STATUS_CANCELLED);
        $this->setCurrentTurnUserId(null);
        $this->setCompletedAt(new \DateTimeImmutable());

        return $this;
    }

    public function isParticipant(User $user): bool
    {
        return $this->getSideOf($user) !== null;
    }

    /**
     * @return self::SIDE_PLAYER1|self::SIDE_PLAYER2|null
     */
    public function getSideOf(User $user): ?string
    {
        $userId = $user->getId();
        if ($userId === null) {
            return null;
        }

        if ($this->player1?->getId() === $userId) {
            return self::SIDE_PLAYER1;
        }

        if ($this->player2?->getId() === $userId) {
            return self::SIDE_PLAYER2;
        }

        return null;
    }

    public function getOpponentOf(User $user): ?User
    {
        return match ($this->getSideOf($user)) {
            self::SIDE_PLAYER1 => $this->player2,
            self::SIDE_PLAYER2 => $this->player1,
            default => null,
        };
    }

    public function isTurnOf(User $user): bool
    {
        return $this->isOngoing()
            && $user->getId() !== null
            && $this->currentTurnUserId === $user->getId();
    }

    public function getSecondsSinceLastAction(?\DateTimeImmutable $now = null): int
    {
        $now ??= new \DateTimeImmutable();

        return max(0, $now->getTimestamp() - $this->lastActionAt->getTimestamp());
    }
}
