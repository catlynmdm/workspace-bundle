<?php

declare(strict_types=1);

namespace Vezo\CatlynWorkspaceBundle\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;
use Vezo\CatlynWorkspaceBundle\Database\Tables;

final class Version20261214000000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Workspace: backups of class definitions saved in the class editor';
    }

    public function up(Schema $schema): void
    {
        foreach (Tables::CREATE_CLASS_EDITOR as $sql) {
            $this->connection->executeStatement($sql);
        }
    }

    public function down(Schema $schema): void
    {
        $this->connection->executeStatement('DROP TABLE IF EXISTS `catlyn_workspace_class_backup`');
    }
}
