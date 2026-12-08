<?php

declare(strict_types=1);

namespace Vezo\CatlynWorkspaceBundle\Security;

use Catlyn\Model\User;
use Catlyn\Tool\Authentication;
use Doctrine\DBAL\Connection;

/**
 * Reset links: a random token goes out by mail, only its hash is stored.
 * A token works once and expires after catlyn_workspace.reset_token_ttl minutes.
 */
class PasswordReset
{
    public function __construct(private Connection $db, private int $resetTokenTtl)
    {
    }

    public function createToken(User $user): string
    {
        $token = rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=');
        // a new link replaces older ones
        $this->db->executeStatement('DELETE FROM catlyn_workspace_password_reset WHERE user_id = ? OR expires_at < ?', [$user->getId(), time()]);
        $this->db->insert('catlyn_workspace_password_reset', [
            'token_hash' => hash('sha256', $token),
            'user_id' => $user->getId(),
            'expires_at' => time() + $this->resetTokenTtl * 60,
        ]);

        return $token;
    }

    /** The user the token belongs to, if it is still usable. */
    public function find(string $token): ?User
    {
        $userId = $this->db->fetchOne(
            'SELECT user_id FROM catlyn_workspace_password_reset WHERE token_hash = ? AND used_at IS NULL AND expires_at >= ?',
            [hash('sha256', $token), time()]
        );
        $user = $userId ? User::getById((int) $userId) : null;

        return $user instanceof User && $user->isActive() ? $user : null;
    }

    public function reset(string $token, string $password): bool
    {
        $user = $this->find($token);
        if (!$user) {
            return false;
        }
        // mark it used first, so two requests racing with one token can't both win
        $claimed = $this->db->executeStatement(
            'UPDATE catlyn_workspace_password_reset SET used_at = ? WHERE token_hash = ? AND used_at IS NULL',
            [time(), hash('sha256', $token)]
        );
        if ($claimed !== 1) {
            return false;
        }
        $user->setPassword(Authentication::getPasswordHash($user->getName(), $password));
        $user->save();

        return true;
    }
}
