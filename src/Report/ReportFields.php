<?php

declare(strict_types=1);

namespace Vezo\CatlynWorkspaceBundle\Report;

use Catlyn\Model\DataObject\ClassDefinition;
use Catlyn\Model\DataObject\ClassDefinition\Data;

/**
 * The fields of a class that reports can use, with the query-table column each reads.
 *
 * Reports never take SQL from the user: every column comes from this list, so a field name
 * in a report definition is checked against the class before it reaches a query.
 */
final class ReportFields
{
    public const TEXT = 'text';
    public const OPTIONS = 'options';
    public const NUMBER = 'number';
    public const BOOL = 'bool';
    public const DATE = 'date';
    public const RELATION = 'relation';
    public const RELATION_ONE = 'relationOne';
    public const MULTI = 'multi';
    public const IMAGE = 'image';
    public const GALLERY = 'gallery';

    /** What each kind of field can do in a report */
    private const GROUPABLE = [self::TEXT, self::OPTIONS, self::BOOL, self::DATE, self::RELATION, self::RELATION_ONE, self::MULTI];

    /** @var array<string, list<string>> condition operators per kind */
    public const OPERATORS = [
        self::TEXT => ['eq', 'neq', 'contains', 'empty', 'notEmpty'],
        self::OPTIONS => ['eq', 'neq', 'empty', 'notEmpty'],
        self::NUMBER => ['eq', 'neq', 'gt', 'lt', 'empty', 'notEmpty'],
        self::BOOL => ['true', 'false'],
        self::DATE => ['before', 'after', 'empty', 'notEmpty'],
        self::RELATION => ['empty', 'notEmpty'],
        self::RELATION_ONE => ['empty', 'notEmpty'],
        self::MULTI => ['has', 'empty', 'notEmpty'],
        self::IMAGE => ['empty', 'notEmpty'],
        self::GALLERY => ['empty', 'notEmpty'],
    ];

    /**
     * @return array<string, array{name: string, title: string, kind: string, column: string, localized: bool, system: bool, options?: array<string, string>, group: bool, metric: bool}>
     */
    public static function of(ClassDefinition $class): array
    {
        $fields = [];
        $add = static function (Data $def, bool $localized) use (&$fields): void {
            $entry = self::describe($def, $localized);
            if ($entry !== null) {
                $fields[$entry['name']] = $entry;
            }
        };
        foreach ($class->getFieldDefinitions() as $def) {
            if ($def instanceof Data\Localizedfields) {
                foreach ($def->getFieldDefinitions() as $child) {
                    $add($child, true);
                }
                continue;
            }
            $add($def, false);
        }

        foreach ([
            ['@published', 'Published', self::BOOL, 'published'],
            ['@creationDate', 'Created', self::DATE, 'creationDate'],
            ['@modificationDate', 'Modified', self::DATE, 'modificationDate'],
            ['@key', 'Key', self::TEXT, 'key'],
            ['@path', 'Folder', self::TEXT, 'path'],
        ] as [$name, $title, $kind, $column]) {
            $fields[$name] = self::entry($name, $title, $kind, $column, false, true);
        }

        return $fields;
    }

    /** @return array{name: string, title: string, kind: string, column: string, localized: bool, system: bool, options?: array<string, string>, group: bool, metric: bool}|null */
    private static function describe(Data $def, bool $localized): ?array
    {
        $name = (string) $def->getName();
        $title = (string) ($def->getTitle() ?: $name);

        $kind = match (true) {
            $def instanceof Data\Select => self::OPTIONS,
            $def instanceof Data\Multiselect => self::MULTI,
            $def instanceof Data\Checkbox => self::BOOL,
            $def instanceof Data\Numeric, $def instanceof Data\Slider => self::NUMBER,
            $def instanceof Data\Date, $def instanceof Data\Datetime => self::DATE,
            $def instanceof Data\ManyToManyObjectRelation => self::RELATION,
            $def instanceof Data\ManyToOneRelation => self::RELATION_ONE,
            $def instanceof Data\Image => self::IMAGE,
            $def instanceof Data\ImageGallery => self::GALLERY,
            $def instanceof Data\Input, $def instanceof Data\Textarea => self::TEXT, // Email is an Input; Country and Language are Selects
            default => null,
        };
        if ($kind === null) {
            return null;
        }
        $column = match ($kind) {
            self::RELATION_ONE => $name . '__id',
            self::GALLERY => $name . '__images',
            default => $name,
        };
        $entry = self::entry($name, $title, $kind, $column, $localized, false);
        if ($def instanceof Data\Select || $def instanceof Data\Multiselect) {
            $options = [];
            foreach ($def->getOptions() ?? [] as $option) {
                $options[(string) $option['value']] = (string) $option['key'];
            }
            $entry['options'] = $options;
        }

        return $entry;
    }

    private static function entry(string $name, string $title, string $kind, string $column, bool $localized, bool $system): array
    {
        return [
            'name' => $name,
            'title' => $title,
            'kind' => $kind,
            'column' => $column,
            'localized' => $localized,
            'system' => $system,
            'group' => in_array($kind, self::GROUPABLE, true),
            'metric' => $kind === self::NUMBER,
        ];
    }

    /** For the editor: everything except the column. */
    public static function public(ClassDefinition $class): array
    {
        return array_values(array_map(static function (array $f) {
            unset($f['column']);
            $f['operators'] = self::OPERATORS[$f['kind']];

            return $f;
        }, self::of($class)));
    }
}
