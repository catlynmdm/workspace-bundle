<?php

declare(strict_types=1);

namespace Vezo\CatlynWorkspaceBundle\Job\Type;

use Catlyn\Model\Asset;
use Catlyn\Model\User;
use Vezo\CatlynWorkspaceBundle\Asset\AssetLibrary;
use Vezo\CatlynWorkspaceBundle\Asset\ChunkedUploads;
use Vezo\CatlynWorkspaceBundle\Asset\NewAsset;
use Vezo\CatlynWorkspaceBundle\Controller\Api\AssetLibraryController;
use Vezo\CatlynWorkspaceBundle\Job\JobContext;
use Vezo\CatlynWorkspaceBundle\Job\JobTypeInterface;

/**
 * Turns a large chunked upload into an asset in the background, so storing it on S3 or
 * Azure does not run into the request's time limit. The one id is the target folder.
 */
class AssetUploadJob implements JobTypeInterface
{
    public function __construct(private ChunkedUploads $uploads)
    {
    }

    public function name(): string
    {
        return 'asset_upload';
    }

    public function permission(): string
    {
        return AssetLibraryController::PERMISSION;
    }

    /** Options: {ids: [folderId], upload}; the upload must be complete. */
    public function validate(array $schema, array $options, User $user): array
    {
        $upload = (string) ($options['upload'] ?? '');
        try {
            $this->uploads->file($upload, (int) $user->getId());
        } catch (\OutOfBoundsException $e) {
            throw new \InvalidArgumentException($e->getMessage());
        }
        $folder = Asset\Folder::getById((int) (($options['ids'] ?? [])[0] ?? 0));
        if (!$folder || !$folder->isAllowed('create', $user)) {
            throw new \InvalidArgumentException('You may not add files to this folder.');
        }

        return ['ids' => [(int) $folder->getId()], 'upload' => $upload];
    }

    public function run(JobContext $ctx): void
    {
        $upload = (string) $ctx->options()['upload'];
        try {
            $meta = $this->uploads->meta($upload, (int) $ctx->user->getId());
            $file = $this->uploads->file($upload, (int) $ctx->user->getId());
            $folder = Asset\Folder::getById($ctx->ids()[0]);
            if (!$folder || !$folder->isAllowed('create', $ctx->user)) {
                $ctx->fail($ctx->ids()[0], 'The folder is gone or you may no longer add files to it.');

                return;
            }
            $asset = NewAsset::create($folder, $meta['name'], $file, $ctx->user);
        } catch (\OutOfBoundsException) {
            $ctx->fail($ctx->ids()[0], 'The upload is gone; send the file again.');

            return;
        } finally {
            $this->uploads->remove($upload);
        }
        $ctx->ok();
        $ctx->setResult(['asset' => AssetLibrary::tile($asset)]);
    }
}
