<?php

namespace App\Tests\Controller;

use App\Entity\Booster;
use App\Entity\BotDeck;
use App\Entity\Card;
use App\Entity\Deck;
use App\Entity\GameSettings;
use App\Entity\Potion;
use App\Entity\Rarity;
use App\Entity\Region;
use App\Entity\User;
use App\Entity\UserPotion;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\SchemaTool;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

final class GameEconomyControllerTest extends WebTestCase
{
    private KernelBrowser $client;
    private EntityManagerInterface $entityManager;

    protected function setUp(): void
    {
        $this->client = static::createClient();
        $this->client->disableReboot();
        $this->entityManager = self::getContainer()->get(EntityManagerInterface::class);
        $this->entityManager->getConfiguration()->setUseSchemaEditorApi(true);
        (new SchemaTool($this->entityManager))
            ->createSchema($this->entityManager->getMetadataFactory()->getAllMetadata());
        $this->entityManager->persist(new GameSettings());
        $this->entityManager->flush();
    }

    public function testOpeningBoosterThroughHttpChargesOneHundredPieces(): void
    {
        [$user, $booster] = $this->createPlayerAndContent();
        $this->client->loginUser($user);

        $crawler = $this->client->request('GET', '/');
        $csrfToken = $crawler->filter('#open-booster-btn')->attr('data-csrf');

        $this->client->request(
            'POST',
            '/booster/' . $booster->getId() . '/open',
            server: ['HTTP_X_CSRF_TOKEN' => $csrfToken, 'HTTP_ACCEPT' => 'application/json'],
        );

        self::assertResponseIsSuccessful();
        $response = json_decode($this->client->getResponse()->getContent(), true);
        self::assertCount(5, $response['cards']);
        self::assertSame(100, $response['pieces']);
    }

    public function testCombatVictoryAwardsConfiguredPiecesOnlyOnce(): void
    {
        [$user, , $deck, $botDeck] = $this->createPlayerAndContent(withBattleDecks: true);
        $this->client->loginUser($user);

        $crawler = $this->client->request('GET', '/battle/prepare/' . $deck->getId());
        $startToken = $crawler->filter('form input[name="_token"]')->first()->attr('value');
        $this->client->request('POST', '/battle/start/' . $deck->getId(), [
            '_token' => $startToken,
            'bot_deck' => (string) $botDeck->getId(),
            'bot_region' => '',
        ]);
        self::assertResponseRedirects('/battle/arena');

        $crawler = $this->client->request('GET', '/battle/arena');
        $actionToken = $crawler->filter('#battle-arena')->attr('data-csrf');
        $response = [];
        for ($turn = 0; $turn < 4; $turn++) {
            $this->client->request(
                'POST',
                '/battle/action',
                server: ['HTTP_X_CSRF_TOKEN' => $actionToken, 'CONTENT_TYPE' => 'application/json'],
                content: json_encode(['action' => 'attack'], JSON_THROW_ON_ERROR),
            );
            $response = json_decode($this->client->getResponse()->getContent(), true);
        }

        self::assertSame('victory', $response['status']);
        self::assertSame(75, $response['reward']);
        self::assertSame(275, $response['playerPieces']);

        $this->client->request(
            'POST',
            '/battle/action',
            server: ['HTTP_X_CSRF_TOKEN' => $actionToken, 'CONTENT_TYPE' => 'application/json'],
            content: json_encode(['action' => 'attack'], JSON_THROW_ON_ERROR),
        );
        $replayedResponse = json_decode($this->client->getResponse()->getContent(), true);

        self::assertSame(275, $replayedResponse['playerPieces']);

        $persistedUser = $this->entityManager->find(User::class, $user->getId());
        self::assertSame(275, $persistedUser?->getPieces());
    }

    public function testPlayerCanBuyPotionFromTheShopWithPieces(): void
    {
        [$user] = $this->createPlayerAndContent();
        $potion = (new Potion())
            ->setName('Potion de test')
            ->setPrice(50)
            ->setEffectType(Potion::EFFECT_MANA)
            ->setEffectPercent(30);
        $this->entityManager->persist($potion);
        $this->entityManager->flush();
        $this->client->loginUser($user);

        $crawler = $this->client->request('GET', '/shop');
        $token = $crawler
            ->filter(sprintf('form[action="/shop/potion/%d/buy"] input[name="_token"]', $potion->getId()))
            ->attr('value');
        $this->client->request('POST', '/shop/potion/' . $potion->getId() . '/buy', ['_token' => $token]);

        self::assertResponseRedirects('/shop');
        $persistedUser = $this->entityManager->find(User::class, $user->getId());
        self::assertSame(150, $persistedUser?->getPieces());
        $inventoryItem = $this->entityManager->getRepository(UserPotion::class)->findOneBy([
            'user' => $user,
            'potion' => $potion,
        ]);
        self::assertSame(1, $inventoryItem?->getQuantity());
    }

    public function testRegistrationUsesConfiguredStartingPieces(): void
    {
        $settings = $this->entityManager->find(GameSettings::class, GameSettings::ID);
        $settings->setStartingPieces(425);
        $this->entityManager->flush();

        $crawler = $this->client->request('GET', '/register');
        $form = $crawler->selectButton('Créer mon compte')->form([
            'registration_form[email]' => 'new-player@example.com',
            'registration_form[username]' => 'NewPlayer',
            'registration_form[plainPassword]' => 'testing-password-123',
        ]);
        $this->client->submit($form);

        self::assertResponseRedirects('/');
        $this->entityManager->clear();
        $user = $this->entityManager->getRepository(User::class)->findOneBy(['email' => 'new-player@example.com']);
        self::assertSame(425, $user?->getPieces());
    }

    public function testBattlePotionConsumesStoredInventoryAndAnAction(): void
    {
        [$user, , $deck, $botDeck] = $this->createPlayerAndContent(withBattleDecks: true, playerAttack: 1);
        $potion = (new Potion())
            ->setName('Potion de vie')
            ->setPrice(50)
            ->setEffectType(Potion::EFFECT_HEALTH)
            ->setEffectPercent(30);
        $inventoryItem = (new UserPotion())
            ->setUser($user)
            ->setPotion($potion)
            ->setQuantity(1);
        $this->entityManager->persist($potion);
        $this->entityManager->persist($inventoryItem);
        $this->entityManager->flush();
        $inventoryItemId = $inventoryItem->getId();
        $this->client->loginUser($user);

        $crawler = $this->client->request('GET', '/battle/prepare/' . $deck->getId());
        $startToken = $crawler->filter('form input[name="_token"]')->first()->attr('value');
        $this->client->request('POST', '/battle/start/' . $deck->getId(), [
            '_token' => $startToken,
            'bot_deck' => (string) $botDeck->getId(),
            'bot_region' => '',
        ]);
        self::assertResponseRedirects('/battle/arena');

        $crawler = $this->client->request('GET', '/battle/arena');
        $actionToken = $crawler->filter('#battle-arena')->attr('data-csrf');
        $this->client->request(
            'POST',
            '/battle/action',
            server: ['HTTP_X_CSRF_TOKEN' => $actionToken, 'CONTENT_TYPE' => 'application/json'],
            content: json_encode(['action' => 'attack'], JSON_THROW_ON_ERROR),
        );
        self::assertResponseIsSuccessful();

        $this->client->request(
            'POST',
            '/battle/action',
            server: ['HTTP_X_CSRF_TOKEN' => $actionToken, 'CONTENT_TYPE' => 'application/json'],
            content: json_encode(['action' => 'use_potion', 'potionId' => $potion->getId()], JSON_THROW_ON_ERROR),
        );

        self::assertResponseIsSuccessful();
        $response = json_decode($this->client->getResponse()->getContent(), true);
        self::assertSame([], $response['inventory']);
        self::assertSame(3, $response['turn']);
        self::assertLessThanOrEqual(30000, $response['player']['team'][0]['hp']);
        self::assertGreaterThan(29990, $response['player']['team'][0]['hp']);
        self::assertStringContainsString('utilise Potion de vie et récupère', implode(' ', $response['log']));
        $this->entityManager->clear();
        $persistedInventoryItem = $this->entityManager->find(UserPotion::class, $inventoryItemId);
        self::assertSame(0, $persistedInventoryItem?->getQuantity());
    }

    /**
     * @return array{User, Booster|null, Deck|null, BotDeck|null}
     */
    private function createPlayerAndContent(bool $withBattleDecks = false, int $playerAttack = 10000): array
    {
        $region = (new Region())
            ->setNom('Test')
            ->setSlug('test')
            ->setCouleurHex('#123456');
        $rarity = (new Rarity())
            ->setNom('Commune')
            ->setOrdre(1)
            ->setTauxDrop(100)
            ->setCouleurHex('#123456');
        $user = (new User())
            ->setEmail('test@example.com')
            ->setUsername('TestUser')
            ->setPassword('not-a-real-password')
            ->setPieces(200);

        $this->entityManager->persist($region);
        $this->entityManager->persist($rarity);
        $this->entityManager->persist($user);

        $booster = (new Booster())
            ->setNom('Test')
            ->setRegion($region)
            ->setNbCartes(5)
            ->setEstActif(true);
        $this->entityManager->persist($booster);

        $deck = null;
        $botDeck = null;
        if ($withBattleDecks) {
            $deck = (new Deck())
                ->setNom('Mon équipe')
                ->setUser($user);
            $botDeck = (new BotDeck())
                ->setNom('Boss de test')
                ->setDifficulte('Boss')
                ->setEstActif(true);

            for ($index = 0; $index < 4; $index++) {
                $playerCard = (new Card())
                    ->setNom('Champion joueur ' . $index)
                    ->setImage('https://example.com/player.png')
                    ->setAttaque($playerAttack)
                    ->setPv(10000)
                    ->setRegion($region)
                    ->setRarity($rarity);
                $botCard = (new Card())
                    ->setNom('Champion bot ' . $index)
                    ->setImage('https://example.com/bot.png')
                    ->setAttaque(1)
                    ->setPv(1)
                    ->setRegion($region)
                    ->setRarity($rarity);

                $deck->addCard($playerCard);
                $botDeck->addCard($botCard);
                $this->entityManager->persist($playerCard);
                $this->entityManager->persist($botCard);
            }

            $this->entityManager->persist($deck);
            $this->entityManager->persist($botDeck);
        } else {
            $card = (new Card())
                ->setNom('Champion booster')
                ->setImage('https://example.com/card.png')
                ->setRegion($region)
                ->setRarity($rarity);
            $this->entityManager->persist($card);
        }

        $this->entityManager->flush();

        return [$user, $booster, $deck, $botDeck];
    }
}
