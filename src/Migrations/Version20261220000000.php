<?php

declare(strict_types=1);

namespace Vezo\CatlynWorkspaceBundle\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;
use Vezo\CatlynWorkspaceBundle\Security\Permissions;

final class Version20261220000000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Workspace: permissions to view and to manage reports';
    }

    public function up(Schema $schema): void
    {
        foreach ([Permissions::REPORTS, Permissions::MANAGE_REPORTS] as $key) {
            $this->connection->executeStatement(
                'INSERT IGNORE INTO users_permission_definitions (`key`, `category`) VALUES (?, ?)',
                [$key, Permissions::CATEGORY]
            );
        }
    }

    public function down(Schema $schema): void
    {
        $this->connection->executeStatement(
            'DELETE FROM users_permission_definitions WHERE `key` IN (?, ?)',
            [Permissions::REPORTS, Permissions::MANAGE_REPORTS]
        );
    }
}
