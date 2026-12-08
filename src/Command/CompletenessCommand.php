<?php

declare(strict_types=1);

namespace Vezo\CatlynWorkspaceBundle\Command;

use Catlyn\Model\DataObject\ClassDefinition;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use Vezo\CatlynWorkspaceBundle\Completeness\CompletenessStore;
use Vezo\CatlynWorkspaceBundle\Completeness\RuleRepository;

#[AsCommand(name: 'catlyn:workspace:completeness', description: 'Recalculate stored completeness scores')]
class CompletenessCommand extends Command
{
    public function __construct(
        private CompletenessStore $store,
        private RuleRepository $rules,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addArgument('class', InputArgument::OPTIONAL | InputArgument::IS_ARRAY, 'Class names; all classes with rules when empty');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $classes = $input->getArgument('class')
            ? array_map(static fn ($n) => ClassDefinition::getByName($n), $input->getArgument('class'))
            : (new ClassDefinition\Listing())->load();

        foreach ($classes as $class) {
            if (!$class) {
                $io->error('Unknown class.');

                return self::FAILURE;
            }
            if (!$this->rules->forClass($class->getId())) {
                continue;
            }
            $bar = $io->createProgressBar($this->store->count($class));
            $bar->setFormat(' %message% %current%/%max% [%bar%] %elapsed%');
            $bar->setMessage($class->getName());
            $this->store->rebuild($class, static fn (int $done) => $bar->setProgress($done));
            $bar->finish();
            $io->newLine();
        }
        $io->success('Completeness updated.');

        return self::SUCCESS;
    }
}
