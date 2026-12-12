<?php

declare(strict_types=1);

namespace Vezo\CatlynWorkspaceBundle\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;
use Vezo\CatlynWorkspaceBundle\Database\Tables;

final class Version20270112000000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Workspace: public links to assets';
    }

    public function up(Schema $schema): void
    {
        foreach (Tables::CREATE_SHARES as $sql) {
            $this->addSql($sql);
        }
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE IF EXISTS `catlyn_workspace_asset_share`');
    }
}
