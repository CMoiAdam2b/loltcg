<?php

namespace App\Dto;

use Symfony\Component\Validator\Constraints as Assert;

final readonly class PvpActionPayload
{
    public const ACTIONS = ['attack', 'skill', 'ultimate', 'switch', 'use_potion'];

    public function __construct(
        #[Assert\NotBlank(message: 'Action manquante.')]
        #[Assert\Choice(choices: self::ACTIONS, message: 'Action inconnue.')]
        public string $action = '',

        #[Assert\Range(min: 0, max: 3, notInRangeMessage: 'Cible invalide.')]
        public ?int $targetIndex = null,

        #[Assert\Positive(message: 'Potion invalide.')]
        public ?int $potionId = null,
    ) {}
}
