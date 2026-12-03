<?php

declare(strict_types=1);

namespace DataWolves\CookieOfficer\Command;

use DataWolves\CookieOfficer\Configuration\ProjectId;
use DataWolves\CookieOfficer\Configuration\SettingsRepository;
use DataWolves\CookieOfficer\Service\ProjectChecker;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * typo3 cookieofficer:connect <id|kod> [witryna]
 *
 * Podłącza witrynę do projektu: wyciąga ID z wpisu (samo ID albo cały kod z panelu)
 * i przy każdym wywołaniu sprawdza, czy projekt istnieje (jak `wp cookieofficer connect`).
 */
#[AsCommand(name: 'cookieofficer:connect', description: 'Connect a TYPO3 site to a CookieOfficer project.')]
final class ConnectCommand extends Command
{
    public function __construct(
        private readonly CommandSupport $support,
        private readonly SettingsRepository $settings,
        private readonly ProjectChecker $projectChecker,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addArgument('project', InputArgument::REQUIRED, 'Project ID (co-...) or the whole code from the CookieOfficer panel.');
        $this->addArgument('site', InputArgument::OPTIONAL, 'TYPO3 site identifier. Not needed when the installation has one site.');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        try {
            $site = $this->support->site($input->getArgument('site'));
        } catch (\RuntimeException $e) {
            $io->error($e->getMessage());
            return Command::FAILURE;
        }
        $id = ProjectId::extract((string)$input->getArgument('project'));
        if ($id === '') {
            $io->error($this->support->label('msg.badFormat'));
            return Command::FAILURE;
        }
        if (!$this->projectChecker->exists($id)) {
            $io->error($this->support->label('msg.notFound'));
            return Command::FAILURE;
        }
        $this->settings->saveProjectId($site, $id);
        $io->success(sprintf($this->support->label('cli.connected'), $id));
        return Command::SUCCESS;
    }
}
