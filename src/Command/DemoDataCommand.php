<?php

declare(strict_types=1);

namespace Vezo\CatlynWorkspaceBundle\Command;

use Catlyn\Model\Asset;
use Catlyn\Model\DataObject;
use Catlyn\Model\DataObject\ClassDefinition;
use Catlyn\Model\DataObject\ClassDefinition\Data;
use Catlyn\Model\DataObject\ClassDefinition\Layout;
use Catlyn\Model\Version;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use Vezo\CatlynWorkspaceBundle\Config\ClassConfigRepository;

/**
 * Demo classes and data for trying the workspace. Not needed in production.
 */
#[AsCommand(name: 'catlyn:workspace:demo', description: 'Create demo Category/Product classes and sample products')]
class DemoDataCommand extends Command
{
    use DemoBuilderTrait;

    private const BRANDS = ['Nordlicht', 'Vexor', 'Lumina', 'Arcwave', 'Kestrel', 'Brightline', 'Orbis', 'Tessel'];
    private const CATEGORIES = [
        'Computing' => ['Business Laptops', 'Desktops & Mini PCs', 'Workstations'],
        'Displays' => ['Office Monitors', 'Gaming Monitors'],
        'Mobile Devices' => ['Smartphones', 'Tablets'],
        'Workplace Accessories' => ['Headsets', 'Keyboards & Mice', 'Docking Stations'],
        'Storage' => ['Internal SSDs', 'External Drives'],
        'Printing' => ['Printers & MFPs', 'Consumables'],
    ];
    private const NOUNS = [
        'Business Laptops' => ['ProBook', 'Elite', 'Air', 'Flex'],
        'Desktops & Mini PCs' => ['Mini', 'Tower', 'Cube'],
        'Workstations' => ['Studio', 'Forge'],
        'Office Monitors' => ['View 24"', 'View 27"', 'Panorama 34"'],
        'Gaming Monitors' => ['Blaze 27"', 'Blaze 32"'],
        'Smartphones' => ['Phone S', 'Phone Pro', 'Phone Lite'],
        'Tablets' => ['Tab 11', 'Tab 13'],
        'Headsets' => ['Evolve', 'Voice Duo', 'Voice Mono'],
        'Keyboards & Mice' => ['Keys Slim', 'Mouse Pro'],
        'Docking Stations' => ['Dock USB-C', 'Dock TB4'],
        'Internal SSDs' => ['NVMe 1 TB', 'NVMe 2 TB', 'SATA 500 GB'],
        'External Drives' => ['Portable 2 TB', 'Portable 4 TB'],
        'Printers & MFPs' => ['Jet A4', 'Laser Pro', 'EcoTank'],
        'Consumables' => ['Toner Black', 'Ink Colour Pack'],
    ];
    private const COLORS = ['black' => 'Black', 'silver' => 'Silver', 'white' => 'White', 'blue' => 'Blue', 'grey' => 'Grey'];
    private const ASSOCIATIONS = [['related', 'Related products'], ['upSell', 'Up-sell'], ['accessories', 'Accessories']];
    private const TYPES = ['single' => 'Single product', 'bundle' => 'Bundle', 'service' => 'Service', 'refurbished' => 'Refurbished'];

    public function __construct(private ClassConfigRepository $configs)
    {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addOption('products', null, InputOption::VALUE_REQUIRED, 'Number of products', '1000');
        $this->addOption('layout-only', null, InputOption::VALUE_NONE, 'Only (re)write the demo grid layout');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        Version::disable();
        DataObject::setHideUnpublished(false);

        $category = $this->categoryClass();
        $product = $this->productClass();
        $io->success(sprintf('Classes ready: %s (%s), %s (%s)', $category->getName(), $category->getId(), $product->getName(), $product->getId()));

        if ($input->getOption('layout-only') || !$this->configs->find($product->getId())) {
            $this->configs->save($product->getId(), $this->productLayout());
            $io->writeln('Product grid layout saved');
        }
        if ($input->getOption('layout-only')) {
            return Command::SUCCESS;
        }

        $images = $this->images();
        $io->writeln(sprintf('%d demo images', count($images)));

        $leafs = $this->categories($images);
        $io->writeln(sprintf('%d leaf categories', count($leafs)));

        $count = (int) $input->getOption('products');
        $folder = DataObject\Service::createFolderByPath('/Products');
        $existing = (new DataObject\Listing())->setCondition('path LIKE ?', ['/Products/%'])->getTotalCount();
        $io->progressStart($count);
        mt_srand(42);
        for ($i = $existing; $i < $existing + $count; $i++) {
            $this->product($i, $folder, $leafs, $images);
            $io->progressAdvance();
        }
        $io->progressFinish();
        $this->linkProducts($io);
        $io->success('Demo data created.');

        return Command::SUCCESS;
    }

    /** A hand-picked grid; Category keeps the generated default on purpose. */
    private function productLayout(): array
    {
        return [
            'grid' => [
                'titleField' => 'name',
                'identifierField' => 'sku',
                'groups' => [
                    ['id' => 'product', 'label' => 'Product information'],
                    ['id' => 'classification', 'label' => 'Classification'],
                    ['id' => 'commercial', 'label' => 'Commercial'],
                    ['id' => 'logistics', 'label' => 'Logistics'],
                    ['id' => 'system', 'label' => 'Workflow & status'],
                ],
                'columns' => [
                    ['field' => '@completeness', 'group' => 'product', 'width' => 110, 'label' => 'Complete'],
                    ['field' => 'mainImage', 'group' => 'product', 'width' => 72, 'renderer' => 'thumbnail', 'label' => 'Image'],
                    ['field' => 'sku', 'group' => 'product', 'width' => 150, 'renderer' => 'mono', 'sub' => 'ean'],
                    ['field' => 'name', 'group' => 'product', 'width' => 300, 'sub' => 'brand'],
                    ['field' => 'categories', 'group' => 'classification', 'width' => 190, 'sub' => 'productType'],
                    ['field' => 'countryOfOrigin', 'group' => 'classification', 'width' => 150],
                    ['field' => 'price', 'group' => 'commercial', 'width' => 120],
                    ['field' => 'vatRate', 'group' => 'commercial', 'width' => 100],
                    ['field' => 'discontinued', 'group' => 'commercial', 'width' => 120],
                    ['field' => 'colors', 'group' => 'logistics', 'width' => 180],
                    ['field' => 'fragile', 'group' => 'logistics', 'width' => 100],
                    ['field' => 'availableFrom', 'group' => 'logistics', 'width' => 170],
                    ['field' => '@workflow', 'group' => 'system', 'width' => 130],
                    ['field' => '@published', 'group' => 'system', 'width' => 130, 'renderer' => 'badge'],
                    ['field' => '@modificationDate', 'group' => 'system', 'width' => 150, 'renderer' => 'relative', 'label' => 'Last modified'],
                ],
                'defaultSort' => ['field' => 'sku', 'direction' => 'asc'],
                'pageSize' => 50,
            ],
            'filters' => [
                ['field' => 'sku', 'widget' => 'text', 'label' => 'SKU', 'placeholder' => 'e.g. CT-100004'],
                ['field' => 'categories', 'widget' => 'relation', 'label' => 'Category'],
                ['field' => 'price', 'widget' => 'range'],
                ['field' => '@workflow', 'widget' => 'multiselect'],
                ['field' => 'productType', 'widget' => 'multiselect'],
                ['field' => 'brand', 'widget' => 'text', 'placeholder' => 'e.g. Vexor', 'more' => true],
                ['field' => '@published', 'widget' => 'boolean', 'more' => true],
                ['field' => 'discontinued', 'widget' => 'boolean', 'more' => true],
                ['field' => 'countryOfOrigin', 'widget' => 'multiselect', 'more' => true],
                ['field' => 'colors', 'widget' => 'multiselect', 'more' => true],
                ['field' => 'mainImage', 'widget' => 'presence', 'label' => 'Has main image', 'more' => true],
                ['field' => 'launchDate', 'widget' => 'daterange', 'more' => true],
                ['field' => 'availableFrom', 'widget' => 'daterange', 'more' => true],
                ['field' => '@modificationDate', 'widget' => 'daterange', 'more' => true],
            ],
            'search' => ['fields' => ['sku', 'ean', 'mpn', 'name', '@key']],
            'detail' => [
                'header' => ['badges' => [], 'meta' => []],
                // listed in page order; associations show as one tab per relation
                'sections' => array_map(
                    static fn ($id) => ['id' => $id] + ($id === 'associations' ? ['display' => 'tabs'] : []),
                    ['general', 'identification', 'descriptions', 'pricing', 'images', 'categories', 'logistics', 'associations']
                ),
            ],
        ];
    }

    private function categoryClass(): ClassDefinition
    {
        // the definition is tracked in var/classes; saving it again only bumps modificationDate
        if ($existing = ClassDefinition::getById('CAT')) {
            return $existing;
        }
        $class = new ClassDefinition();
        $class->setId('CAT');
        $class->setName('Category');
        $class->setTitle('Category');
        $class->setIcon('/bundles/catlynadmin/img/flat-color-icons/genealogy.svg');

        $loc = $this->field(new Data\Localizedfields(), ['name' => 'localizedfields']);
        $loc->addChild($this->input('name', 'Name', true));
        $loc->addChild($this->textarea('description', 'Description'));

        $panel = $this->panel('general', 'General');
        $panel->addChild($this->input('code', 'Code', true));
        $panel->addChild($loc);
        $panel->addChild($this->field(new Data\Image(), ['name' => 'image', 'title' => 'Image']));

        $class->setLayoutDefinitions($this->root([$panel]));
        $class->save();

        return $class;
    }

    private function productClass(): ClassDefinition
    {
        if ($existing = ClassDefinition::getById('PROD')) {
            return $this->withAssociations($existing);
        }
        $class = new ClassDefinition();
        $class->setId('PROD');
        $class->setName('Product');
        $class->setTitle('Product');
        $class->setIcon('/bundles/catlynadmin/img/flat-color-icons/shop.svg');

        $general = $this->panel('general', 'General Information');
        $loc = $this->field(new Data\Localizedfields(), ['name' => 'localizedfields']);
        $loc->addChild($this->input('name', 'Product name', true));
        $general->addChild($loc);
        $general->addChild($this->input('brand', 'Brand', true));
        $general->addChild($this->select('productType', 'Product type', self::TYPES));
        $general->addChild($this->input('manufacturer', 'Manufacturer'));
        $general->addChild($this->field(new Data\Country(), ['name' => 'countryOfOrigin', 'title' => 'Country of origin']));
        $general->addChild($this->field(new Data\Date(), ['name' => 'launchDate', 'title' => 'Launch date']));
        $general->addChild($this->field(new Data\BooleanSelect(), ['name' => 'discontinued', 'title' => 'Discontinued', 'yesLabel' => 'Yes', 'noLabel' => 'No', 'emptyLabel' => '—']));

        $ident = $this->panel('identification', 'Product Identification');
        $ident->addChild($this->field($this->input('sku', 'SKU', true), ['unique' => true]));
        $ident->addChild($this->input('ean', 'EAN / GTIN-13'));
        $ident->addChild($this->input('mpn', 'Manufacturer part number'));

        $desc = $this->panel('descriptions', 'Descriptions');
        $descLoc = $this->field(new Data\Localizedfields(), ['name' => 'localizedfields']);
        $descLoc->addChild($this->textarea('shortDescription', 'Short description'));
        $descLoc->addChild($this->field(new Data\Wysiwyg(), ['name' => 'description', 'title' => 'Description']));
        $desc->addChild($descLoc);

        $pricing = $this->panel('pricing', 'Pricing');
        $pricing->addChild($this->field(new Data\Numeric(), ['name' => 'price', 'title' => 'Price (EUR)', 'decimalPrecision' => 2, 'decimalSize' => 12]));
        $pricing->addChild($this->field(new Data\Numeric(), ['name' => 'cost', 'title' => 'Cost (EUR)', 'decimalPrecision' => 2, 'decimalSize' => 12]));
        $pricing->addChild($this->select('vatRate', 'VAT rate', ['19' => '19 %', '7' => '7 %', '0' => '0 %']));

        $images = $this->panel('images', 'Images & Assets');
        $images->addChild($this->field(new Data\Image(), ['name' => 'mainImage', 'title' => 'Main image']));

        $cats = $this->panel('categories', 'Categories');
        $cats->addChild($this->field(new Data\ManyToManyObjectRelation(), ['name' => 'categories', 'title' => 'Categories', 'classes' => [['classes' => 'Category']]]));

        $logistics = $this->panel('logistics', 'Logistics');
        $logistics->addChild($this->field(new Data\Multiselect(), ['name' => 'colors', 'title' => 'Colours', 'options' => $this->options(self::COLORS)]));
        $logistics->addChild($this->field(new Data\QuantityValue(), ['name' => 'weight', 'title' => 'Weight']));
        $logistics->addChild($this->field(new Data\Checkbox(), ['name' => 'fragile', 'title' => 'Fragile']));
        $logistics->addChild($this->field(new Data\Datetime(), ['name' => 'availableFrom', 'title' => 'Available from']));

        $tabs = $this->field(new Layout\Tabpanel(), ['name' => 'tabs']);
        foreach ([$general, $ident, $desc, $pricing, $images, $cats, $logistics] as $p) {
            $tabs->addChild($p);
        }

        $class->setLayoutDefinitions($this->root([$tabs]));
        $class->save();

        return $this->withAssociations($class);
    }

    /** Related products, up-sell and accessories in their own tab; added to older demo installs too. */
    private function withAssociations(ClassDefinition $class): ClassDefinition
    {
        if ($class->getFieldDefinition(self::ASSOCIATIONS[0][0])) {
            return $class;
        }
        $panel = $this->panel('associations', 'Associations');
        foreach (self::ASSOCIATIONS as [$name, $title]) {
            $panel->addChild($this->field(new Data\ManyToManyObjectRelation(), ['name' => $name, 'title' => $title, 'classes' => [['classes' => 'Product']]]));
        }
        $tabs = $class->getLayoutDefinitions()->getChildren()[0];
        $tabs->addChild($panel);
        $class->save();

        return $class;
    }

    /** Fills the associations of products that have none, from products in the same category. */
    private function linkProducts(SymfonyStyle $io): void
    {
        // the class definition can be ahead of its tables until the classes are rebuilt
        if (!$this->db()->fetchOne("SHOW COLUMNS FROM object_query_PROD LIKE 'related'")) {
            $io->warning('The Product class just got new fields: run bin/console catlyn:deployment:classes-rebuild -f, then this command again to link related products.');

            return;
        }
        $byCategory = [];
        foreach ($this->db()->fetchAllAssociative(
            "SELECT r.src_id AS id, r.dest_id AS cat FROM object_relations_PROD r WHERE r.fieldname = 'categories'"
        ) as $row) {
            $byCategory[$row['cat']][] = (int) $row['id'];
        }
        $linked = array_flip(array_map('intval', $this->db()->fetchFirstColumn(
            "SELECT DISTINCT src_id FROM object_relations_PROD WHERE fieldname = ?", [self::ASSOCIATIONS[0][0]]
        )));
        $class = '\\Catlyn\\Model\\DataObject\\Product';
        $done = 0;
        foreach ($byCategory as $ids) {
            foreach ($ids as $id) {
                if (isset($linked[$id]) || count($ids) < 3) {
                    continue;
                }
                $others = array_values(array_diff($ids, [$id]));
                shuffle($others);
                $product = $class::getById($id);
                if (!$product) {
                    continue;
                }
                $pick = static fn (array $list) => array_values(array_filter(array_map([$class, 'getById'], $list)));
                $product->setRelated($pick(array_slice($others, 0, mt_rand(2, 4))));
                $product->setUpSell($pick(array_slice($others, 4, mt_rand(0, 1))));
                $product->setAccessories($pick(array_slice($others, 5, mt_rand(0, 3))));
                $product->save();
                $done++;
            }
        }
        if ($done) {
            $io->writeln(sprintf('Linked %d products', $done));
        }
    }

    private function db(): \Doctrine\DBAL\Connection
    {
        return \Catlyn\Db::get();
    }

    /** @return Asset\Image[] */
    private function images(): array
    {
        $folder = Asset\Service::createFolderByPath('/Products/demo');
        $palette = [[0, 212, 255], [59, 130, 246], [139, 92, 246], [16, 185, 129], [245, 158, 11], [239, 68, 68], [100, 116, 139], [11, 31, 68]];
        $images = [];
        foreach ($palette as $i => [$r, $g, $b]) {
            $name = sprintf('demo-%02d.png', $i + 1);
            $asset = Asset::getByPath('/Products/demo/' . $name);
            if (!$asset instanceof Asset\Image) {
                $asset = new Asset\Image();
                $asset->setParent($folder);
                $asset->setFilename($name);
                $asset->setData($this->drawProduct($r, $g, $b, $i));
                $asset->save();
            }
            $images[] = $asset;
        }

        return $images;
    }

    /** A simple device silhouette so thumbnails look like product shots. */
    private function drawProduct(int $r, int $g, int $b, int $variant): string
    {
        $im = imagecreatetruecolor(600, 600);
        imagefill($im, 0, 0, imagecolorallocate($im, 246, 248, 251));
        $main = imagecolorallocate($im, $r, $g, $b);
        $dark = imagecolorallocate($im, (int) ($r * .55), (int) ($g * .55), (int) ($b * .55));
        $light = imagecolorallocate($im, 255, 255, 255);
        switch ($variant % 4) {
            case 0: // laptop
                imagefilledrectangle($im, 140, 150, 460, 370, $dark);
                imagefilledrectangle($im, 155, 165, 445, 355, $main);
                imagefilledpolygon($im, [100, 390, 500, 390, 540, 440, 60, 440], $dark);
                break;
            case 1: // monitor
                imagefilledrectangle($im, 90, 130, 510, 390, $dark);
                imagefilledrectangle($im, 105, 145, 495, 375, $main);
                imagefilledrectangle($im, 280, 390, 320, 450, $dark);
                imagefilledrectangle($im, 210, 450, 390, 470, $dark);
                break;
            case 2: // phone
                imagefilledrectangle($im, 210, 90, 390, 510, $dark);
                imagefilledrectangle($im, 222, 120, 378, 470, $main);
                imagefilledellipse($im, 300, 490, 18, 18, $light);
                break;
            default: // box / drive
                imagefilledrectangle($im, 150, 170, 450, 430, $dark);
                imagefilledrectangle($im, 165, 185, 435, 415, $main);
                imagefilledellipse($im, 300, 300, 120, 120, $light);
                imagefilledellipse($im, 300, 300, 40, 40, $dark);
        }
        ob_start();
        imagepng($im);

        return (string) ob_get_clean();
    }

    /** @return DataObject\Concrete[] leaf categories */
    private function categories(array $images): array
    {
        $root = DataObject\Service::createFolderByPath('/Categories');
        $leafs = [];
        $i = 0;
        foreach (self::CATEGORIES as $top => $children) {
            $parent = $this->category($root, $top, $images[$i++ % count($images)]);
            foreach ($children as $child) {
                $leafs[] = $this->category($parent, $child, $images[$i++ % count($images)]);
            }
        }

        return $leafs;
    }

    private function category(DataObject\AbstractObject $parent, string $name, Asset\Image $image): DataObject\Concrete
    {
        $class = '\\Catlyn\\Model\\DataObject\\Category';
        $key = DataObject\Service::getValidKey($name, 'object');
        $obj = DataObject::getByPath($parent->getRealFullPath() . '/' . $key) ?? new $class();
        \assert($obj instanceof DataObject\Concrete);
        $obj->setParent($parent);
        $obj->setKey($key);
        $obj->set('code', strtoupper(substr(preg_replace('/[^A-Za-z]/', '', $name), 0, 6)));
        foreach (\Catlyn\Tool::getValidLanguages() as $lang) {
            $obj->set('name', $name, $lang);
        }
        $obj->set('image', $image);
        $obj->setPublished(true);
        $obj->save();

        return $obj;
    }

    private function product(int $i, DataObject\Folder $folder, array $leafs, array $images): void
    {
        $class = '\\Catlyn\\Model\\DataObject\\Product';
        $cat = $leafs[array_rand($leafs)];
        $catName = $cat->getName('en');
        $brand = self::BRANDS[array_rand(self::BRANDS)];
        $noun = self::NOUNS[$catName][array_rand(self::NOUNS[$catName])];
        $gen = mt_rand(2, 9);
        $name = sprintf('%s %s %s', $brand, $noun, $gen . (mt_rand(0, 1) ? '0' : ' Gen ' . mt_rand(1, 5)));
        $sku = sprintf('CT-%06d', 100000 + $i);

        $p = new $class();
        $p->setParent($folder);
        $p->setKey($sku);
        $p->setSku($sku);
        $p->setEan((string) (4000000000000 + mt_rand(0, 999999999)));
        $p->setMpn(strtoupper(substr($brand, 0, 3)) . '-' . mt_rand(1000, 9999) . chr(65 + mt_rand(0, 25)));
        foreach (\Catlyn\Tool::getValidLanguages() as $lang) {
            $p->setName($lang === 'de' ? str_replace('Gen ', 'Gen. ', $name) : $name, $lang);
        }
        $p->setBrand($brand);
        $p->setManufacturer($brand . ' Inc.');
        $p->setProductType(array_rand(self::TYPES));
        $p->setCountryOfOrigin(['DE', 'CN', 'US', 'TW', 'NL', 'CZ'][mt_rand(0, 5)]);
        $p->setLaunchDate(\Carbon\Carbon::now()->subDays(mt_rand(0, 900)));
        $p->setDiscontinued(mt_rand(0, 9) === 0);
        if (mt_rand(0, 3) > 0) {
            $p->setShortDescription(sprintf('%s from %s for everyday business use.', $noun, $brand), 'en');
            $p->setShortDescription(sprintf('%s von %s für den Büroalltag.', $noun, $brand), 'de');
            $p->setDescription(sprintf('<p>The <strong>%s</strong> combines reliable performance with a compact design.</p>', $name), 'en');
        }
        $price = mt_rand(1900, 249900) / 100;
        $p->setPrice(number_format($price, 2, '.', ''));
        $p->setCost(number_format($price * mt_rand(55, 85) / 100, 2, '.', ''));
        $p->setVatRate('19');
        if (mt_rand(0, 4) > 0) {
            $p->setMainImage($images[array_rand($images)]);
        }
        $p->setCategories([$cat]);
        $colors = array_rand(self::COLORS, mt_rand(1, 3));
        $p->setColors(array_values((array) $colors));
        $p->setFragile(mt_rand(0, 4) === 0);
        $p->setAvailableFrom(\Carbon\Carbon::now()->addDays(mt_rand(-200, 60)));
        $p->setPublished(mt_rand(0, 2) > 0);
        // spread over the last two months so the dashboard has a history to show
        $p->setCreationDate(\Carbon\Carbon::now()->subDays(mt_rand(0, 59))->subSeconds(mt_rand(0, 86399))->getTimestamp());
        $p->save();
    }
}
