<?php

declare(strict_types=1);

namespace Vezo\CatlynWorkspaceBundle\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;
use Vezo\CatlynWorkspaceBundle\Security\Permissions;

final class Version20261230000000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Workspace: permission to change the workspace settings';
    }

    public function up(Schema $schema): void
    {
        $this->connection->executeStatement(
            'INSERT IGNORE INTO users_permission_definitions (`key`, `category`) VALUES (?, ?)',
            [Permissions::MANAGE_SETTINGS, Permissions::CATEGORY]
        );
    }

    public function down(Schema $schema): void
    {
        $this->connection->executeStatement('DELETE FROM users_permission_definitions WHERE `key` = ?', [Permissions::MANAGE_SETTINGS]);
    }
}
