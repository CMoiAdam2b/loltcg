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
use Symfony\Component\DomCrawler\Crawler;

final class CollectionFiltersControllerTest extends WebTestCase
{
    private KernelBrowser $client;
    private EntityManagerInterface $entityManager;

    private User $user;
    private Region $ionia;
    private Rarity $common;
    private Rarity $legendary;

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

        $this->createFixtures();
    }

    public function testCatalogueSearchIsCaseInsensitive(): void
    {
        $crawler = $this->client->request('GET', '/catalogue', ['q' => 'AH']);

        self::assertResponseIsSuccessful();
        self::assertSame(['Ahri'], $this->cardNames($crawler));
        self::assertSame('AH', $crawler->filter('input[name="q"]')->attr('value'));
        self::assertCount(1, $crawler->filter('[data-filters-reset]'));
    }

    public function testCatalogueCombinesRarityRegionAndSearch(): void
    {
        $crawler = $this->client->request('GET', '/catalogue', [
            'region' => 'demacia',
            'rarity' => (string) $this->legendary->getId(),
        ]);
        self::assertResponseIsSuccessful();
        self::assertSame(['Lux'], $this->cardNames($crawler));

        $crawler = $this->client->request('GET', '/catalogue', [
            'rarity' => (string) $this->common->getId(),
            'q' => 'a',
        ]);
        self::assertSame(['Akali', 'Garen'], $this->cardNames($crawler));
    }

    public function testCatalogueLinksPreserveActiveFilters(): void
    {
        $this->client->loginUser($this->user);
        $rarityId = (string) $this->legendary->getId();

        $crawler = $this->client->request('GET', '/catalogue', [
            'status' => 'owned',
            'rarity' => $rarityId,
            'q' => 'a',
        ]);

        self::assertResponseIsSuccessful();
        self::assertSame(['Ahri'], $this->cardNames($crawler));

        $regionLink = $crawler
            ->filter('nav[aria-label="Filtrer par région"] a[href*="region=ionia"]')
            ->attr('href');
        self::assertStringContainsString('rarity=' . $rarityId, $regionLink);
        self::assertStringContainsString('status=owned', $regionLink);
        self::assertStringContainsString('q=a', $regionLink);

        $missingTab = $crawler->filter('nav[aria-label="Filtrer par possession"] a[href*="status=missing"]')->attr('href');
        self::assertStringContainsString('rarity=' . $rarityId, $missingTab);
        self::assertStringContainsString('q=a', $missingTab);

        // Le formulaire de recherche conserve rareté et statut via des champs cachés
        self::assertSame($rarityId, $crawler->filter('form[role="search"] input[name="rarity"]')->attr('value'));
        self::assertSame('owned', $crawler->filter('form[role="search"] input[name="status"]')->attr('value'));
    }

    public function testInvalidRarityParameterIsIgnored(): void
    {
        foreach (['abc', '-1', '0', '999999'] as $invalidRarity) {
            $crawler = $this->client->request('GET', '/catalogue', ['rarity' => $invalidRarity]);

            self::assertResponseIsSuccessful();
            self::assertCount(4, $crawler->filter('.cards-grid .tcg-grid-card'));
            self::assertCount(0, $crawler->filter('[data-filters-reset]'));
        }
    }

    public function testCataloguePaginationPreservesFilters(): void
    {
        for ($index = 1; $index <= 30; $index++) {
            $this->createCard(sprintf('Champion %02d', $index), $this->ionia, $this->common);
        }
        $this->entityManager->flush();

        $crawler = $this->client->request('GET', '/catalogue', [
            'region' => 'ionia',
            'rarity' => (string) $this->common->getId(),
            'q' => 'champion',
        ]);

        self::assertResponseIsSuccessful();
        self::assertCount(24, $crawler->filter('.cards-grid .tcg-grid-card'));

        $nextLink = $crawler->selectLink('Suivant')->attr('href');
        self::assertStringContainsString('region=ionia', $nextLink);
        self::assertStringContainsString('rarity=' . $this->common->getId(), $nextLink);
        self::assertStringContainsString('q=champion', $nextLink);
        self::assertStringContainsString('page=2', $nextLink);

        $crawler = $this->client->request('GET', $nextLink);
        self::assertResponseIsSuccessful();
        self::assertCount(6, $crawler->filter('.cards-grid .tcg-grid-card'));

        $previousLink = $crawler->selectLink('Précédent')->attr('href');
        self::assertStringContainsString('q=champion', $previousLink);
        self::assertStringContainsString('page=1', $previousLink);
    }

    public function testCollectionFiltersOnlyOwnedCards(): void
    {
        $this->client->loginUser($this->user);

        $crawler = $this->client->request('GET', '/collection', [
            'rarity' => (string) $this->common->getId(),
            'q' => 'A',
        ]);

        self::assertResponseIsSuccessful();
        // Akali (Commune) n'est pas possédée : seule Garen remonte
        self::assertSame(['Garen'], $this->cardNames($crawler));
        self::assertCount(1, $crawler->filter('[data-filters-reset]'));

        $rarityLink = $crawler
            ->filter(sprintf('nav[aria-label="Filtrer par rareté"] a[href*="rarity=%d"]', $this->legendary->getId()))
            ->attr('href');
        self::assertStringContainsString('q=A', $rarityLink);
    }

    public function testCollectionShowsFilteredEmptyState(): void
    {
        $this->client->loginUser($this->user);

        $crawler = $this->client->request('GET', '/collection', ['q' => 'introuvable']);

        self::assertResponseIsSuccessful();
        self::assertCount(0, $crawler->filter('.cards-grid'));
        self::assertSelectorTextContains('.collection-empty', 'Aucune carte de ta collection ne correspond à ces filtres.');
    }

    public function testCollectionStillRequiresAuthentication(): void
    {
        $this->client->request('GET', '/collection', ['q' => 'ahri']);

        self::assertResponseRedirects('/login');
    }

    /**
     * @return list<string>
     */
    private function cardNames(Crawler $crawler): array
    {
        return $crawler
            ->filter('.cards-grid .tcg-card__name')
            ->each(static fn (Crawler $node): string => trim($node->text()));
    }

    private function createFixtures(): void
    {
        $this->ionia = (new Region())->setNom('Ionia')->setSlug('ionia')->setCouleurHex('#EC4899');
        $demacia = (new Region())->setNom('Demacia')->setSlug('demacia')->setCouleurHex('#D4AF37');
        $this->common = (new Rarity())->setNom('Commune')->setOrdre(1)->setTauxDrop(55)->setCouleurHex('#9CA3AF');
        $this->legendary = (new Rarity())->setNom('Légendaire')->setOrdre(4)->setTauxDrop(6)->setCouleurHex('#F59E0B');
        $this->user = (new User())
            ->setEmail('collector@example.com')
            ->setUsername('Collector')
            ->setPassword('not-a-real-password')
            ->setPieces(200);

        foreach ([$this->ionia, $demacia, $this->common, $this->legendary, $this->user] as $entity) {
            $this->entityManager->persist($entity);
        }

        $ahri = $this->createCard('Ahri', $this->ionia, $this->legendary);
        $this->createCard('Akali', $this->ionia, $this->common);
        $garen = $this->createCard('Garen', $demacia, $this->common);
        $lux = $this->createCard('Lux', $demacia, $this->legendary);

        foreach ([$ahri, $garen, $lux] as $ownedCard) {
            $this->entityManager->persist(
                (new UserCard())->setUser($this->user)->setCard($ownedCard)->setQuantite(1),
            );
        }

        $this->entityManager->flush();
    }

    private function createCard(string $name, Region $region, Rarity $rarity): Card
    {
        $card = (new Card())
            ->setNom($name)
            ->setImage('https://example.com/card.png')
            ->setAttaque(50)
            ->setPv(100)
            ->setRegion($region)
            ->setRarity($rarity);
        $this->entityManager->persist($card);

        return $card;
    }
}
