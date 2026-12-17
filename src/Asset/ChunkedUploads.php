<?php

declare(strict_types=1);

namespace Vezo\CatlynWorkspaceBundle\Asset;

use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Filesystem\Filesystem;
use Vezo\CatlynWorkspaceBundle\I18n\UiTranslator;

/**
 * Large files arrive in parts: start an upload, send the parts in order, then complete it
 * to get one file on local disk. Each upload belongs to the user who started it and is
 * cleared after a day if it is never completed.
 */
class ChunkedUploads
{
    public const CHUNK_SIZE = 5 * 1024 * 1024;

    private const STALE_AFTER = 86400;

    private Filesystem $fs;

    public function __construct(
        #[Autowire('%kernel.project_dir%/var/tmp/catlyn-workspace-uploads')]
        private string $dir,
        private UiTranslator $i18n,
    ) {
        $this->fs = new Filesystem();
    }

    /** @return string the upload id */
    public function start(int $userId, int $folderId, string $name, int $size): string
    {
        $this->clearStale();
        $id = bin2hex(random_bytes(16));
        $this->fs->mkdir($this->path($id));
        $this->fs->dumpFile($this->path($id) . '/meta.json', (string) json_encode([
            'user' => $userId,
            'folder' => $folderId,
            'name' => $name,
            'size' => $size,
            'received' => 0,
            'next' => 0,
        ]));

        return $id;
    }

    /** @return array{user: int, folder: int, name: string, size: int, received: int, next: int} */
    public function meta(string $id, int $userId): array
    {
        $file = $this->path($id) . '/meta.json';
        if (!preg_match('/^[a-f0-9]{32}$/', $id) || !is_file($file)) {
            throw new \OutOfBoundsException('Unknown upload.');
        }
        $meta = json_decode((string) file_get_contents($file), true);
        if (!is_array($meta) || (int) $meta['user'] !== $userId) {
            throw new \OutOfBoundsException('Unknown upload.');
        }

        return $meta;
    }

    /** Parts come in order; a repeated part (a retry after a lost answer) is accepted again. */
    public function append(string $id, int $userId, int $index, string $data): array
    {
        $meta = $this->meta($id, $userId);
        if ($index === $meta['next'] - 1) {
            return $meta;
        }
        if ($index !== $meta['next']) {
            throw new \InvalidArgumentException($this->i18n->trans('Expected part %expected%, got %got%.', ['%expected%' => $meta['next'], '%got%' => $index]));
        }
        if (strlen($data) > self::CHUNK_SIZE || $meta['received'] + strlen($data) > $meta['size']) {
            throw new \InvalidArgumentException('The part is larger than announced.');
        }
        file_put_contents($this->path($id) . '/data', $data, FILE_APPEND | LOCK_EX);
        $meta['received'] += strlen($data);
        $meta['next']++;
        $this->fs->dumpFile($this->path($id) . '/meta.json', (string) json_encode($meta));

        return $meta;
    }

    /** @return string path of the whole file */
    public function file(string $id, int $userId): string
    {
        $meta = $this->meta($id, $userId);
        $file = $this->path($id) . '/data';
        if ($meta['received'] !== $meta['size'] || (is_file($file) ? filesize($file) : 0) !== $meta['size']) {
            throw new \InvalidArgumentException($this->i18n->trans('Received %received% of %size% bytes.', ['%received%' => $meta['received'], '%size%' => $meta['size']]));
        }
        if ($meta['size'] === 0) {
            touch($file);
        }

        return $file;
    }

    public function remove(string $id): void
    {
        if (preg_match('/^[a-f0-9]{32}$/', $id)) {
            $this->fs->remove($this->path($id));
        }
    }

    private function clearStale(): void
    {
        foreach (glob($this->dir . '/*/meta.json') ?: [] as $meta) {
            if (filemtime($meta) < time() - self::STALE_AFTER) {
                $this->fs->remove(dirname($meta));
            }
        }
    }

    private function path(string $id): string
    {
        return $this->dir . '/' . $id;
    }
}
