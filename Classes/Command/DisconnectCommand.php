<?php

declare(strict_types=1);

namespace DataWolves\CookieOfficer\Command;

use DataWolves\CookieOfficer\Configuration\SettingsRepository;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\Database\Query\Restriction\DeletedRestriction;
use TYPO3\CMS\Core\Utility\GeneralUtility;

/**
 * typo3 cookieofficer:disconnect [witryna] [--all]
 *
 * Odłącza witrynę: rozszerzenie przestaje wstawiać skrypt (jak `wp cookieofficer disconnect`).
 * --all kasuje wszystkie dane rozszerzenia we wszystkich witrynach: tego używa się przed
 * usunięciem rozszerzenia (README). Sama dezaktywacja danych nie kasuje.
 */
#[AsCommand(name: 'cookieofficer:disconnect', description: 'Disconnect a TYPO3 site from CookieOfficer.')]
final class DisconnectCommand extends Command
{
    public function __construct(
        private readonly CommandSupport $support,
        private readonly SettingsRepository $settings,
        private readonly ConnectionPool $connectionPool,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addArgument('site', InputArgument::OPTIONAL, 'TYPO3 site identifier. Not needed when the installation has one site.');
        $this->addOption('all', null, InputOption::VALUE_NONE, 'Remove all CookieOfficer data of all sites (before removing the extension).');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        if ($input->getOption('all')) {
            $this->settings->removeAll();
            $io->success($this->support->label('badge.disconnected'));
            // Elementy „Deklaracja plików cookies” bez rozszerzenia TYPO3 renderuje jako ramkę
            // błędu, więc przed usunięciem rozszerzenia trzeba je zdjąć. Pokazujemy, gdzie są.
            $pages = $this->pagesWithDeclaration();
            if ($pages !== []) {
                $io->warning(sprintf($this->support->label('cli.declarations'), implode(', ', $pages)));
            }
            return Command::SUCCESS;
        }
        try {
            $site = $this->support->site($input->getArgument('site'));
        } catch (\RuntimeException $e) {
            $io->error($e->getMessage());
            return Command::FAILURE;
        }
        $this->settings->disconnect($site);
        $io->success($this->support->label('badge.disconnected'));
        return Command::SUCCESS;
    }

    /** @return list<int> uid stron z niewykasowanym elementem deklaracji (puste przy błędzie zapytania) */
    private function pagesWithDeclaration(): array
    {
        try {
            $query = $this->connectionPool->getQueryBuilderForTable('tt_content');
            $query->getRestrictions()->removeAll()->add(GeneralUtility::makeInstance(DeletedRestriction::class));
            $rows = $query->select('pid')->from('tt_content')
                ->where($query->expr()->eq('CType', $query->createNamedParameter('cookieofficer_declaration')))
                ->groupBy('pid')->orderBy('pid')
                ->executeQuery()->fetchAllAssociative();
            return array_map(static fn(array $row): int => (int)$row['pid'], $rows);
        } catch (\Throwable) {
            return [];
        }
    }
}
