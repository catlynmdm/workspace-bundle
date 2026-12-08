<?php

declare(strict_types=1);

namespace Vezo\CatlynWorkspaceBundle\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;
use Vezo\CatlynWorkspaceBundle\Database\ClassicAdminAccess;
use Vezo\CatlynWorkspaceBundle\Database\Tables;

final class Version20261211000000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Workspace: preferences, password reset tokens, catlyn_classic_admin_access for existing users and roles';
    }

    public function up(Schema $schema): void
    {
        foreach (Tables::CREATE_ACCOUNT as $sql) {
            $this->connection->executeStatement($sql);
        }
        ClassicAdminAccess::install($this->connection);
    }

    public function down(Schema $schema): void
    {
        $this->connection->executeStatement('DROP TABLE IF EXISTS `catlyn_workspace_password_reset`');
        $this->connection->executeStatement('DROP TABLE IF EXISTS `catlyn_workspace_preference`');
        // the permission stays: removing it would lock people out of /admin
    }
}
