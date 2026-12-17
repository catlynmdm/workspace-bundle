<?php

declare(strict_types=1);

namespace Vezo\CatlynWorkspaceBundle\Asset;

use Catlyn\Model\Metadata\Predefined;
use Catlyn\Model\Tool\SettingsStore;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Vezo\CatlynWorkspaceBundle\Detail\ValidationFailed;
use Vezo\CatlynWorkspaceBundle\I18n\UiTranslator;

/**
 * The custom metadata fields assets carry: Catlyn's predefined asset metadata, managed from
 * the workspace. Which fields are required is kept in the settings store; until someone
 * changes it there, catlyn_workspace.dam.required_metadata from the bundle config applies.
 */
class MetadataFields
{
    public const TYPES = ['input', 'textarea', 'select', 'date', 'checkbox'];
    public const ASSET_TYPES = ['image', 'video', 'audio', 'document', 'text', 'archive', 'unknown'];
    private const STORE_ID = 'dam_required_metadata';
    private const STORE_SCOPE = 'catlyn_workspace';

    /** @var list<string>|null */
    private ?array $required = null;

    public function __construct(private UiTranslator $i18n, #[Autowire('%catlyn_workspace.dam%')] private array $dam = [])
    {
    }

    /** @return list<array{id: string, name: string, type: string, group: ?string, description: ?string, options: list<string>, assetType: ?string, required: bool}> */
    public function all(): array
    {
        $out = [];
        foreach (Predefined\Listing::getByTargetType('asset') ?? [] as $d) {
            $out[] = $this->present($d);
        }
        usort($out, static fn (array $a, array $b) => [$a['group'] ?? "\u{FFFF}", $a['name']] <=> [$b['group'] ?? "\u{FFFF}", $b['name']]);

        return $out;
    }

    /** @return list<string> */
    public function required(): array
    {
        if ($this->required !== null) {
            return $this->required;
        }
        $stored = SettingsStore::get(self::STORE_ID, self::STORE_SCOPE);
        $list = $stored ? json_decode((string) $stored->getData(), true) : null;

        return $this->required = is_array($list)
            ? array_values(array_map('strval', $list))
            : array_values(array_map('strval', $this->dam['required_metadata'] ?? []));
    }

    /**
     * Body: {name, type, group?, description?, options?: list<string>, assetType?: ?string, required?: bool}.
     *
     * @throws ValidationFailed
     */
    public function save(?string $id, array $data): array
    {
        $definition = $id !== null ? Predefined::getById($id) : Predefined::create();
        if (!$definition) {
            throw new \OutOfBoundsException('Unknown metadata field.');
        }
        $old = $definition->getName();
        $name = trim((string) ($data['name'] ?? ''));
        $type = (string) ($data['type'] ?? 'input');
        $options = array_values(array_unique(array_filter(array_map(static fn ($o) => trim(str_replace(',', ' ', (string) $o)), (array) ($data['options'] ?? [])), static fn (string $o) => $o !== '')));
        $assetType = ($data['assetType'] ?? null) ?: null;
        $errors = [];
        if (!preg_match('/^[a-z][a-z0-9_]{0,59}$/', $name)) {
            $errors['name'] = 'Use lower-case letters, digits and underscores, starting with a letter.';
        } elseif ($name !== $old && Predefined::getByName($name)) {
            $errors['name'] = 'A field with this name exists already.';
        }
        if (!in_array($type, self::TYPES, true)) {
            $errors['type'] = $this->i18n->trans('Choose one of: %types%.', ['%types%' => implode(', ', self::TYPES)]);
        }
        if ($type === 'select' && !$options) {
            $errors['options'] = 'A list field needs at least one option.';
        }
        if ($assetType !== null && !in_array($assetType, self::ASSET_TYPES, true)) {
            $errors['assetType'] = 'Unknown asset type.';
        }
        if ($errors) {
            throw new ValidationFailed($errors);
        }
        $group = trim((string) ($data['group'] ?? ''));
        $description = trim((string) ($data['description'] ?? ''));
        $definition->setName($name)
            ->setType($type)
            ->setGroup($group !== '' ? mb_substr($group, 0, 60) : null)
            ->setDescription($description !== '' ? mb_substr($description, 0, 255) : null)
            ->setConfig($type === 'select' ? implode(',', $options) : null)
            ->setLanguage('')
            ->setTargetSubtype($assetType);
        $definition->save();

        $required = array_values(array_diff($this->required(), [$name, (string) $old]));
        if (!empty($data['required'])) {
            $required[] = $name;
        }
        $this->storeRequired($required);

        return $this->present($definition);
    }

    /** Removes the definition; values already stored on assets stay as plain metadata. */
    public function delete(string $id): void
    {
        $definition = Predefined::getById($id) ?? throw new \OutOfBoundsException('Unknown metadata field.');
        $this->storeRequired(array_values(array_diff($this->required(), [(string) $definition->getName()])));
        $definition->delete();
    }

    /** @param list<string> $names */
    private function storeRequired(array $names): void
    {
        $this->required = array_values(array_unique($names));
        SettingsStore::set(self::STORE_ID, json_encode($this->required), SettingsStore::TYPE_STRING, self::STORE_SCOPE);
    }

    private function present(Predefined $d): array
    {
        $type = (string) $d->getType();

        return [
            'id' => (string) $d->getId(),
            'name' => (string) $d->getName(),
            'type' => $type,
            'group' => $d->getGroup() ?: null,
            'description' => $d->getDescription() ?: null,
            'options' => $type === 'select' ? array_values(array_filter(array_map('trim', explode(',', (string) $d->getConfig())), static fn (string $o) => $o !== '')) : [],
            'assetType' => $d->getTargetSubtype() ?: null,
            'required' => in_array((string) $d->getName(), $this->required(), true),
        ];
    }
}
