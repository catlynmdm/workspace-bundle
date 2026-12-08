<?php

declare(strict_types=1);

namespace Vezo\CatlynWorkspaceBundle\FieldType;

use Catlyn\Model\Asset;

/**
 * How an asset is described to the frontend, wherever it shows up.
 */
final class AssetPresenter
{
    public const GRID_THUMBNAIL = 'catlyn_workspace_grid';
    public const DETAIL_THUMBNAIL = 'catlyn_workspace_detail';

    public static function present(Asset $asset, string $thumbnail = self::DETAIL_THUMBNAIL): array
    {
        $out = [
            'id' => $asset->getId(),
            'type' => $asset->getType(),
            'filename' => $asset->getFilename(),
            'path' => $asset->getRealFullPath(),
            'size' => $asset->getFileSize(),
            'mimetype' => $asset->getMimeType(),
            'thumbnail' => null,
        ];
        if ($asset instanceof Asset\Image) {
            $out['thumbnail'] = $asset->getThumbnail($thumbnail)->getPath(['deferredAllowed' => true]);
            $out['width'] = $asset->getWidth();
            $out['height'] = $asset->getHeight();
        }

        return $out;
    }
}
