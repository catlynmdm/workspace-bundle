<?php

declare(strict_types=1);

namespace Vezo\CatlynWorkspaceBundle\Detail;

use Catlyn\Model\DataObject;
use Catlyn\Model\DataObject\Concrete;
use Catlyn\Model\Element\Service as ElementService;
use Catlyn\Model\Element\ValidationException;
use Catlyn\Model\User;
use Vezo\CatlynWorkspaceBundle\FieldType\FieldTypeRegistry;
use Vezo\CatlynWorkspaceBundle\I18n\UiTranslator;

/**
 * Writes edits through the normal object API, so versions, events and
 * workflows behave exactly as with the classic admin.
 */
class ObjectWriter
{
    public function __construct(
        private ObjectPresenter $presenter,
        private FieldTypeRegistry $fieldTypes,
        private UiTranslator $i18n,
    ) {
    }

    /** Only fields the context allows the user to edit are accepted. */
    public function apply(DetailContext $ctx, array $values): void
    {
        $errors = [];
        foreach ($values as $name => $value) {
            $name = (string) $name;
            if (!isset($ctx->fields[$name])) {
                $errors[$name] = 'Unknown field.';
                continue;
            }
            if (!$ctx->canEdit($name)) {
                $errors[$name] = 'You cannot edit this field.';
                continue;
            }
            $definition = $this->presenter->definition($ctx->class, $name);
            try {
                $this->fieldTypes->get($definition)->setDetailValue($ctx->object, $definition, $value, $ctx->locale);
            } catch (\Throwable $e) {
                $errors[$name] = $e->getMessage();
            }
        }
        if ($errors) {
            throw new ValidationFailed($errors);
        }
    }

    public function save(Concrete $object, User $user, string $note): void
    {
        $object->setUserModification($user->getId());
        try {
            $object->save(['versionNote' => $note]);
        } catch (ValidationException $e) {
            throw new ValidationFailed($this->fieldErrors($e));
        }
    }

    public function create(string $className, DataObject\AbstractObject $parent, string $key, User $user): Concrete
    {
        $fqcn = 'Catlyn\\Model\\DataObject\\' . ucfirst($className);
        if (!class_exists($fqcn)) {
            throw new \InvalidArgumentException($this->i18n->trans('No model class for "%class%".', ['%class%' => $className]));
        }

        $key = ElementService::getValidKey($key, 'object');
        if ($key === '') {
            throw new ValidationFailed(['_key' => 'A key is required.']);
        }
        if (DataObject\Service::pathExists($parent->getRealFullPath() . '/' . $key)) {
            throw new ValidationFailed(['_key' => $this->i18n->trans('"%key%" already exists in this folder.', ['%key%' => $key])]);
        }

        /** @var Concrete $object */
        $object = new $fqcn();
        $object->setParent($parent);
        $object->setKey($key);
        $object->setPublished(false);
        $object->setUserOwner($user->getId());
        $object->setUserModification($user->getId());

        return $object;
    }

    /** Catlyn reports the field as "[ name ]" in the message; nested errors come as sub items. */
    /** Pimcore messages carry field paths like "[ name ][ localizedfields-en ]"; the UI shows the field already. */
    private function readable(string $message): string
    {
        $message = trim(preg_replace(['/^Validation failed:\s*/i', '/(\[\s*[^\]]*\])+/'], '', $message));
        if (stripos($message, 'Empty mandatory field') === 0) {
            return 'This field is required.';
        }

        return $message !== '' ? rtrim($message, ' :') : 'Invalid value.';
    }

    private function fieldErrors(ValidationException $e): array
    {
        $errors = [];
        $walk = function (\Throwable $ex) use (&$walk, &$errors): void {
            $subs = $ex instanceof ValidationException ? $ex->getSubItems() : [];
            if ($subs) {
                foreach ($subs as $sub) {
                    $walk($sub);
                }

                return;
            }
            $field = preg_match('/\[\s*([A-Za-z0-9_]+)\s*\]/', $ex->getMessage(), $m) ? $m[1] : '_';
            // several messages may end up in one string, so translate each before joining
            $message = $this->i18n->trans($this->readable($ex->getMessage()));
            $errors[$field] = isset($errors[$field]) ? $errors[$field] . ' ' . $message : $message;
        };
        $walk($e);

        return $errors;
    }
}
