<?php

namespace App\Tests\Controller;

use App\Entity\BattleMatch;
use App\Entity\Card;
use App\Entity\Deck;
use App\Entity\GameSettings;
use App\Entity\Rarity;
use App\Entity\Region;
use App\Entity\StoryAct;
use App\Entity\StoryStage;
use App\Entity\User;
use App\Entity\UserStoryProgress;
use App\Tests\StoryTestDataTrait;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\SchemaTool;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

final class StoryControllerTest extends WebTestCase
{
    use StoryTestDataTrait;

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
        $this->entityManager->persist(new GameSettings());

        $this->region = (new Region())->setNom('Test')->setSlug('test')->setCouleurHex('#123456');
        $this->rarity = (new Rarity())->setNom('Commune')->setOrdre(1)->setTauxDrop(100)->setCouleurHex('#123456');
        $this->entityManager->persist($this->region);
        $this->entityManager->persist($this->rarity);
        $this->entityManager->flush();
    }

    public function testStoryPageShowsSequentialLocking(): void
    {
        [$user, , $stage1, $stage2] = $this->createStoryContent();
        $this->client->loginUser($user);

        $crawler = $this->client->request('GET', '/story');

        self::assertResponseIsSuccessful();
        self::assertCount(1, $crawler->filter(sprintf('[data-stage-id="%d"][data-stage-status="available"]', $stage1->getId())));
        self::assertCount(1, $crawler->filter(sprintf('[data-stage-id="%d"][data-stage-status="locked"]', $stage2->getId())));
        self::assertCount(1, $crawler->filter(sprintf('form[action="/story/stage/%d/start"]', $stage1->getId())));
        self::assertCount(0, $crawler->filter(sprintf('form[action="/story/stage/%d/start"]', $stage2->getId())));
    }

    public function testStoryRequiresAuthentication(): void
    {
        $this->client->request('GET', '/story');

        self::assertResponseRedirects('/login');
    }

    public function testFirstVictoryThenReplayAwardDifferentRewardsAndUnlockNextStage(): void
    {
        [$user, $deck, $stage1, $stage2] = $this->createStoryContent();
        $userId = $user->getId();
        $this->client->loginUser($user);

        $this->startStage($stage1, $deck);
        $response = $this->playUntilEnd();

        self::assertSame('victory', $response['status']);
        self::assertSame($stage1->getId(), $response['storyStageId']);
        self::assertSame(100, $response['reward']);
        self::assertSame(300, $response['playerPieces']);

        // L'étape 2 est désormais disponible, l'étape 1 est terminée.
        $crawler = $this->client->request('GET', '/story');
        self::assertCount(1, $crawler->filter(sprintf('[data-stage-id="%d"][data-stage-status="completed"]', $stage1->getId())));
        self::assertCount(1, $crawler->filter(sprintf('[data-stage-id="%d"][data-stage-status="available"]', $stage2->getId())));

        // Rejouer l'étape 1 : récompense de replay.
        $this->startStage($stage1, $deck);
        $response = $this->playUntilEnd();

        self::assertSame('victory', $response['status']);
        self::assertSame(20, $response['reward']);
        self::assertSame(320, $response['playerPieces']);

        $this->entityManager->clear();
        $persistedUser = $this->entityManager->find(User::class, $userId);
        self::assertSame(320, $persistedUser?->getPieces());

        $progress = $this->entityManager->getRepository(UserStoryProgress::class)->findOneBy([
            'user' => $userId,
            'stage' => $stage1->getId(),
        ]);
        self::assertSame(2, $progress?->getVictoriesCount());
        self::assertCount(2, $this->entityManager->getRepository(BattleMatch::class)->findBy([
            'storyStage' => $stage1->getId(),
        ]));
    }

    public function testStartingStoryBattleWithAnotherPlayersDeckIsRejected(): void
    {
        [$user, , $stage1] = $this->createStoryContent();
        $otherUser = (new User())
            ->setEmail('other@example.com')
            ->setUsername('OtherPlayer')
            ->setPassword('not-a-real-password');
        $otherDeck = (new Deck())->setNom('Deck étranger')->setUser($otherUser);
        for ($index = 0; $index < 4; $index++) {
            $otherDeck->addCard($this->createCard('Autre ' . $index, 10, 10));
        }
        $this->entityManager->persist($otherUser);
        $this->entityManager->persist($otherDeck);
        $this->entityManager->flush();
        $this->client->loginUser($user);

        $crawler = $this->client->request('GET', '/story');
        $token = $crawler
            ->filter(sprintf('form[action="/story/stage/%d/start"] input[name="_token"]', $stage1->getId()))
            ->attr('value');
        $this->client->request('POST', '/story/stage/' . $stage1->getId() . '/start', [
            '_token' => $token,
            'deck' => (string) $otherDeck->getId(),
        ]);

        self::assertResponseRedirects('/story');
        self::assertCount(0, $this->entityManager->getRepository(BattleMatch::class)->findAll());
    }

    public function testInvalidCsrfTokenDoesNotStartStoryBattle(): void
    {
        [$user, $deck, $stage1] = $this->createStoryContent();
        $this->client->loginUser($user);

        $this->client->request('POST', '/story/stage/' . $stage1->getId() . '/start', [
            '_token' => 'invalid',
            'deck' => (string) $deck->getId(),
        ]);

        self::assertResponseRedirects('/story');
        self::assertCount(0, $this->entityManager->getRepository(BattleMatch::class)->findAll());
    }

    private function startStage(StoryStage $stage, Deck $deck): void
    {
        $crawler = $this->client->request('GET', '/story');
        $token = $crawler
            ->filter(sprintf('form[action="/story/stage/%d/start"] input[name="_token"]', $stage->getId()))
            ->attr('value');

        $this->client->request('POST', '/story/stage/' . $stage->getId() . '/start', [
            '_token' => $token,
            'deck' => (string) $deck->getId(),
        ]);

        self::assertResponseRedirects('/battle/arena');
    }

    /**
     * @return array<string, mixed>
     */
    private function playUntilEnd(): array
    {
        $crawler = $this->client->request('GET', '/battle/arena');
        self::assertResponseIsSuccessful();
        $actionToken = $crawler->filter('#battle-arena')->attr('data-csrf');

        $response = [];
        for ($turn = 0; $turn < 10; $turn++) {
            $this->client->request(
                'POST',
                '/battle/action',
                server: ['HTTP_X_CSRF_TOKEN' => $actionToken, 'CONTENT_TYPE' => 'application/json'],
                content: json_encode(['action' => 'attack'], JSON_THROW_ON_ERROR),
            );
            $response = json_decode($this->client->getResponse()->getContent(), true);
            if (($response['status'] ?? null) !== 'ongoing') {
                break;
            }
        }

        return $response;
    }

    /**
     * @return array{User, Deck, StoryStage, StoryStage}
     */
    private function createStoryContent(): array
    {
        $user = (new User())
            ->setEmail('story@example.com')
            ->setUsername('StoryPlayer')
            ->setPassword('not-a-real-password')
            ->setPieces(200);
        $deck = (new Deck())->setNom('Mon équipe')->setUser($user);
        for ($index = 0; $index < 4; $index++) {
            $deck->addCard($this->createCard('Champion joueur ' . $index, 10000, 10000));
        }

        $act = $this->buildStoryAct(1, 'L’Aube', 'Il y a des millénaires', 1);
        $stage1 = $this->createStage($act, 1, 'Facile', 100, 20);
        $stage2 = $this->createStage($act, 2, 'Normal', 150, 30);

        foreach ([$user, $deck, $act, $stage1, $stage2] as $entity) {
            $this->entityManager->persist($entity);
        }
        $this->entityManager->flush();

        return [$user, $deck, $stage1, $stage2];
    }

    private function createStage(StoryAct $act, int $ordre, string $difficulte, int $firstWin, int $replay): StoryStage
    {
        $stage = $this->buildStoryStage($act, $ordre, 'Étape ' . $ordre, $difficulte, $firstWin, $replay)
            ->setLoreIntro('Introduction narrative');

        for ($index = 0; $index < 4; $index++) {
            $stage->addCard($this->createCard(sprintf('Adversaire %d-%d', $ordre, $index), 1, 1));
        }

        return $stage;
    }

    private function createCard(string $name, int $attack, int $health): Card
    {
        $card = (new Card())
            ->setNom($name)
            ->setImage('https://example.com/champion.png')
            ->setAttaque($attack)
            ->setPv($health)
            ->setRegion($this->region)
            ->setRarity($this->rarity);
        $this->entityManager->persist($card);

        return $card;
    }
}
