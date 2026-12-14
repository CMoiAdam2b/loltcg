<?php

namespace App\Entity;

use App\Repository\PotionRepository;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Validator\Constraints as Assert;

#[ORM\Entity(repositoryClass: PotionRepository::class)]
#[ORM\Table(name: 'potion')]
class Potion
{
    public const EFFECT_HEALTH = 'health';
    public const EFFECT_MANA = 'mana';
    public const EFFECT_SHIELD = 'shield';
    public const EFFECT_DAMAGE = 'damage';

    public const EFFECT_TYPES = [
        self::EFFECT_HEALTH,
        self::EFFECT_MANA,
        self::EFFECT_SHIELD,
        self::EFFECT_DAMAGE,
    ];

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 100)]
    #[Assert\NotBlank]
    #[Assert\Length(max: 100)]
    private ?string $name = null;

    #[ORM\Column(type: 'text', nullable: true)]
    private ?string $description = null;

    #[ORM\Column]
    #[Assert\Positive]
    private int $price = 50;

    #[ORM\Column(length: 20)]
    #[Assert\Choice(choices: self::EFFECT_TYPES)]
    private string $effectType = self::EFFECT_HEALTH;

    #[ORM\Column]
    #[Assert\Range(min: 1, max: 100)]
    private int $effectPercent = 30;

    #[ORM\Column(options: ['default' => true])]
    private bool $active = true;

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getName(): ?string
    {
        return $this->name;
    }

    public function setName(string $name): static
    {
        $this->name = $name;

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

    public function getPrice(): int
    {
        return $this->price;
    }

    public function setPrice(int $price): static
    {
        $this->price = $price;

        return $this;
    }

    public function getEffectType(): string
    {
        return $this->effectType;
    }

    public function setEffectType(string $effectType): static
    {
        $this->effectType = $effectType;

        return $this;
    }

    public function getEffectPercent(): int
    {
        return $this->effectPercent;
    }

    public function setEffectPercent(int $effectPercent): static
    {
        $this->effectPercent = $effectPercent;

        return $this;
    }

    public function isActive(): bool
    {
        return $this->active;
    }

    public function setActive(bool $active): static
    {
        $this->active = $active;

        return $this;
    }

    public function getEffectLabel(): string
    {
        return match ($this->effectType) {
            self::EFFECT_HEALTH => 'Restaure les PV',
            self::EFFECT_MANA => 'Restaure le mana',
            self::EFFECT_SHIELD => 'Ajoute un bouclier',
            self::EFFECT_DAMAGE => 'Inflige des dégâts',
            default => 'Effet inconnu',
        };
    }
}
