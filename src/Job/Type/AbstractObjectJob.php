<?php

declare(strict_types=1);

namespace Vezo\CatlynWorkspaceBundle\Job\Type;

use Catlyn\Model\DataObject;
use Catlyn\Model\DataObject\Concrete;
use Catlyn\Model\Element\ValidationException;
use Symfony\Contracts\Service\Attribute\Required;
use Vezo\CatlynWorkspaceBundle\Detail\ValidationFailed;
use Vezo\CatlynWorkspaceBundle\Job\JobContext;
use Vezo\CatlynWorkspaceBundle\Job\JobTypeInterface;
use Vezo\CatlynWorkspaceBundle\I18n\UiTranslator;

/**
 * Loops over the objects of a job one by one, each in its own try, so one bad
 * object is reported without stopping the rest.
 */
abstract class AbstractObjectJob implements JobTypeInterface
{
    private const CHECK_CANCEL_EVERY = 50;

    protected UiTranslator $i18n;

    #[Required]
    public function setUiTranslator(UiTranslator $i18n): void
    {
        $this->i18n = $i18n;
    }

    abstract protected function process(Concrete $object, JobContext $ctx): void;

    public function run(JobContext $ctx): void
    {
        foreach ($ctx->ids() as $i => $id) {
            if ($i % self::CHECK_CANCEL_EVERY === 0 && $i > 0) {
                if ($ctx->cancelled()) {
                    return;
                }
                \Catlyn::collectGarbage();
            }
            $object = DataObject\Concrete::getById($id, ['force' => true]);
            if (!$object instanceof Concrete) {
                $ctx->fail($id, 'Object no longer exists.');
                continue;
            }
            try {
                $this->process($object, $ctx);
                $ctx->ok();
            } catch (ValidationFailed $e) {
                                // joined into one line, so each message is translated first (the job runs as its owner)
                $ctx->fail($id, implode(' ', array_map(fn ($k, $v) => $k === '_' ? $this->i18n->trans($v) : "$k: " . $this->i18n->trans($v), array_keys($e->errors), $e->errors)));
            } catch (ValidationException|\RuntimeException|\InvalidArgumentException $e) {
                $ctx->fail($id, $e->getMessage());
            }
        }
    }

    protected function require(Concrete $object, JobContext $ctx, string $permission): void
    {
        if (!$object->isAllowed($permission, $ctx->user)) {
            throw new \RuntimeException($this->i18n->trans('No "%permission%" permission.', ['%permission%' => $permission]));
        }
    }
}
