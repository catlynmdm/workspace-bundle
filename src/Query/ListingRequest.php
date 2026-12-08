<?php

declare(strict_types=1);

namespace Vezo\CatlynWorkspaceBundle\Query;

use Symfony\Component\HttpFoundation\Request;

final class ListingRequest
{
    public function __construct(
        public readonly int $page = 1,
        public readonly int $pageSize = 50,
        public readonly ?string $sortField = null,
        public readonly string $sortDirection = 'asc',
        public readonly ?string $locale = null,
        /** @var string[]|null limit to these fields; null = configured columns */
        public readonly ?array $fields = null,
        /** @var array<string, array> field => filter value */
        public readonly array $filters = [],
        public readonly ?string $query = null,
        public readonly ?string $channel = null,
        /** @var int[]|null limit to these object ids */
        public readonly ?array $ids = null,
        /** only objects this user may view; null for internal callers that check elsewhere */
        public readonly ?int $userId = null,
    ) {
    }

    /** Same request with other values, e.g. for a background job. */
    public function with(array $changes): self
    {
        return new self(...array_merge(get_object_vars($this), $changes));
    }

    public static function fromRequest(Request $request, int $defaultPageSize): self
    {
        $sort = (string) $request->query->get('sort', '');
        $direction = 'asc';
        if (str_starts_with($sort, '-')) {
            $direction = 'desc';
            $sort = substr($sort, 1);
        }
        $fields = $request->query->get('fields');
        $filters = json_decode((string) $request->query->get('filters', ''), true);

        return new self(
            page: max(1, $request->query->getInt('page', 1)),
            pageSize: min(500, max(1, $request->query->getInt('pageSize', $defaultPageSize))),
            sortField: $sort !== '' ? $sort : null,
            sortDirection: $direction,
            locale: $request->query->get('locale') ?: null,
            fields: $fields ? array_values(array_filter(explode(',', (string) $fields))) : null,
            filters: is_array($filters) ? $filters : [],
            query: mb_substr(trim((string) $request->query->get('q', '')), 0, 200) ?: null,
            channel: $request->query->get('channel') ?: null,
        );
    }
}
