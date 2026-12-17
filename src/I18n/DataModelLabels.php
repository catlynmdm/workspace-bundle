<?php

declare(strict_types=1);

namespace Vezo\CatlynWorkspaceBundle\I18n;

use Symfony\Component\Intl\Countries;
use Symfony\Component\Intl\Languages;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Names that come from the data model (class titles, class groups, field and layout titles,
 * tooltips, option labels) in the interface language. Like the classic admin, they are looked up
 * in the admin translations (Settings → Translations → Admin), with the text itself as the key;
 * a text without a translation stays as it is.
 */
class DataModelLabels
{
    public const DOMAIN = 'admin';

    /** @var array<string, array<string, string>> */
    private array $memory = [];

    public function __construct(
        private TranslatorInterface $translator,
        private UiTranslator $ui,
    ) {
    }

    public function locale(): string
    {
        return $this->ui->locale();
    }

    public function label(?string $text): ?string
    {
        if ($text === null || trim($text) === '') {
            return $text;
        }
        $locale = $this->ui->locale();
        if (isset($this->memory[$locale][$text])) {
            return $this->memory[$locale][$text];
        }
        try {
            $translated = $this->translator->trans($text, [], self::DOMAIN, $locale);
        } catch (\Throwable) {
            $translated = $text;
        }
        if ($translated === $text || $translated === '') {
            // the workspace's own names, such as the system fields "Published" or "Modified"
            $translated = $this->ui->trans($text);
        }

        return $this->memory[$locale][$text] = $translated !== '' ? $translated : $text;
    }

    /**
     * Translates the texts an administrator wrote into a class's list and filter settings:
     * column and group labels and filter placeholders.
     */
    public function config(array $config): array
    {
        $walk = function (array $data) use (&$walk): array {
            foreach ($data as $key => $value) {
                if (is_array($value)) {
                    $data[$key] = $walk($value);
                } elseif (is_string($value) && in_array($key, ['label', 'placeholder'], true)) {
                    $data[$key] = $this->label($value);
                }
            }

            return $data;
        };

        return $walk($config);
    }

    /**
     * Translates the labels inside a schema or layout tree: every "title" and "tooltip", the
     * "label" of select options and the "group" of filter fields. Names, keys and values stay.
     */
    public function tree(mixed $data): mixed
    {
        if (!is_array($data)) {
            return $data;
        }
        // country and language lists name each entry in the interface language
        $names = match ($data['type'] ?? null) {
            'country', 'countrymultiselect' => $this->countryName(...),
            'language', 'languagemultiselect' => $this->languageName(...),
            default => null,
        };
        $options = null;
        if ($names && is_array($data['config']['options'] ?? null)) {
            $options = $data['config']['options'];
            foreach ($options as $i => $option) {
                if (is_array($option) && is_string($option['value'] ?? null)) {
                    $options[$i]['label'] = $names($option['value']) ?? ($option['label'] ?? $option['value']);
                }
            }
        }
        foreach ($data as $key => $value) {
            if ($key === 'labels' && is_array($value)) {
                // yes/no/empty of a yes-no select
                $data[$key] = array_map(fn ($v) => is_string($v) ? $this->label($v) : $v, $value);
            } elseif (is_array($value)) {
                $data[$key] = $this->tree($value);
            } elseif (is_string($value) && in_array($key, ['title', 'tooltip', 'group'], true)) {
                $data[$key] = $this->label($value);
            } elseif (is_string($value) && $key === 'label' && array_key_exists('value', $data)) {
                $data[$key] = $this->label($value);
            }
        }
        if ($options !== null) {
            $data['config']['options'] = $options;
        }

        return $data;
    }

    private function countryName(string $code): ?string
    {
        try {
            return Countries::exists($code) ? Countries::getName($code, $this->ui->locale()) : null;
        } catch (\Throwable) {
            return null;
        }
    }

    private function languageName(string $code): ?string
    {
        try {
            return Languages::exists($code) ? Languages::getName($code, $this->ui->locale()) : null;
        } catch (\Throwable) {
            return null;
        }
    }
}
