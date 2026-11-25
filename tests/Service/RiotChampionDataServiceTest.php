<?php

namespace App\Tests\Service;

use App\Entity\Card;
use App\Repository\CardRepository;
use App\Repository\GameSettingsRepository;
use App\Service\RiotChampionDataService;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

final class RiotChampionDataServiceTest extends TestCase
{
    public function testItMapsRiotManaAndRankOneQAndRCostsToTheCard(): void
    {
        $service = new RiotChampionDataService(
            new MockHttpClient([new MockResponse('{}')]),
            $this->createStub(CardRepository::class),
            $this->createStub(EntityManagerInterface::class),
            $this->createGameSettingsRepository(),
            '16.23.1',
        );
        $card = new Card();

        $service->applyToCard($card, [
            'name' => 'Ahri',
            'partype' => 'Mana',
            'stats' => ['mp' => 418],
            'spells' => [
                ['name' => 'Orbe d\'illusion', 'description' => 'Une orbe.', 'cost' => ['55', '65']],
                [],
                [],
                ['name' => 'Charme spirituel', 'description' => 'Un charme.', 'cost' => [100, 75, 50]],
            ],
        ]);

        self::assertSame(418, $card->getMana());
        self::assertSame('Mana', $card->getManaResource());
        self::assertSame('Orbe d\'illusion', $card->getBasicSkillName());
        self::assertSame(55, $card->getBasicSkillCost());
        self::assertSame('Une orbe.', $card->getBasicSkillDescription());
        self::assertSame('Charme spirituel', $card->getUltimateName());
        self::assertSame(100, $card->getUltimateCost());
        self::assertSame('Un charme.', $card->getUltimateDescription());
    }

    public function testItAssignsGameManaCostsWhenRiotReportsNoResourceCost(): void
    {
        $service = new RiotChampionDataService(
            new MockHttpClient([new MockResponse('{}')]),
            $this->createStub(CardRepository::class),
            $this->createStub(EntityManagerInterface::class),
            $this->createGameSettingsRepository(),
            '16.23.1',
        );
        $card = new Card();

        $service->applyToCard($card, [
            'name' => 'Aatrox',
            'partype' => 'Puits de sang',
            'stats' => ['mp' => 0],
            'spells' => [
                ['name' => 'Épée des Darkin', 'cost' => [0]],
                [],
                [],
                ['name' => 'Fossoyeur des mondes', 'cost' => [0]],
            ],
        ]);

        self::assertSame(20, $card->getBasicSkillCost());
        self::assertSame(50, $card->getUltimateCost());
    }

    private function createGameSettingsRepository(): GameSettingsRepository
    {
        $repository = $this->createStub(GameSettingsRepository::class);
        $repository->method('getCurrent')->willReturn(new \App\Entity\GameSettings());

        return $repository;
    }
}
