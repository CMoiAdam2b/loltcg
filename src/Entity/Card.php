<?php

namespace App\Entity;

use App\Repository\CardRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Validator\Constraints as Assert;

#[ORM\Entity(repositoryClass: CardRepository::class)]
class Card
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 100)]
    #[Assert\NotBlank]
    #[Assert\Length(max: 100)]
    private ?string $nom = null;

    #[ORM\Column(length: 150, nullable: true)]
    #[Assert\Length(max: 150)]
    private ?string $titre = null;

    #[ORM\Column(length: 255)]
    #[Assert\NotBlank]
    #[Assert\Length(max: 255)]
    private ?string $image = null;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $description = null;

    #[ORM\Column(nullable: true)]
    #[Assert\Range(min: 0, max: 10000)]
    private ?int $attaque = null;

    #[ORM\Column(nullable: true)]
    #[Assert\Range(min: 0, max: 10000)]
    private ?int $pv = null;

    #[ORM\Column(options: ['default' => 0])]
    #[Assert\PositiveOrZero]
    private int $mana = 0;

    #[ORM\Column(length: 50, options: ['default' => 'Mana'])]
    private string $manaResource = 'Mana';

    #[ORM\Column(length: 100, options: ['default' => 'Compétence Q'])]
    private string $basicSkillName = 'Compétence Q';

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $basicSkillDescription = null;

    #[ORM\Column(options: ['default' => 0])]
    #[Assert\PositiveOrZero]
    private int $basicSkillCost = 0;

    #[ORM\Column(length: 100, options: ['default' => 'Ultime'])]
    private string $ultimateName = 'Ultime';

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $ultimateDescription = null;

    #[ORM\Column(options: ['default' => 0])]
    #[Assert\PositiveOrZero]
    private int $ultimateCost = 0;

    #[ORM\ManyToOne(inversedBy: 'cards')]
    #[ORM\JoinColumn(nullable: false)]
    #[Assert\NotNull(message: 'La région est obligatoire.')]
    private ?Region $region = null;

    #[ORM\ManyToOne(inversedBy: 'cards')]
    #[ORM\JoinColumn(nullable: false)]
    #[Assert\NotNull(message: 'La rareté est obligatoire.')]
    private ?Rarity $rarity = null;

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getNom(): ?string
    {
        return $this->nom;
    }

    public function setNom(string $nom): static
    {
        $this->nom = $nom;

        return $this;
    }

    public function getTitre(): ?string
    {
        return $this->titre;
    }

    public function setTitre(?string $titre): static
    {
        $this->titre = $titre;

        return $this;
    }

    public function getImage(): ?string
    {
        return $this->image;
    }

    public function setImage(string $image): static
    {
        $this->image = $image;

        return $this;
    }

    public function getDescription(): ?string
    {
        return $this->description;
    }

    public function setDescription(?string $description): static
    {
        $this->description = $description;

        return $this;
    }

    public function getAttaque(): ?int
    {
        return $this->attaque;
    }

    public function setAttaque(?int $attaque): static
    {
        $this->attaque = $attaque;

        return $this;
    }

    public function getPv(): ?int
    {
        return $this->pv;
    }

    public function setPv(?int $pv): static
    {
        $this->pv = $pv;

        return $this;
    }

    public function getMana(): int
    {
        return $this->mana;
    }

    public function setMana(int $mana): static
    {
        $this->mana = $mana;

        return $this;
    }

    public function getManaResource(): string
    {
        return $this->manaResource;
    }

    public function setManaResource(string $manaResource): static
    {
        $this->manaResource = $manaResource;

        return $this;
    }

    public function getBasicSkillName(): string
    {
        return $this->basicSkillName;
    }

    public function setBasicSkillName(string $basicSkillName): static
    {
        $this->basicSkillName = $basicSkillName;

        return $this;
    }

    public function getBasicSkillDescription(): ?string
    {
        return $this->basicSkillDescription;
    }

    public function setBasicSkillDescription(?string $basicSkillDescription): static
    {
        $this->basicSkillDescription = $basicSkillDescription;

        return $this;
    }

    public function getBasicSkillCost(): int
    {
        return $this->basicSkillCost;
    }

    public function setBasicSkillCost(int $basicSkillCost): static
    {
        $this->basicSkillCost = $basicSkillCost;

        return $this;
    }

    public function getUltimateName(): string
    {
        return $this->ultimateName;
    }

    public function setUltimateName(string $ultimateName): static
    {
        $this->ultimateName = $ultimateName;

        return $this;
    }

    public function getUltimateDescription(): ?string
    {
        return $this->ultimateDescription;
    }

    public function setUltimateDescription(?string $ultimateDescription): static
    {
        $this->ultimateDescription = $ultimateDescription;

        return $this;
    }

    public function getUltimateCost(): int
    {
        return $this->ultimateCost;
    }

    public function setUltimateCost(int $ultimateCost): static
    {
        $this->ultimateCost = $ultimateCost;

        return $this;
    }

    public function getRegion(): ?Region
    {
        return $this->region;
    }

    public function setRegion(?Region $region): static
    {
        $this->region = $region;

        return $this;
    }

    public function getRarity(): ?Rarity
    {
        return $this->rarity;
    }

    public function setRarity(?Rarity $rarity): static
    {
        $this->rarity = $rarity;

        return $this;
    }

    public function __toString(): string
    {
        return sprintf('%s (%s — %s)', $this->nom, $this->rarity?->getNom() ?? '', $this->region?->getNom() ?? '');
    }
}
