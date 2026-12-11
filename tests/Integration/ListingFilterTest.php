<?php

declare(strict_types=1);

namespace Vezo\CatlynWorkspaceBundle\Tests\Integration;

use Vezo\CatlynWorkspaceBundle\Config\ClassConfigProvider;
use Vezo\CatlynWorkspaceBundle\Query\ListingRequest;
use Vezo\CatlynWorkspaceBundle\Query\ProductSearchInterface;
use Vezo\CatlynWorkspaceBundle\Query\SystemFields;
use Vezo\CatlynWorkspaceBundle\Schema\SchemaProvider;

/**
 * Every filter type through the real search, checked against hand-written SQL on the
 * class views and container tables. Runs on two classes: Product and Device.
 */
final class ListingFilterTest extends IntegrationTestCase
{
    private function total(string $class, array $filters, string $locale = 'en'): int
    {
        $schema = $this->service(SchemaProvider::class)->getByName($class);
        $config = $this->service(ClassConfigProvider::class)->get($schema);

        return $this->service(ProductSearchInterface::class)
            ->search($schema, $config, new ListingRequest(pageSize: 1, filters: $filters, locale: $locale))['total'];
    }

    /** Objects in the class view matching $where; o is object_localized_{id}_{locale}. */
    private function expected(string $classId, string $where, array $params = [], string $locale = 'en'): int
    {
        return $this->countSql("SELECT COUNT(*) FROM object_localized_{$classId}_{$locale} o WHERE o.type IN ('object','variant') AND ($where)", $params);
    }

    private function assertFilter(string $class, string $classId, array $filters, string $where, array $params = [], string $locale = 'en'): void
    {
        $expected = $this->expected($classId, $where, $params, $locale);
        $all = $this->expected($classId, '1=1', [], $locale);
        self::assertGreaterThan(0, $expected, 'the demo data should have matches for ' . json_encode($filters));
        self::assertLessThan($all, $expected, 'the filter should narrow the list: ' . json_encode($filters));
        self::assertSame($expected, $this->total($class, $filters, $locale), json_encode($filters));
    }

    private function mostCommon(string $table, string $column): string
    {
        return (string) $this->db->fetchOne("SELECT `$column` FROM `$table` WHERE `$column` IS NOT NULL AND `$column` <> '' GROUP BY `$column` ORDER BY COUNT(*) DESC LIMIT 1");
    }

    public function testText(): void
    {
        $brand = $this->mostCommon('object_PROD', 'brand');
        $this->assertFilter('Product', 'PROD', ['brand' => ['op' => 'eq', 'value' => $brand]], 'o.brand = ?', [$brand]);
        $this->assertFilter('Product', 'PROD', ['brand' => ['value' => strtoupper(substr($brand, 1, 3))]], 'LOWER(o.brand) LIKE ?', ['%' . strtolower(substr($brand, 1, 3)) . '%']);
        $this->assertFilter('Product', 'PROD', ['sku' => ['op' => 'starts', 'value' => 'ct-1000']], 'o.sku LIKE ?', ['CT-1000%']);
    }

    public function testLocalizedTextUsesTheRequestedLanguage(): void
    {
        $this->assertFilter('Product', 'PROD', ['shortDescription' => ['value' => 'für']], 'o.shortDescription LIKE ?', ['%für%'], 'de');
        $ids = array_map('intval', $this->db->fetchFirstColumn('SELECT ooo_id FROM object_localized_query_PROD_de ORDER BY ooo_id LIMIT 7'));
        self::assertSame(7, $this->db->executeStatement('UPDATE object_localized_query_PROD_de SET name = NULL WHERE ooo_id IN (' . implode(',', $ids) . ')'));
        $this->assertFilter('Product', 'PROD', ['name' => ['op' => 'empty']], "o.name IS NULL OR o.name = ''", [], 'de');
        self::assertSame(0, $this->total('Product', ['name' => ['op' => 'empty']], 'en'));
        self::assertSame(0, $this->total('Product', ['shortDescription' => ['value' => 'für']], 'en'));
    }

    public function testWysiwyg(): void
    {
        $this->assertFilter('Product', 'PROD', ['description' => ['value' => 'vexor evolve']], 'LOWER(o.description) LIKE ?', ['%vexor evolve%']);
    }

    public function testNumericRange(): void
    {
        $this->assertFilter('Product', 'PROD', ['price' => ['min' => 100, 'max' => 500]], 'o.price BETWEEN 100 AND 500');
        $this->assertFilter('Product', 'PROD', ['cost' => ['max' => '50.5']], 'o.cost <= 50.5');
    }

    public function testSelectAndCountry(): void
    {
        $this->assertFilter('Product', 'PROD', ['productType' => ['widget' => 'multiselect', 'values' => ['bundle', 'refurbished']]], "o.productType IN ('bundle','refurbished')");
        $this->assertFilter('Product', 'PROD', ['countryOfOrigin' => ['widget' => 'select', 'value' => 'CN']], "o.countryOfOrigin = 'CN'");
        $this->db->executeStatement("UPDATE object_query_PROD SET countryOfOrigin = NULL WHERE oo_id % 50 = 0");
        $this->assertFilter('Product', 'PROD', ['countryOfOrigin' => ['is' => 'empty']], "o.countryOfOrigin IS NULL OR o.countryOfOrigin = ''");
    }

    public function testMultiselect(): void
    {
        $this->assertFilter('Product', 'PROD', ['colors' => ['values' => ['silver']]], "o.colors LIKE '%,silver,%'");
        $this->assertFilter('Product', 'PROD', ['colors' => ['values' => ['silver', 'white']]], "o.colors LIKE '%,silver,%' OR o.colors LIKE '%,white,%'");
    }

    public function testBooleans(): void
    {
        $this->assertFilter('Product', 'PROD', ['fragile' => ['is' => 'yes']], 'o.fragile = 1');
        // booleanSelect keeps "no" as -1
        $this->assertFilter('Product', 'PROD', ['discontinued' => ['is' => 'no']], 'o.discontinued IN (-1, 0)');
        $this->assertFilter('Product', 'PROD', ['discontinued' => ['is' => 'yes']], 'o.discontinued = 1');
    }

    public function testDates(): void
    {
        $from = strtotime('2026-01-01');
        $to = strtotime('2026-06-30 23:59:59');
        $this->assertFilter('Product', 'PROD', ['launchDate' => ['from' => '2026-01-01', 'to' => '2026-06-30']], "o.launchDate BETWEEN $from AND $to");
        $this->assertFilter('Product', 'PROD', ['availableFrom' => ['preset' => 'future']], 'o.availableFrom >= UNIX_TIMESTAMP() - 5');
    }

    public function testQuantityValue(): void
    {
        // the demo data has no weights, so give a few products one inside the test transaction
        $this->db->executeStatement("UPDATE object_query_PROD SET weight__value = oo_id % 5, weight__unit = '1' WHERE oo_id % 7 = 0");
        $this->assertFilter('Product', 'PROD', ['weight' => ['min' => 1]], 'o.weight__value >= 1');
    }

    public function testImagePresence(): void
    {
        $this->assertFilter('Product', 'PROD', ['mainImage' => ['is' => 'yes']], 'o.mainImage IS NOT NULL AND o.mainImage <> 0');
    }

    public function testRelations(): void
    {
        $category = (int) $this->db->fetchOne("SELECT id FROM object_CAT ORDER BY id LIMIT 1 OFFSET 3");
        $this->assertFilter('Product', 'PROD', ['categories' => ['values' => [$category]]], 'o.categories LIKE ?', ["%,$category,%"]);
        $this->db->executeStatement("UPDATE object_query_PROD SET categories = NULL WHERE oo_id % 9 = 0");
        $this->assertFilter('Product', 'PROD', ['categories' => ['widget' => 'presence', 'is' => 'no']], "o.categories IS NULL OR o.categories = ''");
    }

    public function testSystemFields(): void
    {
        $this->assertFilter('Product', 'PROD', ['@published' => ['is' => 'no']], 'o.published = 0');
        $this->assertFilter('Product', 'PROD', ['@id' => ['min' => 100, 'max' => 199]], 'o.id BETWEEN 100 AND 199');
        $this->assertFilter('Product', 'PROD', ['@key' => ['value' => 'ct-1000']], "o.`key` LIKE 'CT-1000%'");
    }

    public function testOwner(): void
    {
        $this->db->executeStatement('UPDATE objects SET userOwner = 7 WHERE id % 3 = 0');
        $this->assertFilter('Product', 'PROD', ['@owner' => ['values' => [7]]], 'o.userOwner = 7');
    }

    /** The test setup has no Product workflow, so the schema gets one by hand. */
    public function testWorkflowStatus(): void
    {
        $schema = $this->service(SchemaProvider::class)->getByName('Product');
        $config = $this->service(ClassConfigProvider::class)->get($schema);
        $schema['systemFields']['@workflow'] = SystemFields::schema()['@workflow'] + ['config' => [
            'workflow' => 'test_review',
            'initial' => ['draft'],
            'options' => [['value' => 'draft', 'label' => 'Draft'], ['value' => 'review', 'label' => 'Review'], ['value' => 'live', 'label' => 'Live']],
        ]];
        $this->db->executeStatement("INSERT INTO element_workflow_state (cid, ctype, place, workflow) SELECT id, 'object', IF(id % 2 = 0, 'review', 'live'), 'test_review' FROM object_PROD WHERE id % 5 = 0");
        // another workflow on the same objects must not leak in
        $this->db->executeStatement("INSERT INTO element_workflow_state (cid, ctype, place, workflow) SELECT id, 'object', 'review', 'other' FROM object_PROD WHERE id % 3 = 0");

        $search = fn (array $filters, ?array $fields = null) => $this->service(ProductSearchInterface::class)
            ->search($schema, $config, new ListingRequest(pageSize: 1000, filters: $filters, fields: $fields));

        $all = $this->expected('PROD', '1=1');
        self::assertSame($this->expected('PROD', 'o.id % 5 = 0 AND o.id % 2 = 0'), $search(['@workflow' => ['values' => ['review']]])['total']);
        self::assertSame($this->expected('PROD', 'o.id % 5 = 0'), $search(['@workflow' => ['values' => ['review', 'live']]])['total']);
        // no stored place means the initial one
        self::assertSame($this->expected('PROD', 'o.id % 5 <> 0'), $search(['@workflow' => ['values' => ['draft']]])['total']);
        self::assertSame($all, $search([])['total'], 'the join adds no rows');

        $places = [];
        foreach ($search([], ['@workflow'])['items'] as $item) {
            $places[$item['id'] % 5 === 0 ? ($item['id'] % 2 === 0 ? 'review' : 'live') : 'none'][] = $item['values']['@workflow'];
        }
        self::assertSame(['review'], array_unique($places['review']));
        self::assertSame(['live'], array_unique($places['live']));
        self::assertSame([null], array_unique($places['none']));
    }

    public function testSubLineFieldsAreLoaded(): void
    {
        $schema = $this->service(SchemaProvider::class)->getByName('Product');
        $config = $this->service(ClassConfigProvider::class)->get($schema);
        $config['grid']['columns'] = [['field' => 'sku', 'sub' => 'ean']];
        $item = $this->service(ProductSearchInterface::class)
            ->search($schema, $config, new ListingRequest(pageSize: 1))['items'][0];
        self::assertArrayHasKey('ean', $item['values']);
        self::assertSame($this->db->fetchOne('SELECT ean FROM object_PROD WHERE id = ?', [$item['id']]), $item['values']['ean']);
    }

    public function testFiltersCombineWithAnd(): void
    {
        $this->assertFilter('Product', 'PROD', [
            'price' => ['min' => 100],
            'countryOfOrigin' => ['values' => ['CN']],
            'colors' => ['values' => ['black']],
        ], "o.price >= 100 AND o.countryOfOrigin = 'CN' AND o.colors LIKE '%,black,%'");
    }

    public function testUnknownAndUnfilterableFieldsAreIgnored(): void
    {
        $all = $this->expected('PROD', '1=1');
        self::assertSame($all, $this->total('Product', ['nope' => ['value' => 'x'], 'price' => 'not-an-array']));
        // a widget the field doesn't offer falls back to its default one
        self::assertSame($this->expected('PROD', 'o.price >= 100'), $this->total('Product', ['price' => ['widget' => 'text', 'min' => 100]]));
    }

    public function testBrickFields(): void
    {
        $this->assertFilter('Device', 'DEV', ['specs.Battery.capacity' => ['min' => 4000]],
            "EXISTS (SELECT 1 FROM object_brick_query_Battery_DEV b WHERE b.id = o.id AND b.fieldname = 'specs' AND b.capacity >= 4000)");
        $this->assertFilter('Device', 'DEV', ['specs.Battery.chemistry' => ['widget' => 'multiselect', 'values' => ['liion']]],
            "EXISTS (SELECT 1 FROM object_brick_query_Battery_DEV b WHERE b.id = o.id AND b.chemistry = 'liion')");
        $this->assertFilter('Device', 'DEV', ['specs.Display.panel' => ['widget' => 'multiselect', 'values' => ['oled']]],
            "EXISTS (SELECT 1 FROM object_brick_query_Display_DEV b WHERE b.id = o.id AND b.panel = 'oled')");
    }

    public function testLocalizedBrickFields(): void
    {
        foreach (['en', 'de'] as $locale) {
            $word = $this->db->fetchOne("SELECT SUBSTRING_INDEX(claim, ' ', 1) FROM object_brick_localized_query_Display_DEV_$locale WHERE claim <> '' LIMIT 1");
            $this->assertFilter('Device', 'DEV', ['specs.Display.claim' => ['value' => $word]],
                "EXISTS (SELECT 1 FROM object_brick_localized_query_Display_DEV_$locale b WHERE b.ooo_id = o.id AND b.claim LIKE ?)", ["%$word%"], $locale);
        }
    }

    public function testFieldcollectionFields(): void
    {
        $this->db->executeStatement("UPDATE object_collection_Warranty_DEV SET months = 36 WHERE id % 4 = 0");
        $this->assertFilter('Device', 'DEV', ['compliance.Warranty.months' => ['min' => 36]],
            "EXISTS (SELECT 1 FROM object_collection_Warranty_DEV c WHERE c.id = o.id AND c.fieldname = 'compliance' AND c.months >= 36)");
        $authority = $this->mostCommon('object_collection_Certification_DEV', 'authority');
        $all = $this->expected('DEV', '1=1');
        // every device may carry this one; only check it agrees
        self::assertSame(
            $this->countSql("SELECT COUNT(DISTINCT id) FROM object_collection_Certification_DEV WHERE authority = ?", [$authority]),
            $this->total('Device', ['compliance.Certification.authority' => ['widget' => 'multiselect', 'values' => [$authority]]])
        );
        self::assertGreaterThan(0, $all);
    }

    public function testLocalizedFieldcollectionFields(): void
    {
        $word = $this->db->fetchOne("SELECT SUBSTRING_INDEX(terms, ' ', -1) FROM object_collection_Warranty_localized_DEV WHERE language = 'de' AND terms <> '' LIMIT 1");
        $expected = $this->countSql("SELECT COUNT(DISTINCT ooo_id) FROM object_collection_Warranty_localized_DEV WHERE language = 'de' AND terms LIKE ?", ["%$word%"]);

        self::assertGreaterThan(0, $expected);
        self::assertSame($expected, $this->total('Device', ['compliance.Warranty.terms' => ['value' => $word]], 'de'));
    }

    public function testClassificationStoreKeys(): void
    {
        $active = "EXISTS (SELECT 1 FROM object_classificationstore_data_DEV d JOIN object_classificationstore_groups_DEV g ON g.id = d.id AND g.groupId = d.groupId AND g.fieldname = d.fieldname WHERE d.id = o.id AND d.keyId = %d AND %s)";

        $types = $this->db->fetchAllKeyValue("SELECT k.type, MIN(k.id) FROM classificationstore_keys k JOIN object_classificationstore_data_DEV d ON d.keyId = k.id GROUP BY k.type");
        self::assertArrayHasKey('select', $types);
        self::assertArrayHasKey('numeric', $types);
        self::assertArrayHasKey('multiselect', $types);

        $select = (int) $types['select'];
        $value = (string) $this->db->fetchOne('SELECT value FROM object_classificationstore_data_DEV WHERE keyId = ? GROUP BY value ORDER BY COUNT(*) DESC LIMIT 1', [$select]);
        $this->assertFilter('Device', 'DEV', ["attributes.$select" => ['widget' => 'multiselect', 'values' => [$value]]], sprintf($active, $select, 'd.value = ?'), [$value]);

        // numbers are compared as numbers, not strings ("90" > "500" as text)
        $numeric = (int) $types['numeric'];
        $avg = (float) $this->db->fetchOne('SELECT AVG(value + 0) FROM object_classificationstore_data_DEV WHERE keyId = ?', [$numeric]);
        $this->assertFilter('Device', 'DEV', ["attributes.$numeric" => ['min' => $avg]], sprintf($active, $numeric, 'd.value + 0 >= ?'), [$avg]);

        $multi = (int) $types['multiselect'];
        $option = explode(',', (string) $this->db->fetchOne('SELECT value FROM object_classificationstore_data_DEV WHERE keyId = ? AND value <> "" LIMIT 1', [$multi]))[0];
        $expected = $this->countSql(
            "SELECT COUNT(DISTINCT id) FROM object_classificationstore_data_DEV WHERE keyId = ? AND FIND_IN_SET(?, value)",
            [$multi, $option]
        );
        self::assertSame($expected, $this->total('Device', ["attributes.$multi" => ['values' => [$option]]]));
    }

    public function testInactiveClassificationGroupsDontMatch(): void
    {
        $row = $this->db->fetchAssociative('SELECT d.id, d.groupId, d.keyId, d.value FROM object_classificationstore_data_DEV d JOIN classificationstore_keys k ON k.id = d.keyId AND k.type = "select" LIMIT 1');
        $filter = ['attributes.' . $row['keyId'] => ['widget' => 'multiselect', 'values' => [$row['value']]]];
        $before = $this->total('Device', $filter);

        $this->db->delete('object_classificationstore_groups_DEV', ['id' => $row['id'], 'groupId' => $row['groupId']]);

        self::assertSame($before - 1, $this->total('Device', $filter));
    }

    public function testNestedPathsNeedAKnownContainerAndType(): void
    {
        $all = $this->expected('DEV', '1=1');
        self::assertSame($all, $this->total('Device', ['specs.Unknown.capacity' => ['min' => 1]]));
        self::assertSame($all, $this->total('Device', ['attributes.99999' => ['value' => 'x']]));
    }
}
