<?php

declare(strict_types=1);

namespace Vezo\CatlynWorkspaceBundle\Tests\Integration;

use Catlyn\Model\DataObject\ClassDefinition;
use Catlyn\Model\User;
use Catlyn\Security\User\User as SecurityUser;
use Vezo\CatlynWorkspaceBundle\Config\ConfigNormalizer;
use Vezo\CatlynWorkspaceBundle\Schema\SchemaProvider;

/** The detail payload as the object page reads it, for Product and Device. */
final class DetailTest extends IntegrationTestCase
{
    private function detail(int $id): array
    {
        $admin = User::getByName('admin') ?: throw new \RuntimeException('admin user missing');
        $this->client->loginUser(new SecurityUser($admin), $this->firewallContext());
        $this->client->request('GET', $this->url("/api/v1/objects/$id"), [], [], ['HTTP_ACCEPT' => 'application/json']);
        self::assertSame(200, $this->client->getResponse()->getStatusCode());

        return json_decode((string) $this->client->getResponse()->getContent(), true);
    }

    public function testRelatedObjectsCarryTheirClassIdentifierAndState(): void
    {
        $row = $this->db->fetchAssociative(
            "SELECT r.src_id, c.id AS cat, c.code, o.published FROM object_relations_PROD r
             JOIN object_CAT c ON c.id = r.dest_id JOIN objects o ON o.id = c.id
             WHERE r.fieldname = 'categories' ORDER BY r.src_id LIMIT 1"
        );
        $ref = $this->detail((int) $row['src_id'])['values']['categories'][0];

        self::assertSame((int) $row['cat'], $ref['id']);
        self::assertSame('Category', $ref['className']);
        self::assertSame($row['code'], $ref['identifier']);
        self::assertSame((bool) $row['published'], $ref['published']);
    }

    public function testPublishTimeIsShownOnlyForPublishedObjects(): void
    {
        $published = (int) $this->db->fetchOne('SELECT id FROM objects WHERE published = 1 AND className = ? ORDER BY id LIMIT 1', ['Device']);
        $object = $this->detail($published)['object'];
        self::assertIsInt($object['publishedDate']);
        self::assertLessThanOrEqual($object['modificationDate'], $object['publishedDate']);

        $draft = $this->db->fetchOne('SELECT id FROM objects WHERE published = 0 AND type = ? ORDER BY id LIMIT 1', ['object']);
        if ($draft) {
            self::assertNull($this->detail((int) $draft)['object']['publishedDate']);
        }
    }

    public function testOwnerIsNamed(): void
    {
        $id = (int) $this->db->fetchOne('SELECT id FROM object_DEV ORDER BY id LIMIT 1');
        $admin = User::getByName('admin');
        $this->db->executeStatement('UPDATE objects SET userOwner = ? WHERE id = ?', [$admin->getId(), $id]);
        \Catlyn\Cache\RuntimeCache::clear();

        $object = $this->detail($id)['object'];
        self::assertSame(trim($admin->getFirstname() . ' ' . $admin->getLastname()) ?: 'admin', $object['owner']);
    }

    public function testHeaderAndSectionDisplayAreChecked(): void
    {
        $schema = $this->service(SchemaProvider::class)->get(ClassDefinition::getByName('Product'));
        $detail = $this->service(ConfigNormalizer::class)->normalize($schema, ['detail' => [
            'header' => ['badges' => ['productType', 'nope', '@published', 'productType'], 'meta' => ['ean', 'categories']],
            'sections' => [['id' => 'associations', 'display' => 'tabs'], ['id' => 'general', 'display' => 'carousel']],
        ]])['detail'];

        self::assertSame(['productType'], $detail['header']['badges'], 'unknown, system and repeated fields are dropped');
        self::assertSame(['ean', 'categories'], $detail['header']['meta']);
        self::assertSame('tabs', $detail['sections'][0]['display']);
        self::assertArrayNotHasKey('display', $detail['sections'][1]);
    }

    public function testGalleryAndAssetRelationsAreSavedFromTheDetailPage(): void
    {
        $id = (int) $this->db->fetchOne('SELECT id FROM object_DEV ORDER BY id LIMIT 1');
        $detail = $this->detail($id);
        self::assertTrue($detail['fields']['downloads']['config']['assets'] ?? null, 'the relation offers the asset picker');
        self::assertSame(['document'], $detail['fields']['downloads']['config']['assetTypes']);
        self::assertFalse($detail['fields']['downloads']['config']['objects'], 'no object picker on an asset-only relation');
        $this->client->request('GET', $this->url('/'));
        preg_match('/"csrfToken":"([^"]+)"/', (string) $this->client->getResponse()->getContent(), $m);

        $png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAIAAAACCAIAAAD91JpzAAAAFklEQVR4nGP8z8DAwMDAxMDAwMDAAAANHQEDasKb6QAAAABJRU5ErkJggg==');
        $a = \Catlyn\Model\Asset::create(1, ['filename' => 'g-' . bin2hex(random_bytes(4)) . '.png', 'data' => $png]);
        $b = \Catlyn\Model\Asset::create(1, ['filename' => 'g-' . bin2hex(random_bytes(4)) . '.png', 'data' => $png]);
        $pdf = \Catlyn\Model\Asset::create(1, ['filename' => 'd-' . bin2hex(random_bytes(4)) . '.pdf', 'data' => "%PDF-1.4\n%%EOF\n"]);
        $values = ['gallery' => [$b->getId(), ['id' => $a->getId()]], 'downloads' => [['type' => 'asset', 'id' => $pdf->getId()]]];
        $this->client->request('PUT', $this->url("/api/v1/objects/$id"), [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json', 'HTTP_X_CATLYN_CSRF_TOKEN' => $m[1] ?? ''], json_encode(['values' => $values]));
        self::assertSame(200, $this->client->getResponse()->getStatusCode(), (string) $this->client->getResponse()->getContent());

        $after = $this->detail($id)['values'];
        self::assertSame([$b->getId(), $a->getId()], array_column($after['gallery'], 'id'), 'gallery keeps the order');
        self::assertSame([['asset', $pdf->getId()]], array_map(static fn ($r) => [$r['type'], $r['id']], $after['downloads']));
        self::assertSame(',' . $b->getId() . ',' . $a->getId() . ',', $this->db->fetchOne('SELECT gallery__images FROM object_query_DEV WHERE oo_id = ?', [$id]));
    }
}
