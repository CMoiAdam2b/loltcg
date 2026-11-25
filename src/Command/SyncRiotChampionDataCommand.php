<?php

namespace App\Command;

use App\Service\RiotChampionDataService;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(
    name: 'app:sync-riot-champions',
    description: 'Synchronise les statistiques et compétences des champions depuis Data Dragon.',
)]
final class SyncRiotChampionDataCommand extends Command
{
    public function __construct(private RiotChampionDataService $riotChampionDataService)
    {
        parent::__construct();
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $result = $this->riotChampionDataService->syncExistingCards();

        foreach ($result['missing'] as $name) {
            $io->warning(sprintf('Aucune carte existante pour le champion Riot « %s ».', $name));
        }

        if ($result['missing'] !== []) {
            $io->note('Les cartes manquantes ne sont pas créées par cette synchronisation.');
        }

        $io->success(sprintf('%d cartes synchronisées depuis Data Dragon.', $result['updated']));

        return $result['missing'] === [] ? Command::SUCCESS : Command::FAILURE;
    }
}
