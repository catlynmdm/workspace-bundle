<?php

declare(strict_types=1);

namespace Vezo\CatlynWorkspaceBundle\Tests\Unit\Asset;

use League\Flysystem\Filesystem;
use League\Flysystem\InMemory\InMemoryFilesystemAdapter;
use League\Flysystem\Local\LocalFilesystemAdapter;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Vezo\CatlynWorkspaceBundle\Asset\AssetStorage;

final class AssetStorageTest extends TestCase
{
    public static function adapters(): iterable
    {
        yield ['League\Flysystem\AwsS3V3\AwsS3V3Adapter', 's3'];
        yield ['League\Flysystem\AsyncAwsS3\AsyncAwsS3Adapter', 's3'];
        yield ['AzureOss\Storage\BlobFlysystem\AzureBlobStorageAdapter', 'azure'];
        yield ['League\Flysystem\AzureBlobStorage\AzureBlobStorageAdapter', 'azure'];
        yield [LocalFilesystemAdapter::class, 'local'];
        yield ['League\Flysystem\Ftp\FtpAdapter', 'other'];
    }

    #[DataProvider('adapters')]
    public function testKindFromAdapterClass(string $class, string $kind): void
    {
        self::assertSame($kind, AssetStorage::kindOf($class));
    }

    public function testReadsTheAdapterBehindTheFilesystem(): void
    {
        $local = new AssetStorage(new Filesystem(new LocalFilesystemAdapter(sys_get_temp_dir())));
        self::assertSame('local', $local->kind());

        if (class_exists(InMemoryFilesystemAdapter::class)) {
            self::assertSame('other', (new AssetStorage(new Filesystem(new InMemoryFilesystemAdapter())))->kind());
        }
    }

    public function testConfiguredKindWins(): void
    {
        $storage = new AssetStorage(new Filesystem(new LocalFilesystemAdapter(sys_get_temp_dir())), 's3');
        self::assertSame('s3', $storage->kind());
    }
}
