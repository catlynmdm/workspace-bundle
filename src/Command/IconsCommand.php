<?php

declare(strict_types=1);

namespace Vezo\CatlynWorkspaceBundle\Command;

use Catlyn\Model\DataObject\ClassDefinition;
use Catlyn\Model\DataObject\Fieldcollection;
use Catlyn\Model\DataObject\Objectbrick;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use Vezo\CatlynWorkspaceBundle\Icons\CatlynIcons;

/**
 * Replaces the classic admin's icons in class, field collection and object brick definitions
 * with Catlyn icons: the class icon and the icons of panels, tabs and other layout parts.
 * Icons that are already Catlyn's, or a project's own files, stay as they are.
 */
#[AsCommand(name: 'catlyn:workspace:icons', description: 'Use Catlyn icons in class definitions instead of the classic admin icons')]
final class IconsCommand extends Command
{
    protected function configure(): void
    {
        $this->addOption('dry-run', null, InputOption::VALUE_NONE, 'Only list what would change');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $dry = (bool) $input->getOption('dry-run');
        $rows = [];

        $definitions = [];
        foreach ((new ClassDefinition\Listing())->load() as $class) {
            $definitions[] = ['Class', $class->getName(), $class];
        }
        foreach ((new Fieldcollection\Definition\Listing())->load() as $collection) {
            $definitions[] = ['Field collection', $collection->getKey(), $collection];
        }
        foreach ((new Objectbrick\Definition\Listing())->load() as $brick) {
            $definitions[] = ['Object brick', $brick->getKey(), $brick];
        }

        foreach ($definitions as [$kind, $name, $definition]) {
            $changes = 0;
            if ($definition instanceof ClassDefinition && ($icon = CatlynIcons::forClassic($definition->getIcon()))) {
                $definition->setIcon($icon);
                ++$changes;
            }
            $layout = $definition->getLayoutDefinitions();
            if ($layout) {
                $changes += $this->walk($layout);
            }
            if ($changes) {
                $rows[] = [$kind, $name, $changes];
                if (!$dry) {
                    $definition->save();
                }
            }
        }

        if (!$rows) {
            $io->success('No classic icons left.');

            return self::SUCCESS;
        }
        $io->table(['Definition', 'Name', 'Icons'], $rows);
        $dry ? $io->note('Dry run: nothing was saved.') : $io->success('Catlyn icons set.');

        return self::SUCCESS;
    }

    /** Replaces classic icons in a layout tree; returns how many. */
    private function walk(object $node): int
    {
        $changes = 0;
        if (method_exists($node, 'getIcon') && method_exists($node, 'setIcon') && ($icon = CatlynIcons::forClassic($node->getIcon()))) {
            $node->setIcon($icon);
            ++$changes;
        }
        if (method_exists($node, 'getChildren')) {
            foreach ($node->getChildren() as $child) {
                $changes += $this->walk($child);
            }
        }

        return $changes;
    }
}
