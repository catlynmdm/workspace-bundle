<?php

declare(strict_types=1);

namespace Vezo\CatlynWorkspaceBundle\Asset;

use League\Flysystem\FilesystemOperator;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Where asset files live, for the storage icon in the asset library: read from the
 * adapter behind catlyn.asset.storage, or set with catlyn_workspace.asset_storage.
 */
class AssetStorage
{
    public const KINDS = ['local', 's3', 'azure', 'other'];

    private ?string $kind = null;

    public function __construct(
        #[Autowire(service: 'catlyn.asset.storage')]
        private FilesystemOperator $storage,
        #[Autowire('%catlyn_workspace.asset_storage%')]
        private string $configured = 'auto',
    ) {
    }

    public function kind(): string
    {
        if ($this->kind !== null) {
            return $this->kind;
        }
        if (in_array($this->configured, self::KINDS, true)) {
            return $this->kind = $this->configured;
        }

        return $this->kind = self::kindOf($this->adapterClass($this->storage));
    }

    public static function kindOf(string $adapterClass): string
    {
        return match (true) {
            str_contains($adapterClass, 'AwsS3'), str_contains($adapterClass, 'AsyncAws') => 's3',
            str_contains($adapterClass, 'Azure') => 'azure',
            str_contains($adapterClass, 'Local') => 'local',
            default => 'other',
        };
    }

    /** Flysystem keeps the adapter private; follow it through wrappers such as read-only or path-prefixed. */
    private function adapterClass(object $storage): string
    {
        $seen = 0;
        while ($seen++ < 5) {
            foreach (['adapter', 'inner', 'delegate'] as $name) {
                $ref = new \ReflectionObject($storage);
                while ($ref && !$ref->hasProperty($name)) {
                    $ref = $ref->getParentClass() ?: null;
                }
                if ($ref) {
                    $next = $ref->getProperty($name)->getValue($storage);
                    if (is_object($next)) {
                        $storage = $next;
                        continue 2;
                    }
                }
            }
            break;
        }

        return $storage::class;
    }
}
