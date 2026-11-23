<?php

namespace App\Service;

use App\Entity\BotDeck;
use App\Entity\Card;
use App\Entity\Deck;
use App\Entity\Region;
use App\Repository\CardRepository;

class BattleService
{
    public function __construct(
        private CardRepository $cardRepository,
    ) {}

    /**
     * Initialise une partie 4v4 entre le deck du joueur et un bot (aléatoire ou thématique).
     *
     * @return array<string, mixed>
     */
    public function createBattleState(Deck $playerDeck, ?Region $botRegion = null, ?BotDeck $botDeck = null): array
    {
    
        $playerCards = $playerDeck->getCards()->toArray();
    if (count($playerCards) !== 4) {
        throw new \RuntimeException('Ton deck doit contenir exactement 4 champions.');
    }

    if ($botDeck !== null && count($botDeck->getCards()) === 4) {
        $botCards = $botDeck->getCards()->toArray();
        $botName = sprintf('%s [%s]', $botDeck->getNom(), $botDeck->getDifficulte());
    } else {
        $pool = $botRegion
            ? $this->cardRepository->findBy(['region' => $botRegion])
            : $this->cardRepository->findAll();

        if (count($pool) < 4) {
            $pool = $this->cardRepository->findAll();
            $botRegion = null;
        }

        shuffle($pool);
        $botCards = array_slice($pool, 0, 4);
        $botName = $botRegion ? 'Escouade ' . $botRegion->getNom() : 'Bot Runeterra (Aléatoire)';
    }

        $playerCards =$playerDeck->getCards()->toArray();
        if (count($playerCards) !== 4) {
            throw new \RuntimeException('Ton deck doit contenir exactement 4 champions.');
        }

        // Sélection de l'équipe adverse
        $pool =$botRegion
            ? $this->cardRepository->findBy(['region' =>$botRegion])
            : $this->cardRepository->findAll();

        if (count($pool) < 4) {$pool = $this->cardRepository->findAll();$botRegion = null;
        }

        shuffle($pool);
        $botCards = array_slice($pool, 0, 4);

        [$playerTeam,$playerSynergy] = $this->buildTeam($playerCards);
        [$botTeam,$botSynergy] = $this->buildTeam($botCards);

        $botName =$botRegion
            ? 'Escouade ' . $botRegion->getNom()
            : 'Bot Runeterra (Aléatoire)';

        $initialLogs = [
            sprintf('⚔️ Le combat commence : %s vs %s !', $playerDeck->getNom(),$botName),
        ];

        if ($playerSynergy) {$initialLogs[] = sprintf('⚡ Ta synergie %s est active (+10%% ATK).', $playerSynergy);
        }
        if ($botSynergy) {$initialLogs[] = sprintf('⚡ L\'adversaire active la synergie %s (+10%% ATK).', $botSynergy);
        }

        return [
            'turn' => 1,
            'status' => 'ongoing', // ongoing | victory | defeat
            'botRegionId' => $botRegion?->getId(),
            'player' => [
                'deckId' => $playerDeck->getId(),
                'name' => $playerDeck->getNom(),
                'synergy' => $playerSynergy,
                'activeIndex' => 0,
                'team' => $playerTeam,
            ],
            'bot' => [
                'name' => $botName,
                'synergy' => $botSynergy,
                'activeIndex' => 0,
                'team' => $botTeam,
            ],
            'log' => $initialLogs,
            'lastEvents' => [],
            'botDeckId' => $botDeck?->getId()
        ];
    }

    /**
     * Exécute l'action du joueur puis la riposte du Bot.
     *
     * @param array<string, mixed> $state
     * @return array<string, mixed>
     */
    public function executePlayerAction(array $state, string $action, ?int $targetIndex = null): array
    {
        if (($state['status'] ?? '') !== 'ongoing') {
            return $state;
        }

        $events = [];
        $pIdx =$state['player']['activeIndex'];
        $bIdx =$state['bot']['activeIndex'];
        $pFighter = &$state['player']['team'][$pIdx];$bFighter = &$state['bot']['team'][$bIdx];

        if (!$pFighter['alive']) {
            return $state;
        }

        // ===== 1. TOUR DU JOUEUR =====
        if ($action === 'switch') {
            if (
                $targetIndex === null
                || !isset($state['player']['team'][$targetIndex])
                || $targetIndex ===$pIdx
                || !$state['player']['team'][$targetIndex]['alive']
            ) {
                throw new \InvalidArgumentException('Changement de champion impossible.');
            }

            $oldName =$pFighter['nom'];
            $state['player']['activeIndex'] =$targetIndex;
            $pIdx =$targetIndex;
            $pFighter = &$state['player']['team'][$pIdx];

            $this->pushLog($state, sprintf('🔄 [Tour %d] Tu remplaces %s par %s.', $state['turn'], $oldName,$pFighter['nom']));
            $events[] = ['type' => 'player_switch', 'champion' =>$pFighter['nom']];
        } elseif ($action === 'ultimate') {
            if ($pFighter['ultCharge'] < 2) {
                throw new \InvalidArgumentException('Ton Ultime n\'est pas encore chargé (2 charges requises).');
            }

            [$dmg, $isCrit] =$this->rollDamage((int) round($pFighter['atk'] * 1.6));$pFighter['ultCharge'] = 0;
            $bFighter['hp'] = max(0, $bFighter['hp'] -$dmg);

            $critTxt =$isCrit ? ' (CRITIQUE !)' : '';
            $this->pushLog($state, sprintf('🔥 [Tour %d] %s lance son ULTIME sur %s : -%d PV%s !', $state['turn'],$pFighter['nom'], $bFighter['nom'],$dmg, $critTxt));$events[] = ['type' => 'bot_hit', 'damage' => $dmg, 'isUlt' => true, 'isCrit' =>$isCrit];
        } elseif ($action === 'attack') {
            [$dmg, $isCrit] =$this->rollDamage($pFighter['atk']);$pFighter['ultCharge'] = min(2, $pFighter['ultCharge'] + 1);$bFighter['hp'] = max(0, $bFighter['hp'] -$dmg);

            $critTxt =$isCrit ? ' (CRITIQUE !)' : '';
            $this->pushLog($state, sprintf('⚔️ [Tour %d] %s attaque %s : -%d PV%s.', $state['turn'],$pFighter['nom'], $bFighter['nom'],$dmg, $critTxt));$events[] = ['type' => 'bot_hit', 'damage' => $dmg, 'isUlt' => false, 'isCrit' =>$isCrit];
        } else {
            throw new \InvalidArgumentException('Action inconnue.');
        }

        // Vérifie si le champion adverse est K.O.
        if ($bFighter['hp'] <= 0) {$bFighter['alive'] = false;
            $this->pushLog($state, sprintf('💀 %s (adversaire) est K.O. !', $bFighter['nom']));

            $nextBot = $this->findNextAliveIndex($state['bot']['team']);
            if ($nextBot === null) {$state['status'] = 'victory';
                $this->pushLog($state, '🏆 VICTOIRE ! Tu as éliminé toute l\'équipe adverse !');
                $state['lastEvents'] =$events;
                return $state;
            }

            $state['bot']['activeIndex'] =$nextBot;
            $bIdx =$nextBot;
            $bFighter = &$state['bot']['team'][$bIdx];
            $this->pushLog($state, sprintf('➡️ L\'adversaire envoie %s dans l\'arène.', $bFighter['nom']));

            // Si le bot vient de perdre son champion actif, il entre en jeu mais n'attaque pas sur le même tour
            $state['turn']++;
            $state['lastEvents'] =$events;
            return $state;
        }

        // ===== 2. RIPOSTE DU BOT IA =====
        $useUlt =$bFighter['ultCharge'] >= 2;
        if ($useUlt) {
            [$botDmg, $botCrit] =$this->rollDamage((int) round($bFighter['atk'] * 1.6));$bFighter['ultCharge'] = 0;
            $pFighter['hp'] = max(0, $pFighter['hp'] -$botDmg);

            $critTxt =$botCrit ? ' (CRITIQUE !)' : '';
            $this->pushLog($state, sprintf('💥 [Bot] %s déclenche son ULTIME sur %s : -%d PV%s !', $bFighter['nom'], $pFighter['nom'],$botDmg, $critTxt));$events[] = ['type' => 'player_hit', 'damage' => $botDmg, 'isUlt' => true, 'isCrit' =>$botCrit];
        } else {
            [$botDmg, $botCrit] =$this->rollDamage($bFighter['atk']);$bFighter['ultCharge'] = min(2, $bFighter['ultCharge'] + 1);$pFighter['hp'] = max(0, $pFighter['hp'] -$botDmg);

            $critTxt =$botCrit ? ' (CRITIQUE !)' : '';
            $this->pushLog($state, sprintf('🛡️ [Bot] %s attaque %s : -%d PV%s.', $bFighter['nom'], $pFighter['nom'],$botDmg, $critTxt));$events[] = ['type' => 'player_hit', 'damage' => $botDmg, 'isUlt' => false, 'isCrit' =>$botCrit];
        }

        // Vérifie si le champion du joueur est K.O.
        if ($pFighter['hp'] <= 0) {$pFighter['alive'] = false;
            $this->pushLog($state, sprintf('💀 Ton champion %s est K.O. !', $pFighter['nom']));

            $nextPlayer = $this->findNextAliveIndex($state['player']['team']);
            if ($nextPlayer === null) {$state['status'] = 'defeat';
                $this->pushLog($state, '☠️ DÉFAITE... Tous tes champions sont tombés au combat.');
                $state['lastEvents'] =$events;
                return $state;
            }

            $state['player']['activeIndex'] =$nextPlayer;
            $this->pushLog($state, sprintf('➡️ %s prend la relève sur le terrain !', $state['player']['team'][$nextPlayer]['nom']));
        }

        $state['turn']++;
        $state['lastEvents'] =$events;

        return $state;
    }

    /**
     * @param Card[] $cards
     * @return array{0: array<int, array<string, mixed>>, 1: ?string}
     */
    private function buildTeam(array $cards): array
    {
        $regionCounts = [];
        foreach ($cards as$card) {
            $rName =$card->getRegion()->getNom();
            $regionCounts[$rName] = ($regionCounts[$rName] ?? 0) + 1;
        }

        $synergyRegion = null;
        foreach ($regionCounts as $rName =>$count) {
            if ($count >= 2) {
                $synergyRegion =$rName;
                break;
            }
        }

        $atkMultiplier =$synergyRegion ? 1.10 : 1.0;
        $team = [];

        foreach ($cards as$card) {
            $baseAtk =$card->getAttaque() ?? 50;
            $maxHp = ($card->getPv() ?? 100) * 3;

            $team[] = [
                'id' => $card->getId(),
                'nom' => $card->getNom(),
                'titre' => $card->getTitre(),
                'image' => $card->getImage(),
                'region' => $card->getRegion()->getNom(),
                'regionColor' => $card->getRegion()->getCouleurHex(),
                'rarity' => $card->getRarity()->getNom(),
                'rarityColor' => $card->getRarity()->getCouleurHex(),
                'baseAtk' => $baseAtk,
                'atk' => (int) round($baseAtk * $atkMultiplier),
                'maxHp' => $maxHp,
                'hp' => $maxHp,
                'ultCharge' => 0,
                'alive' => true,
            ];
        }

        return [$team,$synergyRegion];
    }

    /**
     * Variation légère (±8 %) et 12 % de chance de coup critique (x1.35).
     *
     * @return array{0: int, 1: bool}
     */
    private function rollDamage(int $baseDamage): array
    {
        $variance = random_int(92, 108) / 100;
        $isCrit = random_int(1, 100) <= 12;
        $damage = (int) max(1, round($baseDamage * $variance * ($isCrit ? 1.35 : 1.0)));

        return [$damage,$isCrit];
    }

    /**
     * @param array<int, array<string, mixed>> $team
     */
    private function findNextAliveIndex(array $team): ?int
    {
        foreach ($team as $index =>$fighter) {
            if ($fighter['alive']) {
                return $index;
            }
        }

        return null;
    }

    /**
     * @param array<string, mixed> $state
     */
    private function pushLog(array &$state, string$message): void
    {
        array_unshift($state['log'],$message);
        $state['log'] = array_slice($state['log'], 0, 14);
    }
}