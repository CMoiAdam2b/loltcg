<?php

namespace App\Entity;

use App\Repository\StoryStageRepository;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Validator\Constraints as Assert;

#[ORM\Entity(repositoryClass: StoryStageRepository::class)]
#[ORM\Table(name: 'story_stage')]
#[ORM\Index(name: 'IDX_STORY_STAGE_ACT', columns: ['act_id'])]
class StoryStage
{
    public const DIFFICULTIES = ['Facile', 'Normal', 'Boss'];

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne(targetEntity: StoryAct::class, inversedBy: 'stages')]
    #[ORM\JoinColumn(name: 'act_id', nullable: false, onDelete: 'CASCADE')]
    #[Assert\NotNull(message: 'L’acte est obligatoire.')]
    private ?StoryAct $act = null;

    #[ORM\Column]
    #[Assert\Positive]
    private int $ordre = 1;

    #[ORM\Column(length: 150)]
    #[Assert\NotBlank]
    #[Assert\Length(max: 150)]
    private ?string $titre = null;

    #[ORM\Column(type: Types::TEXT)]
    #[Assert\NotBlank]
    private ?string $loreIntro = null;

    #[ORM\Column(length: 30)]
    #[Assert\Choice(choices: self::DIFFICULTIES)]
    private string $difficulte = 'Facile';

    #[ORM\Column]
    #[Assert\PositiveOrZero]
    private int $firstWinReward = 0;

    #[ORM\Column]
    #[Assert\PositiveOrZero]
    private int $replayReward = 0;

    /**
     * @var Collection<int, Card>
     */
    #[ORM\ManyToMany(targetEntity: Card::class)]
    #[ORM\JoinTable(name: 'story_stage_card')]
    #[ORM\JoinColumn(name: 'story_stage_id', referencedColumnName: 'id', onDelete: 'CASCADE')]
    #[ORM\InverseJoinColumn(name: 'card_id', referencedColumnName: 'id', onDelete: 'CASCADE')]
    #[Assert\Count(
        min: 4,
        max: 4,
        exactMessage: 'Une étape d’histoire doit contenir exactement 4 champions adverses.',
    )]
    private Collection $cards;

    public function __construct()
    {
        $this->cards = new ArrayCollection();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getAct(): ?StoryAct
    {
        return $this->act;
    }

    public function setAct(?StoryAct $act): static
    {
        $this->act = $act;

        return $this;
    }

    public function getOrdre(): int
    {
        return $this->ordre;
    }

    public function setOrdre(int $ordre): static
    {
        $this->ordre = $ordre;

        return $this;
    }

    public function getTitre(): ?string
    {
        return $this->titre;
    }

    public function setTitre(string $titre): static
    {
        $this->titre = $titre;

        return $this;
    }

    public function getLoreIntro(): ?string
    {
        return $this->loreIntro;
    }

    public function setLoreIntro(string $loreIntro): static
    {
        $this->loreIntro = $loreIntro;

        return $this;
    }

    public function getDifficulte(): string
    {
        return $this->difficulte;
    }

    public function setDifficulte(string $difficulte): static
    {
        $this->difficulte = $difficulte;

        return $this;
    }

    public function getFirstWinReward(): int
    {
        return $this->firstWinReward;
    }

    public function setFirstWinReward(int $firstWinReward): static
    {
        $this->firstWinReward = $firstWinReward;

        return $this;
    }

    public function getReplayReward(): int
    {
        return $this->replayReward;
    }

    public function setReplayReward(int $replayReward): static
    {
        $this->replayReward = $replayReward;

        return $this;
    }

    /**
     * @return Collection<int, Card>
     */
    public function getCards(): Collection
    {
        return $this->cards;
    }

    public function addCard(Card $card): static
    {
        if (!$this->cards->contains($card)) {
            $this->cards->add($card);
        }

        return $this;
    }

    public function removeCard(Card $card): static
    {
        $this->cards->removeElement($card);

        return $this;
    }

    public function __toString(): string
    {
        return sprintf(
            '%s · %d. %s',
            $this->act !== null ? sprintf('Acte %d', $this->act->getNumero()) : 'Sans acte',
            $this->ordre,
            $this->titre ?? '',
        );
    }
}
