<?php

declare(strict_types=1);

namespace Vezo\CatlynWorkspaceBundle\Icons;

/**
 * Catlyn's own icon set, built by assets/scripts/icons.mjs into public/icons: class, section,
 * field-type and layout icons. Also maps the classic admin's icons, which projects coming from
 * Pimcore have in their class definitions, to the closest Catlyn icon.
 */
final class CatlynIcons
{
    public const BASE = '/bundles/catlynworkspace/icons';

    /** Field and layout types => icon; any other type gets "field". */
    private const TYPES = [
        'input' => 'text-field', 'firstname' => 'text-field', 'lastname' => 'text-field', 'password' => 'lock',
        'email' => 'email', 'textarea' => 'textarea', 'wysiwyg' => 'rich-text',
        'numeric' => 'number', 'numericRange' => 'number', 'slider' => 'slider',
        'quantityValue' => 'quantity', 'inputQuantityValue' => 'quantity', 'quantityValueRange' => 'quantity',
        'date' => 'calendar', 'datetime' => 'calendar', 'dateRange' => 'calendar', 'time' => 'time',
        'checkbox' => 'checkbox', 'consent' => 'checkbox', 'booleanSelect' => 'toggle',
        'select' => 'select', 'gender' => 'select', 'user' => 'select', 'country' => 'select', 'language' => 'select',
        'multiselect' => 'multiselect', 'countrymultiselect' => 'multiselect', 'languagemultiselect' => 'multiselect',
        'link' => 'link', 'urlSlug' => 'link',
        'manyToOneRelation' => 'relations', 'manyToManyRelation' => 'relations', 'manyToManyObjectRelation' => 'relations',
        'advancedManyToManyRelation' => 'relations', 'advancedManyToManyObjectRelation' => 'relations', 'reverseObjectRelation' => 'relations',
        'image' => 'image', 'externalImage' => 'image', 'imageGallery' => 'gallery', 'hotspotimage' => 'hotspot', 'video' => 'video',
        'rgbaColor' => 'color',
        'geopoint' => 'geo', 'geobounds' => 'geo', 'geopolygon' => 'geo', 'geopolyline' => 'geo',
        'localizedfields' => 'language', 'block' => 'block', 'fieldcollections' => 'collection', 'objectbricks' => 'brick',
        'classificationstore' => 'specs', 'table' => 'table', 'structuredTable' => 'table',
        'calculatedValue' => 'formula', 'encryptedField' => 'lock',
        'panel' => 'panel', 'tabpanel' => 'tabs', 'fieldset' => 'fieldset', 'region' => 'region', 'accordion' => 'accordion',
        'fieldcontainer' => 'columns', 'iframe' => 'frame', 'text' => 'info', 'button' => 'button',
    ];

    /** Classic admin icon file names (without .svg) => Catlyn icon, for catlyn:workspace:icons. */
    private const CLASSIC = [
        'about' => 'info', 'info' => 'info', 'view_details' => 'details', 'list' => 'details', 'news' => 'description',
        'document' => 'document', 'file' => 'document', 'text' => 'description', 'kindle' => 'catalogue', 'reading' => 'catalogue',
        'currency_exchange' => 'price', 'money' => 'price', 'debt' => 'price', 'sales_performance' => 'chart',
        'picture' => 'media', 'image' => 'media', 'gallery' => 'gallery', 'camera' => 'media', 'video_file' => 'video', 'film' => 'video',
        'genealogy' => 'category', 'tree_structure' => 'category', 'flow_chart' => 'workflow', 'org_unit' => 'category',
        'shipped' => 'shipping', 'in_transit' => 'shipping', 'package' => 'product', 'box' => 'product', 'product' => 'product',
        'shop' => 'product', 'home' => 'home', 'department' => 'store', 'factory' => 'supplier', 'factory_breakdown' => 'supplier',
        'multiple_devices' => 'device', 'electronics' => 'device', 'iphone' => 'device', 'phone' => 'device', 'tablet_android' => 'device',
        'monitor' => 'display', 'display' => 'display', 'tv' => 'display', 'electrical_sensor' => 'battery', 'charge_battery' => 'battery',
        'full_battery' => 'battery', 'ruler' => 'dimensions', 'tag' => 'tag', 'bookmark' => 'tag', 'barcode' => 'barcode',
        'like' => 'brand', 'rating' => 'brand', 'star' => 'brand', 'approval' => 'quality', 'ok' => 'quality', 'checkmark' => 'quality',
        'clock' => 'history', 'calendar' => 'calendar', 'planner' => 'calendar', 'globe' => 'channel', 'translation' => 'language',
        'collaboration' => 'team', 'conference_call' => 'team', 'businessman' => 'customer', 'manager' => 'customer', 'customer_support' => 'customer',
        'settings' => 'settings', 'services' => 'settings', 'lock' => 'lock', 'key' => 'lock', 'comments' => 'note', 'faq' => 'note',
        'search' => 'seo', 'bar_chart' => 'chart', 'line_chart' => 'chart', 'pie_chart' => 'chart', 'todo_list' => 'checklist',
        'inspection' => 'checklist', 'cargo_ship' => 'shipping', 'cable_release' => 'specs', 'parallel_tasks' => 'specs',
        'link' => 'link', 'print' => 'print', 'puzzle' => 'brick', 'diploma_1' => 'quality', 'shop_2' => 'store',
        'filing_cabinet' => 'warehouse', 'safe' => 'warehouse', 'landscape' => 'media', 'paint_palette' => 'color', 'idea' => 'leaf',
        'feedback' => 'note', 'row' => 'panel', 'tabs' => 'tabs', 'folder' => 'folder', 'opened_folder' => 'folder',
    ];

    public static function url(string $name): string
    {
        return self::BASE . '/' . $name . '.svg';
    }

    public static function forType(string $type): string
    {
        return self::url(self::TYPES[$type] ?? 'field');
    }

    /**
     * The Catlyn icon for an icon path of the classic admin, null for other paths
     * (already Catlyn's, or a project's own file).
     */
    public static function forClassic(?string $path): ?string
    {
        if (!$path || !preg_match('#^/bundles/(?:catlyn|pimcore)admin/img/[\w-]+/([\w-]+)\.(?:svg|png)$#', $path, $m)) {
            return null;
        }

        return self::url(self::CLASSIC[$m[1]] ?? 'field');
    }

    /** @return list<array{name: string, group: string, tone: string, label: string}> */
    public static function catalogue(string $publicDir): array
    {
        $file = $publicDir . self::BASE . '/icons.json';

        return is_file($file) ? json_decode((string) file_get_contents($file), true) : [];
    }
}
