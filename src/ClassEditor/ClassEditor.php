<?php

declare(strict_types=1);

namespace Vezo\CatlynWorkspaceBundle\ClassEditor;

use Catlyn\Model\DataObject\ClassDefinition;
use Catlyn\Model\DataObject\ClassDefinition\Layout;
use Catlyn\Model\DataObject\ClassDefinition\Service;
use Catlyn\Model\User;
use Vezo\CatlynWorkspaceBundle\Detail\ValidationFailed;
use Vezo\CatlynWorkspaceBundle\I18n\UiTranslator;
use Vezo\CatlynWorkspaceBundle\Schema\SchemaBuilder;

/**
 * Creates, changes and deletes classes the way the classic admin does
 * (Service::generateLayoutTreeFromArray + ClassDefinition::save), with
 * validation, a diff, a confirmation for data loss and a backup first.
 */
final class ClassEditor
{
    public function __construct(
        private ClassValidator $validator,
        private ClassBackups $backups,
        private SchemaBuilder $schemas,
        private UiTranslator $i18n,
    ) {
    }

    public function create(string $id, string $name, string $title, User $user): ClassDefinition
    {
        $errors = $this->validator->classId($id) + $this->validator->className($name);
        if ($errors) {
            throw new ValidationFailed($errors);
        }
        $class = ClassDefinition::create(['name' => $name, 'userOwner' => $user->getId()]);
        $class->setId($id);
        $class->setTitle($title);
        $class->setLayoutDefinitions(Service::generateLayoutTreeFromArray(self::root([]), true) ?: null);
        $class->save(true);

        return $class;
    }

    /**
     * A new class built from a document: an imported file (the classic export format)
     * or the backup of a deleted class. Nothing is left behind when the document is invalid.
     */
    public function createFrom(string $id, string $name, User $user, array $doc): ClassDefinition
    {
        unset($doc['modificationDate'], $doc['id']);
        $doc['name'] = $name;
        $class = $this->create($id, $name, (string) ($doc['title'] ?? ''), $user);
        try {
            $this->plan($class, $doc);
            $this->apply($class, $this->normalize($class, $doc), $user);
        } catch (\Throwable $e) {
            $class->delete();
            throw $e;
        }

        return ClassDefinition::getById($id, true) ?? $class;
    }

    /**
     * Validates and compares a document with the saved class.
     *
     * @param array<string, string> $renames new field name => old name
     */
    public function plan(ClassDefinition $class, array $doc, array $renames = []): array
    {
        $doc = $this->normalize($class, $doc);
        $errors = $this->validator->document($doc, (string) $class->getId());
        if ($errors) {
            throw new ValidationFailed($errors);
        }

        return ClassDiff::compare(ClassDocument::export($class), $doc, $renames);
    }

    /**
     * @param list<string>          $confirmed fields whose stored values the user agreed to lose
     * @param array<string, string> $renames
     */
    public function save(ClassDefinition $class, array $doc, User $user, array $confirmed, array $renames = [], string $reason = 'save'): array
    {
        if (isset($doc['modificationDate']) && (int) $doc['modificationDate'] !== (int) $class->getModificationDate()) {
            throw new ValidationFailed(['_' => 'Someone else saved this class meanwhile. Reload it and make your changes again.']);
        }
        $diff = $this->plan($class, $doc, $renames);
        $missing = array_values(array_diff($diff['dataLoss'], $confirmed));
        if ($missing) {
            throw new ValidationFailed(['_' => $this->i18n->trans('Confirm that the stored values of these fields will be lost: %fields%.', ['%fields%' => implode(', ', $missing)])]);
        }
        if ($diff['empty']) {
            return $diff;
        }
        if (!$class->isWritable()) {
            throw new ValidationFailed(['_' => 'This class is defined in configuration files and cannot be changed here.']);
        }

        $doc = $this->normalize($class, $doc);
        $this->backups->take($class, $user, $reason);
        $this->apply($class, $doc, $user);

        return $diff;
    }

    public function delete(ClassDefinition $class, User $user): void
    {
        $this->backups->take($class, $user, 'delete');
        $class->delete();
    }

    /** Schema of an unsaved document, for the editor's live preview. */
    public function preview(ClassDefinition $class, array $doc): array
    {
        $doc = $this->normalize($class, $doc);
        $errors = $this->validator->document($doc, (string) $class->getId());
        // a half-typed name should not stop the preview; unknown types would
        if (array_filter(array_keys($errors), static fn (string $k) => str_ends_with($k, '.fieldtype') || $k === 'layout')) {
            throw new ValidationFailed($errors);
        }
        $draft = clone $class;
        $layout = Service::generateLayoutTreeFromArray(self::root($doc['layoutDefinitions']), true);
        $draft->setLayoutDefinitions($layout instanceof Layout ? $layout : null);
        $draft->setFieldDefinitions([]);

        return $this->schemas->build($draft);
    }

    /** Fills id, name and the change date of the saved class into an imported or edited document. */
    public function normalize(ClassDefinition $class, array $doc): array
    {
        $doc['id'] = (string) $class->getId();
        $doc['name'] = trim((string) ($doc['name'] ?? $class->getName()));
        $doc['layoutDefinitions'] = self::root(is_array($doc['layoutDefinitions'] ?? null) ? $doc['layoutDefinitions'] : []);

        return $doc;
    }

    private function apply(ClassDefinition $class, array $doc, User $user): void
    {
        $layout = Service::generateLayoutTreeFromArray($doc['layoutDefinitions'], true);
        if ($doc['name'] !== $class->getName()) {
            $class->rename($doc['name']);
        }
        foreach (ClassDocument::SETTINGS as $key) {
            if (array_key_exists($key, $doc)) {
                $class->{'set' . ucfirst($key)}($doc[$key]);
            }
        }
        $class->setLayoutDefinitions($layout instanceof Layout ? $layout : null);
        $class->setUserModification($user->getId());
        $class->setModificationDate(time());
        $class->save();
    }

    /** The class root is always a panel named catlyn_root, as in the classic admin. */
    private static function root(array $node): array
    {
        return ['datatype' => 'layout', 'fieldtype' => 'panel', 'name' => 'catlyn_root'] + $node + ['children' => []];
    }
}
