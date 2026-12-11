<?php

declare(strict_types=1);

namespace Vezo\CatlynWorkspaceBundle\Security;

use Catlyn\Logger;
use Catlyn\Model\User;
use Catlyn\SystemSettingsConfig;
use Catlyn\Tool;

/** Sends the password reset link, for "forgot password" and for admins resetting a user. */
final class ResetMailer
{
    public function __construct(private PasswordReset $resets, private string $routePrefix)
    {
    }

    /** @return bool whether a mail went out */
    public function send(User $user, string $scheme = 'https'): bool
    {
        // the link uses the configured main domain, never the Host header someone could fake
        $domain = SystemSettingsConfig::get()['general']['domain'] ?? '';
        if (!$domain) {
            Logger::error('Workspace password reset: no main domain set in the system settings, no mail sent.');

            return false;
        }
        $link = sprintf('%s://%s%s/login/reset/%s', $scheme, $domain, $this->routePrefix, $this->resets->createToken($user));

        try {
            $mail = Tool::getMail([$user->getEmail()], 'Reset your Catlyn password');
            $mail->setIgnoreDebugMode(true);
            $mail->text("Someone asked to reset the password of your Catlyn account ({$user->getName()}).\r\n\r\n"
                . "Open this link to choose a new one. It works once and expires soon:\r\n\r\n$link\r\n\r\n"
                . "If that wasn't you, ignore this mail; your password stays as it is.");
            // plain text, not a template: the user name and link are never rendered by Twig
            $mail->sendWithoutRendering();
        } catch (\Throwable $e) {
            Logger::error('Workspace password reset mail failed: ' . $e->getMessage());

            return false;
        }

        return true;
    }
}
