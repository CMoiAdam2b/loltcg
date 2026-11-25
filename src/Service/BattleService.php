<?php

namespace App\Service;

use App\Entity\BotDeck;
use App\Entity\Card;
use App\Entity\Deck;
use App\Entity\Potion;
use App\Entity\Region;
use App\Repository\CardRepository;

class BattleService
{
    private const MANA_REGEN_RATE = 0.10;
    private const MANA_ON_KILL = 20;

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
            throw new \InvalidArgumentException('Ton deck doit contenir exactement 4 champions.');
        }

    if ($botDeck !== null && count($botDeck->getCards()) === 4) {
        $botCards = $botDeck->getCards()->toArray();
        $botName = sprintf('%s [%s]', $botDeck->getNom(), $botDeck->getDifficulte());
        $botRegion = null;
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

        [$playerTeam,$playerSynergy] = $this->buildTeam($playerCards);
        [$botTeam,$botSynergy] = $this->buildTeam($botCards);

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
    public function executePlayerAction(
        array $state,
        string $action,
        ?int $targetIndex = null,
        ?Potion $potion = null,
    ): array
    {
        if (($state['status'] ?? '') !== 'ongoing') {
            return $state;
        }

        $events = [];
        $playerIndex = $state['player']['activeIndex'];
        $botIndex = $state['bot']['activeIndex'];
        if (
            !isset($state['player']['team'][$playerIndex], $state['bot']['team'][$botIndex])
            || !$state['player']['team'][$playerIndex]['alive']
        ) {
            return $state;
        }

        if ($action === 'switch') {
            if (
                $targetIndex === null
                || !isset($state['player']['team'][$targetIndex])
                || $targetIndex === $playerIndex
                || !$state['player']['team'][$targetIndex]['alive']
            ) {
                throw new \InvalidArgumentException('Changement de champion impossible.');
            }

            $oldName = $state['player']['team'][$playerIndex]['nom'];
            $state['player']['activeIndex'] = $targetIndex;
            $playerIndex = $targetIndex;
            $this->pushLog($state, sprintf(
                '🔄 [Tour %d] Tu remplaces %s par %s.',
                $state['turn'],
                $oldName,
                $state['player']['team'][$playerIndex]['nom'],
            ));
            $events[] = ['type' => 'player_switch', 'champion' => $state['player']['team'][$playerIndex]['nom']];
            $state['lastEvents'] = $events;

            return $state;
        } elseif ($action === 'use_potion') {
            if ($potion === null) {
                throw new \InvalidArgumentException('Potion invalide.');
            }

            $this->applyPotion($state, $potion, $events, $playerIndex, $botIndex);
        } elseif (in_array($action, ['attack', 'skill', 'ultimate'], true)) {
            $this->applyPlayerAttack($state, $action, $events, $playerIndex, $botIndex);
        } else {
            throw new \InvalidArgumentException('Action inconnue.');
        }

        if (!$state['bot']['team'][$botIndex]['alive']) {
            $manaRecovered = $this->awardManaForKill($state['player']['team'][$playerIndex]);
            $this->pushLog($state, sprintf(
                '💀 %s (adversaire) est K.O. ! %s récupère %d mana.',
                $state['bot']['team'][$botIndex]['nom'],
                $state['player']['team'][$playerIndex]['nom'],
                $manaRecovered,
            ));

            $nextBot = $this->findNextAliveIndex($state['bot']['team']);
            if ($nextBot === null) {
                $state['status'] = 'victory';
                $this->pushLog($state, '🏆 VICTOIRE ! Tu as éliminé toute l\'équipe adverse !');
                $state['lastEvents'] = $events;

                return $state;
            }

            $state['bot']['activeIndex'] = $nextBot;
            $this->pushLog($state, sprintf('➡️ L\'adversaire envoie %s dans l\'arène.', $state['bot']['team'][$nextBot]['nom']));
            $this->finishTurn($state);
            $state['lastEvents'] = $events;

            return $state;
        }

        $botAction = $this->chooseBotAction($state['bot']['team'][$botIndex]);
        $this->applyBotAttack($state, $botAction, $events, $playerIndex, $botIndex);
        if ($state['player']['team'][$playerIndex]['hp'] <= 0) {
            $state['player']['team'][$playerIndex]['alive'] = false;
            $manaRecovered = $this->awardManaForKill($state['bot']['team'][$botIndex]);
            $this->pushLog($state, sprintf(
                '💀 Ton champion %s est K.O. ! %s récupère %d mana.',
                $state['player']['team'][$playerIndex]['nom'],
                $state['bot']['team'][$botIndex]['nom'],
                $manaRecovered,
            ));

            $nextPlayer = $this->findNextAliveIndex($state['player']['team']);
            if ($nextPlayer === null) {
                $state['status'] = 'defeat';
                $this->pushLog($state, '☠️ DÉFAITE... Tous tes champions sont tombés au combat.');
                $state['lastEvents'] = $events;

                return $state;
            }

            $state['player']['activeIndex'] = $nextPlayer;
            $this->pushLog($state, sprintf('➡️ %s prend la relève sur le terrain !', $state['player']['team'][$nextPlayer]['nom']));
        }

        $this->finishTurn($state);
        $state['lastEvents'] = $events;

        return $state;
    }

    /**
     * @param array<string, mixed> $state
     * @param array<int, array<string, mixed>> $events
     */
    private function applyPlayerAttack(array &$state, string $action, array &$events, int $playerIndex, int $botIndex): void
    {
        $player = &$state['player']['team'][$playerIndex];
        $bot = &$state['bot']['team'][$botIndex];

        if ($action === 'attack') {
            [$damage, $isCrit] = $this->rollDamage($player['atk']);
            $label = 'attaque';
            $isUltimate = false;
        } else {
            $skillKey = $action === 'skill' ? 'basicSkill' : 'ultimate';
            $skill = $player[$skillKey];
            if ($player['mana'] < $skill['cost']) {
                throw new \InvalidArgumentException(sprintf(
                    'Mana insuffisant : %s coûte %d mana.',
                    $skill['name'],
                    $skill['cost'],
                ));
            }

            $player['mana'] -= $skill['cost'];
            $multiplier = $action === 'skill' ? 1.5 : 2.0;
            [$damage, $isCrit] = $this->rollDamage((int) round($player['atk'] * $multiplier));
            $label = sprintf('utilise %s', $skill['name']);
            $isUltimate = $action === 'ultimate';
        }

        [$damageDealt, $absorbed] = $this->dealDamage($bot, $damage);
        $this->pushLog($state, sprintf(
            '⚔️ [Tour %d] %s %s sur %s : -%d PV%s.',
            $state['turn'],
            $player['nom'],
            $label,
            $bot['nom'],
            $damageDealt,
            $isCrit ? ' (CRITIQUE !)' : '',
        ));
        if ($absorbed > 0) {
            $this->pushLog($state, sprintf('🛡️ Le bouclier de %s absorbe %d dégâts.', $bot['nom'], $absorbed));
        }
        $events[] = [
            'type' => 'bot_hit',
            'damage' => $damageDealt,
            'absorbed' => $absorbed,
            'isUlt' => $isUltimate,
            'isCrit' => $isCrit,
        ];

        if ($bot['hp'] === 0) {
            $bot['alive'] = false;
        }
    }

    /**
     * @param array<string, mixed> $state
     * @param array<int, array<string, mixed>> $events
     */
    private function applyBotAttack(array &$state, string $action, array &$events, int $playerIndex, int $botIndex): void
    {
        $bot = &$state['bot']['team'][$botIndex];
        $player = &$state['player']['team'][$playerIndex];

        if ($action === 'attack') {
            [$damage, $isCrit] = $this->rollDamage($bot['atk']);
            $label = 'attaque';
            $isUltimate = false;
        } else {
            $skillKey = $action === 'skill' ? 'basicSkill' : 'ultimate';
            $skill = $bot[$skillKey];
            $bot['mana'] -= $skill['cost'];
            $multiplier = $action === 'skill' ? 1.5 : 2.0;
            [$damage, $isCrit] = $this->rollDamage((int) round($bot['atk'] * $multiplier));
            $label = sprintf('utilise %s', $skill['name']);
            $isUltimate = $action === 'ultimate';
        }

        [$damageDealt, $absorbed] = $this->dealDamage($player, $damage);
        $this->pushLog($state, sprintf(
            '🛡️ [Bot] %s %s sur %s : -%d PV%s.',
            $bot['nom'],
            $label,
            $player['nom'],
            $damageDealt,
            $isCrit ? ' (CRITIQUE !)' : '',
        ));
        if ($absorbed > 0) {
            $this->pushLog($state, sprintf('🛡️ Le bouclier de %s absorbe %d dégâts.', $player['nom'], $absorbed));
        }
        $events[] = [
            'type' => 'player_hit',
            'damage' => $damageDealt,
            'absorbed' => $absorbed,
            'isUlt' => $isUltimate,
            'isCrit' => $isCrit,
        ];
    }

    /**
     * @param array<string, mixed> $fighter
     */
    private function chooseBotAction(array $fighter): string
    {
        if ($fighter['mana'] >= $fighter['ultimate']['cost'] && random_int(1, 100) <= 25) {
            return 'ultimate';
        }

        if ($fighter['mana'] >= $fighter['basicSkill']['cost'] && random_int(1, 100) <= 45) {
            return 'skill';
        }

        return 'attack';
    }

    /**
     * @param array<string, mixed> $fighter
     */
    private function applyPotion(
        array &$state,
        Potion $potion,
        array &$events,
        int $playerIndex,
        int $botIndex,
    ): void
    {
        $percentage = $potion->getEffectPercent();
        if ($percentage < 1 || $percentage > 100) {
            throw new \InvalidArgumentException('Le pourcentage de cette potion est invalide.');
        }

        $player = &$state['player']['team'][$playerIndex];
        $bot = &$state['bot']['team'][$botIndex];

        switch ($potion->getEffectType()) {
            case Potion::EFFECT_HEALTH:
                $amount = $this->restoreResource($player, 'hp', 'maxHp', $percentage, 'PV');
                $this->pushLog($state, sprintf(
                    '🧪 [Tour %d] %s utilise %s et récupère %d PV.',
                    $state['turn'],
                    $player['nom'],
                    $potion->getName(),
                    $amount,
                ));
                $events[] = ['type' => 'player_potion', 'effectType' => Potion::EFFECT_HEALTH, 'amount' => $amount];
                break;

            case Potion::EFFECT_MANA:
                $amount = $this->restoreResource($player, 'mana', 'maxMana', $percentage, 'mana');
                $this->pushLog($state, sprintf(
                    '🧪 [Tour %d] %s utilise %s et récupère %d mana.',
                    $state['turn'],
                    $player['nom'],
                    $potion->getName(),
                    $amount,
                ));
                $events[] = ['type' => 'player_potion', 'effectType' => Potion::EFFECT_MANA, 'amount' => $amount];
                break;

            case Potion::EFFECT_SHIELD:
                $amount = max(1, (int) ceil($player['maxHp'] * $percentage / 100));
                $player['shield'] += $amount;
                $this->pushLog($state, sprintf(
                    '🧪 [Tour %d] %s utilise %s et gagne un bouclier de %d PV.',
                    $state['turn'],
                    $player['nom'],
                    $potion->getName(),
                    $amount,
                ));
                $events[] = ['type' => 'player_potion', 'effectType' => Potion::EFFECT_SHIELD, 'amount' => $amount];
                break;

            case Potion::EFFECT_DAMAGE:
                $rawDamage = max(1, (int) ceil($bot['maxHp'] * $percentage / 100));
                [$damage, $absorbed] = $this->dealDamage($bot, $rawDamage);
                $this->pushLog($state, sprintf(
                    '🧪 [Tour %d] %s utilise %s et inflige %d dégâts à %s.',
                    $state['turn'],
                    $player['nom'],
                    $potion->getName(),
                    $rawDamage,
                    $bot['nom'],
                ));
                if ($absorbed > 0) {
                    $this->pushLog($state, sprintf('🛡️ Le bouclier de %s absorbe %d dégâts.', $bot['nom'], $absorbed));
                }
                $events[] = [
                    'type' => 'bot_hit',
                    'damage' => $damage,
                    'absorbed' => $absorbed,
                    'isUlt' => false,
                    'isCrit' => false,
                ];
                if ($bot['hp'] === 0) {
                    $bot['alive'] = false;
                }
                break;

            default:
                throw new \InvalidArgumentException('Effet de potion invalide.');
        }
    }

    /**
     * @param array<string, mixed> $fighter
     */
    private function restoreResource(
        array &$fighter,
        string $resource,
        string $maximum,
        int $percentage,
        string $label,
    ): int {
        $missing = $fighter[$maximum] - $fighter[$resource];
        if ($missing < 1) {
            throw new \InvalidArgumentException(sprintf('La ressource %s est déjà au maximum.', $label));
        }

        $restored = min($missing, max(1, (int) ceil($fighter[$maximum] * $percentage / 100)));
        $fighter[$resource] += $restored;

        return $restored;
    }

    /**
     * @param array<string, mixed> $fighter
     * @return array{0: int, 1: int}
     */
    private function dealDamage(array &$fighter, int $damage): array
    {
        $absorbed = min($fighter['shield'], $damage);
        $fighter['shield'] -= $absorbed;
        $healthDamage = $damage - $absorbed;
        $fighter['hp'] = max(0, $fighter['hp'] - $healthDamage);

        return [$healthDamage, $absorbed];
    }

    /**
     * @param array<string, mixed> $fighter
     */
    private function awardManaForKill(array &$fighter): int
    {
        $previousMana = $fighter['mana'];
        $fighter['mana'] = min($fighter['maxMana'], $fighter['mana'] + self::MANA_ON_KILL);

        return $fighter['mana'] - $previousMana;
    }

    /**
     * @param array<string, mixed> $state
     */
    private function finishTurn(array &$state): void
    {
        foreach (['player', 'bot'] as $side) {
            $index = $state[$side]['activeIndex'];
            $fighter = &$state[$side]['team'][$index];
            if ($fighter['alive']) {
                $regeneration = max(1, (int) ceil($fighter['maxMana'] * self::MANA_REGEN_RATE));
                $fighter['mana'] = min($fighter['maxMana'], $fighter['mana'] + $regeneration);
            }
        }

        $state['turn']++;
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
            $maxMana = $card->getMana() > 0 ? $card->getMana() : 100;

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
                'maxMana' => $maxMana,
                'mana' => $maxMana,
                'shield' => 0,
                'manaResource' => $card->getManaResource(),
                'basicSkill' => [
                    'name' => $card->getBasicSkillName(),
                    'description' => $card->getBasicSkillDescription(),
                    'cost' => $card->getBasicSkillCost(),
                ],
                'ultimate' => [
                    'name' => $card->getUltimateName(),
                    'description' => $card->getUltimateDescription(),
                    'cost' => $card->getUltimateCost(),
                ],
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