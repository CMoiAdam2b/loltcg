<?php

namespace App\Tests\Repository;

use App\Entity\Card;
use App\Entity\Rarity;
use App\Entity\Region;
use App\Entity\User;
use App\Entity\UserCard;
use App\Repository\CardRepository;
use App\Tests\DatabaseTestCase;

final class CardRepositoryTest extends DatabaseTestCase
{
    public function testCataloguePaginationAndOwnershipFilters(): void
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
            ->setPassword('not-a-real-password');

        $this->entityManager->persist($region);
        $this->entityManager->persist($rarity);
        $this->entityManager->persist($user);

        $cards = [];
        for ($index = 1; $index <= 30; $index++) {
            $card = (new Card())
                ->setNom(sprintf('Champion %02d', $index))
                ->setImage('https://example.com/card.png')
                ->setRegion($region)
                ->setRarity($rarity);
            $cards[] = $card;
            $this->entityManager->persist($card);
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
}
