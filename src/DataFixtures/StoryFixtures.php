<?php

namespace App\DataFixtures;

use App\Entity\Card;
use App\Entity\StoryAct;
use App\Entity\StoryStage;
use Doctrine\Bundle\FixturesBundle\Fixture;
use Doctrine\Common\DataFixtures\DependentFixtureInterface;
use Doctrine\Persistence\ObjectManager;

final class StoryFixtures extends Fixture implements DependentFixtureInterface
{
    private const CDN_LOADING = 'https://ddragon.leagueoflegends.com/cdn/img/champion/loading/';

    /** @var array<string, array{int, int}> [première victoire, rejouer] */
    private const REWARDS = [
        'Facile' => [60, 15],
        'Normal' => [100, 20],
        'Boss' => [200, 40],
    ];

    public function getDependencies(): array
    {
        return [AppFixtures::class];
    }

    public function load(ObjectManager $manager): void
    {
        $cardRepository = $manager->getRepository(Card::class);
        $actRepository = $manager->getRepository(StoryAct::class);

        foreach ($this->getStoryData() as $actData) {
            if ($actRepository->findOneBy(['numero' => $actData['numero']]) !== null) {
                continue;
            }

            $act = (new StoryAct())
                ->setNumero($actData['numero'])
                ->setTitre($actData['titre'])
                ->setEraLabel($actData['era'])
                ->setDescription($actData['description'])
                ->setOrdre($actData['numero'])
                ->setEstActif(true);
            $manager->persist($act);

            foreach ($actData['stages'] as $index => [$titre, $difficulte, $lore, $championIds]) {
                [$firstWinReward, $replayReward] = self::REWARDS[$difficulte];

                $stage = (new StoryStage())
                    ->setAct($act)
                    ->setOrdre($index + 1)
                    ->setTitre($titre)
                    ->setLoreIntro($lore)
                    ->setDifficulte($difficulte)
                    ->setFirstWinReward($firstWinReward)
                    ->setReplayReward($replayReward);

                foreach ($championIds as $championId) {
                    $card = $cardRepository->findOneBy(['image' => self::CDN_LOADING . $championId . '_0.jpg'])
                        ?? throw new \LogicException(sprintf(
                            'Champion Data Dragon « %s » introuvable pour l’étape « %s ». Charge d’abord AppFixtures.',
                            $championId,
                            $titre,
                        ));
                    $stage->addCard($card);
                }

                $manager->persist($stage);
            }
        }

        $manager->flush();
    }

    /**
     * @return list<array{
     *     numero: int,
     *     titre: string,
     *     era: string,
     *     description: string,
     *     stages: list<array{string, string, string, list<string>}>
     * }>
     */
    private function getStoryData(): array
    {
        return [
            [
                'numero' => 1,
                'titre' => 'L’Aube et les Guerres Runiques',
                'era' => 'Il y a des millénaires',
                'description' => 'Aux origines de Runeterra, l’empire de Shurima rayonne sous le soleil, les Aspects descendent de Targon et la magie brute des Runes Mondiales menace de déchirer le monde.',
                'stages' => [
                    [
                        'L’Ascension de Shurima',
                        'Facile',
                        "Le Disque solaire brille au-dessus de la capitale impériale.\nLes premiers Transfigurés gardent le cœur de l’empire : prouve ta valeur face à la garde d’Azir.",
                        ['Azir', 'Xerath', 'Nasus', 'Renekton'],
                    ],
                    [
                        'Le Sommet de Targon',
                        'Normal',
                        "Seuls les plus obstinés atteignent la cime du mont Targon.\nLà-haut, les Aspects jugent les mortels qui osent défier les étoiles.",
                        ['Pantheon', 'Leona', 'Diana', 'Taric'],
                    ],
                    [
                        'La Trahison des Darkins',
                        'Normal',
                        "Les anciens Transfigurés déchus, enfermés dans leurs armes, cherchent de nouveaux hôtes.\nLeur soif de guerre n’a pas de fin.",
                        ['Aatrox', 'Varus', 'Kayn', 'Naafiri'],
                    ],
                    [
                        'Ryze et les Runes Mondiales',
                        'Boss',
                        "La magie des Runes Mondiales ravage le continent.\nLe Mage runique et d’étranges gardiens du temps et des étoiles se dressent entre toi et ces fragments de création.",
                        ['Ryze', 'Zilean', 'Bard', 'AurelionSol'],
                    ],
                ],
            ],
            [
                'numero' => 2,
                'titre' => 'L’Âge des Empires et la Ruine',
                'era' => 'Il y a environ un millénaire',
                'description' => 'La Ruine engloutit les Îles Bénies, tandis que Noxus forge son empire par la force et que Demacia se dresse derrière ses murs de pierre de pétricite.',
                'stages' => [
                    [
                        'La Ruine d’Helia',
                        'Normal',
                        "Un roi fou a ouvert les portes de la mort pour ramener sa reine.\nLa Brume noire se répand sur Helia et ses chevaliers se relèvent, damnés.",
                        ['Viego', 'Kalista', 'Hecarim', 'Thresh'],
                    ],
                    [
                        'L’Ascension de Noxus',
                        'Normal',
                        "Sur les ruines d’un ancien tyran naît un empire où seule la force compte.\nSes fondateurs ne pardonnent aucune faiblesse.",
                        ['Mordekaiser', 'Sion', 'Leblanc', 'Swain'],
                    ],
                    [
                        'La Fondation de Demacia',
                        'Boss',
                        "Des réfugiés fuyant la magie ont bâti un royaume derrière des murs de pétricite.\nLe colosse de Demacia veille sur ses premiers protecteurs.",
                        ['Galio', 'Garen', 'JarvanIV', 'Kayle'],
                    ],
                ],
            ],
            [
                'numero' => 3,
                'titre' => 'Les Fractures Modernes',
                'era' => 'Ces dernières décennies',
                'description' => 'Noxus envahit Ionia, les mages de Demacia se soulèvent contre leurs chaînes et le Freljord se déchire entre les héritières des Trois Sœurs.',
                'stages' => [
                    [
                        'L’Invasion d’Ionia',
                        'Normal',
                        "Les légions noxiennes ont débarqué sur les terres premières.\nLeurs meilleurs généraux et assassins mènent l’assaut.",
                        ['Darius', 'Talon', 'Katarina', 'Riven'],
                    ],
                    [
                        'La Rébellion des Mages',
                        'Normal',
                        "Libéré de sa geôle, un mage rebelle rallie les persécutés de Demacia.\nLa capitale brûle sous la magie qu’elle a voulu étouffer.",
                        ['Sylas', 'Morgana', 'Lux', 'Shyvana'],
                    ],
                    [
                        'La Guerre des Trois Sœurs',
                        'Boss',
                        "Avarosa, Serylda et Lissandra ont jadis scellé le destin du Freljord.\nLeurs héritières s’affrontent à nouveau sur la glace.",
                        ['Ashe', 'Sejuani', 'Lissandra', 'Anivia'],
                    ],
                ],
            ],
            [
                'numero' => 4,
                'titre' => 'Menaces Globales',
                'era' => 'Époque actuelle',
                'description' => 'Le progrès hextech oppose Piltover à Zaun, la Brume noire s’abat sur Bilgewater et le Néant s’éveille sous les sables d’Icathia.',
                'stages' => [
                    [
                        'La Crise Hextech',
                        'Normal',
                        "Entre la ville du progrès et ses bas-fonds chimiques, la tension explose.\nInventeurs et hors-la-loi se disputent l’avenir de l’hextech.",
                        ['Jayce', 'Viktor', 'Jinx', 'Vi'],
                    ],
                    [
                        'La Brume Noire sur Bilgewater',
                        'Normal',
                        "La Brume noire déferle sur le port des pirates.\nCapitaines rivaux et âmes errantes se battent dans lesruelles inondées.",
                        ['MissFortune', 'Gangplank', 'Yorick', 'Karthus'],
                    ],
                    [
                        'L’Éveil du Néant',
                        'Normal',
                        "Sous les sables d’Icathia, les failles se rouvrent.\nDes créatures d’au-delà de la réalité cherchent à dévorer Runeterra.",
                        ['Kaisa', 'Velkoz', 'Khazix', 'Malzahar'],
                    ],
                    [
                        'Le Dernier Rempart d’Icathia',
                        'Boss',
                        "L’Impératrice du Néant mène ses abominations à l’assaut du monde.\nC’est l’ultime bataille pour l’existence de Runeterra.",
                        ['Belveth', 'Chogath', 'RekSai', 'KogMaw'],
                    ],
                ],
            ],
        ];
    }
}
