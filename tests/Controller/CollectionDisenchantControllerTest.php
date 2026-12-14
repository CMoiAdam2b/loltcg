<?php

namespace App\Tests\Controller;

use App\Entity\Card;
use App\Entity\GameSettings;
use App\Entity\Rarity;
use App\Entity\Region;
use App\Entity\User;
use App\Entity\UserCard;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\SchemaTool;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

final class CollectionDisenchantControllerTest extends WebTestCase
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

    public function testDisenchantingADuplicateCreditsRarityValueAndKeepsTheRest(): void
    {
        [$user, $card, $userCard] = $this->createPlayerWithCard(quantity: 3);
        $userCardId = $userCard->getId();
        $this->client->loginUser($user);

        $crawler = $this->client->request('GET', '/collection');
        self::assertResponseIsSuccessful();
        $form = $crawler->filter($this->formSelector($card));
        self::assertCount(1, $form);
        self::assertStringContainsString('Recycler (+25 pièces)', $form->filter('button')->text());
        $token = $form->filter('input[name="_token"]')->attr('value');

        $this->client->request('POST', $this->disenchantUrl($card), ['_token' => $token]);

        self::assertResponseRedirects('/collection');
        $this->client->followRedirect();
        self::assertSelectorTextContains('[role="alert"]', '+25 pièces');

        self::assertSame(2, $this->quantityInDatabase($userCardId));
        self::assertSame(225, $this->piecesInDatabase($user->getId()));
    }

    public function testDisenchantingWithJsonAcceptReturnsNewBalanceAndQuantity(): void
    {
        [$user, $card, $userCard] = $this->createPlayerWithCard(quantity: 2);
        $userCardId = $userCard->getId();
        $this->client->loginUser($user);

        $crawler = $this->client->request('GET', '/collection');
        $token = $crawler->filter($this->formSelector($card) . ' input[name="_token"]')->attr('value');

        $this->client->request(
            'POST',
            $this->disenchantUrl($card),
            ['_token' => $token],
            [],
            ['HTTP_ACCEPT' => 'application/json'],
        );

        self::assertResponseIsSuccessful();
        $response = json_decode($this->client->getResponse()->getContent(), true, flags: JSON_THROW_ON_ERROR);
        self::assertSame(225, $response['pieces']);
        self::assertSame(25, $response['credited']);
        self::assertSame(1, $response['quantity']);
        self::assertFalse($response['canDisenchant']);

        self::assertSame(1, $this->quantityInDatabase($userCardId));
        self::assertSame(225, $this->piecesInDatabase($user->getId()));
    }

    public function testLastCopyCannotBeDisenchanted(): void
    {
        [$user, $card, $userCard] = $this->createPlayerWithCard(quantity: 2);
        $singleCard = $this->addOwnedCard($user, $userCard->getCard()?->getRarity(), 'Champion unique', 1);
        $userCardId = $userCard->getId();
        $this->client->loginUser($user);

        $crawler = $this->client->request('GET', '/collection');
        // Aucun bouton de recyclage pour une carte possédée en un seul exemplaire.
        self::assertCount(0, $crawler->filter($this->formSelector($singleCard)));
        $token = $crawler->filter($this->formSelector($card) . ' input[name="_token"]')->attr('value');

        // Page obsolète : la quantité est tombée à 1 entre l'affichage et la soumission.
        $this->entityManager->getConnection()->executeStatement(
            'UPDATE user_card SET quantite = 1 WHERE id = ?',
            [$userCardId],
        );

        $this->client->request(
            'POST',
            $this->disenchantUrl($card),
            ['_token' => $token],
            [],
            ['HTTP_ACCEPT' => 'application/json'],
        );

        self::assertResponseStatusCodeSame(400);
        $response = json_decode($this->client->getResponse()->getContent(), true, flags: JSON_THROW_ON_ERROR);
        self::assertStringContainsString('au moins un exemplaire', $response['error']);

        self::assertSame(1, $this->quantityInDatabase($userCardId));
        self::assertSame(200, $this->piecesInDatabase($user->getId()));
    }

    public function testInvalidCsrfTokenIsRejectedWithoutChangingAnything(): void
    {
        [$user, $card, $userCard] = $this->createPlayerWithCard(quantity: 3);
        $userCardId = $userCard->getId();
        $this->client->loginUser($user);

        $this->client->request('POST', $this->disenchantUrl($card), ['_token' => 'jeton-invalide']);

        self::assertResponseRedirects('/collection');
        $this->client->followRedirect();
        self::assertSelectorTextContains('[role="alert"]', 'Jeton de sécurité invalide.');

        $this->client->request(
            'POST',
            $this->disenchantUrl($card),
            ['_token' => 'jeton-invalide'],
            [],
            ['HTTP_ACCEPT' => 'application/json'],
        );
        self::assertResponseStatusCodeSame(403);

        self::assertSame(3, $this->quantityInDatabase($userCardId));
        self::assertSame(200, $this->piecesInDatabase($user->getId()));
    }

    /**
     * @return array{User, Card, UserCard}
     */
    private function createPlayerWithCard(int $quantity): array
    {
        $region = (new Region())
            ->setNom('Test')
            ->setSlug('test')
            ->setCouleurHex('#123456');
        $rarity = (new Rarity())
            ->setNom('Rare')
            ->setOrdre(2)
            ->setTauxDrop(100)
            ->setCouleurHex('#3B82F6')
            ->setDisenchantValue(25);
        $user = (new User())
            ->setEmail('test@example.com')
            ->setUsername('TestUser')
            ->setPassword('not-a-real-password')
            ->setPieces(200);
        $card = (new Card())
            ->setNom('Champion en double')
            ->setImage('https://example.com/card.png')
            ->setRegion($region)
            ->setRarity($rarity);
        $userCard = (new UserCard())
            ->setUser($user)
            ->setCard($card)
            ->setQuantite($quantity);

        foreach ([$region, $rarity, $user, $card, $userCard] as $entity) {
            $this->entityManager->persist($entity);
        }
        $this->entityManager->flush();

        return [$user, $card, $userCard];
    }

    private function addOwnedCard(User $user, ?Rarity $rarity, string $name, int $quantity): Card
    {
        $region = $this->entityManager->getRepository(Region::class)->findOneBy(['slug' => 'test']);
        $card = (new Card())
            ->setNom($name)
            ->setImage('https://example.com/single.png')
            ->setRegion($region)
            ->setRarity($rarity);
        $userCard = (new UserCard())
            ->setUser($user)
            ->setCard($card)
            ->setQuantite($quantity);

        $this->entityManager->persist($card);
        $this->entityManager->persist($userCard);
        $this->entityManager->flush();

        return $card;
    }

    private function disenchantUrl(Card $card): string
    {
        return sprintf('/collection/card/%d/disenchant', $card->getId());
    }

    private function formSelector(Card $card): string
    {
        return sprintf('form[action="%s"]', $this->disenchantUrl($card));
    }

    private function quantityInDatabase(?int $userCardId): int
    {
        return (int) $this->entityManager->getConnection()->fetchOne(
            'SELECT quantite FROM user_card WHERE id = ?',
            [$userCardId],
        );
    }

    private function piecesInDatabase(?int $userId): int
    {
        return (int) $this->entityManager->getConnection()->fetchOne(
            'SELECT pieces FROM user WHERE id = ?',
            [$userId],
        );
    }
}
