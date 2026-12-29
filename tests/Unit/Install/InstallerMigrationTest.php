<?php

declare(strict_types=1);

namespace Vezo\CatlynWorkspaceBundle\Tests\Unit\Install;

use PHPUnit\Framework\TestCase;
use Vezo\CatlynWorkspaceBundle\Installer;

/**
 * A fresh install creates everything itself and marks the migrations up to
 * getLastMigrationVersionClassName() as done; any newer one would stay pending.
 */
class InstallerMigrationTest extends TestCase
{
    public function testInstallMarksTheNewestMigration(): void
    {
        $files = glob(dirname(__DIR__, 3) . '/src/Migrations/Version*.php') ?: [];
        self::assertNotEmpty($files);
        sort($files);
        $newest = 'Vezo\\CatlynWorkspaceBundle\\Migrations\\' . basename(end($files), '.php');

        $installer = (new \ReflectionClass(Installer::class))->newInstanceWithoutConstructor();

        self::assertSame(
            $newest,
            $installer->getLastMigrationVersionClassName(),
            'Add the new migration to Installer::install() and return it from getLastMigrationVersionClassName().'
        );
    }
}
