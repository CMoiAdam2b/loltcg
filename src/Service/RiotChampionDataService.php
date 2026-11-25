<?php

namespace App\Service;

use App\Entity\Card;
use App\Entity\GameSettings;
use App\Repository\CardRepository;
use App\Repository\GameSettingsRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Contracts\HttpClient\HttpClientInterface;

final class RiotChampionDataService
{
    public function __construct(
        private HttpClientInterface $httpClient,
        private CardRepository $cardRepository,
        private EntityManagerInterface $entityManager,
        private GameSettingsRepository $gameSettingsRepository,
        #[Autowire('%env(RIOT_DDRAGON_VERSION)%')]
        private string $dataDragonVersion,
    ) {}

    /**
     * @return array<string, array<string, mixed>>
     */
    public function fetchChampions(): array
    {
        $payload = $this->httpClient
            ->request(
                'GET',
                sprintf(
                    'https://ddragon.leagueoflegends.com/cdn/%s/data/fr_FR/championFull.json',
                    $this->dataDragonVersion,
                ),
                ['timeout' => 30],
            )
            ->toArray();

        if (!isset($payload['data']) || !is_array($payload['data']) || $payload['data'] === []) {
            throw new \RuntimeException('La réponse Data Dragon ne contient pas les champions attendus.');
        }

        return $payload['data'];
    }

    /**
     * @param array<string, mixed> $champion
     */
    public function applyToCard(Card $card, array $champion, ?GameSettings $settings = null): void
    {
        $settings ??= $this->gameSettingsRepository->getCurrent();
        $stats = $champion['stats'] ?? null;
        $spells = $champion['spells'] ?? null;
        if (!is_array($stats) || !is_array($spells) || !isset($spells[0], $spells[3])) {
            throw new \RuntimeException(sprintf(
                'Les données Data Dragon de %s ne contiennent pas les statistiques ou compétences Q/R attendues.',
                $champion['name'] ?? $card->getNom(),
            ));
        }

        $basicSkill = $spells[0];
        $ultimate = $spells[3];
        if (!is_array($basicSkill) || !is_array($ultimate)) {
            throw new \RuntimeException(sprintf('Les compétences Q/R de %s sont invalides.', $card->getNom()));
        }

        $mana = max(0, (int) ($stats['mp'] ?? 0));
        $maxMana = $mana > 0 ? $mana : $settings->getDefaultMaxMana();
        $basicSkillCost = $this->firstCost($basicSkill['cost'] ?? null);
        $ultimateCost = $this->firstCost($ultimate['cost'] ?? null);

        $card
            ->setMana($mana)
            ->setManaResource(mb_substr((string) ($champion['partype'] ?? 'Mana'), 0, 50))
            ->setBasicSkillName(mb_substr((string) ($basicSkill['name'] ?? 'Compétence Q'), 0, 100))
            ->setBasicSkillDescription($this->nullableString($basicSkill['description'] ?? null))
            ->setBasicSkillCost($basicSkillCost > 0
                ? $basicSkillCost
                : (int) ceil($maxMana * $settings->getFallbackBasicSkillCostPercent() / 100))
            ->setUltimateName(mb_substr((string) ($ultimate['name'] ?? 'Ultime'), 0, 100))
            ->setUltimateDescription($this->nullableString($ultimate['description'] ?? null))
            ->setUltimateCost($ultimateCost > 0
                ? $ultimateCost
                : (int) ceil($maxMana * $settings->getFallbackUltimateCostPercent() / 100));
    }

    /**
     * @return array{updated: int, missing: list<string>}
     */
    public function syncExistingCards(): array
    {
        $cardsByName = [];
        foreach ($this->cardRepository->findAll() as $card) {
            $cardsByName[$card->getNom()][] = $card;
        }

        $updated = 0;
        $missing = [];
        $settings = $this->gameSettingsRepository->getCurrent();
        foreach ($this->fetchChampions() as $champion) {
            if (!is_array($champion) || !is_string($champion['name'] ?? null)) {
                throw new \RuntimeException('Une entrée champion Data Dragon est invalide.');
            }

            $cards = $cardsByName[$champion['name']] ?? [];
            if ($cards === []) {
                $missing[] = $champion['name'];
                continue;
            }

            foreach ($cards as $card) {
                $this->applyToCard($card, $champion, $settings);
                $updated++;
            }
        }

        if ($updated === 0) {
            throw new \RuntimeException('Aucune carte existante ne correspond aux champions Data Dragon.');
        }

        $this->entityManager->flush();

        return ['updated' => $updated, 'missing' => $missing];
    }

    private function firstCost(mixed $costs): int
    {
        if (!is_array($costs) || !isset($costs[0]) || !is_numeric($costs[0])) {
            return 0;
        }

        return max(0, (int) round((float) $costs[0]));
    }

    private function nullableString(mixed $value): ?string
    {
        return is_string($value) && $value !== '' ? $value : null;
    }
}
