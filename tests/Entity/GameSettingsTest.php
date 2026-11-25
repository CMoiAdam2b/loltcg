<?php

namespace App\Tests\Entity;

use App\Entity\GameSettings;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Validator\Validation;

final class GameSettingsTest extends TestCase
{
    public function testDamageVarianceMinimumCannotExceedMaximum(): void
    {
        $settings = (new GameSettings())
            ->setDamageVarianceMinPercent(120)
            ->setDamageVarianceMaxPercent(110);
        $validator = Validation::createValidatorBuilder()
            ->enableAttributeMapping()
            ->getValidator();

        self::assertCount(1, $validator->validate($settings));
    }
}
