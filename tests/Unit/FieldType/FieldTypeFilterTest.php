<?php

declare(strict_types=1);

namespace Vezo\CatlynWorkspaceBundle\Tests\Unit\FieldType;

use Catlyn\Model\DataObject\ClassDefinition\Data;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Vezo\CatlynWorkspaceBundle\Query\FilterContext;

/**
 * Every built-in field type's filter, run against a table laid out like a class query view.
 */
final class FieldTypeFilterTest extends TestCase
{
    private Connection $db;

    protected function setUp(): void
    {
        $this->db = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]);
        $this->db->executeStatement('CREATE TABLE view (id INTEGER PRIMARY KEY, title TEXT, body TEXT, price REAL, color TEXT, tags TEXT,
            active INTEGER, status INTEGER, launch INTEGER, weight__value REAL, weight__unit TEXT, image INTEGER,
            brand__id INTEGER, brand__type TEXT, related TEXT, links TEXT)');
        $launch = strtotime('2026-03-15 12:00');
        $rows = [
            [1, 'Alpha Phone', '<p>Fast <b>charging</b></p>', 199, 'red', ',a,b,', 1, 1, $launch, 150, 'g', 10, 7, 'object', ',5,6,', ',object|5,asset|9,'],
            [2, 'beta tablet', null, 499, 'blue', ',b,', 0, -1, null, 1.2, 'kg', null, 8, 'object', ',6,', ',asset|5,'],
            [3, null, '', null, null, null, null, null, strtotime('2026-04-01'), null, null, null, null, null, null, null],
        ];
        $cols = ['id', 'title', 'body', 'price', 'color', 'tags', 'active', 'status', 'launch', 'weight__value', 'weight__unit', 'image', 'brand__id', 'brand__type', 'related', 'links'];
        foreach ($rows as $r) {
            $this->db->insert('view', array_combine($cols, $r));
        }
    }

    public static function cases(): iterable
    {
        yield 'input contains' => [new Data\Input(), 'title', 'text', ['value' => 'PHONE'], [1]];
        yield 'input empty' => [new Data\Input(), 'title', 'text', ['op' => 'empty'], [3]];
        yield 'textarea starts' => [new Data\Textarea(), 'title', 'text', ['op' => 'starts', 'value' => 'beta'], [2]];
        yield 'wysiwyg contains' => [new Data\Wysiwyg(), 'body', 'text', ['value' => 'charging'], [1]];
        yield 'wysiwyg ignores eq' => [new Data\Wysiwyg(), 'body', 'text', ['op' => 'eq', 'value' => 'charging'], [1]];
        yield 'wysiwyg empty' => [new Data\Wysiwyg(), 'body', 'text', ['op' => 'empty'], [2, 3]];
        yield 'numeric range' => [new Data\Numeric(), 'price', 'range', ['min' => 200], [2]];
        yield 'slider range' => [new Data\Slider(), 'price', 'range', ['max' => 199], [1]];
        yield 'select in' => [new Data\Select(), 'color', 'select', ['value' => 'blue'], [2]];
        yield 'select several' => [new Data\Select(), 'color', 'multiselect', ['values' => ['red', 'blue']], [1, 2]];
        yield 'select empty' => [new Data\Select(), 'color', 'select', ['is' => 'empty'], [3]];
        yield 'country' => [new Data\Country(), 'color', 'select', ['values' => ['red']], [1]];
        yield 'multiselect any' => [new Data\Multiselect(), 'tags', 'multiselect', ['values' => ['b']], [1, 2]];
        yield 'multiselect one' => [new Data\Multiselect(), 'tags', 'multiselect', ['values' => ['a']], [1]];
        yield 'multiselect empty' => [new Data\Multiselect(), 'tags', 'multiselect', ['is' => 'empty'], [3]];
        yield 'checkbox yes' => [new Data\Checkbox(), 'active', 'boolean', ['is' => 'yes'], [1]];
        yield 'checkbox no' => [new Data\Checkbox(), 'active', 'boolean', ['is' => 'no'], [2]];
        yield 'booleanSelect no is -1' => [new Data\BooleanSelect(), 'status', 'boolean', ['is' => 'no'], [2]];
        yield 'booleanSelect empty' => [new Data\BooleanSelect(), 'status', 'boolean', ['is' => 'empty'], [3]];
        yield 'date from-to' => [new Data\Date(), 'launch', 'daterange', ['from' => '2026-03-01', 'to' => '2026-03-31'], [1]];
        yield 'datetime to is inclusive' => [new Data\Datetime(), 'launch', 'daterange', ['to' => '2026-04-01'], [1, 3]];
        yield 'quantity value range' => [new Data\QuantityValue(), 'weight', 'range', ['min' => 100], [1]];
        yield 'input quantity value text' => [new Data\InputQuantityValue(), 'weight', 'text', ['value' => '1.2'], [2]];
        yield 'image present' => [new Data\Image(), 'image', 'presence', ['is' => 'yes'], [1]];
        yield 'image missing' => [new Data\Image(), 'image', 'presence', ['is' => 'no'], [2, 3]];
        yield 'many-to-one by id' => [new Data\ManyToOneRelation(), 'brand', 'relation', ['values' => [8]], [2]];
        yield 'many-to-one present' => [new Data\ManyToOneRelation(), 'brand', 'presence', ['is' => 'yes'], [1, 2]];
        yield 'object list by id' => [new Data\ManyToManyObjectRelation(), 'related', 'relation', ['values' => [5]], [1]];
        yield 'object list any of' => [new Data\ManyToManyObjectRelation(), 'related', 'relation', ['values' => [5, 6]], [1, 2]];
        // mixed lists hold "type|id", and asset 5 is not object 5
        yield 'mixed list objects only' => [new Data\ManyToManyRelation(), 'links', 'relation', ['values' => [5]], [1]];
        yield 'empty filter value' => [new Data\Input(), 'title', 'text', ['value' => ''], null];
    }

    #[DataProvider('cases')]
    public function testFilter(Data $definition, string $name, string $widget, array $filter, ?array $expected): void
    {
        $definition->setName($name);
        $type = Registry::create()->get($definition);
        self::assertContains($widget, $type->getFilterWidgets($definition), 'widget offered by the type');

        $qb = $this->db->createQueryBuilder()->select('o.id')->from('view', 'o')->orderBy('o.id');
        $sql = $type->buildFilter(new FilterContext($qb, $this->db), $definition, $widget, $filter);
        if ($expected === null) {
            self::assertNull($sql);

            return;
        }
        self::assertNotNull($sql);
        $qb->where($sql);

        self::assertSame($expected, array_map('intval', $qb->executeQuery()->fetchFirstColumn()));
    }

    public function testContainersOfferNoDirectFilter(): void
    {
        foreach ([new Data\Objectbricks(), new Data\Fieldcollections(), new Data\Block(), new Data\Classificationstore()] as $definition) {
            $type = Registry::create()->get($definition);
            self::assertSame([], $type->getFilterWidgets($definition), $definition->getFieldtype());
        }
    }
}
