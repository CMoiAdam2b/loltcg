<?php

namespace App\Tests\Service;

use App\Entity\Booster;
use App\Entity\Card;
use App\Entity\Rarity;
use App\Entity\Region;
use App\Entity\User;
use App\Entity\UserCard;
use App\Service\BoosterOpenerService;
use App\Service\InsufficientPiecesException;
use App\Tests\DatabaseTestCase;

final class BoosterOpenerServiceTest extends DatabaseTestCase
{
    public function testOpeningBoosterUsesConfiguredPriceAndAddsFiveCards(): void
    {
        [$user, $booster] = $this->createPlayerAndBooster();
        $booster->setPrice(125);
        $this->entityManager->flush();

        $cards = self::getContainer()->get(BoosterOpenerService::class)->open($user, $booster);

        self::assertCount(5, $cards);
        self::assertSame(75, $user->getPieces());
        self::assertSame(5, array_sum(array_map(
            static fn (UserCard $userCard): int => $userCard->getQuantite(),
            $this->entityManager->getRepository(UserCard::class)->findBy(['user' => $user]),
        )));
    }

    public function testInsufficientBalanceDoesNotOpenBooster(): void
    {
        [$user, $booster] = $this->createPlayerAndBooster();
        $user->setPieces(99);
        $this->entityManager->flush();

        try {
            self::getContainer()->get(BoosterOpenerService::class)->open($user, $booster);
            self::fail('Opening a booster without enough pieces should fail.');
        } catch (InsufficientPiecesException) {
            self::assertSame(99, $user->getPieces());
        }
    }

    /**
     * @return array{User, Booster}
     */
    private function createPlayerAndBooster(): array
    {
        $region = (new Region())
            ->setNom('Test')
            ->setSlug('test')
            ->setCouleurHex('#123456');
        $common = (new Rarity())
            ->setNom('Commune')
            ->setOrdre(1)
            ->setTauxDrop(90)
            ->setCouleurHex('#123456');
        $rare = (new Rarity())
            ->setNom('Rare')
            ->setOrdre(2)
            ->setTauxDrop(10)
            ->setCouleurHex('#123456');

        $booster = (new Booster())
            ->setNom('Test')
            ->setRegion($region)
            ->setNbCartes(5)
            ->setEstActif(true);
        $user = (new User())
            ->setEmail('test@example.com')
            ->setUsername('TestUser')
            ->setPassword('not-a-real-password')
            ->setPieces(200);

        $commonCard = (new Card())
            ->setNom('Common')
            ->setImage('https://example.com/common.png')
            ->setRegion($region)
            ->setRarity($common);
        $rareCard = (new Card())
            ->setNom('Rare')
            ->setImage('https://example.com/rare.png')
            ->setRegion($region)
            ->setRarity($rare);

        foreach ([$region, $common, $rare, $booster, $user, $commonCard, $rareCard] as $entity) {
            $this->entityManager->persist($entity);
        }
        $this->entityManager->flush();

        return [$user, $booster];
    }
}
