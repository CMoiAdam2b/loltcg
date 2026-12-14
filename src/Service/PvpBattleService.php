<?php

namespace App\Service;

use App\Dto\PvpActionPayload;
use App\Entity\Deck;
use App\Entity\Potion;
use App\Entity\PvpMatch;
use App\Entity\User;
use App\Repository\GameSettingsRepository;
use App\Repository\PvpMatchRepository;
use App\Repository\UserPotionRepository;
use Doctrine\DBAL\LockMode;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\EntityManagerInterface;

final readonly class PvpBattleService
{
    public const STATUS_WAITING = 'waiting';
    public const STATUS_ONGOING = 'ongoing';
    public const STATUS_FINISHED = 'finished';
    public const STATUS_CANCELLED = 'cancelled';

    public const END_KO = 'ko';
    public const END_FORFEIT = 'forfeit';
    public const END_TIMEOUT = 'timeout';

    public const TURN_TIMEOUT_SECONDS = 60;

    private const HEARTBEAT_THROTTLE_SECONDS = 5;
    private const DECK_SIZE = 4;
    private const LOG_SIZE = 14;
    private const INVITE_CODE_ALPHABET = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';
    private const INVITE_CODE_LENGTH = 8;

    public function __construct(
        private EntityManagerInterface $entityManager,
        private PvpMatchRepository $pvpMatchRepository,
        private UserPotionRepository $userPotionRepository,
        private GameSettingsRepository $gameSettingsRepository,
        private BattleService $battleService,
        private PotionShopService $potionShopService,
    ) {}

    /**
     * Crée un salon privé et renvoie le code à partager avec l'adversaire.
     */
    public function createRoom(User $user, Deck $deck): PvpMatch
    {
        $this->assertDeckPlayable($user, $deck);
        $this->assertNoActiveMatch($user);

        return $this->entityManager->wrapInTransaction(function (EntityManagerInterface $entityManager) use ($user, $deck): PvpMatch {
            $entityManager->refresh($user, LockMode::PESSIMISTIC_WRITE);
            $this->assertNoActiveMatch($user);

            $now = new \DateTimeImmutable();
            $match = new PvpMatch();
            $match->setPlayer1($user);
            $match->setDeck1($deck);
            $match->setInviteCode($this->generateInviteCode());
            $match->setStatus(self::STATUS_WAITING);
            $match->setLastActionAt($now);
            $entityManager->persist($match);
            $entityManager->flush();

            return $match;
        });
    }

    /**
     * Rejoint un salon en attente avec son code d'invitation.
     */
    public function joinRoom(User $user, Deck $deck, string $inviteCode): PvpMatch
    {
        $this->assertDeckPlayable($user, $deck);
        $inviteCode = strtoupper(trim($inviteCode));
        if (preg_match('/\A[A-HJ-NP-Z2-9]{8}\z/', $inviteCode) !== 1) {
            throw new PvpActionException('Le code de partie doit contenir 8 caractères valides.');
        }
        $this->assertNoActiveMatch($user);

        return $this->entityManager->wrapInTransaction(function (EntityManagerInterface $entityManager) use ($user, $deck, $inviteCode): PvpMatch {
            $entityManager->refresh($user, LockMode::PESSIMISTIC_WRITE);
            $this->assertNoActiveMatch($user);

            $match = $this->pvpMatchRepository->findWaitingByInviteCodeForUpdate($inviteCode);
            if ($match === null) {
                throw new PvpActionException('Aucune partie en attente ne correspond à ce code.');
            }
            if ($match->getPlayer1()?->getId() === $user->getId()) {
                throw new PvpActionException('Tu ne peux pas rejoindre ta propre partie.');
            }

            $now = new \DateTimeImmutable();
            $match->setPlayer2($user);
            $match->setDeck2($deck);
            $this->startMatch($match, $now);
            $entityManager->flush();

            return $match;
        });
    }

    /**
     * Annule un duel encore en attente (réservé à son créateur).
     */
    public function cancel(PvpMatch $match, User $user): void
    {
        $this->assertCanCancel($match, $user);

        $this->entityManager->wrapInTransaction(function (EntityManagerInterface $entityManager) use ($match, $user): void {
            $entityManager->refresh($match, LockMode::PESSIMISTIC_WRITE);
            $this->assertCanCancel($match, $user);

            $now = new \DateTimeImmutable();
            $match->setStatus(self::STATUS_CANCELLED);
            $match->setCompletedAt($now);
            $match->setLastActionAt($now);
            $entityManager->flush();
        });
    }

    /**
     * Signale que le créateur d'un duel en attente est toujours présent dans le lobby.
     * Mise à jour ciblée d'une seule colonne, limitée à une écriture toutes les 5 secondes.
     */
    public function heartbeat(PvpMatch $match, User $user): void
    {
        if (
            $match->getStatus() !== self::STATUS_WAITING
            || $match->getPlayer1()?->getId() !== $user->getId()
            || $match->getId() === null
        ) {
            return;
        }

        $now = new \DateTimeImmutable();
        $last = $match->getLastActionAt();
        if ($last !== null && $last > $now->modify(sprintf('-%d seconds', self::HEARTBEAT_THROTTLE_SECONDS))) {
            return;
        }

        $this->entityManager->createQueryBuilder()
            ->update(PvpMatch::class, 'm')
            ->set('m.lastActionAt', ':now')
            ->where('m.id = :id')
            ->andWhere('m.status = :waiting')
            ->setParameter('now', $now, Types::DATETIME_IMMUTABLE)
            ->setParameter('id', $match->getId())
            ->setParameter('waiting', self::STATUS_WAITING)
            ->getQuery()
            ->execute();

        $match->setLastActionAt($now);
    }

    /**
     * Exécute l'action du joueur dont c'est le tour, puis passe la main à l'adversaire.
     */
    public function executeAction(
        PvpMatch $match,
        User $actor,
        string $action,
        ?int $targetIndex = null,
        ?Potion $potion = null,
    ): PvpMatch {
        if (!in_array($action, PvpActionPayload::ACTIONS, true)) {
            throw new PvpActionException('Action inconnue.');
        }
        if ($action === 'use_potion') {
            if ($potion === null) {
                throw new PvpActionException('Potion invalide.');
            }
            $this->assertOwnsPotion($actor, $potion);
        }
        $this->assertCanAct($match, $actor);

        return $this->entityManager->wrapInTransaction(function (EntityManagerInterface $entityManager) use ($match, $actor, $action, $targetIndex, $potion): PvpMatch {
            $this->lockMatchAndPlayers($entityManager, $match);
            $this->assertCanAct($match, $actor);

            $state = $match->getState();
            if (!is_array($state)) {
                throw new \LogicException('L’état du duel est introuvable.');
            }

            $side = $this->sideOf($match, $actor);

            if ($action === 'use_potion' && $potion !== null) {
                $this->consumePotion($entityManager, $actor, $potion);
            }

            try {
                $newState = $this->battleService->executeDuelAction($state, $side, $action, $targetIndex, $potion);
            } catch (\InvalidArgumentException $exception) {
                throw new PvpActionException($exception->getMessage(), 0, $exception);
            }

            $now = new \DateTimeImmutable();
            $match->setState($newState);
            $match->setLastActionAt($now);

            if (($newState['status'] ?? null) === self::STATUS_FINISHED) {
                $winnerSide = in_array($newState['winnerSide'] ?? null, ['player1', 'player2'], true)
                    ? $newState['winnerSide']
                    : $side;
                $this->finish($match, $this->playerOnSide($match, $winnerSide), self::END_KO, $now);
            } else {
                $match->setCurrentTurnUserId($this->opponentOf($match, $actor)->getId());
            }

            $entityManager->flush();

            return $match;
        });
    }

    /**
     * Abandon : l'adversaire remporte le duel sans récompense de défaite pour l'abandonnant.
     */
    public function forfeit(PvpMatch $match, User $user): PvpMatch
    {
        $this->assertOngoingParticipant($match, $user);

        return $this->entityManager->wrapInTransaction(function (EntityManagerInterface $entityManager) use ($match, $user): PvpMatch {
            $this->lockMatchAndPlayers($entityManager, $match);
            $this->assertOngoingParticipant($match, $user);

            $this->finish($match, $this->opponentOf($match, $user), self::END_FORFEIT, new \DateTimeImmutable());
            $entityManager->flush();

            return $match;
        });
    }

    /**
     * Victoire par forfait si l'adversaire n'a pas joué depuis plus de TURN_TIMEOUT_SECONDS.
     */
    public function claimTimeout(PvpMatch $match, User $user): PvpMatch
    {
        $this->assertCanClaimTimeout($match, $user);

        return $this->entityManager->wrapInTransaction(function (EntityManagerInterface $entityManager) use ($match, $user): PvpMatch {
            $this->lockMatchAndPlayers($entityManager, $match);
            $this->assertCanClaimTimeout($match, $user);

            $this->finish($match, $user, self::END_TIMEOUT, new \DateTimeImmutable());
            $entityManager->flush();

            return $match;
        });
    }

    public function isParticipant(PvpMatch $match, User $user): bool
    {
        $userId = $user->getId();

        return $userId !== null
            && ($match->getPlayer1()?->getId() === $userId || $match->getPlayer2()?->getId() === $userId);
    }

    /**
     * @return array<string, mixed>
     */
    public function buildView(PvpMatch $match, User $viewer): array
    {
        $side = $this->sideOf($match, $viewer);
        $opponentSide = $side === 'player1' ? 'player2' : 'player1';
        $opponent = $side === 'player1' ? $match->getPlayer2() : $match->getPlayer1();
        $state = $match->getState() ?? [];
        $status = $match->getStatus();

        $isOngoing = $status === self::STATUS_ONGOING;
        $isMyTurn = $isOngoing && $match->getCurrentTurnUserId() === $viewer->getId();
        $inactivityRemaining = $isOngoing
            ? max(0, self::TURN_TIMEOUT_SECONDS - $this->secondsSinceLastAction($match))
            : 0;

        $result = null;
        $reward = 0;
        if ($status === self::STATUS_FINISHED) {
            $iWon = $match->getWinner()?->getId() === $viewer->getId();
            $result = $iWon ? 'victory' : 'defeat';
            $rewards = is_array($state['rewards'] ?? null) ? $state['rewards'] : [];
            $reward = (int) ($iWon ? ($rewards['winner'] ?? $match->getRewardWinner()) : ($rewards['loser'] ?? 0));
        }

        $lastActionAt = $match->getLastActionAt() ?? $match->getCreatedAt();

        return [
            'matchId' => $match->getId(),
            'status' => $status,
            'version' => sprintf('%s-%d-%d', $status, $lastActionAt->getTimestamp(), (int) ($state['turn'] ?? 0)),
            'mySide' => $side,
            'myName' => $viewer->getUsername(),
            'opponentName' => $opponent?->getUsername(),
            'isMyTurn' => $isMyTurn,
            'turn' => (int) ($state['turn'] ?? 0),
            'me' => $state[$side] ?? null,
            'opponent' => $state[$opponentSide] ?? null,
            'log' => is_array($state['log'] ?? null) ? $state['log'] : [],
            'lastEvents' => is_array($state['lastEvents'] ?? null) ? $state['lastEvents'] : [],
            'combatRules' => is_array($state['combatRules'] ?? null) ? $state['combatRules'] : [],
            'inventory' => $isOngoing ? $this->potionShopService->getBattleInventory($viewer) : [],
            'timeoutSeconds' => self::TURN_TIMEOUT_SECONDS,
            'inactivityRemaining' => $inactivityRemaining,
            'canClaimTimeout' => $isOngoing && !$isMyTurn && $inactivityRemaining === 0,
            'result' => $result,
            'endReason' => $state['endReason'] ?? null,
            'reward' => $reward,
            'playerPieces' => $viewer->getPieces(),
        ];
    }

    private function startMatch(PvpMatch $match, \DateTimeImmutable $now): void
    {
        $deck1 = $match->getDeck1();
        $deck2 = $match->getDeck2();
        $player1 = $match->getPlayer1();
        $player2 = $match->getPlayer2();
        if ($deck1 === null || $deck2 === null || $player1 === null || $player2 === null) {
            throw new \LogicException('Un duel ne peut démarrer qu’avec deux joueurs et deux decks.');
        }

        try {
            $state = $this->battleService->createDuelState($deck1, $deck2);
        } catch (\InvalidArgumentException $exception) {
            throw new PvpActionException($exception->getMessage(), 0, $exception);
        }

        $starter = random_int(0, 1) === 0 ? $player1 : $player2;
        $state['endReason'] = null;
        $state['rewards'] = null;
        $this->pushLog($state, sprintf(
            '🎲 %s affronte %s. %s commence !',
            $player1->getUsername(),
            $player2->getUsername(),
            $starter->getUsername(),
        ));

        $match->setState($state);
        $match->setStatus(self::STATUS_ONGOING);
        $match->setCurrentTurnUserId($starter->getId());
        $match->setLastActionAt($now);
    }

    private function finish(PvpMatch $match, User $winner, string $reason, \DateTimeImmutable $now): void
    {
        $settings = $this->gameSettingsRepository->getCurrent();
        $loser = $this->opponentOf($match, $winner);

        $winnerReward = max(0, $settings->getPvpVictoryReward());
        $loserReward = $reason === self::END_KO ? max(0, $settings->getPvpDefeatReward()) : 0;

        $winner->setPieces($winner->getPieces() + $winnerReward);
        $loser->setPieces($loser->getPieces() + $loserReward);

        $state = $match->getState() ?? [];
        $state['status'] = self::STATUS_FINISHED;
        $state['winnerSide'] = $this->sideOf($match, $winner);
        $state['endReason'] = $reason;
        $state['rewards'] = ['winner' => $winnerReward, 'loser' => $loserReward];
        $this->pushLog($state, match ($reason) {
            self::END_FORFEIT => sprintf('🏳️ %s abandonne. %s remporte le duel !', $loser->getUsername(), $winner->getUsername()),
            self::END_TIMEOUT => sprintf('⏱️ %s n’a pas joué à temps. %s remporte le duel par forfait !', $loser->getUsername(), $winner->getUsername()),
            default => sprintf('🏆 %s remporte le duel !', $winner->getUsername()),
        });

        $match->setState($state);
        $match->setStatus(self::STATUS_FINISHED);
        $match->setWinner($winner);
        $match->setRewardWinner($winnerReward);
        $match->setCurrentTurnUserId(null);
        $match->setCompletedAt($now);
        $match->setLastActionAt($now);
    }

    private function lockMatchAndPlayers(EntityManagerInterface $entityManager, PvpMatch $match): void
    {
        $entityManager->refresh($match, LockMode::PESSIMISTIC_WRITE);

        $players = array_values(array_filter(
            [$match->getPlayer1(), $match->getPlayer2()],
            static fn (?User $player): bool => $player !== null,
        ));
        usort($players, static fn (User $a, User $b): int => $a->getId() <=> $b->getId());

        foreach ($players as $player) {
            $entityManager->refresh($player, LockMode::PESSIMISTIC_WRITE);
        }
    }

    private function consumePotion(EntityManagerInterface $entityManager, User $user, Potion $potion): void
    {
        $inventoryItem = $this->userPotionRepository->findOneBy(['user' => $user, 'potion' => $potion]);
        if ($inventoryItem === null) {
            throw new PvpActionException('Tu ne possèdes pas cette potion.');
        }

        $entityManager->refresh($inventoryItem, LockMode::PESSIMISTIC_WRITE);
        if ($inventoryItem->getQuantity() < 1) {
            throw new PvpActionException('Tu ne possèdes pas cette potion.');
        }

        $inventoryItem->setQuantity($inventoryItem->getQuantity() - 1);
    }

    private function assertDeckPlayable(User $user, Deck $deck): void
    {
        if ($deck->getUser()?->getId() !== $user->getId()) {
            throw new PvpActionException('Ce deck ne t’appartient pas.');
        }

        if ($deck->getCards()->count() !== self::DECK_SIZE) {
            throw new PvpActionException('Ton deck doit contenir exactement 4 champions.');
        }
    }

    private function assertNoActiveMatch(User $user): void
    {
        if ($this->pvpMatchRepository->findActiveForUser($user) !== null) {
            throw new PvpActionException('Tu as déjà un duel en attente ou en cours.');
        }
    }

    private function generateInviteCode(): string
    {
        do {
            $code = '';
            for ($index = 0; $index < self::INVITE_CODE_LENGTH; $index++) {
                $code .= self::INVITE_CODE_ALPHABET[random_int(0, strlen(self::INVITE_CODE_ALPHABET) - 1)];
            }
        } while ($this->pvpMatchRepository->findOneBy(['inviteCode' => $code]) !== null);

        return $code;
    }

    private function assertOwnsPotion(User $user, Potion $potion): void
    {
        foreach ($this->potionShopService->getBattleInventory($user) as $item) {
            if ($item['id'] === $potion->getId()) {
                return;
            }
        }

        throw new PvpActionException('Tu ne possèdes pas cette potion.');
    }

    private function assertCanCancel(PvpMatch $match, User $user): void
    {
        if ($match->getPlayer1()?->getId() !== $user->getId()) {
            throw new PvpActionException('Seul le créateur du salon peut l’annuler.');
        }
        if ($match->getStatus() !== self::STATUS_WAITING) {
            throw new PvpActionException('Ce duel n’est plus en attente : un adversaire l’a déjà rejoint.');
        }
    }

    private function assertOngoingParticipant(PvpMatch $match, User $user): void
    {
        if (!$this->isParticipant($match, $user)) {
            throw new PvpActionException('Tu ne participes pas à ce duel.');
        }
        if ($match->getStatus() !== self::STATUS_ONGOING) {
            throw new PvpActionException('Ce duel n’est pas en cours.');
        }
    }

    private function assertCanAct(PvpMatch $match, User $actor): void
    {
        $this->assertOngoingParticipant($match, $actor);

        if ($match->getCurrentTurnUserId() !== $actor->getId()) {
            throw new PvpActionException('Ce n’est pas ton tour.');
        }
    }

    private function assertCanClaimTimeout(PvpMatch $match, User $user): void
    {
        $this->assertOngoingParticipant($match, $user);

        if ($match->getCurrentTurnUserId() === $user->getId()) {
            throw new PvpActionException('C’est à toi de jouer : tu ne peux pas réclamer la victoire par forfait.');
        }

        $remaining = self::TURN_TIMEOUT_SECONDS - $this->secondsSinceLastAction($match);
        if ($remaining > 0) {
            throw new PvpActionException(sprintf(
                'Ton adversaire a encore %d seconde(s) pour jouer.',
                $remaining,
            ));
        }
    }

    private function secondsSinceLastAction(PvpMatch $match): int
    {
        $lastActionAt = $match->getLastActionAt() ?? $match->getCreatedAt();

        return max(0, (new \DateTimeImmutable())->getTimestamp() - $lastActionAt->getTimestamp());
    }

    private function sideOf(PvpMatch $match, User $user): string
    {
        $userId = $user->getId();
        if ($userId !== null && $match->getPlayer1()?->getId() === $userId) {
            return 'player1';
        }
        if ($userId !== null && $match->getPlayer2()?->getId() === $userId) {
            return 'player2';
        }

        throw new PvpActionException('Tu ne participes pas à ce duel.');
    }

    private function playerOnSide(PvpMatch $match, string $side): User
    {
        $player = $side === 'player1' ? $match->getPlayer1() : $match->getPlayer2();

        return $player ?? throw new \LogicException('Joueur introuvable pour ce camp.');
    }

    private function opponentOf(PvpMatch $match, User $user): User
    {
        return $this->playerOnSide($match, $this->sideOf($match, $user) === 'player1' ? 'player2' : 'player1');
    }

    /**
     * @param array<string, mixed> $state
     */
    private function pushLog(array &$state, string $message): void
    {
        $log = is_array($state['log'] ?? null) ? $state['log'] : [];
        array_unshift($log, $message);
        $state['log'] = array_slice($log, 0, self::LOG_SIZE);
    }
}
