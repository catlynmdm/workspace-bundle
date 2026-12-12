<?php

declare(strict_types=1);

namespace Vezo\CatlynWorkspaceBundle\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;
use Vezo\CatlynWorkspaceBundle\Database\Tables;

final class Version20270105000000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Workspace: app marketplace, which apps are switched on';
    }

    public function up(Schema $schema): void
    {
        foreach (Tables::CREATE_APPS as $sql) {
            $this->addSql($sql);
        }
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE IF EXISTS `catlyn_workspace_app`');
    }
}
