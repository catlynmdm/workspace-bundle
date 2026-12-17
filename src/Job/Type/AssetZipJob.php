<?php

declare(strict_types=1);

namespace Vezo\CatlynWorkspaceBundle\Job\Type;

use Catlyn\Model\Asset;
use Catlyn\Model\User;
use Symfony\Component\Filesystem\Filesystem;
use Vezo\CatlynWorkspaceBundle\Controller\Api\AssetLibraryController;
use Vezo\CatlynWorkspaceBundle\Job\JobContext;
use Vezo\CatlynWorkspaceBundle\Job\JobTypeInterface;
use Vezo\CatlynWorkspaceBundle\I18n\UiTranslator;

/**
 * Packs the chosen assets into one ZIP in the background; the jobs menu shows
 * the progress and offers the file. Same file names get a number.
 */
class AssetZipJob implements JobTypeInterface
{
    public const MAX_FILES = 5000;
    private const KEEP_DAYS = 7;

    public function __construct(private string $exportDir, private UiTranslator $i18n)
    {
    }

    public function name(): string
    {
        return 'asset_zip';
    }

    public function permission(): string
    {
        return AssetLibraryController::PERMISSION;
    }

    /** Options: {ids: int[]}; keeps the files the user may see. */
    public function validate(array $schema, array $options, User $user): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', (array) ($options['ids'] ?? [])))));
        if (count($ids) > self::MAX_FILES) {
            throw new \InvalidArgumentException($this->i18n->trans('At most %max% files per ZIP.', ['%max%' => self::MAX_FILES]));
        }
        $ids = array_values(array_filter($ids, static function (int $id) use ($user): bool {
            $asset = Asset::getById($id);

            return $asset && !$asset instanceof Asset\Folder && $asset->isAllowed('view', $user);
        }));

        return ['ids' => $ids];
    }

    public function run(JobContext $ctx): void
    {
        $fs = new Filesystem();
        $fs->mkdir($this->exportDir);
        foreach (glob($this->exportDir . '/*') ?: [] as $file) {
            if (filemtime($file) < time() - self::KEEP_DAYS * 86400) {
                @unlink($file);
            }
        }

        $name = sprintf('%d-assets-%s.zip', $ctx->job['id'], date('Ymd-His'));
        $path = $this->exportDir . '/' . $name;
        $zip = new \ZipArchive();
        if ($zip->open($path, \ZipArchive::CREATE | \ZipArchive::OVERWRITE) !== true) {
            throw new \RuntimeException('Could not create the ZIP file.');
        }
        $names = [];
        $temporary = [];
        $cancelled = false;
        foreach ($ctx->ids() as $i => $id) {
            if ($i % 20 === 0 && $ctx->cancelled()) {
                $cancelled = true;
                break;
            }
            $asset = Asset::getById($id);
            if (!$asset || $asset instanceof Asset\Folder || !$asset->isAllowed('view', $ctx->user)) {
                $ctx->fail($id, 'The file is gone or you may no longer see it.');
                continue;
            }
            $temporary[] = $local = $asset->getTemporaryFile();
            $zip->addFile($local, $this->unique((string) $asset->getFilename(), $names));
            $ctx->ok();
        }
        // the files are read when the archive is closed, so the copies go only after that
        $written = $zip->close(); // an empty archive is not written at all
        foreach ($temporary as $file) {
            @unlink($file);
        }
        if ($cancelled) {
            @unlink($path);

            return;
        }
        if (!$written || !is_file($path)) {
            throw new \RuntimeException('None of the files could be packed.');
        }
        $ctx->setResult(['file' => $name]);
    }

    /** @param array<string, true> $taken */
    private function unique(string $name, array &$taken): string
    {
        $base = pathinfo($name, PATHINFO_FILENAME);
        $ext = pathinfo($name, PATHINFO_EXTENSION);
        for ($n = 2; isset($taken[strtolower($name)]); $n++) {
            $name = $base . '-' . $n . ($ext !== '' ? '.' . $ext : '');
        }
        $taken[strtolower($name)] = true;

        return $name;
    }
}
