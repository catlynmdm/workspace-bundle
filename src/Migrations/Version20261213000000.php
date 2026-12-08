<?php

declare(strict_types=1);

namespace Vezo\CatlynWorkspaceBundle\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;
use Vezo\CatlynWorkspaceBundle\Database\Tables;

final class Version20261213000000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Workspace: role descriptions and locks, audit log of user and role changes';
    }

    public function up(Schema $schema): void
    {
        foreach (Tables::CREATE_ACCESS as $sql) {
            $this->connection->executeStatement($sql);
        }
    }

    public function down(Schema $schema): void
    {
        $this->connection->executeStatement('DROP TABLE IF EXISTS `catlyn_workspace_audit`');
        $this->connection->executeStatement('DROP TABLE IF EXISTS `catlyn_workspace_role_meta`');
    }
}
