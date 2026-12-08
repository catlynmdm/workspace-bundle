<?php

declare(strict_types=1);

namespace Vezo\CatlynWorkspaceBundle\Menu;

use Catlyn\Model\User;
use Vezo\CatlynWorkspaceBundle\Controller\Api\ClassEditorController;

/**
 * Classes, under Configuration. Someone who may only edit field collections, bricks or the
 * classification store lands on that list instead.
 */
class ClassEditorMenuProvider implements MenuProviderInterface
{
    public const SECTIONS = [
        ClassEditorController::PERMISSION => '/class-editor',
        'fieldcollections' => '/class-editor/fieldcollections',
        'objectbricks' => '/class-editor/objectbricks',
        'classificationstore' => '/class-editor/stores',
        'selectoptions' => '/class-editor/selectoptions',
    ];

    public function items(User $user): iterable
    {
        foreach (self::SECTIONS as $permission => $path) {
            if ($user->isAllowed($permission)) {
                yield new MenuItem('class-editor', 'configuration', 'nav.classEditor', path: $path, icon: 'class', permission: $permission, order: 20);

                return;
            }
        }
    }
}
