<?php

declare(strict_types=1);

namespace Vezo\CatlynWorkspaceBundle\Tests\Integration;

use Catlyn\Model\Asset;
use Catlyn\Tool\Storage;
use Vezo\CatlynWorkspaceBundle\Asset\AssetStorage;

/**
 * Asset files and thumbnails on the configured storage. CI runs this with
 * CATLYN_TEST_ASSET_STORAGE=s3 (RustFS) and azure (Azurite) as well as on local disk.
 */
final class AssetStorageTest extends IntegrationTestCase
{
    private function expected(): string
    {
        return getenv('CATLYN_TEST_ASSET_STORAGE') ?: 'local';
    }

    public function testStorageKindIsDetected(): void
    {
        self::assertSame($this->expected(), self::getContainer()->get(AssetStorage::class)->kind());
    }

    public function testFileAndThumbnailLiveOnTheStorage(): void
    {
        $png = tempnam(sys_get_temp_dir(), 'storage');
        $image = imagecreatetruecolor(40, 30);
        imagefill($image, 0, 0, (int) imagecolorallocate($image, 30, 120, 200));
        imagepng($image, $png);

        $folder = Asset\Service::createFolderByPath('/storage-test-' . bin2hex(random_bytes(4)));
        $asset = new Asset\Image();
        $asset->setParent($folder);
        $asset->setFilename('square.png');
        $asset->setData((string) file_get_contents($png));

        $assets = Storage::get('asset');
        $thumbnails = Storage::get('thumbnail');
        try {
            $asset->save();
            self::assertTrue($assets->fileExists($asset->getRealFullPath()));
            self::assertSame(file_get_contents($png), $assets->read($asset->getRealFullPath()));

            $thumbnail = $asset->getThumbnail(['width' => 10, 'format' => 'png']);
            $thumbnail->generate(false);
            $reference = $thumbnail->getPathReference();
            self::assertSame('thumbnail', $reference['type'] ?? null);
            self::assertTrue($thumbnails->fileExists($reference['storagePath']));
            self::assertSame(10, $thumbnail->getWidth());

            $path = $asset->getRealFullPath();
            $asset->delete();
            self::assertFalse($assets->fileExists($path));
        } finally {
            $folder->delete();
            @unlink($png);
        }
    }
}
