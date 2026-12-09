<?php

declare(strict_types=1);

namespace Vezo\CatlynWorkspaceBundle\Asset;

use Catlyn\Model\Asset;
use Catlyn\Model\Element\Service as ElementService;
use Catlyn\Model\User;

/** Creates an asset from a local file under a free name in the folder. */
final class NewAsset
{
    public static function create(Asset\Folder $folder, string $name, string $path, User $user): Asset
    {
        $probe = new Asset();
        $probe->setParent($folder);
        $probe->setFilename(ElementService::getValidKey($name, 'asset') ?: 'upload');

        return Asset::create($folder->getId(), [
            'filename' => Asset\Service::getUniqueKey($probe),
            'sourcePath' => $path,
            'userOwner' => $user->getId(),
            'userModification' => $user->getId(),
        ]);
    }
}
