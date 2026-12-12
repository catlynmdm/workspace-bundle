<?php

declare(strict_types=1);

namespace Vezo\CatlynWorkspaceBundle\Tests\Integration;

use Catlyn\Model\Asset;
use Catlyn\Model\Property;
use Catlyn\Model\User;
use Catlyn\Security\User\User as SecurityUser;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Vezo\CatlynWorkspaceBundle\Asset\AssetLibrary;
use Vezo\CatlynWorkspaceBundle\Job\RunJobHandler;
use Vezo\CatlynWorkspaceBundle\Job\RunJobMessage;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Vezo\CatlynWorkspaceBundle\Security\Permissions;

/**
 * The asset library browses, uploads, edits and deletes assets with Catlyn's asset rights.
 * Asset files live outside the database, so this test cleans up instead of rolling back.
 */
final class AssetLibraryTest extends IntegrationTestCase
{
    private Asset\Folder $root;

    /** @var list<User> */
    private array $users = [];

    private const PNG = 'iVBORw0KGgoAAAANSUhEUgAAAAIAAAACCAIAAAD91JpzAAAAFklEQVR4nGP8z8DAwMDAxMDAwMDAAAANHQEDasKb6QAAAABJRU5ErkJggg==';

    protected function setUp(): void
    {
        parent::setUp();
        $this->db->rollBack();
        $this->root = Asset\Service::createFolderByPath('/ws-dam-' . bin2hex(random_bytes(4)));
    }

    protected function tearDown(): void
    {
        $this->root = Asset\Folder::getById($this->root->getId(), ['force' => true]) ?? $this->root;
        $this->root->delete();
        foreach ($this->users as $user) {
            $user->delete();
        }
        parent::tearDown();
    }

    private function login(bool $admin = true, array $permissions = ['assets']): string
    {
        $user = User::create(['parentId' => 0, 'name' => 'dam-' . bin2hex(random_bytes(4)), 'password' => null, 'active' => true, 'admin' => $admin]);
        $user->setPermissions([Permissions::ACCESS, ...$permissions]);
        $user->save();
        $this->users[] = $user;
        $this->client->loginUser(new SecurityUser($user), $this->firewallContext());
        $this->client->request('GET', $this->url('/'));
        preg_match('/"csrfToken":"([^"]+)"/', (string) $this->client->getResponse()->getContent(), $m);

        return $m[1] ?? '';
    }

    private function call(string $method, string $path, ?array $body = null, ?string $csrf = null, array $query = []): int
    {
        $server = ['CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json'];
        if ($csrf !== null) {
            $server['HTTP_X_CATLYN_CSRF_TOKEN'] = $csrf;
        }
        $this->client->request($method, $this->url('/api/v1' . $path) . ($query ? '?' . http_build_query($query) : ''), [], [], $server, $body === null ? null : json_encode($body));

        return $this->client->getResponse()->getStatusCode();
    }

    private function json(): array
    {
        return json_decode((string) $this->client->getResponse()->getContent(), true);
    }

    /** @return array<string, mixed> language => value of one metadata field in a detail payload */
    private function meta(array $detail, string $name): array
    {
        foreach ($detail['metadata'] as $field) {
            if ($field['name'] === $name) {
                return $field['values'];
            }
        }
        self::fail("No metadata field $name.");
    }

    private function put(string $path, string $content, string $csrf): int
    {
        $this->client->request('PUT', $this->url('/api/v1' . $path), [], [], ['CONTENT_TYPE' => 'application/octet-stream', 'HTTP_ACCEPT' => 'application/json', 'HTTP_X_CATLYN_CSRF_TOKEN' => $csrf], $content);

        return $this->client->getResponse()->getStatusCode();
    }

    /** Sends $data in parts of $part bytes; returns the upload id. */
    private function chunked(string $name, string $data, int $part, string $csrf): string
    {
        self::assertSame(201, $this->call('POST', '/asset-library/uploads', ['name' => $name, 'size' => strlen($data), 'folderId' => $this->root->getId()], $csrf));
        $id = $this->json()['id'];
        foreach ($data === '' ? [] : str_split($data, $part) as $i => $chunk) {
            self::assertSame(200, $this->put("/asset-library/uploads/$id/$i", $chunk, $csrf));
        }

        return $id;
    }

    private function image(string $name, ?Asset\Folder $in = null): Asset
    {
        return Asset::create(($in ?? $this->root)->getId(), ['filename' => $name, 'data' => base64_decode(self::PNG)]);
    }

    public function testNeedsTheAssetsPermission(): void
    {
        $this->login(false, []);

        self::assertSame(403, $this->call('GET', '/asset-library'));
        self::assertSame(403, $this->call('GET', '/asset-library/folders'));
    }

    public function testListsFoldersAndFiltersAssets(): void
    {
        $this->login();
        $sub = Asset\Service::createFolderByPath($this->root->getRealFullPath() . '/Datasheets');
        $this->image('front.png');
        $this->image('side.png');
        Asset::create($sub->getId(), ['filename' => 'manual.txt', 'data' => 'hello']);

        self::assertSame(200, $this->call('GET', '/asset-library/folders', query: ['parent' => $this->root->getId()]));
        self::assertSame(['Datasheets'], array_column($this->json()['folders'], 'name'));

        // the folder itself, then everything below it
        $this->call('GET', '/asset-library', query: ['folder' => $this->root->getId()]);
        self::assertSame(['front.png', 'side.png'], array_column($this->json()['assets'], 'filename'));
        $this->call('GET', '/asset-library', query: ['folder' => $this->root->getId(), 'deep' => 1]);
        self::assertSame(3, $this->json()['total']);
        $this->call('GET', '/asset-library', query: ['folder' => $this->root->getId(), 'deep' => 1, 'type' => 'image', 'q' => 'SIDE']);
        self::assertSame(['side.png'], array_column($this->json()['assets'], 'filename'));
        self::assertSame('png', $this->json()['assets'][0]['extension']);
        $this->call('GET', '/asset-library', query: ['folder' => $this->root->getId(), 'deep' => 1, 'limit' => 2, 'offset' => 2]);
        self::assertSame(['side.png'], array_column($this->json()['assets'], 'filename'));
    }

    public function testUploadsIntoAFolderWithAFreeName(): void
    {
        $csrf = $this->login();
        $this->image('photo.png');
        $tmp = tempnam(sys_get_temp_dir(), 'dam');
        file_put_contents($tmp, base64_decode(self::PNG));

        $this->client->request('POST', $this->url('/api/v1/asset-library/upload'), ['folderId' => $this->root->getId()],
            ['file' => new UploadedFile($tmp, 'photo.png', 'image/png', null, true)],
            ['HTTP_ACCEPT' => 'application/json', 'HTTP_X_CATLYN_CSRF_TOKEN' => $csrf]);

        self::assertSame(201, $this->client->getResponse()->getStatusCode(), (string) $this->client->getResponse()->getContent());
        self::assertSame('photo_1.png', $this->json()['asset']['filename']);
        self::assertSame('image', $this->json()['asset']['type']);
    }

    public function testEditsMetadataAndRenames(): void
    {
        $csrf = $this->login();
        $asset = $this->image('front.png');
        $this->image('taken.png');

        self::assertSame(200, $this->call('PATCH', '/asset-library/' . $asset->getId(), [
            'filename' => 'laptop-front.png',
            'metadata' => ['alt' => ['en' => 'Laptop, front', 'de' => 'Laptop, vorne'], 'title' => ['en' => 'Front']],
        ], $csrf), (string) $this->client->getResponse()->getContent());
        $detail = $this->json()['asset'];
        self::assertSame('laptop-front.png', $detail['filename']);
        self::assertSame('Laptop, vorne', $this->meta($detail, 'alt')['de']);
        self::assertSame('Front', $this->meta($detail, 'title')['en']);
        self::assertSame(['width' => 2, 'height' => 2], $detail['dimensions']);
        self::assertSame('Laptop, front', Asset::getById($asset->getId(), ['force' => true])->getMetadata('alt', 'en'));

        self::assertSame(422, $this->call('PATCH', '/asset-library/' . $asset->getId(), ['filename' => 'taken.png'], $csrf));
        self::assertArrayHasKey('name', $this->json()['errors']);
        self::assertSame(422, $this->call('PATCH', '/asset-library/' . $asset->getId(), ['filename' => 'a/b.png'], $csrf));
    }

    public function testAnAssetInUseIsOnlyDeletedWhenForced(): void
    {
        $csrf = $this->login();
        $used = $this->image('used.png');
        $user = $this->image('user.png');
        $property = new Property();
        $property->setType('asset')->setName('related')->setData($used)->setInheritable(false);
        $user->setProperties(['related' => $property]);
        $user->save();

        self::assertSame(200, $this->call('GET', '/asset-library/' . $used->getId()));
        self::assertSame(1, $this->json()['asset']['usage']['total']);
        self::assertSame(409, $this->call('DELETE', '/asset-library/' . $used->getId(), [], $csrf));
        self::assertSame('in_use', $this->json()['error']);
        self::assertSame(200, $this->call('DELETE', '/asset-library/' . $used->getId(), ['force' => true], $csrf));
        self::assertNull(Asset::getById($used->getId(), ['force' => true]));
    }

    public function testBulkMoveAndDelete(): void
    {
        $csrf = $this->login();
        $target = Asset\Service::createFolderByPath($this->root->getRealFullPath() . '/Target');
        $a = $this->image('a.png');
        $b = $this->image('b.png');

        self::assertSame(200, $this->call('POST', '/asset-library/bulk', ['action' => 'move', 'ids' => [$a->getId(), $b->getId()], 'folderId' => $target->getId()], $csrf));
        self::assertSame(['done' => 2, 'failed' => []], $this->json());
        self::assertSame($target->getId(), Asset::getById($a->getId(), ['force' => true])->getParentId());

        self::assertSame(200, $this->call('POST', '/asset-library/bulk', ['action' => 'delete', 'ids' => [$a->getId(), 999999999]], $csrf));
        self::assertSame(1, $this->json()['done']);
        self::assertSame([['id' => 999999999, 'reason' => 'not_found']], $this->json()['failed']);
    }

    public function testFoldersAreCreatedRenamedAndDeletedWithConfirmation(): void
    {
        $csrf = $this->login();
        self::assertSame(201, $this->call('POST', '/asset-library/folders', ['parentId' => $this->root->getId(), 'name' => 'Lifestyle'], $csrf));
        $id = $this->json()['folder']['id'];
        self::assertSame(422, $this->call('POST', '/asset-library/folders', ['parentId' => $this->root->getId(), 'name' => 'Lifestyle'], $csrf));

        self::assertSame(200, $this->call('PATCH', "/asset-library/folders/$id", ['name' => 'Moods'], $csrf));
        self::assertStringEndsWith('/Moods', $this->json()['folder']['path']);
        self::assertSame(422, $this->call('DELETE', "/asset-library/folders/$id", ['confirm' => 'Lifestyle'], $csrf));
        self::assertSame(200, $this->call('DELETE', "/asset-library/folders/$id", ['confirm' => 'Moods'], $csrf));
        self::assertSame(403, $this->call('DELETE', '/asset-library/folders/1', ['confirm' => ''], $csrf));
    }

    public function testWorkspacesLimitWhatAUserSees(): void
    {
        $open = Asset\Service::createFolderByPath($this->root->getRealFullPath() . '/Open');
        $closed = Asset\Service::createFolderByPath($this->root->getRealFullPath() . '/Closed');
        $this->image('visible.png', $open);
        $hidden = $this->image('hidden.png', $closed);

        $this->login(false);
        $user = end($this->users);
        $ws = new User\Workspace\Asset();
        $ws->setValues(['cid' => $open->getId(), 'cpath' => $open->getRealFullPath(), 'list' => true, 'view' => true]);
        $user->setWorkspacesAsset([$ws]);
        $user->save();

        $this->call('GET', '/asset-library', query: ['folder' => 1, 'deep' => 1, 'q' => 'png']);
        $names = array_column($this->json()['assets'], 'filename');
        self::assertContains('visible.png', $names);
        self::assertNotContains('hidden.png', $names);
        self::assertSame(403, $this->call('GET', '/asset-library/' . $hidden->getId()));
    }

    public function testChunkedUploadWarnsAboutDuplicatesAndCanBeCancelled(): void
    {
        $csrf = $this->login();
        $png = base64_decode(self::PNG);

        $id = $this->chunked('parts.png', $png, 20, $csrf);
        self::assertSame(422, $this->put("/asset-library/uploads/$id/9", 'x', $csrf), 'parts arrive in order');
        self::assertSame(201, $this->call('POST', "/asset-library/uploads/$id/complete", [], $csrf));
        $first = $this->json()['asset'];
        self::assertSame('parts.png', $first['filename']);
        self::assertSame($png, Asset::getById($first['id'], ['force' => true])->getData());

        $again = $this->chunked('copy.png', $png, 1000, $csrf);
        self::assertSame(409, $this->call('POST', "/asset-library/uploads/$again/complete", [], $csrf));
        self::assertContains($first['id'], array_column($this->json()['duplicates'], 'id'));
        self::assertSame(201, $this->call('POST', "/asset-library/uploads/$again/complete", ['duplicates' => 'keep'], $csrf));

        $cancelled = $this->chunked('gone.png', $png, 1000, $csrf);
        self::assertSame(200, $this->call('DELETE', "/asset-library/uploads/$cancelled", null, $csrf));
        self::assertSame(404, $this->call('POST', "/asset-library/uploads/$cancelled/complete", [], $csrf));

        $empty = $this->chunked('empty.txt', '', 10, $csrf);
        self::assertSame(201, $this->call('POST', "/asset-library/uploads/$empty/complete", ['duplicates' => 'keep'], $csrf));
    }

    public function testUploadsBelongToTheirUser(): void
    {
        $csrf = $this->login();
        $id = $this->chunked('mine.png', base64_decode(self::PNG), 1000, $csrf);
        $other = $this->login();
        self::assertSame(404, $this->call('POST', "/asset-library/uploads/$id/complete", [], $other));
    }

    public function testAPageOfAssetsTakesTheSameQueriesForFewAndMany(): void
    {
        $this->login();
        $png = base64_decode(self::PNG);
        for ($i = 0; $i < 12; $i++) {
            Asset::create($this->root->getId(), ['filename' => "n$i.png", 'data' => $png]);
        }
        $library = $this->service(AssetLibrary::class);
        $admin = User::getByName('admin');
        $page = fn (int $limit) => $library->page($admin, $this->root, false, '', null, 0, $limit, 'name', false);
        // the assets stay loaded; what each tile reads besides them must not grow with the page
        $page(12);
        $queries = function (int $limit) use ($page): int {
            Asset\Dao::$thumbnailStatusCache = [];
            $before = (int) $this->db->fetchAssociative("SHOW SESSION STATUS LIKE 'Questions'")['Value'];
            self::assertCount($limit, $page($limit)['assets']);

            return (int) $this->db->fetchAssociative("SHOW SESSION STATUS LIKE 'Questions'")['Value'] - $before;
        };

        self::assertSame($queries(3), $queries(12));
    }

    public function testALargeUploadBecomesTheAssetInAJob(): void
    {
        $csrf = $this->login();
        // the test config moves uploads over 1 MB to a job
        $data = str_repeat('0123456789abcdef', 96 * 1024);
        $id = $this->chunked('large.txt', $data, 1024 * 1024, $csrf);

        self::assertSame(202, $this->call('POST', "/asset-library/uploads/$id/complete", [], $csrf));
        $job = $this->json()['job'];
        self::assertSame(['asset_upload', 1, 'queued', 'large.txt'], [$job['type'], $job['total'], $job['status'], $job['label']]);

        $this->service(RunJobHandler::class)(new RunJobMessage($job['id']));
        $this->call('GET', '/jobs/' . $job['id']);
        $done = $this->json()['job'];
        self::assertSame(['done', 1, 0], [$done['status'], $done['processed'], $done['failed']]);
        self::assertSame('large.txt', $done['asset']['filename']);
        self::assertSame($data, Asset::getById($done['asset']['id'], ['force' => true])->getData());
        self::assertSame(404, $this->call('POST', "/asset-library/uploads/$id/complete", [], $csrf), 'the parts are gone');

        // a folder deleted while the job waits fails the job, and the parts still go
        $sub = Asset\Service::createFolderByPath($this->root->getRealFullPath() . '/Gone');
        $data = strrev($data);
        self::assertSame(201, $this->call('POST', '/asset-library/uploads', ['name' => 'late.txt', 'size' => strlen($data), 'folderId' => $sub->getId()], $csrf));
        $late = $this->json()['id'];
        foreach (str_split($data, 1024 * 1024) as $i => $chunk) {
            self::assertSame(200, $this->put("/asset-library/uploads/$late/$i", $chunk, $csrf));
        }
        self::assertSame(202, $this->call('POST', "/asset-library/uploads/$late/complete", [], $csrf));
        $job = $this->json()['job'];
        $sub->delete();
        $this->service(RunJobHandler::class)(new RunJobMessage($job['id']));
        $this->call('GET', '/jobs/' . $job['id']);
        $failed = $this->json()['job'];
        self::assertSame([1, 1, null], [$failed['processed'], $failed['failed'], $failed['asset']]);
        self::assertStringContainsString('folder', $failed['errors'][0]['message']);
        self::assertSame(404, $this->call('POST', "/asset-library/uploads/$late/complete", [], $csrf));
    }

    public function testSeveralFilesArePackedIntoAZipByAJob(): void
    {
        $csrf = $this->login();
        $a = $this->image('same.png');
        $sub = Asset\Service::createFolderByPath($this->root->getRealFullPath() . '/Other');
        $b = $this->image('same.png', $sub);

        self::assertSame(422, $this->call('POST', '/asset-library/zip', ['ids' => [$sub->getId()]], $csrf), 'folders are not packed');
        self::assertSame(202, $this->call('POST', '/asset-library/zip', ['ids' => [$a->getId(), $b->getId(), $a->getId()]], $csrf));
        $job = $this->json()['job'];
        self::assertSame(['asset_zip', 2, 'queued'], [$job['type'], $job['total'], $job['status']]);
        self::assertArrayNotHasKey('ids', $job['payload'], 'the id list stays on the server');

        // the worker's part, run here
        $this->service(RunJobHandler::class)(new RunJobMessage($job['id']));
        $this->call('GET', '/jobs/' . $job['id']);
        $done = $this->json()['job'];
        self::assertSame(['done', 2, 0], [$done['status'], $done['processed'], $done['failed']]);
        self::assertStringEndsWith('.zip', $done['file']);

        $this->client->request('GET', $this->url('/api/v1/jobs/' . $job['id'] . '/download'));
        $response = $this->client->getResponse();
        self::assertSame(200, $response->getStatusCode());
        self::assertInstanceOf(BinaryFileResponse::class, $response);
        $zip = new \ZipArchive();
        self::assertTrue($zip->open($response->getFile()->getPathname()) === true);
        self::assertSame(['same.png', 'same-2.png'], [$zip->getNameIndex(0), $zip->getNameIndex(1)]);
        $zip->close();
        unlink($response->getFile()->getPathname());
    }

    public function testTagsAreCreatedAssignedAndAddedInBulk(): void
    {
        $csrf = $this->login();
        $a = $this->image('a.png');
        $b = $this->image('b.png');
        $name = 'ws-dam-' . bin2hex(random_bytes(3));

        self::assertSame(201, $this->call('POST', '/asset-library/tags', ['name' => "$name/Front"], $csrf));
        $front = $this->json()['tag'];
        self::assertSame("$name/Front", $front['path']);
        self::assertSame(201, $this->call('POST', '/asset-library/tags', ['name' => "$name/Back"], $csrf));
        $back = $this->json()['tag'];

        try {
            self::assertSame(200, $this->call('PATCH', '/asset-library/' . $a->getId(), ['tags' => [$front['id']]], $csrf));
            self::assertSame([$front['id']], array_column($this->json()['asset']['tags'], 'id'));

            self::assertSame(200, $this->call('POST', '/asset-library/bulk', ['action' => 'tag', 'ids' => [$a->getId(), $b->getId()], 'tagIds' => [$back['id']]], $csrf));
            self::assertSame(2, $this->json()['done']);
            $this->call('GET', '/asset-library/' . $a->getId());
            $ids = array_column($this->json()['asset']['tags'], 'id');
            sort($ids);
            self::assertSame([$front['id'], $back['id']], $ids);
        } finally {
            \Catlyn\Model\Element\Tag::getByPath($name)?->delete();
        }
    }

    public function testBulkMetadataAndClearingAValue(): void
    {
        $csrf = $this->login();
        $a = $this->image('a.png');
        $b = $this->image('b.png');

        self::assertSame(200, $this->call('POST', '/asset-library/bulk', ['action' => 'metadata', 'ids' => [$a->getId(), $b->getId()], 'metadata' => ['copyright' => ['' => 'Acme']]], $csrf));
        self::assertSame(2, $this->json()['done']);
        self::assertSame('Acme', Asset::getById($b->getId(), ['force' => true])->getMetadata('copyright'));

        self::assertSame(422, $this->call('POST', '/asset-library/bulk', ['action' => 'metadata', 'ids' => [$a->getId()], 'metadata' => []], $csrf));
        self::assertSame(200, $this->call('PATCH', '/asset-library/' . $a->getId(), ['metadata' => ['copyright' => ['' => '']]], $csrf));
        self::assertNull(Asset::getById($a->getId(), ['force' => true])->getMetadata('copyright'));
    }

    public function testDetailHasEmbeddedDataThumbnailsVersionsAndUrl(): void
    {
        $this->login();
        $asset = $this->image('detail.png');
        $this->call('GET', '/asset-library/' . $asset->getId());
        $detail = $this->json()['asset'];

        foreach (['embedded', 'thumbnails', 'versions', 'tags', 'publicUrl', 'storage'] as $key) {
            self::assertArrayHasKey($key, $detail);
        }
        self::assertStringEndsWith('/detail.png', $detail['publicUrl']);
        self::assertContains($detail['storage'], ['local', 's3', 'azure', 'other']);
        self::assertNotContains('catlyn_workspace_tile', array_column($detail['thumbnails'], 'name'));
    }

    public function testAnOlderVersionCanBeRestored(): void
    {
        $csrf = $this->login();
        $asset = $this->image('v.png');
        $original = $asset->getData();

        $replacement = tempnam(sys_get_temp_dir(), 'replace') . '.png';
        $image = imagecreatetruecolor(5, 5);
        imagepng($image, $replacement);
        $this->client->request('POST', $this->url('/api/v1/asset-library/' . $asset->getId() . '/file'), [], ['file' => new UploadedFile($replacement, 'v.png', 'image/png', null, true)], ['HTTP_ACCEPT' => 'application/json', 'HTTP_X_CATLYN_CSRF_TOKEN' => $csrf]);
        self::assertSame(200, $this->client->getResponse()->getStatusCode());
        $versions = $this->json()['asset']['versions'];
        self::assertGreaterThanOrEqual(2, count($versions));

        $oldest = end($versions);
        self::assertSame(200, $this->call('POST', '/asset-library/' . $asset->getId() . '/versions/' . $oldest['id'] . '/restore', [], $csrf), (string) $this->client->getResponse()->getContent());
        self::assertSame($original, Asset::getById($asset->getId(), ['force' => true])->getData());
        self::assertSame(404, $this->call('POST', '/asset-library/' . $asset->getId() . '/versions/999999999/restore', [], $csrf));
    }
}
