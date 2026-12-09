<?php

declare(strict_types=1);

namespace Vezo\CatlynWorkspaceBundle\Command;

use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use Vezo\CatlynWorkspaceBundle\Config\ConfigTransfer;
use Vezo\CatlynWorkspaceBundle\Detail\ValidationFailed;

#[AsCommand(name: 'catlyn:workspace:config:import', description: 'Import workspace configuration from a YAML export')]
class ConfigImportCommand extends Command
{
    public function __construct(private ConfigTransfer $transfer)
    {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addArgument('file', InputArgument::REQUIRED, 'YAML file written by catlyn:workspace:config:export or the settings page');
        $this->addOption('dry-run', null, InputOption::VALUE_NONE, 'Show what would change without saving');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $dryRun = (bool) $input->getOption('dry-run');
        $file = (string) $input->getArgument('file');
        if (!is_readable($file)) {
            $io->error(sprintf('Cannot read "%s".', $file));

            return Command::FAILURE;
        }

        try {
            $result = $this->transfer->apply($this->transfer->parse((string) file_get_contents($file)), null, $dryRun);
        } catch (ValidationFailed $e) {
            foreach ($e->errors as $where => $message) {
                $io->error(sprintf('%s: %s', $where, $message));
            }

            return Command::FAILURE;
        }

        foreach ($result['skipped'] as $name) {
            $io->warning(sprintf('Skipped unknown class "%s".', $name));
        }
        if (!$result['changes']) {
            $io->success('Nothing to change.');

            return Command::SUCCESS;
        }
        $io->table(['Section', 'Name', 'Change'], array_map(static fn (array $c) => [$c['section'], $c['name'], $c['action']], $result['changes']));
        if ($dryRun) {
            $io->note('Dry run: nothing was saved.');
        } else {
            $io->success(sprintf('Imported %d changes.', count($result['changes'])));
            if ($result['pending']) {
                $io->note(sprintf('%d objects still need new completeness scores: run catlyn:workspace:completeness.', $result['pending']));
            }
        }

        return Command::SUCCESS;
    }
}
