<?php

declare(strict_types=1);

namespace Vezo\CatlynWorkspaceBundle\I18n;

use Catlyn\Security\User\User as SecurityUser;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Contracts\Translation\TranslatorInterface;
use Vezo\CatlynWorkspaceBundle\Apps\AppManager;
use Vezo\CatlynWorkspaceBundle\UiLanguages;

/**
 * Messages the API shows to people, in their interface language.
 *
 * The English text is the key (translations/catlyn_workspace.<lang>.yaml). Plain messages stay
 * English in the code and are translated where the JSON leaves the API (translatePayload()).
 * Messages with variable parts are translated where they are built, with named placeholders
 * (trans('A class named %name% exists.', ['%name%' => $name])), because the finished text
 * no longer matches a key. English output is the template with the placeholders filled in.
 */
class UiTranslator
{
    public const DOMAIN = 'catlyn_workspace';

    public function __construct(
        private TranslatorInterface $translator,
        private RequestStack $requests,
        private Security $security,
        private ?AppManager $apps = null,
    ) {
    }

    /**
     * Interface language: the user's language, or the browser's for guests and in a demo that
     * locks the language (as WorkspaceController picks it). Jobs run as their owner, so they
     * get the owner's language; the console gets English.
     */
    public function locale(): string
    {
        $request = $this->requests->getMainRequest();
        $user = $this->security->getUser();
        if ($user instanceof SecurityUser && !($request && $this->apps?->languageLocked())) {
            $language = $user->getUser()->getLanguage() ?: 'en';

            return in_array($language, UiLanguages::SUPPORTED, true) ? $language : 'en';
        }

        return $request?->getPreferredLanguage(UiLanguages::SUPPORTED) ?? 'en';
    }

    /** @param array<string, string|int|float> $params placeholders such as %name% */
    public function trans(string $message, array $params = []): string
    {
        $params = array_map(static fn (string|int|float $v): string => (string) $v, $params);
        $locale = $this->locale();
        if ($locale !== 'en') {
            $message = $this->translator->trans($message, $params, self::DOMAIN, $locale);
        }

        // English, and a guard should the translator return the template untouched
        return strtr($message, $params);
    }

    /**
     * Translates the user-facing parts of an API response: every "message" and every string
     * under "errors", at any depth. Only exact keys change; data and machine codes stay.
     */
    public function translatePayload(mixed $data): mixed
    {
        if (!is_array($data)) {
            return $data;
        }
        $locale = $this->locale();
        if ($locale === 'en') {
            return $data;
        }

        return $this->walk($data, $locale, false);
    }

    private function walk(array $data, string $locale, bool $inErrors): array
    {
        foreach ($data as $key => $value) {
            if (is_array($value)) {
                $data[$key] = $this->walk($value, $locale, $inErrors || $key === 'errors');
            } elseif (is_string($value) && ($inErrors || $key === 'message')) {
                $data[$key] = $this->lookup($value, $locale);
            }
        }

        return $data;
    }

    private function lookup(string $message, string $locale): string
    {
        if ($message === '') {
            return $message;
        }
        // Catlyn's translator trims ids; keep the text as it was when there is no entry
        $translated = $this->translator->trans($message, [], self::DOMAIN, $locale);

        return $translated === trim($message) ? $message : $translated;
    }
}
