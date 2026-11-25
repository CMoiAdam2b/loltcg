<?php

namespace App\DataFixtures;

use App\Entity\Booster;
use App\Entity\Card;
use App\Entity\Potion;
use App\Entity\Rarity;
use App\Entity\Region;
use App\Entity\User;
use App\Service\RiotChampionDataService;
use Doctrine\Bundle\FixturesBundle\Fixture;
use Doctrine\Persistence\ObjectManager;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

class AppFixtures extends Fixture
{
    public function __construct(
        private UserPasswordHasherInterface $passwordHasher,
        private RiotChampionDataService $riotChampionDataService,
        #[Autowire('%app.fixtures.admin_password%')]
        private string $adminPassword,
    ) {}

    public function load(ObjectManager $manager): void
    {
        foreach ([
            [
                'Potion de vie',
                'Rend jusqu’à 30 % des PV max du champion actif.',
                Potion::EFFECT_HEALTH,
            ],
            [
                'Potion de mana',
                'Rend jusqu’à 30 % du mana max du champion actif.',
                Potion::EFFECT_MANA,
            ],
        ] as [$name, $description, $effectType]) {
            if ($manager->getRepository(Potion::class)->findOneBy(['name' => $name]) !== null) {
                continue;
            }

            $potion = (new Potion())
                ->setName($name)
                ->setDescription($description)
                ->setPrice(50)
                ->setEffectType($effectType)
                ->setEffectPercent(30)
                ->setActive(true);
            $manager->persist($potion);
        }

        if ($this->adminPassword !== '') {
            $admin = new User();
            $admin->setEmail('admin@runeterra.gg')
                ->setUsername('AdminRuneterra')
                ->setRoles(['ROLE_ADMIN'])
                ->setPassword($this->passwordHasher->hashPassword($admin, $this->adminPassword));
            $manager->persist($admin);
        }

        // 2. LES 5 RARETÉS (somme des taux = 100 %)
        $raritiesData = [
            'commune'    => ['Commune',    1, 55.0, '#9CA3AF'],
            'rare'       => ['Rare',       2, 25.0, '#3B82F6'],
            'epique'     => ['Épique',     3, 12.0, '#A855F7'],
            'legendaire' => ['Légendaire', 4,  6.0, '#F59E0B'],
            'mythique'   => ['Mythique',   5,  2.0, '#EF4444'],
        ];

        $rarities = [];
        foreach ($raritiesData as $key => [$nom, $ordre, $taux, $hex]) {
            $rarity = new Rarity();
            $rarity->setNom($nom)
                ->setOrdre($ordre)
                ->setTauxDrop($taux)
                ->setCouleurHex($hex);
            $manager->persist($rarity);
            $rarities[$key] = $rarity;
        }

        // 3. LES 14 RÉGIONS DE RUNETERRA + LEURS BOOSTERS
        $cdnLoading = 'https://ddragon.leagueoflegends.com/cdn/img/champion/loading/';

        $regionsData = [
            'noxus'        => ['Noxus',           'Empire expansionniste fondé sur la force brute et la ruse.',        '#8B1E24', 'Darius_0.jpg'],
            'demacia'      => ['Demacia',         'Royaume fier et ordonné voué à la justice et à l\'honneur.',        '#D4AF37', 'Garen_0.jpg'],
            'ionia'        => ['Ionia',           'Terres premières guidées par l\'équilibre et la magie spirituelle.','#EC4899', 'Yasuo_0.jpg'],
            'freljord'     => ['Freljord',        'Terres glacées où s\'affrontent tribus et demi-dieux antiques.',    '#38BDF8', 'Ashe_0.jpg'],
            'shurima'      => ['Shurima',         'Ancien empire du désert ressuscité par les Transfigurés.',          '#C89B3C', 'Azir_0.jpg'],
            'targon'       => ['Targon',          'Montagne céleste où les mortels deviennent des Manifestations.',    '#4F46E5', 'AurelionSol_0.jpg'],
            'icathia'      => ['Néant & Icathia', 'Cité déchue consumée par les failles et créatures du Néant.',       '#7E22CE', 'Kaisa_0.jpg'],
            'piltover'     => ['Piltover',        'Cité du progrès façonnée par la technologie Hextech.',              '#EAB308', 'Jayce_0.jpg'],
            'zaun'         => ['Zaun',            'Basse-ville industrielle alimentée par la techno-chimie.',          '#10B981', 'Jinx_0.jpg'],
            'bilgewater'   => ['Bilgewater',      'Port sans foi ni loi peuplé de pirates et chasseurs de monstres.',  '#B45309', 'MissFortune_0.jpg'],
            'shadow-isles' => ['Îles Obscures',   'Archipel maudit enveloppé dans la Brume noire.',                    '#14B8A6', 'Thresh_0.jpg'],
            'ixtal'        => ['Ixtal',           'Jungle reculée abritant les maîtres de la magie élémentaire.',      '#22C55E', 'Qiyana_0.jpg'],
            'bandle-city'  => ['Bandle City',     'Royaume spirituel et fantasque des Yordles.',                       '#F472B6', 'Teemo_0.jpg'],
            'runeterra'    => ['Runeterra',       'Vagabonds, démons et légendes sans allégeance régionale.',          '#0AC8B9', 'Aatrox_0.jpg'],
        ];

        $regions = [];
        foreach ($regionsData as $slug => [$nom, $desc, $hex, $packImg]) {
            $region = new Region();
            $region->setNom($nom)
                ->setSlug($slug)
                ->setDescription($desc)
                ->setCouleurHex($hex);
            $manager->persist($region);
            $regions[$slug] = $region;

            $booster = new Booster();
            $booster->setNom('Booster ' . $nom)
                ->setImagePack($cdnLoading . $packImg)
                ->setNbCartes(5)
                ->setEstActif(true)
                ->setRegion($region);
            $manager->persist($booster);
        }

        // 4. RÉCUPÉRATION EN DIRECT DE TOUS LES CHAMPIONS SUR DATA DRAGON (FR)
        $championsPayload = $this->riotChampionDataService->fetchChampions();

        $regionMap = $this->getChampionRegionMap();

        // On regroupe d'abord les champions par région
        $groupedByRegion = [];
        foreach ($championsPayload as $champId => $champData) {
            $regionSlug = $regionMap[$champId] ?? 'runeterra';
            $groupedByRegion[$regionSlug][] = $champData;
        }

        // 5. CRÉATION DES CARTES AVEC RÉPARTITION ÉQUILIBRÉE DES RARETÉS PAR RÉGION
        foreach ($groupedByRegion as $regionSlug => $regionChampions) {
            // Tri interne par score de puissance Data Dragon pour attribuer les raretés de façon cohérente
            usort($regionChampions, static function (array $a, array $b): int {
                $scoreA = ($a['info']['attack'] ?? 0) + ($a['info']['magic'] ?? 0) + ($a['info']['defense'] ?? 0);
                $scoreB = ($b['info']['attack'] ?? 0) + ($b['info']['magic'] ?? 0) + ($b['info']['defense'] ?? 0);

                return $scoreA <=> $scoreB;
            });

            $total = count($regionChampions);

            foreach ($regionChampions as $index => $champ) {
                $rarityKey = $this->pickRarityForIndex($index, $total);
                $rarity = $rarities[$rarityKey];
                $ordre = $rarity->getOrdre();

                $rawTitle = $champ['title'] ?? '';
                $title = mb_strtoupper(mb_substr($rawTitle, 0, 1)) . mb_substr($rawTitle, 1);

                // Stats TCG générées depuis les vraies stats LoL + bonus de rareté
                $baseOffense = max($champ['info']['attack'] ?? 5, $champ['info']['magic'] ?? 5);
                $attaque = (int) round(($baseOffense * 8) + ($ordre * 12));
                $pv = (int) round((($champ['stats']['hp'] ?? 600) / 6) + ($ordre * 10));

                $card = new Card();
                $card->setNom($champ['name'])
                    ->setTitre($title)
                    ->setImage($cdnLoading . $champ['id'] . '_0.jpg')
                    ->setDescription($champ['blurb'] ?? '')
                    ->setAttaque($attaque)
                    ->setPv($pv)
                    ->setRegion($regions[$regionSlug])
                    ->setRarity($rarity);
                $this->riotChampionDataService->applyToCard($card, $champ);

                $manager->persist($card);
            }
        }

        $manager->flush();
    }

    /**
     * Garantit au moins 1 carte de chacune des 5 raretés dans chaque région.
     */
    private function pickRarityForIndex(int $index, int $total): string
    {
        $mythiqueCount   = max(1, (int) round($total * 0.08));
        $legendaireCount = max(1, (int) round($total * 0.14));
        $epiqueCount     = max(1, (int) round($total * 0.20));
        $rareCount       = max(1, (int) round($total * 0.25));

        if ($index >= $total - $mythiqueCount) {
            return 'mythique';
        }
        if ($index >= $total - $mythiqueCount - $legendaireCount) {
            return 'legendaire';
        }
        if ($index >= $total - $mythiqueCount - $legendaireCount - $epiqueCount) {
            return 'epique';
        }
        if ($index >= $total - $mythiqueCount - $legendaireCount - $epiqueCount - $rareCount) {
            return 'rare';
        }

        return 'commune';
    }

    /**
     * Correspondance officielle Data Dragon ID => slug de région.
     * Les champions absents ou tout récents tombent automatiquement dans "runeterra".
     */
    private function getChampionRegionMap(): array
    {
        return [
            // NOXUS
            'Ambessa' => 'noxus', 'Briar' => 'noxus', 'Cassiopeia' => 'noxus', 'Darius' => 'noxus',
            'Draven' => 'noxus', 'Katarina' => 'noxus', 'Kled' => 'noxus', 'Leblanc' => 'noxus',
            'Mel' => 'noxus', 'Mordekaiser' => 'noxus', 'Rell' => 'noxus', 'Riven' => 'noxus',
            'Samira' => 'noxus', 'Sion' => 'noxus', 'Swain' => 'noxus', 'Talon' => 'noxus',
            'Vladimir' => 'noxus',

            // DEMACIA
            'Fiora' => 'demacia', 'Galio' => 'demacia', 'Garen' => 'demacia', 'JarvanIV' => 'demacia',
            'Kayle' => 'demacia', 'Lucian' => 'demacia', 'Lux' => 'demacia', 'Morgana' => 'demacia',
            'Poppy' => 'demacia', 'Quinn' => 'demacia', 'Shyvana' => 'demacia', 'Sona' => 'demacia',
            'Sylas' => 'demacia', 'Vayne' => 'demacia', 'XinZhao' => 'demacia',

            // IONIA
            'Ahri' => 'ionia', 'Akali' => 'ionia', 'Hwei' => 'ionia', 'Irelia' => 'ionia',
            'Ivern' => 'ionia', 'Jhin' => 'ionia', 'Karma' => 'ionia', 'Kayn' => 'ionia',
            'Kennen' => 'ionia', 'LeeSin' => 'ionia', 'Lillia' => 'ionia', 'MasterYi' => 'ionia',
            'MonkeyKing' => 'ionia', 'Rakan' => 'ionia', 'Sett' => 'ionia', 'Shen' => 'ionia',
            'Syndra' => 'ionia', 'Varus' => 'ionia', 'Xayah' => 'ionia', 'Yasuo' => 'ionia',
            'Yone' => 'ionia', 'Zed' => 'ionia',

            // FRELJORD
            'Anivia' => 'freljord', 'Ashe' => 'freljord', 'Aurora' => 'freljord', 'Braum' => 'freljord',
            'Gnar' => 'freljord', 'Gragas' => 'freljord', 'Lissandra' => 'freljord', 'Nunu' => 'freljord',
            'Olaf' => 'freljord', 'Ornn' => 'freljord', 'Sejuani' => 'freljord', 'Trundle' => 'freljord',
            'Tryndamere' => 'freljord', 'Udyr' => 'freljord', 'Volibear' => 'freljord',

            // SHURIMA
            'Akshan' => 'shurima', 'Amumu' => 'shurima', 'Azir' => 'shurima', 'KSante' => 'shurima',
            'Naafiri' => 'shurima', 'Nasus' => 'shurima', 'Rammus' => 'shurima', 'Renekton' => 'shurima',
            'Sivir' => 'shurima', 'Skarner' => 'shurima', 'Taliyah' => 'shurima', 'Xerath' => 'shurima',

            // TARGON
            'Aphelios' => 'targon', 'AurelionSol' => 'targon', 'Diana' => 'targon', 'Leona' => 'targon',
            'Pantheon' => 'targon', 'Soraka' => 'targon', 'Taric' => 'targon', 'Zoe' => 'targon',

            // NÉANT & ICATHIA
            'Belveth' => 'icathia', 'Chogath' => 'icathia', 'Jax' => 'icathia', 'Kaisa' => 'icathia',
            'Kassadin' => 'icathia', 'Khazix' => 'icathia', 'KogMaw' => 'icathia', 'Malzahar' => 'icathia',
            'RekSai' => 'icathia', 'Velkoz' => 'icathia', 'Zilean' => 'icathia',

            // PILTOVER
            'Caitlyn' => 'piltover', 'Camille' => 'piltover', 'Corki' => 'piltover', 'Ezreal' => 'piltover',
            'Heimerdinger' => 'piltover', 'Jayce' => 'piltover', 'Orianna' => 'piltover', 'Seraphine' => 'piltover',
            'Vi' => 'piltover',

            // ZAUN
            'Blitzcrank' => 'zaun', 'DrMundo' => 'zaun', 'Ekko' => 'zaun', 'Janna' => 'zaun',
            'Jinx' => 'zaun', 'Renata' => 'zaun', 'Singed' => 'zaun', 'Twitch' => 'zaun',
            'Urgot' => 'zaun', 'Viktor' => 'zaun', 'Warwick' => 'zaun', 'Zac' => 'zaun',
            'Zeri' => 'zaun', 'Ziggs' => 'zaun',

            // BILGEWATER
            'Fizz' => 'bilgewater', 'Gangplank' => 'bilgewater', 'Graves' => 'bilgewater', 'Illaoi' => 'bilgewater',
            'MissFortune' => 'bilgewater', 'Nautilus' => 'bilgewater', 'Nilah' => 'bilgewater', 'Pyke' => 'bilgewater',
            'TahmKench' => 'bilgewater', 'TwistedFate' => 'bilgewater',

            // ÎLES OBSCURES
            'Elise' => 'shadow-isles', 'Gwen' => 'shadow-isles', 'Hecarim' => 'shadow-isles', 'Kalista' => 'shadow-isles',
            'Karthus' => 'shadow-isles', 'Maokai' => 'shadow-isles', 'Senna' => 'shadow-isles', 'Thresh' => 'shadow-isles',
            'Vex' => 'shadow-isles', 'Viego' => 'shadow-isles', 'Yorick' => 'shadow-isles',

            // IXTAL
            'Malphite' => 'ixtal', 'Milio' => 'ixtal', 'Neeko' => 'ixtal', 'Nidalee' => 'ixtal',
            'Qiyana' => 'ixtal', 'Rengar' => 'ixtal', 'Zyra' => 'ixtal',

            // BANDLE CITY
            'Lulu' => 'bandle-city', 'Rumble' => 'bandle-city', 'Teemo' => 'bandle-city',
            'Tristana' => 'bandle-city', 'Veigar' => 'bandle-city', 'Yuumi' => 'bandle-city',

            // RUNETERRA
            'Aatrox' => 'runeterra', 'Alistar' => 'runeterra', 'Annie' => 'runeterra', 'Bard' => 'runeterra',
            'Brand' => 'runeterra', 'Evelynn' => 'runeterra', 'Fiddlesticks' => 'runeterra', 'Kindred' => 'runeterra',
            'Nocturne' => 'runeterra', 'Ryze' => 'runeterra', 'Shaco' => 'runeterra', 'Smolder' => 'runeterra',
        ];
    }
}