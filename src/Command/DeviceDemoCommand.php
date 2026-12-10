<?php

declare(strict_types=1);

namespace Vezo\CatlynWorkspaceBundle\Command;

use Catlyn\Model\DataObject;
use Catlyn\Model\DataObject\ClassDefinition;
use Catlyn\Model\DataObject\ClassDefinition\Data;
use Catlyn\Model\DataObject\Classificationstore;
use Catlyn\Model\DataObject\Fieldcollection;
use Catlyn\Model\DataObject\Objectbrick;
use Catlyn\Model\Version;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use Vezo\CatlynWorkspaceBundle\Icons\CatlynIcons;

/**
 * A second demo class, "Device", that uses the container types: object bricks, field
 * collections, a classification store and a block, plus localized fields inside them.
 */
#[AsCommand(name: 'catlyn:workspace:demo:devices', description: 'Create the demo Device class with bricks, collections, a classification store and a block')]
class DeviceDemoCommand extends Command
{
    use DemoBuilderTrait;

    private const STORE = 'Device attributes';
    private const BRANDS = ['nordlicht' => 'Nordlicht', 'vexor' => 'Vexor', 'arcwave' => 'Arcwave', 'kestrel' => 'Kestrel'];
    private const CHEMISTRY = ['liion' => 'Li-ion', 'lipo' => 'Li-polymer', 'nimh' => 'NiMH'];
    private const PANELS = ['ips' => 'IPS', 'oled' => 'OLED', 'va' => 'VA'];
    private const AUTHORITIES = ['ce' => 'CE', 'fcc' => 'FCC', 'tuev' => 'TÜV', 'energystar' => 'Energy Star'];
    private const ICONS = ['battery' => 'Battery', 'display' => 'Display', 'speed' => 'Speed', 'eco' => 'Eco'];
    private const GROUPS = [
        'connectivity' => ['Connectivity', [
            ['wifi', 'Wi-Fi standard', 'select', ['options' => [['key' => 'Wi-Fi 5', 'value' => 'wifi5'], ['key' => 'Wi-Fi 6', 'value' => 'wifi6'], ['key' => 'Wi-Fi 7', 'value' => 'wifi7']]]],
            ['bluetooth', 'Bluetooth version', 'input', []],
            ['ports', 'Ports', 'multiselect', ['options' => [['key' => 'USB-C', 'value' => 'usbc'], ['key' => 'USB-A', 'value' => 'usba'], ['key' => 'HDMI', 'value' => 'hdmi'], ['key' => 'Audio jack', 'value' => 'jack']]]],
        ]],
        'physical' => ['Physical', [
            ['weightGrams', 'Weight (g)', 'numeric', ['decimalPrecision' => 0]],
            ['ipRating', 'IP rating', 'input', []],
            ['rugged', 'Rugged', 'checkbox', []],
        ]],
        'power' => ['Power', [
            ['powerWatts', 'Power use (W)', 'numeric', ['decimalPrecision' => 1]],
            ['chargerIncluded', 'Charger included', 'checkbox', []],
        ]],
    ];

    protected function configure(): void
    {
        $this->addOption('devices', null, InputOption::VALUE_REQUIRED, 'Number of devices', '40');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        Version::disable();
        DataObject::setHideUnpublished(false);

        [$storeId, $groups] = $this->store();
        $class = $this->deviceClass($storeId);
        $this->bricks();
        $this->collections();
        // re-save so the class picks up the brick and collection types
        $class = $this->deviceClass($storeId);
        $io->success(sprintf('Class ready: %s (%s), store %d with %d groups', $class->getName(), $class->getId(), $storeId, count($groups)));

        $folder = DataObject\Service::createFolderByPath('/Devices');
        $count = (int) $input->getOption('devices');
        mt_srand(7);
        $io->progressStart($count);
        for ($i = 0; $i < $count; $i++) {
            $this->device($i, $folder, $groups);
            $io->progressAdvance();
        }
        $io->progressFinish();

        return Command::SUCCESS;
    }

    private function deviceClass(int $storeId): ClassDefinition
    {
        $class = ClassDefinition::getById('DEV') ?? new ClassDefinition();
        $class->setId('DEV');
        $class->setName('Device');
        $class->setTitle('Device');
        $class->setIcon(CatlynIcons::url('device'));

        $general = $this->panel('general', 'General');
        $general->addChild($this->field($this->input('code', 'Code', true), ['unique' => true]));
        $loc = $this->field(new Data\Localizedfields(), ['name' => 'localizedfields']);
        $loc->addChild($this->input('name', 'Name', true));
        $loc->addChild($this->textarea('summary', 'Summary'));
        $general->addChild($loc);
        $general->addChild($this->select('brand', 'Brand', self::BRANDS));
        $general->addChild($this->field(new Data\Image(), ['name' => 'image', 'title' => 'Image']));

        $specs = $this->panel('specs', 'Technical specs');
        $specs->addChild($this->field(new Data\Objectbricks(), [
            'name' => 'specs',
            'title' => 'Specs',
            'allowedTypes' => Objectbrick\Definition::getByKey('Battery') ? ['Battery', 'Display'] : [],
        ]));

        $attributes = $this->panel('attributes', 'Attributes');
        $attributes->addChild($this->field(new Data\Classificationstore(), ['name' => 'attributes', 'title' => 'Attributes', 'storeId' => $storeId]));

        $certs = $this->panel('compliance', 'Compliance');
        $certs->addChild($this->field(new Data\Fieldcollections(), [
            'name' => 'compliance',
            'title' => 'Certificates and warranty',
            'allowedTypes' => Fieldcollection\Definition::getByKey('Certification') ? ['Certification', 'Warranty'] : [],
        ]));

        $marketing = $this->panel('marketing', 'Marketing');
        $block = $this->field(new Data\Block(), ['name' => 'highlights', 'title' => 'Highlights', 'maxItems' => 6]);
        $block->addChild($this->select('icon', 'Icon', self::ICONS));
        $blockLoc = $this->field(new Data\Localizedfields(), ['name' => 'localizedfields']);
        $blockLoc->addChild($this->input('headline', 'Headline'));
        $block->addChild($blockLoc);
        $marketing->addChild($block);
        $marketing->addChild($this->field(new Data\ImageGallery(), ['name' => 'gallery', 'title' => 'Gallery']));
        $marketing->addChild($this->field(new Data\ManyToManyRelation(), [
            'name' => 'downloads',
            'title' => 'Downloads',
            'assetsAllowed' => true,
            'assetTypes' => [['assetTypes' => 'document']],
        ]));

        $tabs = $this->field(new ClassDefinition\Layout\Tabpanel(), ['name' => 'tabs']);
        foreach ([$general, $specs, $attributes, $certs, $marketing] as $panel) {
            $tabs->addChild($panel);
        }
        $class->setLayoutDefinitions($this->root([$tabs]));
        $class->save();

        return $class;
    }

    private function bricks(): void
    {
        $battery = $this->panel('battery', 'Battery');
        $battery->addChild($this->field(new Data\Numeric(), ['name' => 'capacity', 'title' => 'Capacity (mAh)', 'decimalPrecision' => 0]));
        $battery->addChild($this->select('chemistry', 'Chemistry', self::CHEMISTRY));
        $battery->addChild($this->field(new Data\Checkbox(), ['name' => 'removable', 'title' => 'Removable']));
        $this->brick('Battery', 'Battery', $battery);

        $display = $this->panel('display', 'Display');
        $display->addChild($this->field(new Data\Numeric(), ['name' => 'diagonal', 'title' => 'Diagonal (inch)', 'decimalPrecision' => 1]));
        $display->addChild($this->input('resolution', 'Resolution'));
        $display->addChild($this->select('panel', 'Panel', self::PANELS));
        $loc = $this->field(new Data\Localizedfields(), ['name' => 'localizedfields']);
        $loc->addChild($this->input('claim', 'Display claim'));
        $display->addChild($loc);
        $this->brick('Display', 'Display', $display);
    }

    private function brick(string $key, string $title, ClassDefinition\Layout $layout): void
    {
        $brick = Objectbrick\Definition::getByKey($key) ?? new Objectbrick\Definition();
        $brick->setKey($key);
        $brick->setTitle($title);
        $brick->setLayoutDefinitions($this->root([$layout]));
        $brick->setClassDefinitions([['classname' => 'Device', 'fieldname' => 'specs']]);
        $brick->save();
    }

    private function collections(): void
    {
        $cert = $this->panel('certification', 'Certification');
        $cert->addChild($this->select('authority', 'Authority', self::AUTHORITIES));
        $cert->addChild($this->input('number', 'Certificate number'));
        $cert->addChild($this->field(new Data\Date(), ['name' => 'validUntil', 'title' => 'Valid until']));
        $this->collection('Certification', 'Certification', $cert);

        $warranty = $this->panel('warranty', 'Warranty');
        $warranty->addChild($this->field(new Data\Numeric(), ['name' => 'months', 'title' => 'Months', 'decimalPrecision' => 0]));
        $loc = $this->field(new Data\Localizedfields(), ['name' => 'localizedfields']);
        $loc->addChild($this->textarea('terms', 'Terms'));
        $warranty->addChild($loc);
        $this->collection('Warranty', 'Warranty', $warranty);
    }

    private function collection(string $key, string $title, ClassDefinition\Layout $layout): void
    {
        $collection = Fieldcollection\Definition::getByKey($key) ?? new Fieldcollection\Definition();
        $collection->setKey($key);
        $collection->setTitle($title);
        $collection->setLayoutDefinitions($this->root([$layout]));
        $collection->save();
    }

    /** @return array{0: int, 1: array<string, array{id: int, keys: array<string, int>}>} */
    private function store(): array
    {
        $store = Classificationstore\StoreConfig::getByName(self::STORE) ?? new Classificationstore\StoreConfig();
        $store->setName(self::STORE);
        $store->setDescription('Demo store for the Device class');
        $store->save();
        $storeId = (int) $store->getId();

        $groups = [];
        foreach (self::GROUPS as $name => [$title, $keys]) {
            $group = Classificationstore\GroupConfig::getByName($name, $storeId) ?? new Classificationstore\GroupConfig();
            $group->setStoreId($storeId);
            $group->setName($name);
            $group->setDescription($title);
            $group->save();

            $keyIds = [];
            foreach ($keys as $sorter => [$keyName, $keyTitle, $type, $props]) {
                $key = Classificationstore\KeyConfig::getByName($keyName, $storeId) ?? new Classificationstore\KeyConfig();
                $key->setStoreId($storeId);
                $key->setName($keyName);
                $key->setTitle($keyTitle);
                $key->setType($type);
                $key->setEnabled(true);
                $key->setDefinition(json_encode(['name' => $keyName, 'title' => $keyTitle, 'fieldtype' => $type] + $props));
                $key->save();
                $keyIds[$keyName] = (int) $key->getId();

                $relation = new Classificationstore\KeyGroupRelation();
                $relation->setGroupId((int) $group->getId());
                $relation->setKeyId((int) $key->getId());
                $relation->setSorter($sorter);
                $relation->save();
            }
            $groups[$name] = ['id' => (int) $group->getId(), 'keys' => $keyIds];
        }

        return [$storeId, $groups];
    }

    private function device(int $i, DataObject\Folder $folder, array $groups): void
    {
        $code = sprintf('DV-%04d', 1000 + $i);
        $device = DataObject::getByPath($folder->getRealFullPath() . '/' . $code) ?? $this->make('Device');
        $brand = array_rand(self::BRANDS);
        $kind = ['Phone', 'Tablet', 'Laptop', 'Watch'][$i % 4];
        $name = sprintf('%s %s %d', self::BRANDS[$brand], $kind, mt_rand(2, 9));

        $device->setParent($folder);
        $device->setKey($code);
        $device->setCode($code);
        $device->setBrand($brand);
        foreach (\Catlyn\Tool::getValidLanguages() as $language) {
            $device->setName($name, $language);
        }
        $device->setSummary(sprintf('A %s for work and travel.', strtolower($kind)), 'en');
        $device->setSummary(sprintf('Ein %s für Arbeit und Reisen.', $kind), 'de');
        $device->setPublished(true);

        $battery = $this->make('Objectbrick\\Data\\Battery', $device);
        $battery->setCapacity((string) (mt_rand(30, 120) * 100));
        $battery->setChemistry(array_rand(self::CHEMISTRY));
        $battery->setRemovable(false);
        $device->getSpecs()->setBattery($battery);
        if ($kind !== 'Watch') {
            $display = $this->make('Objectbrick\\Data\\Display', $device);
            $display->setDiagonal((string) (['Phone' => 6.1, 'Tablet' => 11, 'Laptop' => 14][$kind]));
            $display->setResolution(['Phone' => '2532×1170', 'Tablet' => '2388×1668', 'Laptop' => '2880×1800'][$kind]);
            $display->setPanel(array_rand(self::PANELS));
            $display->setClaim('Bright and sharp', 'en');
            $display->setClaim('Hell und scharf', 'de');
            $device->getSpecs()->setDisplay($display);
        }

        $cert = $this->make('Fieldcollection\\Data\\Certification');
        $cert->setAuthority('ce');
        $cert->setNumber('CE-' . mt_rand(10000, 99999));
        $warranty = $this->make('Fieldcollection\\Data\\Warranty');
        $warranty->setMonths('24');
        $warranty->setTerms('Bring-in service at any partner.', 'en');
        $warranty->setTerms('Bring-in-Service bei jedem Partner.', 'de');
        $device->setCompliance(new Fieldcollection([$cert, $warranty], 'compliance'));

        $store = $device->getAttributes();
        $active = [];
        foreach (['connectivity', 'physical'] as $groupName) {
            $active[$groups[$groupName]['id']] = true;
        }
        $store->setActiveGroups($active);
        $c = $groups['connectivity'];
        $store->setLocalizedKeyValue($c['id'], $c['keys']['wifi'], ['wifi5', 'wifi6', 'wifi7'][mt_rand(0, 2)]);
        $store->setLocalizedKeyValue($c['id'], $c['keys']['bluetooth'], '5.' . mt_rand(0, 3));
        $store->setLocalizedKeyValue($c['id'], $c['keys']['ports'], ['usbc', 'jack']);
        $p = $groups['physical'];
        $store->setLocalizedKeyValue($p['id'], $p['keys']['weightGrams'], (string) mt_rand(40, 1900));
        $store->setLocalizedKeyValue($p['id'], $p['keys']['ipRating'], 'IP' . mt_rand(52, 68));

        $headline = new DataObject\Localizedfield();
        $headline->setObject($device);
        $headline->setContext(['containerType' => 'block', 'fieldname' => 'highlights', 'containerKey' => 'highlights', 'classId' => 'DEV']);
        $headline->setLocalizedValue('headline', 'All-day battery', 'en');
        $headline->setLocalizedValue('headline', 'Akku für den ganzen Tag', 'de');
        $device->setHighlights([[
            'icon' => new DataObject\Data\BlockElement('icon', 'select', 'battery'),
            'localizedfields' => new DataObject\Data\BlockElement('localizedfields', 'localizedfields', $headline),
        ]]);

        $device->save();
    }

    /** The classes below are generated by this command, so they can only be named at runtime. */
    private function make(string $class, mixed ...$args): mixed
    {
        $fqcn = 'Catlyn\\Model\\DataObject\\' . $class;

        return new $fqcn(...$args);
    }
}
