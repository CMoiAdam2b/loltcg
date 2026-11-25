<?php

namespace App\Tests\Service;

use App\Entity\BotDeck;
use App\Entity\Card;
use App\Entity\Deck;
use App\Entity\GameSettings;
use App\Entity\Potion;
use App\Entity\Rarity;
use App\Entity\Region;
use App\Repository\CardRepository;
use App\Repository\GameSettingsRepository;
use App\Service\BattleService;
use PHPUnit\Framework\TestCase;

final class BattleServiceTest extends TestCase
{
    public function testQSkillUsesRiotManaCostAndDealsIncreasedDamage(): void
    {
        [$service, $deck, $botDeck] = $this->createBattle();
        $state = $service->createBattleState($deck, botDeck: $botDeck);
        $baseAttack = $state['player']['team'][0]['atk'];

        $state = $service->executePlayerAction($state, 'skill');

        self::assertSame(80, $state['player']['team'][0]['mana']);
        self::assertGreaterThan($baseAttack, $state['lastEvents'][0]['damage']);
        self::assertSame('Q de test', $state['player']['team'][0]['basicSkill']['name']);
    }

    public function testCombatUsesConfiguredSkillDamagePercent(): void
    {
        $settings = (new GameSettings())->setBasicSkillDamagePercent(300);
        [$service, $deck, $botDeck] = $this->createBattle($settings);
        $state = $service->createBattleState($deck, botDeck: $botDeck);
        $baseAttack = $state['player']['team'][0]['atk'];

        $state = $service->executePlayerAction($state, 'skill');

        self::assertGreaterThan($baseAttack * 2, $state['lastEvents'][0]['damage']);
    }

    public function testSkillCannotBeCastWithoutEnoughMana(): void
    {
        [$service, $deck, $botDeck] = $this->createBattle();
        $state = $service->createBattleState($deck, botDeck: $botDeck);
        $state['player']['team'][0]['mana'] = 5;

        $this->expectException(\InvalidArgumentException::class);
        $service->executePlayerAction($state, 'skill');
    }

    public function testUltimateCostsRiotManaAndDealsMoreDamageThanTheBasicSkill(): void
    {
        [$service, $deck, $botDeck] = $this->createBattle();
        $state = $service->createBattleState($deck, botDeck: $botDeck);
        $baseAttack = $state['player']['team'][0]['atk'];

        $state = $service->executePlayerAction($state, 'ultimate');

        self::assertSame(50, $state['player']['team'][0]['mana']);
        self::assertGreaterThan((int) round($baseAttack * 1.5), $state['lastEvents'][0]['damage']);
        self::assertSame(3, $state['player']['team'][0]['ultimateCooldownRemaining']);
    }

    public function testUltimateCooldownAdvancesOnlyOnThatChampionsTurns(): void
    {
        $settings = (new GameSettings())
            ->setBotUltimateChancePercent(0)
            ->setBotSkillChancePercent(0);
        [$service, $deck, $botDeck] = $this->createBattle($settings);
        $state = $service->createBattleState($deck, botDeck: $botDeck);

        $state = $service->executePlayerAction($state, 'ultimate');
        self::assertSame(3, $state['player']['team'][0]['ultimateCooldownRemaining']);

        $state = $service->executePlayerAction($state, 'switch', 1);
        $state = $service->executePlayerAction($state, 'ultimate');
        self::assertTrue($state['lastEvents'][0]['isUlt']);
        self::assertSame(3, $state['player']['team'][0]['ultimateCooldownRemaining']);
        self::assertSame(3, $state['player']['team'][1]['ultimateCooldownRemaining']);

        $state = $service->executePlayerAction($state, 'attack');
        $state = $service->executePlayerAction($state, 'attack');
        self::assertSame(1, $state['player']['team'][1]['ultimateCooldownRemaining']);

        $state = $service->executePlayerAction($state, 'switch', 0);
        $state['player']['team'][0]['mana'] = 100;
        self::assertSame(3, $state['player']['team'][0]['ultimateCooldownRemaining']);

        try {
            $service->executePlayerAction($state, 'ultimate');
            self::fail('L’ultime doit rester en recharge pendant les tours joués avec un autre champion.');
        } catch (\InvalidArgumentException $exception) {
            self::assertSame(
                'Ultime en recharge pendant encore 3 tour(s) avec ce champion.',
                $exception->getMessage(),
            );
        }
    }

    public function testUltimateBecomesAvailableAfterThreeTurnsWithTheSameChampion(): void
    {
        $settings = (new GameSettings())
            ->setBotUltimateChancePercent(0)
            ->setBotSkillChancePercent(0);
        [$service, $deck, $botDeck] = $this->createBattle($settings);
        $state = $service->createBattleState($deck, botDeck: $botDeck);

        $state = $service->executePlayerAction($state, 'ultimate');
        foreach ([2, 1, 0] as $expectedCooldown) {
            $state = $service->executePlayerAction($state, 'attack');
            self::assertSame($expectedCooldown, $state['player']['team'][0]['ultimateCooldownRemaining']);
        }

        $state = $service->executePlayerAction($state, 'ultimate');

        self::assertTrue($state['lastEvents'][0]['isUlt']);
        self::assertSame(3, $state['player']['team'][0]['ultimateCooldownRemaining']);
    }

    public function testBotDoesNotUseUltimateWhileItIsOnCooldown(): void
    {
        $settings = (new GameSettings())
            ->setBotUltimateChancePercent(100)
            ->setBotSkillChancePercent(0);
        [$service, $deck, $botDeck] = $this->createBattle($settings);
        $state = $service->createBattleState($deck, botDeck: $botDeck);
        $state['bot']['team'][0]['ultimateCooldownRemaining'] = 1;

        $state = $service->executePlayerAction($state, 'attack');

        self::assertFalse($state['lastEvents'][1]['isUlt']);
        self::assertSame(0, $state['bot']['team'][0]['ultimateCooldownRemaining']);
    }

    public function testSwitchingChampionDoesNotTriggerBotActionOrAdvanceTurn(): void
    {
        [$service, $deck, $botDeck] = $this->createBattle();
        $state = $service->createBattleState($deck, botDeck: $botDeck);
        $playerHp = $state['player']['team'][1]['hp'];
        $botHp = $state['bot']['team'][0]['hp'];

        $state = $service->executePlayerAction($state, 'switch', 1);

        self::assertSame(1, $state['turn']);
        self::assertSame(1, $state['player']['activeIndex']);
        self::assertSame($playerHp, $state['player']['team'][1]['hp']);
        self::assertSame($botHp, $state['bot']['team'][0]['hp']);
    }

    public function testManaPotionRestoresConfiguredPercentBeforeTheBotResponds(): void
    {
        [$service, $deck, $botDeck] = $this->createBattle();
        $state = $service->createBattleState($deck, botDeck: $botDeck);
        $state['player']['team'][0]['mana'] = 20;
        $potion = (new Potion())
            ->setName('Potion de mana')
            ->setEffectType(Potion::EFFECT_MANA)
            ->setEffectPercent(20);

        $state = $service->executePlayerAction($state, 'use_potion', potion: $potion);

        self::assertSame(50, $state['player']['team'][0]['mana']);
        self::assertSame(2, $state['turn']);
    }

    public function testShieldPotionAbsorbsIncomingDamage(): void
    {
        [$service, $deck, $botDeck] = $this->createBattle();
        $state = $service->createBattleState($deck, botDeck: $botDeck);
        $potion = (new Potion())
            ->setName('Potion de bouclier')
            ->setEffectType(Potion::EFFECT_SHIELD)
            ->setEffectPercent(25);

        $state = $service->executePlayerAction($state, 'use_potion', potion: $potion);

        self::assertSame(300, $state['player']['team'][0]['hp']);
        self::assertGreaterThan(0, $state['lastEvents'][1]['absorbed']);
        self::assertSame(
            75 - $state['lastEvents'][1]['absorbed'],
            $state['player']['team'][0]['shield'],
        );
    }

    public function testDamagePotionUsesEnemyMaxHealthAndRespectsItsShield(): void
    {
        [$service, $deck, $botDeck] = $this->createBattle();
        $state = $service->createBattleState($deck, botDeck: $botDeck);
        $state['bot']['team'][0]['shield'] = 50;
        $potion = (new Potion())
            ->setName('Potion de dégâts')
            ->setEffectType(Potion::EFFECT_DAMAGE)
            ->setEffectPercent(10);

        $state = $service->executePlayerAction($state, 'use_potion', potion: $potion);

        self::assertSame(2750, $state['bot']['team'][0]['hp']);
        self::assertSame(250, $state['lastEvents'][0]['damage']);
        self::assertSame(50, $state['lastEvents'][0]['absorbed']);
        self::assertSame(0, $state['bot']['team'][0]['shield']);
    }

    /**
     * @return array{BattleService, Deck, BotDeck}
     */
    private function createBattle(?GameSettings $settings = null): array
    {
        $settingsRepository = $this->createStub(GameSettingsRepository::class);
        $settingsRepository->method('getCurrent')->willReturn($settings ?? new GameSettings());
        $service = new BattleService($this->createStub(CardRepository::class), $settingsRepository);
        $region = (new Region())->setNom('Test')->setSlug('test')->setCouleurHex('#123456');
        $rarity = (new Rarity())->setNom('Commune')->setOrdre(1)->setTauxDrop(100)->setCouleurHex('#123456');
        $deck = (new Deck())->setNom('Joueur');
        $botDeck = (new BotDeck())->setNom('Bot')->setDifficulte('Facile')->setEstActif(true);

        for ($index = 0; $index < 4; $index++) {
            $playerCard = $this->createCard($region, $rarity, 100, 100)
                ->setMana(100)
                ->setBasicSkillName('Q de test')
                ->setBasicSkillCost(30)
                ->setUltimateName('R de test')
                ->setUltimateCost(60);
            $botCard = $this->createCard($region, $rarity, 1, 1000)
                ->setMana(100)
                ->setBasicSkillCost(20)
                ->setUltimateCost(40);

            $deck->addCard($playerCard);
            $botDeck->addCard($botCard);
        }

        return [$service, $deck, $botDeck];
    }

    private function createCard(Region $region, Rarity $rarity, int $attack, int $health): Card
    {
        return (new Card())
            ->setNom('Champion test')
            ->setImage('https://example.com/champion.png')
            ->setAttaque($attack)
            ->setPv($health)
            ->setRegion($region)
            ->setRarity($rarity);
    }
}
