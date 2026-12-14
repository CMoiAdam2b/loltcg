<?php

namespace App\Tests\Repository;

use App\Entity\Card;
use App\Entity\Rarity;
use App\Entity\Region;
use App\Entity\User;
use App\Entity\UserCard;
use App\Repository\CardRepository;
use App\Tests\DatabaseTestCase;
use Doctrine\ORM\Tools\Pagination\Paginator;

final class CardRepositoryTest extends DatabaseTestCase
{
    public function testCataloguePaginationAndOwnershipFilters(): void
    {
        $region = $this->createRegion('Test', 'test');
        $rarity = $this->createRarity('Commune', 1);
        $user = $this->createUser();

        $cards = [];
        for ($index = 1; $index <= 30; $index++) {
            $cards[] = $this->createCard(sprintf('Champion %02d', $index), $region, $rarity);
        }

        $userCard = (new UserCard())
            ->setUser($user)
            ->setCard($cards[0])
            ->setQuantite(2);
        $this->entityManager->persist($userCard);
        $this->entityManager->flush();

        $repository = self::getContainer()->get(CardRepository::class);
        $page = $repository->paginateCatalogue(null, 2, 24);
        $owned = $repository->paginateCatalogue(null, 1, 24, $user, 'owned');
        $missing = $repository->paginateCatalogue(null, 1, 24, $user, 'missing');

        self::assertCount(30, $repository->paginateCatalogue(null, 1, 24));
        self::assertCount(6, $page->getIterator());
        self::assertCount(1, $owned);
        self::assertCount(29, $missing);
    }

    public function testCatalogueFiltersByRarityAndCaseInsensitiveSearch(): void
    {
        $ionia = $this->createRegion('Ionia', 'ionia');
        $demacia = $this->createRegion('Demacia', 'demacia');
        $common = $this->createRarity('Commune', 1);
        $legendary = $this->createRarity('Légendaire', 4);
        $user = $this->createUser();

        $ahri = $this->createCard('Ahri', $ionia, $legendary);
        $this->createCard('Akali', $ionia, $common);
        $this->createCard('Garen', $demacia, $common);
        $this->createCard('Lux', $demacia, $legendary);

        $this->entityManager->persist((new UserCard())->setUser($user)->setCard($ahri)->setQuantite(1));
        $this->entityManager->flush();

        $repository = self::getContainer()->get(CardRepository::class);

        // Recherche insensible à la casse
        self::assertSame(['Ahri'], $this->names($repository->paginateCatalogue(null, 1, 24, search: 'AH')));
        self::assertSame(['Akali'], $this->names($repository->paginateCatalogue(null, 1, 24, search: 'kal')));
        self::assertSame([], $this->names($repository->paginateCatalogue(null, 1, 24, search: 'zzz')));

        // Filtre par rareté (tri : rareté puis nom)
        self::assertSame(
            ['Akali', 'Garen'],
            $this->names($repository->paginateCatalogue(null, 1, 24, rarityId: $common->getId())),
        );

        // Combinaison région + rareté + recherche
        self::assertSame(
            ['Lux'],
            $this->names($repository->paginateCatalogue('demacia', 1, 24, rarityId: $legendary->getId())),
        );
        self::assertSame(
            ['Garen'],
            $this->names($repository->paginateCatalogue(null, 1, 24, rarityId: $common->getId(), search: 'GAR')),
        );

        // Combinaison avec le statut de possession
        self::assertSame(
            ['Ahri'],
            $this->names($repository->paginateCatalogue(null, 1, 24, $user, 'owned', $legendary->getId())),
        );
        self::assertSame(
            ['Lux'],
            $this->names($repository->paginateCatalogue(null, 1, 24, $user, 'missing', $legendary->getId())),
        );

        // Une recherche vide ou composée d'espaces n'applique aucun filtre
        self::assertCount(4, $repository->paginateCatalogue(null, 1, 24, search: '   '));
    }

    public function testSearchTreatsLikeWildcardsLiterally(): void
    {
        $region = $this->createRegion('Test', 'test');
        $rarity = $this->createRarity('Commune', 1);

        $this->createCard('Dr_Mundo', $region, $rarity);
        $this->createCard('Draven', $region, $rarity);
        $this->createCard('Kai%Sa', $region, $rarity);
        $this->createCard('Bang!', $region, $rarity);
        $this->entityManager->flush();

        $repository = self::getContainer()->get(CardRepository::class);

        self::assertSame(['Dr_Mundo'], $this->names($repository->paginateCatalogue(null, 1, 24, search: '_')));
        self::assertSame(['Kai%Sa'], $this->names($repository->paginateCatalogue(null, 1, 24, search: '%')));
        self::assertSame(['Bang!'], $this->names($repository->paginateCatalogue(null, 1, 24, search: '!')));
        self::assertSame(['Dr_Mundo'], $this->names($repository->paginateCatalogue(null, 1, 24, search: 'dr_')));
    }

    /**
     * @param Paginator<Card> $paginator
     *
     * @return list<string>
     */
    private function names(Paginator $paginator): array
    {
        return array_values(array_map(
            static fn (Card $card): string => (string) $card->getNom(),
            iterator_to_array($paginator->getIterator()),
        ));
    }

    private function createRegion(string $name, string $slug): Region
    {
        $region = (new Region())
            ->setNom($name)
            ->setSlug($slug)
            ->setCouleurHex('#123456');
        $this->entityManager->persist($region);

        return $region;
    }

    private function createRarity(string $name, int $order): Rarity
    {
        $rarity = (new Rarity())
            ->setNom($name)
            ->setOrdre($order)
            ->setTauxDrop(10)
            ->setCouleurHex('#123456');
        $this->entityManager->persist($rarity);

        return $rarity;
    }

    private function createUser(): User
    {
        $user = (new User())
            ->setEmail('test@example.com')
            ->setUsername('TestUser')
            ->setPassword('not-a-real-password');
        $this->entityManager->persist($user);

        return $user;
    }

    private function createCard(string $name, Region $region, Rarity $rarity): Card
    {
        $card = (new Card())
            ->setNom($name)
            ->setImage('https://example.com/card.png')
            ->setRegion($region)
            ->setRarity($rarity);
        $this->entityManager->persist($card);

        return $card;
    }
}
