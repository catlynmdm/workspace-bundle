<?php

declare(strict_types=1);

namespace Vezo\CatlynWorkspaceBundle\Detail;

use Catlyn\Model\DataObject\ClassDefinition;
use Catlyn\Model\DataObject\Concrete;
use Catlyn\Model\DataObject;
use Catlyn\Model\User;
use Catlyn\Model\Version;
use Catlyn\Tool;
use Symfony\Contracts\EventDispatcher\EventDispatcherInterface;
use Vezo\CatlynWorkspaceBundle\Config\ClassConfigProvider;
use Vezo\CatlynWorkspaceBundle\Event\DetailPayloadEvent;
use Vezo\CatlynWorkspaceBundle\FieldType\FieldTypeRegistry;
use Vezo\CatlynWorkspaceBundle\FieldType\ReferenceLoader;
use Vezo\CatlynWorkspaceBundle\I18n\DataModelLabels;
use Vezo\CatlynWorkspaceBundle\Schema\SchemaBuilder;
use Vezo\CatlynWorkspaceBundle\Schema\SchemaProvider;

/**
 * Builds what the detail, edit and create pages need for one object, following
 * the same rules as the classic admin: custom layouts, workspace permissions and
 * per-language view/edit rights.
 */
class ObjectPresenter
{
    public function __construct(
        private SchemaProvider $schemas,
        private SchemaBuilder $schemaBuilder,
        private ClassConfigProvider $configs,
        private FieldTypeRegistry $fieldTypes,
        private ReferenceLoader $references,
        private EventDispatcherInterface $events,
        private ?DataModelLabels $labels = null,
    ) {
    }

    public function context(Concrete $object, User $user, ?string $locale, ?string $layoutId = null): DetailContext
    {
        $class = $object->getClass();
        $schema = $this->schemas->get($class);
        $config = $this->configs->get($schema);
        $locale = in_array($locale, Tool::getValidLanguages(), true) ? $locale : (Tool::getValidLanguages()[0] ?? 'en');

        $layouts = $this->validLayouts($object, $user);
        $layoutId = $this->pickLayout($layouts, $layoutId);
        $tree = $this->schemaBuilder->describeTree($this->layoutRoot($object, $class, $layoutId));

        $permissions = $this->permissions($object, $user);
        $scope = $object->getId() ? $object : ($object->getParent() ?? $object);
        $langView = DataObject\Service::getLanguagePermissions($scope, $user, 'lView');
        $langEdit = DataObject\Service::getLanguagePermissions($scope, $user, 'lEdit');

        $fields = [];
        foreach ($tree['fields'] as $name => $field) {
            $view = !$field['invisible'] && (!$field['localized'] || $langView === null || isset($langView[$locale]));
            $reason = match (true) {
                !$field['supported'] => 'unsupported',
                !$permissions['save'] => 'permission',
                $field['noteditable'] => 'readonly',
                empty($field['capabilities']['editable']) => 'readonly',
                $field['localized'] && $langEdit !== null && !isset($langEdit[$locale]) => 'language',
                default => null,
            };
            $field['access'] = ['view' => $view, 'edit' => $view && $reason === null, 'reason' => $reason];
            $fields[$name] = $field;
        }

        return new DetailContext($object, $user, $class, $schema, $config, $locale, $layoutId, $layouts, $tree['layout'], $fields, $permissions);
    }

    public function present(DetailContext $ctx): array
    {
        $object = $ctx->object;
        $values = [];
        $refs = [];
        foreach ($ctx->fields as $name => $field) {
            if (!$field['access']['view'] || !$field['supported']) {
                continue;
            }
            $definition = $this->definition($ctx->class, $name);
            $type = $this->fieldTypes->get($definition);
            $values[$name] = $type->getDetailValue($object, $definition, $ctx->locale);
            foreach ($type->getReferences($values[$name], $definition) as $kind => $ids) {
                $refs[$kind] = array_merge($refs[$kind] ?? [], $ids);
            }
        }
        if ($refs) {
            $map = $this->references->load($refs, $ctx->locale);
            foreach ($values as $name => $value) {
                $definition = $this->definition($ctx->class, $name);
                $values[$name] = $this->fieldTypes->get($definition)->resolveReferences($value, $definition, $map);
            }
        }

        $name = static fn (?User $u) => $u ? (trim($u->getFirstname() . ' ' . $u->getLastname()) ?: $u->getName()) : null;
        $modifier = $object->getUserModification() ? User::getById($object->getUserModification()) : null;
        $owner = $object->getUserOwner() ? User::getById($object->getUserOwner()) : null;
        $payload = [
            'object' => [
                'id' => $object->getId(),
                'key' => $object->getKey(),
                'path' => $object->getPath(),
                'fullPath' => $object->getId() ? $object->getRealFullPath() : null,
                'parentId' => $object->getParentId(),
                'published' => $object->getPublished(),
                'creationDate' => $object->getCreationDate(),
                'modificationDate' => $object->getModificationDate(),
                'modifiedBy' => $name($modifier),
                'publishedDate' => $this->publishedDate($object),
                'owner' => $name($owner),
                'versionCount' => $object->getVersionCount(),
                'classId' => $ctx->class->getId(),
                'className' => $ctx->class->getName(),
            ],
            'locale' => $ctx->locale,
            'permissions' => $ctx->permissions,
            'layouts' => array_map(fn ($id, $name) => ['id' => (string) $id, 'name' => $this->labels ? $this->labels->label((string) $name) : $name], array_keys($ctx->layouts), $ctx->layouts),
            'layoutId' => $ctx->layoutId,
            // titles in the interface language; the context keeps the data model's own
            'layout' => $this->labels ? $this->labels->tree($ctx->layout) : $ctx->layout,
            'fields' => $this->labels ? $this->labels->tree($ctx->fields) : $ctx->fields,
            'values' => $values,
            'header' => $this->header($ctx, $values),
            'extensions' => [],
        ];

        $event = new DetailPayloadEvent($ctx, $payload);
        $this->events->dispatch($event, DetailPayloadEvent::NAME);

        return $event->payload;
    }

    /** Title, identifier and thumbnail as configured for the grid, so both screens agree. */
    private function header(DetailContext $ctx, array $values): array
    {
        $grid = $ctx->config['grid'];
        $pick = static function (?string $field) use ($values, $ctx) {
            return match ($field) {
                null => null,
                '@key' => $ctx->object->getKey(),
                '@id' => $ctx->object->getId(),
                default => isset($values[$field]) && is_scalar($values[$field]) ? (string) $values[$field] : null,
            };
        };

        $thumbnail = null;
        foreach ($grid['columns'] as $column) {
            if (($column['renderer'] ?? null) === 'thumbnail' && is_array($values[$column['field']] ?? null)) {
                $thumbnail = $values[$column['field']];
                break;
            }
        }
        if (!$thumbnail) {
            foreach ($ctx->fields as $name => $field) {
                if ($field['type'] === 'image' && is_array($values[$name] ?? null)) {
                    $thumbnail = $values[$name];
                    break;
                }
            }
        }

        return [
            'title' => $pick($grid['titleField']) ?: $ctx->object->getKey(),
            'titleField' => $grid['titleField'],
            'identifier' => $pick($grid['identifierField']),
            'identifierField' => $grid['identifierField'],
            'thumbnail' => $thumbnail,
        ];
    }

    /** @return array<string, bool> */
    private function permissions(Concrete $object, User $user): array
    {
        if (!$object->getId()) {
            $parent = $object->getParent();
            $create = $parent && $parent->isAllowed('create', $user);

            return ['view' => $create, 'save' => $create, 'publish' => $create && $parent->isAllowed('publish', $user),
                'unpublish' => false, 'delete' => false, 'versions' => false, 'rename' => $create];
        }

        $out = [];
        foreach (['view', 'save', 'publish', 'unpublish', 'delete', 'versions', 'rename'] as $type) {
            $out[$type] = $object->isAllowed($type, $user);
        }

        return $out;
    }

    /** @return array<string, string> */
    private function validLayouts(Concrete $object, User $user): array
    {
        $out = [];
        foreach (DataObject\Service::getValidLayouts($object) as $id => $layout) {
            $out[(string) $id] = $layout->getName();
        }

        return $out ?: ['0' => 'Main'];
    }

    private function pickLayout(array $layouts, ?string $requested): string
    {
        if ($requested !== null && isset($layouts[$requested])) {
            return $requested;
        }
        foreach (array_map('strval', array_keys($layouts)) as $id) {
            if ($id !== '0' && $id !== '-1' && ClassDefinition\CustomLayout::getById($id)?->getDefault()) {
                return (string) $id;
            }
        }

        return isset($layouts['0']) ? '0' : (string) array_key_first($layouts);
    }

    private function layoutRoot(Concrete $object, ClassDefinition $class, string $layoutId): ClassDefinition\Layout
    {
        if ($layoutId === '-1') {
            return DataObject\Service::getSuperLayoutDefinition($object);
        }
        if ($layoutId !== '0') {
            $custom = ClassDefinition\CustomLayout::getById($layoutId);
            if ($custom) {
                DataObject\Service::synchronizeCustomLayout($custom);

                return $custom->getLayoutDefinitions();
            }
        }

        return $class->getLayoutDefinitions();
    }

    public function definition(ClassDefinition $class, string $field): ?ClassDefinition\Data
    {
        $definition = $class->getFieldDefinition($field);
        if (!$definition) {
            $localized = $class->getFieldDefinition('localizedfields');
            $definition = $localized instanceof ClassDefinition\Data\Localizedfields ? $localized->getFieldDefinition($field) : null;
        }

        return $definition;
    }

    /**
     * When the object went live: the oldest save in the newest run of published
     * versions. Only the last few versions are read; older runs count from there.
     */
    private function publishedDate(Concrete $object): ?int
    {
        if (!$object->getId() || !$object->getPublished()) {
            return null;
        }
        $listing = new Version\Listing();
        $listing->setCondition('cid = ? AND ctype = ? AND autoSave = 0', [$object->getId(), 'object']);
        $listing->setOrderKey('id')->setOrder('DESC')->setLimit(10);
        $date = null;
        foreach ($listing->load() as $version) {
            $data = $version->loadData(false);
            if (!$data instanceof Concrete || !$data->getPublished()) {
                break;
            }
            $date = $version->getDate();
        }

        return $date ?? $object->getModificationDate();
    }
}
