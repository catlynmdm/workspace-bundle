<?php

declare(strict_types=1);

namespace Vezo\CatlynWorkspaceBundle\Completeness;

use Catlyn\Tool;
use InvalidArgumentException;
use Vezo\CatlynWorkspaceBundle\I18n\UiTranslator;

/**
 * Checks channels and completeness rules as they come from the API or an import file.
 */
final class CompletenessInput
{
    /**
     * @return list<array{code: string, name: string, icon: ?string, locales: list<string>}>
     *
     * @throws InvalidArgumentException
     */
    public static function channels(array $input, UiTranslator $i18n): array
    {
        $valid = Tool::getValidLanguages();
        $out = [];
        foreach ($input as $c) {
            $c = is_array($c) ? $c : [];
            $code = strtolower(trim((string) ($c['code'] ?? '')));
            $name = trim((string) ($c['name'] ?? ''));
            if (!preg_match('/^[a-z0-9_-]{1,50}$/', $code) || $name === '' || isset($out[$code])) {
                throw new InvalidArgumentException($i18n->trans('Invalid or duplicate channel code "%code%".', ['%code%' => $code]));
            }
            $out[$code] = [
                'code' => $code,
                'name' => mb_substr($name, 0, 100),
                'icon' => isset($c['icon']) && $c['icon'] !== '' ? mb_substr((string) $c['icon'], 0, 255) : null,
                'locales' => array_values(array_intersect((array) ($c['locales'] ?? []), $valid)),
            ];
        }
        if (!$out) {
            throw new InvalidArgumentException('At least one channel is needed.');
        }

        return array_values($out);
    }

    /**
     * Rules for one class. Unknown fields are dropped, an unknown channel or locale is an error.
     *
     * @param list<string> $channels the channel codes rules may use
     *
     * @return list<array{channel: string, locale: string, fields: list<array{field: string, weight: int}>}>
     *
     * @throws InvalidArgumentException
     */
    public static function rules(array $schema, array $input, array $channels, UiTranslator $i18n): array
    {
        $locales = [RuleRepository::ALL_LOCALES, ...Tool::getValidLanguages()];
        $rules = [];
        foreach ($input as $rule) {
            $rule = is_array($rule) ? $rule : [];
            $channel = (string) ($rule['channel'] ?? '');
            $locale = (string) ($rule['locale'] ?? RuleRepository::ALL_LOCALES);
            if (!in_array($channel, $channels, true) || !in_array($locale, $locales, true)) {
                throw new InvalidArgumentException($i18n->trans('Unknown channel or locale "%channel% / %locale%".', ['%channel%' => $channel, '%locale%' => $locale]));
            }
            $fields = [];
            foreach ((array) ($rule['fields'] ?? []) as $f) {
                $name = (string) (is_array($f) ? ($f['field'] ?? '') : '');
                if (!isset($schema['fields'][$name]) || isset($fields[$name])) {
                    continue;
                }
                $fields[$name] = ['field' => $name, 'weight' => max(1, min(10, (int) ($f['weight'] ?? 1)))];
            }
            $rules[$channel . '|' . $locale] = ['channel' => $channel, 'locale' => $locale, 'fields' => array_values($fields)];
        }

        return array_values($rules);
    }
}
