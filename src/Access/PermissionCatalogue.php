<?php

declare(strict_types=1);

namespace Vezo\CatlynWorkspaceBundle\Access;

use Catlyn\Model\User\Permission\Definition;
use Symfony\Contracts\Translation\TranslatorInterface;

/** Every permission key Catlyn knows, grouped by module, with its admin label. */
final class PermissionCatalogue
{
    // core keys come without a category
    private const GROUPS = [
        'data' => ['objects', 'objects_sort_method', 'classes', 'fieldcollections', 'objectbricks', 'classificationstore', 'quantityValueUnits', 'selectoptions'],
        'assets' => ['assets', 'asset_metadata', 'thumbnails'],
        'documents' => ['documents', 'document_types', 'emails', 'redirects', 'sites', 'seemode', 'predefined_properties'],
        'tags' => ['tags_assignment', 'tags_configuration', 'tags_search'],
        'collaboration' => ['notes_events', 'notifications', 'notifications_send', 'share_configurations', 'dashboards', 'workflow_details'],
        'translations' => ['translations'],
        'system' => ['users', 'system_settings', 'website_settings', 'recyclebin', 'clear_cache', 'clear_fullpage_cache', 'clear_temp_files'],
    ];

    public function __construct(private TranslatorInterface $translator)
    {
    }

    /** @return list<array{key: string, group: string, category: string, label: string}> */
    public function all(?string $locale = null): array
    {
        $byKey = [];
        foreach (self::GROUPS as $group => $keys) {
            foreach ($keys as $key) {
                $byKey[$key] = $group;
            }
        }

        $out = [];
        foreach ((new Definition\Listing())->load() as $definition) {
            $key = $definition->getKey();
            $category = (string) $definition->getCategory();
            $out[] = [
                'key' => $key,
                'group' => $byKey[$key] ?? ($category !== '' ? $category : 'other'),
                'category' => $category,
                'label' => $this->label($key, $locale),
            ];
        }
        usort($out, static fn (array $a, array $b) => [$a['group'], $a['key']] <=> [$b['group'], $b['key']]);

        return $out;
    }

    /** @return list<string> */
    public function keys(): array
    {
        return array_column($this->all(), 'key');
    }

    private function label(string $key, ?string $locale): string
    {
        $label = $this->translator->trans($key, [], 'admin', $locale);

        return $label !== $key ? $label : ucfirst(str_replace('_', ' ', $key));
    }
}
