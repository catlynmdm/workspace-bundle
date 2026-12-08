<?php

declare(strict_types=1);

namespace Vezo\CatlynWorkspaceBundle\Command;

use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Yaml\Yaml;
use Vezo\CatlynWorkspaceBundle\Config\ClassConfigRepository;

#[AsCommand(name: 'catlyn:workspace:config:export', description: 'Export the workspace class configuration as YAML')]
class ConfigExportCommand extends Command
{
    public function __construct(private ClassConfigRepository $repository)
    {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addArgument('file', InputArgument::OPTIONAL, 'Write to this file instead of stdout');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $yaml = Yaml::dump(['catlyn_workspace_classes' => $this->repository->findAll()], 8, 2);

        if ($file = $input->getArgument('file')) {
            file_put_contents($file, $yaml);
            $output->writeln(sprintf('Written to %s', $file));
        } else {
            $output->write($yaml);
        }

        return Command::SUCCESS;
    }
}
