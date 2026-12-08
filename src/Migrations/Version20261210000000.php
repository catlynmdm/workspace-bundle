<?php

declare(strict_types=1);

namespace Vezo\CatlynWorkspaceBundle\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;
use Vezo\CatlynWorkspaceBundle\Database\LegacyRename;

final class Version20261210000000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Workspace: move tables and permissions from vezo_pim_* to catlyn_workspace_*';
    }

    public function up(Schema $schema): void
    {
        LegacyRename::run($this->connection);
    }

    public function down(Schema $schema): void
    {
        $this->throwIrreversibleMigrationException('The old bundle no longer exists.');
    }
}
