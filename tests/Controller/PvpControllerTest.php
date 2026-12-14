<?php

namespace App\Tests\Controller;

use App\Entity\Card;
use App\Entity\Deck;
use App\Entity\GameSettings;
use App\Entity\PvpMatch;
use App\Entity\Rarity;
use App\Entity\Region;
use App\Entity\User;
use App\Entity\UserCard;
use App\Service\PvpBattleService;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\SchemaTool;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

final class PvpControllerTest extends WebTestCase
{
    private const VICTORY_REWARD = 40;
    private const DEFEAT_REWARD = 10;

    private KernelBrowser $client;
    private EntityManagerInterface $entityManager;
    private Region $region;
    private Rarity $rarity;

    protected function setUp(): void
    {
        $this->client = static::createClient();
        $this->client->disableReboot();
        $this->entityManager = self::getContainer()->get(EntityManagerInterface::class);
        $this->entityManager->getConfiguration()->setUseSchemaEditorApi(true);
        (new SchemaTool($this->entityManager))
            ->createSchema($this->entityManager->getMetadataFactory()->getAllMetadata());

        $settings = (new GameSettings())
            ->setPvpVictoryReward(self::VICTORY_REWARD)
            ->setPvpDefeatReward(self::DEFEAT_REWARD);
        $this->region = (new Region())->setNom('Test')->setSlug('test')->setCouleurHex('#123456');
        $this->rarity = (new Rarity())->setNom('Commune')->setOrdre(1)->setTauxDrop(100)->setCouleurHex('#123456');

        $this->entityManager->persist($settings);
        $this->entityManager->persist($this->region);
        $this->entityManager->persist($this->rarity);
        $this->entityManager->flush();
    }

    public function testSecondPlayerJoinsPrivateMatchWithInviteCode(): void
    {
        [$alice, $aliceDeck] = $this->createPlayer('alice', attack: 100, health: 100);
        [$bob, $bobDeck] = $this->createPlayer('bob', attack: 100, health: 100);

        $this->createRoomOverHttp($alice, $aliceDeck);
        $this->entityManager->clear();
        $waiting = $this->entityManager->getRepository(PvpMatch::class)->findOneBy(['player1' => $alice->getId()]);
        self::assertNotNull($waiting);
        self::assertSame('waiting', $waiting->getStatus());
        self::assertNull($waiting->getPlayer2());
        self::assertMatchesRegularExpression('/\A[A-HJ-NP-Z2-9]{8}\z/', $waiting->getInviteCode());

        $this->joinRoomOverHttp($bob, $bobDeck, strtolower($waiting->getInviteCode()));
        $this->entityManager->clear();
        $match = $this->entityManager->find(PvpMatch::class, $waiting->getId());

        self::assertSame('ongoing', $match->getStatus());
        self::assertSame($bob->getId(), $match->getPlayer2()?->getId());
        self::assertSame($bobDeck->getId(), $match->getDeck2()?->getId());
        self::assertContains($match->getCurrentTurnUserId(), [$alice->getId(), $bob->getId()]);
        self::assertNotNull($match->getState());
        self::assertSame(1, $this->entityManager->getRepository(PvpMatch::class)->count([]));
    }

    public function testWaitingPrivateRoomHasNoProgressBarAndCancellationShowsDeletionFlash(): void
    {
        [$alice, $aliceDeck] = $this->createPlayer('alice', attack: 100, health: 100);
        $this->createRoomOverHttp($alice, $aliceDeck);

        $crawler = $this->client->request('GET', '/pvp');
        self::assertResponseIsSuccessful();
        self::assertSame(0, $crawler->filter('#pvp-waiting-bar')->count());

        $form = $crawler->filter('form[action*="/cancel"]')->form();
        $this->client->submit($form);
        self::assertResponseRedirects('/pvp');

        $crawler = $this->client->followRedirect();
        self::assertStringContainsString('Partie supprimée.', $crawler->text());
    }

    public function testPlayerCannotActOutsideTheirTurn(): void
    {
        [$alice, $aliceDeck] = $this->createPlayer('alice', attack: 100, health: 100);
        [$bob, $bobDeck] = $this->createPlayer('bob', attack: 100, health: 100);
        $matchId = $this->createOngoingMatch($alice, $aliceDeck, $bob, $bobDeck);

        $match = $this->entityManager->find(PvpMatch::class, $matchId);
        $currentId = $match->getCurrentTurnUserId();
        $idle = $currentId === $alice->getId() ? $bob : $alice;
        $stateBefore = $match->getState();

        $this->actAs($idle, $matchId, 'attack');

        self::assertTrue($this->client->getResponse()->isClientError());
        $this->entityManager->clear();
        $match = $this->entityManager->find(PvpMatch::class, $matchId);
        self::assertSame($currentId, $match->getCurrentTurnUserId());
        self::assertSame($stateBefore, $match->getState());
    }

    public function testOutsiderCannotReadOrPlayTheMatch(): void
    {
        [$alice, $aliceDeck] = $this->createPlayer('alice', attack: 100, health: 100);
        [$bob, $bobDeck] = $this->createPlayer('bob', attack: 100, health: 100);
        [$eve] = $this->createPlayer('eve', attack: 100, health: 100);
        $matchId = $this->createOngoingMatch($alice, $aliceDeck, $bob, $bobDeck);

        $this->client->loginUser($eve);
        $this->client->request('GET', '/pvp/match/' . $matchId . '/state');

        self::assertTrue($this->client->getResponse()->isClientError());
    }

    public function testFullTurnPassesTheHandToTheOpponent(): void
    {
        [$alice, $aliceDeck] = $this->createPlayer('alice', attack: 100, health: 1000);
        [$bob, $bobDeck] = $this->createPlayer('bob', attack: 100, health: 1000);
        $matchId = $this->createOngoingMatch($alice, $aliceDeck, $bob, $bobDeck);

        $match = $this->entityManager->find(PvpMatch::class, $matchId);
        $actor = $match->getCurrentTurnUserId() === $alice->getId() ? $alice : $bob;
        $other = $actor === $alice ? $bob : $alice;

        $this->actAs($actor, $matchId, 'attack');

        self::assertResponseIsSuccessful();
        $response = json_decode($this->client->getResponse()->getContent(), true);
        self::assertIsArray($response);
        self::assertArrayNotHasKey('error', $response);

        $this->entityManager->clear();
        $match = $this->entityManager->find(PvpMatch::class, $matchId);
        self::assertSame('ongoing', $match->getStatus());
        self::assertSame($other->getId(), $match->getCurrentTurnUserId());
        self::assertNotSame([], $match->getState()['log'] ?? []);
    }

    public function testVictoryEndsTheMatchAndCreditsRewardsOnlyOnce(): void
    {
        [$alice, $aliceDeck] = $this->createPlayer('alice', attack: 10000, health: 10000);
        [$bob, $bobDeck] = $this->createPlayer('bob', attack: 1, health: 1);
        $matchId = $this->createOngoingMatch($alice, $aliceDeck, $bob, $bobDeck);

        for ($i = 0; $i < 12; $i++) {
            $this->entityManager->clear();
            $match = $this->entityManager->find(PvpMatch::class, $matchId);
            if ($match->getStatus() !== 'ongoing') {
                break;
            }

            $actor = $match->getCurrentTurnUserId() === $alice->getId() ? $alice : $bob;
            $this->actAs($actor, $matchId, 'attack');
            self::assertResponseIsSuccessful();
        }

        $this->entityManager->clear();
        $match = $this->entityManager->find(PvpMatch::class, $matchId);
        self::assertSame('finished', $match->getStatus());
        self::assertSame($alice->getId(), $match->getWinner()?->getId());

        $persistedAlice = $this->entityManager->find(User::class, $alice->getId());
        $persistedBob = $this->entityManager->find(User::class, $bob->getId());
        self::assertSame(200 + self::VICTORY_REWARD, $persistedAlice->getPieces());
        self::assertSame(200 + self::DEFEAT_REWARD, $persistedBob->getPieces());

        $this->actAs($alice, $matchId, 'attack');
        self::assertTrue($this->client->getResponse()->isClientError());
        $this->entityManager->clear();
        self::assertSame(
            200 + self::VICTORY_REWARD,
            $this->entityManager->find(User::class, $alice->getId())->getPieces(),
        );
    }

    private function createRoomOverHttp(User $user, Deck $deck): void
    {
        $this->client->loginUser($user);
        $crawler = $this->client->request('GET', '/pvp');
        self::assertResponseIsSuccessful();

        $form = $crawler->filter('form[action="/pvp/room/create"]')->form();
        $form['deck']->select((string) $deck->getId());
        $this->client->submit($form);

        self::assertTrue($this->client->getResponse()->isRedirection());
    }

    private function joinRoomOverHttp(User $user, Deck $deck, string $inviteCode): void
    {
        $this->client->loginUser($user);
        $crawler = $this->client->request('GET', '/pvp');
        self::assertResponseIsSuccessful();

        $form = $crawler->filter('form[action="/pvp/room/join"]')->form();
        $form['code'] = $inviteCode;
        $form['deck']->select((string) $deck->getId());
        $this->client->submit($form);

        self::assertTrue($this->client->getResponse()->isRedirection());
    }

    private function createOngoingMatch(User $player1, Deck $deck1, User $player2, Deck $deck2): int
    {
        $service = self::getContainer()->get(PvpBattleService::class);
        $waiting = $service->createRoom($player1, $deck1);
        $match = $service->joinRoom($player2, $deck2, $waiting->getInviteCode());

        self::assertSame('ongoing', $match->getStatus());

        return (int) $match->getId();
    }

    /**
     * Se connecte, récupère le jeton CSRF affiché par l'arène puis envoie l'action.
     */
    private function actAs(User $user, int $matchId, string $action): void
    {
        $this->client->loginUser($user);
        $crawler = $this->client->request('GET', '/pvp/match/' . $matchId);
        self::assertResponseIsSuccessful();
        $token = $crawler->filter('#pvp-arena')->attr('data-csrf');

        $this->client->request(
            'POST',
            '/pvp/match/' . $matchId . '/action',
            server: [
                'HTTP_X_CSRF_TOKEN' => $token,
                'CONTENT_TYPE' => 'application/json',
                'HTTP_ACCEPT' => 'application/json',
            ],
            content: json_encode(['action' => $action], JSON_THROW_ON_ERROR),
        );
    }

    /**
     * @return array{User, Deck}
     */
    private function createPlayer(string $name, int $attack, int $health): array
    {
        $user = (new User())
            ->setEmail($name . '@example.com')
            ->setUsername(ucfirst($name))
            ->setPassword('not-a-real-password')
            ->setPieces(200);
        $deck = (new Deck())->setNom('Deck de ' . $name)->setUser($user);

        $this->entityManager->persist($user);

        for ($index = 0; $index < 4; $index++) {
            $card = (new Card())
                ->setNom(sprintf('Champion %s %d', $name, $index))
                ->setImage('https://example.com/' . $name . '.png')
                ->setAttaque($attack)
                ->setPv($health)
                ->setRegion($this->region)
                ->setRarity($this->rarity);
            $userCard = (new UserCard())->setUser($user)->setCard($card)->setQuantite(1);

            $deck->addCard($card);
            $this->entityManager->persist($card);
            $this->entityManager->persist($userCard);
        }

        $this->entityManager->persist($deck);
        $this->entityManager->flush();

        return [$user, $deck];
    }
}
