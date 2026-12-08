<?php

declare(strict_types=1);

namespace Vezo\CatlynWorkspaceBundle\FieldType;

use Catlyn\Model\Asset;
use Vezo\CatlynWorkspaceBundle\Query\ObjectLabelResolver;

/**
 * Batch-loads display data for the assets and objects a page refers to.
 */
class ReferenceLoader
{
    public function __construct(
        private ObjectLabelResolver $labels,
        private string $gridThumbnail,
    ) {
    }

    /** @param array{asset?: int[], object?: int[]} $refs */
    public function load(array $refs, ?string $locale, ?string $thumbnail = null): ReferenceMap
    {
        return new ReferenceMap(
            $this->assets(array_unique($refs['asset'] ?? []), $thumbnail ?? $this->gridThumbnail),
            $this->labels->resolve($refs['object'] ?? [], $locale)
        );
    }

    /** @return array<int, array> */
    private function assets(array $ids, string $thumbnail): array
    {
        if (!$ids) {
            return [];
        }
        $listing = new Asset\Listing();
        $listing->setCondition('id IN (' . implode(',', array_map('intval', $ids)) . ')');
        $out = [];
        foreach ($listing->getAssets() as $asset) {
            $out[$asset->getId()] = AssetPresenter::present($asset, $thumbnail);
        }

        return $out;
    }
}
