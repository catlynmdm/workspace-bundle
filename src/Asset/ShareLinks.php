<?php

declare(strict_types=1);

namespace Vezo\CatlynWorkspaceBundle\Asset;

use Catlyn\Model\Asset;
use Catlyn\Model\User;
use Doctrine\DBAL\Connection;

/**
 * Public links to one asset: anyone with the link can open the file, until it expires or
 * someone revokes it. The token is random (256 bits) and is the only thing the link carries.
 */
class ShareLinks
{
    public const TABLE = 'catlyn_workspace_asset_share';
    /** Days a link may live; null means until revoked. */
    public const EXPIRY = [1, 7, 30, 90, 365, null];

    public function __construct(private Connection $db)
    {
    }

    /** @return list<array{id: int, token: string, expires: ?int, created: int, createdBy: ?string, hits: int, lastAccess: ?int, expired: bool}> */
    public function forAsset(int $assetId): array
    {
        $rows = $this->db->fetchAllAssociative(
            'SELECT s.*, u.name AS user_name FROM ' . self::TABLE . ' s LEFT JOIN users u ON u.id = s.user_id WHERE s.asset_id = ? ORDER BY s.created DESC',
            [$assetId],
        );

        return array_map($this->present(...), $rows);
    }

    public function create(Asset $asset, User $user, ?int $days): array
    {
        $token = rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=');
        $now = time();
        $this->db->insert(self::TABLE, [
            'token' => $token,
            'asset_id' => $asset->getId(),
            'user_id' => $user->getId(),
            'created' => $now,
            'expires' => $days ? $now + $days * 86400 : null,
            'hits' => 0,
        ]);

        return $this->present($this->db->fetchAssociative('SELECT s.*, ? AS user_name FROM ' . self::TABLE . ' s WHERE s.id = ?', [$user->getName(), (int) $this->db->lastInsertId()]));
    }

    public function revoke(int $assetId, int $id): bool
    {
        return $this->db->delete(self::TABLE, ['id' => $id, 'asset_id' => $assetId]) > 0;
    }

    /** The asset a valid token opens, counting the visit; null when unknown or expired. */
    public function open(string $token): ?Asset
    {
        $row = $this->db->fetchAssociative('SELECT id, asset_id, expires FROM ' . self::TABLE . ' WHERE token = ?', [$token]);
        if (!$row || ($row['expires'] !== null && (int) $row['expires'] < time())) {
            return null;
        }
        $asset = Asset::getById((int) $row['asset_id']);
        if (!$asset || $asset instanceof Asset\Folder) {
            return null;
        }
        $this->db->executeStatement('UPDATE ' . self::TABLE . ' SET hits = hits + 1, last_access = ? WHERE id = ?', [time(), $row['id']]);

        return $asset;
    }

    private function present(array $r): array
    {
        $expires = $r['expires'] !== null ? (int) $r['expires'] : null;

        return [
            'id' => (int) $r['id'],
            'token' => (string) $r['token'],
            'expires' => $expires,
            'created' => (int) $r['created'],
            'createdBy' => $r['user_name'] ?? null,
            'hits' => (int) $r['hits'],
            'lastAccess' => $r['last_access'] !== null ? (int) $r['last_access'] : null,
            'expired' => $expires !== null && $expires < time(),
        ];
    }
}
