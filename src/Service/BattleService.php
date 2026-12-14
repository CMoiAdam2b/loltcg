<?php

namespace App\Service;

use App\Entity\BotDeck;
use App\Entity\Card;
use App\Entity\Deck;
use App\Entity\GameSettings;
use App\Entity\Potion;
use App\Entity\Region;
use App\Repository\CardRepository;
use App\Repository\GameSettingsRepository;

final readonly class BattleService
{
    public const DUEL_SIDES = ['player1', 'player2'];

    public function __construct(
        private CardRepository $cardRepository,
        private GameSettingsRepository $gameSettingsRepository,
    ) {}

    /**
     * Initialise une partie 4v4 entre le deck du joueur et un bot (aléatoire ou thématique).
     *
     * @return array<string, mixed>
     */
    public function createBattleState(Deck $playerDeck, ?Region $botRegion = null, ?BotDeck $botDeck = null): array
    {
        $settings = $this->gameSettingsRepository->getCurrent();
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

        [$playerTeam, $playerSynergy] = $this->buildTeam($playerCards, $settings);
        [$botTeam, $botSynergy] = $this->buildTeam($botCards, $settings);

        $initialLogs = [
            sprintf('⚔️ Le combat commence : %s vs %s !', $playerDeck->getNom(), $botName),
        ];

        if ($playerSynergy) {
            $initialLogs[] = sprintf(
                '⚡ Ta synergie %s est active (+%d%% ATK).',
                $playerSynergy,
                $settings->getSynergyAttackBonusPercent(),
            );
        }
        if ($botSynergy) {
            $initialLogs[] = sprintf(
                '⚡ L\'adversaire active la synergie %s (+%d%% ATK).',
                $botSynergy,
                $settings->getSynergyAttackBonusPercent(),
            );
        }

        return [
            'turn' => 1,
            'status' => 'ongoing', // ongoing | victory | defeat
            'combatRules' => $settings->toCombatRules(),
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
            'botDeckId' => $botDeck?->getId(),
        ];
    }

    /**
     * Initialise un duel PvP 4v4 entre deux decks de joueurs, avec les règles de l'arène.
     *
     * @return array<string, mixed>
     */
    public function createDuelState(Deck $deck1, Deck $deck2): array
    {
        $settings = $this->gameSettingsRepository->getCurrent();
        $sides = [];
        $synergyLogs = [];

        foreach (['player1' => $deck1, 'player2' => $deck2] as $side => $deck) {
            $cards = $deck->getCards()->toArray();
            if (count($cards) !== 4) {
                throw new \InvalidArgumentException(sprintf(
                    'Le deck « %s » doit contenir exactement 4 champions.',
                    (string) $deck->getNom(),
                ));
            }

            [$team, $synergy] = $this->buildTeam($cards, $settings);
            $playerName = (string) ($deck->getUser()?->getUsername() ?? 'Invocateur');

            $sides[$side] = [
                'userId' => $deck->getUser()?->getId(),
                'playerName' => $playerName,
                'deckId' => $deck->getId(),
                'name' => $deck->getNom(),
                'synergy' => $synergy,
                'activeIndex' => 0,
                'team' => $team,
            ];

            if ($synergy) {
                $synergyLogs[] = sprintf(
                    '⚡ %s active la synergie %s (+%d%% ATK).',
                    $playerName,
                    $synergy,
                    $settings->getSynergyAttackBonusPercent(),
                );
            }
        }

        return [
            'mode' => 'pvp',
            'turn' => 1,
            'status' => 'ongoing',
            'winnerSide' => null,
            'endReason' => null,
            'combatRules' => $settings->toCombatRules(),
            'player1' => $sides['player1'],
            'player2' => $sides['player2'],
            'log' => [
                sprintf(
                    '⚔️ Le duel commence : %s vs %s !',
                    $sides['player1']['playerName'],
                    $sides['player2']['playerName'],
                ),
                ...$synergyLogs,
            ],
            'lastEvents' => [],
        ];
    }

    /**
     * Exécute l'action d'un camp PvP sans riposte automatique.
     *
     * @param array<string, mixed> $state
     *
     * @return array<string, mixed>
     */
    public function executeDuelAction(
        array $state,
        string $actorSide,
        string $action,
        ?int $targetIndex = null,
        ?Potion $potion = null,
    ): array {
        if (!in_array($actorSide, self::DUEL_SIDES, true)) {
            throw new \InvalidArgumentException('Camp de duel invalide.');
        }
        if (($state['status'] ?? '') !== 'ongoing') {
            throw new \InvalidArgumentException('Ce duel est terminé.');
        }

        $opponentSide = $actorSide === 'player1' ? 'player2' : 'player1';
        $rules = $state['combatRules'] ?? $this->gameSettingsRepository->getCurrent()->toCombatRules();
        $rules['ultimateCooldownTurns'] ??= 3;
        $state['combatRules'] = $rules;

        $view = [
            'turn' => $state['turn'],
            'log' => $state['log'],
            'player' => $state[$actorSide],
            'bot' => $state[$opponentSide],
        ];

        $actorIndex = $view['player']['activeIndex'];
        $opponentIndex = $view['bot']['activeIndex'];
        if (
            !isset($view['player']['team'][$actorIndex], $view['bot']['team'][$opponentIndex])
            || !$view['player']['team'][$actorIndex]['alive']
        ) {
            throw new \InvalidArgumentException('Aucun champion actif disponible.');
        }

        $events = [];

        if ($action === 'switch') {
            if (
                $targetIndex === null
                || !isset($view['player']['team'][$targetIndex])
                || $targetIndex === $actorIndex
                || !$view['player']['team'][$targetIndex]['alive']
            ) {
                throw new \InvalidArgumentException('Changement de champion impossible.');
            }

            $oldName = $view['player']['team'][$actorIndex]['nom'];
            $view['player']['activeIndex'] = $targetIndex;
            $this->pushLog($view, sprintf(
                '🔄 [Tour %d] %s remplace %s par %s.',
                $view['turn'],
                $view['player']['playerName'],
                $oldName,
                $view['player']['team'][$targetIndex]['nom'],
            ));
            $events[] = [
                'type' => 'switch',
                'side' => $actorSide,
                'champion' => $view['player']['team'][$targetIndex]['nom'],
            ];
        } elseif ($action === 'use_potion') {
            if ($potion === null) {
                throw new \InvalidArgumentException('Potion invalide.');
            }

            $this->applyPotion($view, $potion, $events, $actorIndex, $opponentIndex);
            $this->advanceUltimateCooldown($view['player']['team'][$actorIndex], $action);
        } elseif (in_array($action, ['attack', 'skill', 'ultimate'], true)) {
            $this->applyPlayerAttack($view, $action, $events, $actorIndex, $opponentIndex, $rules);
            $this->advanceUltimateCooldown($view['player']['team'][$actorIndex], $action);
        } else {
            throw new \InvalidArgumentException('Action inconnue.');
        }

        $activeIndex = $view['player']['activeIndex'];
        $finished = false;

        if (!$view['bot']['team'][$opponentIndex]['alive']) {
            $manaRecovered = $this->awardManaForKill($view['player']['team'][$activeIndex], $rules);
            $this->pushLog($view, sprintf(
                '💀 %s (%s) est K.O. ! %s récupère %d mana.',
                $view['bot']['team'][$opponentIndex]['nom'],
                $view['bot']['playerName'],
                $view['player']['team'][$activeIndex]['nom'],
                $manaRecovered,
            ));

            $nextOpponent = $this->findNextAliveIndex($view['bot']['team']);
            if ($nextOpponent === null) {
                $finished = true;
                $this->pushLog($view, sprintf(
                    '🏆 %s remporte le duel en éliminant toute l\'équipe adverse !',
                    $view['player']['playerName'],
                ));
            } else {
                $view['bot']['activeIndex'] = $nextOpponent;
                $this->pushLog($view, sprintf(
                    '➡️ %s envoie %s dans l\'arène.',
                    $view['bot']['playerName'],
                    $view['bot']['team'][$nextOpponent]['nom'],
                ));
            }
        }

        if (!$finished) {
            $this->regenerateMana($view['player']['team'][$activeIndex], $rules);
            ++$view['turn'];
        }

        $state[$actorSide] = $view['player'];
        $state[$opponentSide] = $view['bot'];
        $state['log'] = $view['log'];
        $state['turn'] = $view['turn'];
        $state['lastEvents'] = array_map(
            static function (array $event) use ($actorSide, $opponentSide): array {
                if ($event['type'] === 'bot_hit') {
                    $event['type'] = 'hit';
                    $event['targetSide'] = $opponentSide;
                } elseif ($event['type'] === 'player_potion') {
                    $event['type'] = 'potion';
                    $event['side'] = $actorSide;
                }

                return $event;
            },
            $events,
        );

        if ($finished) {
            $state['status'] = 'finished';
            $state['winnerSide'] = $actorSide;
            $state['endReason'] = 'ko';
        }

        return $state;
    }

    /**
     * Exécute l'action du joueur puis la riposte du Bot.
     *
     * @param array<string, mixed> $state
     *
     * @return array<string, mixed>
     */
    public function executePlayerAction(
        array $state,
        string $action,
        ?int $targetIndex = null,
        ?Potion $potion = null,
    ): array {
        if (($state['status'] ?? '') !== 'ongoing') {
            return $state;
        }

        $rules = $state['combatRules'] ?? $this->gameSettingsRepository->getCurrent()->toCombatRules();
        $rules['ultimateCooldownTurns'] ??= 3;
        $state['combatRules'] = $rules;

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
        }

        if ($action === 'use_potion') {
            if ($potion === null) {
                throw new \InvalidArgumentException('Potion invalide.');
            }

            $this->applyPotion($state, $potion, $events, $playerIndex, $botIndex);
        } elseif (in_array($action, ['attack', 'skill', 'ultimate'], true)) {
            $this->applyPlayerAttack($state, $action, $events, $playerIndex, $botIndex, $rules);
        } else {
            throw new \InvalidArgumentException('Action inconnue.');
        }

        $this->advanceUltimateCooldown($state['player']['team'][$playerIndex], $action);

        if (!$state['bot']['team'][$botIndex]['alive']) {
            $manaRecovered = $this->awardManaForKill($state['player']['team'][$playerIndex], $rules);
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
            $this->pushLog($state, sprintf(
                '➡️ L\'adversaire envoie %s dans l\'arène.',
                $state['bot']['team'][$nextBot]['nom'],
            ));
            $this->finishTurn($state, $rules);
            $state['lastEvents'] = $events;

            return $state;
        }

        $botAction = $this->chooseBotAction($state['bot']['team'][$botIndex], $rules);
        $this->applyBotAttack($state, $botAction, $events, $playerIndex, $botIndex, $rules);
        if ($state['player']['team'][$playerIndex]['hp'] <= 0) {
            $state['player']['team'][$playerIndex]['alive'] = false;
            $manaRecovered = $this->awardManaForKill($state['bot']['team'][$botIndex], $rules);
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
            $this->pushLog($state, sprintf(
                '➡️ %s prend la relève sur le terrain !',
                $state['player']['team'][$nextPlayer]['nom'],
            ));
        }

        $this->finishTurn($state, $rules);
        $state['lastEvents'] = $events;

        return $state;
    }

    /**
     * @param array<string, mixed> $state
     * @param list<array<string, mixed>> $events
     * @param array<string, int> $rules
     */
    private function applyPlayerAttack(
        array &$state,
        string $action,
        array &$events,
        int $playerIndex,
        int $botIndex,
        array $rules,
    ): void {
        $player = &$state['player']['team'][$playerIndex];
        $bot = &$state['bot']['team'][$botIndex];

        if ($action === 'attack') {
            [$damage, $isCrit] = $this->rollDamage($player['atk'], $rules);
            $label = 'attaque';
            $isUltimate = false;
        } else {
            $skillKey = $action === 'skill' ? 'basicSkill' : 'ultimate';
            $skill = $player[$skillKey];
            $cooldownRemaining = $player['ultimateCooldownRemaining'] ?? 0;
            if ($action === 'ultimate' && $cooldownRemaining > 0) {
                throw new \InvalidArgumentException(sprintf(
                    'Ultime en recharge pendant encore %d tour(s) avec ce champion.',
                    $cooldownRemaining,
                ));
            }
            if ($player['mana'] < $skill['cost']) {
                throw new \InvalidArgumentException(sprintf(
                    'Mana insuffisant : %s coûte %d mana.',
                    $skill['name'],
                    $skill['cost'],
                ));
            }

            $player['mana'] -= $skill['cost'];
            if ($action === 'ultimate') {
                $player['ultimateCooldownRemaining'] = $rules['ultimateCooldownTurns'];
            }
            $damagePercent = $action === 'skill'
                ? $rules['basicSkillDamagePercent']
                : $rules['ultimateDamagePercent'];
            [$damage, $isCrit] = $this->rollDamage((int) round($player['atk'] * $damagePercent / 100), $rules);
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
     * @param list<array<string, mixed>> $events
     * @param array<string, int> $rules
     */
    private function applyBotAttack(
        array &$state,
        string $action,
        array &$events,
        int $playerIndex,
        int $botIndex,
        array $rules,
    ): void {
        $bot = &$state['bot']['team'][$botIndex];
        $player = &$state['player']['team'][$playerIndex];

        if ($action === 'attack') {
            [$damage, $isCrit] = $this->rollDamage($bot['atk'], $rules);
            $label = 'attaque';
            $isUltimate = false;
        } else {
            $skillKey = $action === 'skill' ? 'basicSkill' : 'ultimate';
            $skill = $bot[$skillKey];
            if ($action === 'ultimate' && ($bot['ultimateCooldownRemaining'] ?? 0) > 0) {
                throw new \LogicException('L’IA a tenté d’utiliser un ultime encore en recharge.');
            }
            $bot['mana'] -= $skill['cost'];
            if ($action === 'ultimate') {
                $bot['ultimateCooldownRemaining'] = $rules['ultimateCooldownTurns'];
            }
            $damagePercent = $action === 'skill'
                ? $rules['basicSkillDamagePercent']
                : $rules['ultimateDamagePercent'];
            [$damage, $isCrit] = $this->rollDamage((int) round($bot['atk'] * $damagePercent / 100), $rules);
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
        $this->advanceUltimateCooldown($bot, $action);
    }

    /**
     * @param array<string, mixed> $fighter
     * @param array<string, int> $rules
     */
    private function chooseBotAction(array $fighter, array $rules): string
    {
        if (
            $fighter['mana'] >= $fighter['ultimate']['cost']
            && ($fighter['ultimateCooldownRemaining'] ?? 0) === 0
            && random_int(1, 100) <= $rules['botUltimateChancePercent']
        ) {
            return 'ultimate';
        }

        if (
            $fighter['mana'] >= $fighter['basicSkill']['cost']
            && random_int(1, 100) <= $rules['botSkillChancePercent']
        ) {
            return 'skill';
        }

        return 'attack';
    }

    /**
     * @param array<string, mixed> $state
     * @param list<array<string, mixed>> $events
     */
    private function applyPotion(
        array &$state,
        Potion $potion,
        array &$events,
        int $playerIndex,
        int $botIndex,
    ): void {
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
     *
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
     * @param array<string, int> $rules
     */
    private function awardManaForKill(array &$fighter, array $rules): int
    {
        $previousMana = $fighter['mana'];
        $fighter['mana'] = min($fighter['maxMana'], $fighter['mana'] + $rules['manaOnKill']);

        return $fighter['mana'] - $previousMana;
    }

    /**
     * @param array<string, mixed> $state
     * @param array<string, int> $rules
     */
    private function finishTurn(array &$state, array $rules): void
    {
        foreach (['player', 'bot'] as $side) {
            $index = $state[$side]['activeIndex'];
            $fighter = &$state[$side]['team'][$index];
            if ($fighter['alive']) {
                $regeneration = (int) ceil($fighter['maxMana'] * $rules['manaRegenerationPercent'] / 100);
                $fighter['mana'] = min($fighter['maxMana'], $fighter['mana'] + $regeneration);
            }
            unset($fighter);
        }

        ++$state['turn'];
    }

    /**
     * Régénère le mana d'un combattant à la fin de son tour.
     *
     * @param array<string, mixed> $fighter
     * @param array<string, int> $rules
     */
    private function regenerateMana(array &$fighter, array $rules): void
    {
        if (!$fighter['alive']) {
            return;
        }

        $regeneration = (int) ceil($fighter['maxMana'] * $rules['manaRegenerationPercent'] / 100);
        $fighter['mana'] = min($fighter['maxMana'], $fighter['mana'] + $regeneration);
    }

    /**
     * @param array<string, mixed> $fighter
     */
    private function advanceUltimateCooldown(array &$fighter, string $action): void
    {
        if ($action !== 'ultimate' && ($fighter['ultimateCooldownRemaining'] ?? 0) > 0) {
            --$fighter['ultimateCooldownRemaining'];
        }
    }

    /**
     * @param Card[] $cards
     *
     * @return array{0: list<array<string, mixed>>, 1: ?string}
     */
    private function buildTeam(array $cards, GameSettings $settings): array
    {
        $regionCounts = [];
        foreach ($cards as $card) {
            $regionName = $card->getRegion()->getNom();
            $regionCounts[$regionName] = ($regionCounts[$regionName] ?? 0) + 1;
        }

        $synergyRegion = null;
        foreach ($regionCounts as $regionName => $count) {
            if ($count >= $settings->getSynergyMinChampionCount()) {
                $synergyRegion = $regionName;
                break;
            }
        }

        $atkMultiplier = $synergyRegion
            ? 1 + $settings->getSynergyAttackBonusPercent() / 100
            : 1.0;
        $team = [];

        foreach ($cards as $card) {
            $baseAtk = $card->getAttaque() ?? 50;
            $maxHp = ($card->getPv() ?? 100) * 3;
            $maxMana = $card->getMana() > 0 ? $card->getMana() : $settings->getDefaultMaxMana();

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
                'ultimateCooldownRemaining' => 0,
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

        return [$team, $synergyRegion];
    }

    /**
     * Variation de dégâts et coup critique selon les règles configurées en base.
     *
     * @param array<string, int> $rules
     *
     * @return array{0: int, 1: bool}
     */
    private function rollDamage(int $baseDamage, array $rules): array
    {
        // Bornes ordonnées : évite une ValueError si l'admin inverse min et max.
        $minVariance = min($rules['damageVarianceMinPercent'], $rules['damageVarianceMaxPercent']);
        $maxVariance = max($rules['damageVarianceMinPercent'], $rules['damageVarianceMaxPercent']);

        $variance = random_int($minVariance, $maxVariance) / 100;
        $isCrit = random_int(1, 100) <= $rules['criticalChancePercent'];
        $criticalMultiplier = $rules['criticalDamagePercent'] / 100;
        $damage = (int) max(1, round($baseDamage * $variance * ($isCrit ? $criticalMultiplier : 1.0)));

        return [$damage, $isCrit];
    }

    /**
     * @param list<array<string, mixed>> $team
     */
    private function findNextAliveIndex(array $team): ?int
    {
        foreach ($team as $index => $fighter) {
            if ($fighter['alive']) {
                return $index;
            }
        }

        return null;
    }

    /**
     * @param array<string, mixed> $state
     */
    private function pushLog(array &$state, string $message): void
    {
        array_unshift($state['log'], $message);
        $state['log'] = array_slice($state['log'], 0, 14);
    }
}
