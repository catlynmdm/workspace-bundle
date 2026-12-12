<?php

declare(strict_types=1);

namespace Vezo\CatlynWorkspaceBundle\Tests\Integration;

use Catlyn\Model\DataObject\ClassDefinition;
use Doctrine\DBAL\Connection;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpKernel\KernelInterface;

/**
 * Runs against a Catlyn database with the demo data (catlyn:workspace:demo and catlyn:workspace:demo:devices),
 * set through CATLYN_TEST_DB_DSN. Each test runs in a transaction that is rolled back.
 */
abstract class IntegrationTestCase extends WebTestCase
{
    protected Connection $db;

    protected KernelBrowser $client;

    protected function setUp(): void
    {
        if (!getenv('CATLYN_TEST_DB_DSN')) {
            self::markTestSkipped('Set CATLYN_TEST_DB_DSN to a database with the demo data.');
        }
        $this->client = static::createClient();
        // one kernel for the whole test, so requests see the open transaction
        $this->client->disableReboot();
        foreach (['Product', 'Device'] as $class) {
            if (!ClassDefinition::getByName($class)) {
                self::markTestSkipped("Class $class is missing: run catlyn:workspace:demo and catlyn:workspace:demo:devices.");
            }
        }
        $this->db = self::getContainer()->get(Connection::class);
        $this->db->beginTransaction();
    }

    // Catlyn's static helpers look the kernel up globally, and need it before boot
    protected static function createKernel(array $options = []): KernelInterface
    {
        $kernel = parent::createKernel($options);
        \Catlyn::setKernel($kernel);

        return $kernel;
    }

    protected function tearDown(): void
    {
        if (isset($this->db) && $this->db->isTransactionActive()) {
            $this->db->rollBack();
        }
        parent::tearDown();
    }

    /** @template T @param class-string<T> $id @return T */
    protected function service(string $id): object
    {
        return self::getContainer()->get($id);
    }

    /** Workspace URL for a path, under whatever base path the app configured. */
    protected function url(string $path): string
    {
        return self::getContainer()->getParameter('catlyn_workspace.route_prefix') . $path;
    }

    /** The session context the workspace firewall reads: shared with /admin by default. */
    protected function firewallContext(): string
    {
        return self::getContainer()->getParameter('catlyn_workspace.firewall_context');
    }

    protected function countSql(string $sql, array $params = []): int
    {
        return (int) $this->db->fetchOne($sql, $params);
    }
}
