<?php

declare(strict_types=1);

namespace Vezo\CatlynWorkspaceBundle\Tests\Integration;

use Catlyn\Model\DataObject;
use Vezo\CatlynWorkspaceBundle\Completeness\ChannelRepository;
use Vezo\CatlynWorkspaceBundle\Completeness\CompletenessCalculator;
use Vezo\CatlynWorkspaceBundle\Completeness\CompletenessStore;
use Vezo\CatlynWorkspaceBundle\Completeness\RuleRepository;
use Vezo\CatlynWorkspaceBundle\Config\ClassConfigProvider;
use Vezo\CatlynWorkspaceBundle\Query\ListingRequest;
use Vezo\CatlynWorkspaceBundle\Query\ProductSearchInterface;
use Vezo\CatlynWorkspaceBundle\Schema\SchemaProvider;

final class CompletenessTest extends IntegrationTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->service(ChannelRepository::class)->replace([
            ['code' => 'shop', 'name' => 'Shop', 'locales' => []],
            ['code' => 'print', 'name' => 'Print', 'locales' => ['en']],
        ]);
    }

    private function rules(string $classId, array $rules): void
    {
        $this->service(RuleRepository::class)->replace($classId, $rules);
    }

    /** @return array<string, array{score: int, missing: list<string>}> keyed by "channel/locale" */
    private function scores(DataObject\Concrete $object): array
    {
        $out = [];
        foreach ($this->service(CompletenessCalculator::class)->calculate($object) as $row) {
            $out[$row['channel'] . '/' . $row['locale']] = ['score' => $row['score'], 'missing' => $row['missing']];
        }
        ksort($out);

        return $out;
    }

    private function product(): DataObject\Concrete
    {
        $class = 'Catlyn\\Model\\DataObject\\Product';
        $product = new $class();
        $product->setName('Test phone', 'en');
        $product->setPrice('10.00');

        return $product;
    }

    public function testWeightsAndMissingFields(): void
    {
        $this->rules('PROD', [['channel' => 'shop', 'locale' => '*', 'fields' => [
            ['field' => 'name', 'weight' => 2],
            ['field' => 'price', 'weight' => 1],
            ['field' => 'mainImage', 'weight' => 1],
        ]]]);

        $scores = $this->scores($this->product());

        // name only counts in English; 3 of 4 points there, 1 of 4 elsewhere
        self::assertSame(['score' => 75, 'missing' => ['mainImage']], $scores['shop/en']);
        self::assertSame(['score' => 25, 'missing' => ['name', 'mainImage']], $scores['shop/de']);
    }

    public function testLanguageFallbackDoesNotCount(): void
    {
        $this->rules('PROD', [['channel' => 'print', 'locale' => '*', 'fields' => [['field' => 'name', 'weight' => 1]]]]);
        $product = $this->product();

        DataObject\Localizedfield::setGetFallbackValues(true);
        try {
            self::assertSame(['print/en' => ['score' => 100, 'missing' => []]], $this->scores($product));
        } finally {
            DataObject\Localizedfield::setGetFallbackValues(false);
        }
    }

    public function testChannelLocalesAndLocaleRules(): void
    {
        $this->rules('PROD', [
            ['channel' => 'shop', 'locale' => '*', 'fields' => [['field' => 'name', 'weight' => 1]]],
            // a language rule replaces the "*" rule for that language
            ['channel' => 'shop', 'locale' => 'de', 'fields' => [['field' => 'price', 'weight' => 1]]],
            ['channel' => 'print', 'locale' => '*', 'fields' => [['field' => 'mainImage', 'weight' => 1]]],
        ]);
        $scores = $this->scores($this->product());

        self::assertSame(100, $scores['shop/de']['score'], 'German rule only asks for the price');
        self::assertSame(0, $scores['shop/fr']['score']);
        self::assertArrayHasKey('print/en', $scores);
        self::assertArrayNotHasKey('print/de', $scores, 'print only covers English');
    }

    public function testUnknownFieldsAreSkippedAndNoRulesMeansNoScores(): void
    {
        $this->rules('PROD', [['channel' => 'shop', 'locale' => 'en', 'fields' => [
            ['field' => 'removedField', 'weight' => 5],
            ['field' => 'price', 'weight' => 1],
        ]]]);
        self::assertSame(['shop/en' => ['score' => 100, 'missing' => []]], $this->scores($this->product()));

        $this->rules('PROD', []);
        self::assertSame([], $this->scores($this->product()));
    }

    public function testSecondClassWithContainers(): void
    {
        $this->rules('DEV', [['channel' => 'shop', 'locale' => 'en', 'fields' => [
            ['field' => 'name', 'weight' => 1],
            ['field' => 'summary', 'weight' => 1],
            ['field' => 'specs', 'weight' => 1],
            ['field' => 'compliance', 'weight' => 1],
        ]]]);
        $device = DataObject\Concrete::getById((int) $this->db->fetchOne("SELECT id FROM objects WHERE className = 'Device' ORDER BY id LIMIT 1"));
        $device->setSummary(null, 'en');

        self::assertSame(['shop/en' => ['score' => 75, 'missing' => ['summary']]], $this->scores($device));
    }

    public function testStoredScoresDriveTheCompletenessFilter(): void
    {
        $this->rules('PROD', [['channel' => 'shop', 'locale' => 'en', 'fields' => [['field' => 'mainImage', 'weight' => 1]]]]);
        $ids = array_map('intval', $this->db->fetchFirstColumn("SELECT id FROM objects WHERE className = 'Product' ORDER BY id LIMIT 6"));
        foreach ($ids as $id) {
            $this->service(CompletenessStore::class)->update(DataObject\Concrete::getById($id));
        }
        $withImage = $this->countSql('SELECT COUNT(*) FROM object_query_PROD WHERE oo_id IN (' . implode(',', $ids) . ') AND mainImage IS NOT NULL');

        $schema = $this->service(SchemaProvider::class)->getByName('Product');
        $config = $this->service(ClassConfigProvider::class)->get($schema);
        $result = $this->service(ProductSearchInterface::class)->search($schema, $config, new ListingRequest(
            pageSize: 10,
            filters: ['@completeness' => ['min' => 100]],
            locale: 'en',
            channel: 'shop',
            ids: $ids,
        ));

        self::assertSame($withImage, $result['total']);
    }
}
