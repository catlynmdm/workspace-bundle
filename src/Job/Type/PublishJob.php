<?php

declare(strict_types=1);

namespace Vezo\CatlynWorkspaceBundle\Job\Type;

use Catlyn\Model\DataObject\Concrete;
use Catlyn\Model\User;
use Vezo\CatlynWorkspaceBundle\Detail\ObjectWriter;
use Vezo\CatlynWorkspaceBundle\Job\JobContext;
use Vezo\CatlynWorkspaceBundle\Security\Permissions;

class PublishJob extends AbstractObjectJob
{
    public function __construct(private ObjectWriter $writer)
    {
    }

    public function name(): string
    {
        return 'publish';
    }

    public function permission(): string
    {
        return Permissions::BULK_EDIT;
    }

    /** Options: {published: bool}. */
    public function validate(array $schema, array $options, User $user): array
    {
        return ['published' => (bool) ($options['published'] ?? true)];
    }

    protected function process(Concrete $object, JobContext $ctx): void
    {
        $published = $ctx->options()['published'];
        if ($object->getPublished() === $published) {
            return;
        }
        $this->require($object, $ctx, $published ? 'publish' : 'unpublish');
        $object->setPublished($published);
        $this->writer->save($object, $ctx->user, $published ? 'Published in workspace' : 'Unpublished in workspace');
    }
}
