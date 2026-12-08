<?php

declare(strict_types=1);

namespace Vezo\CatlynWorkspaceBundle\Query;

/**
 * Everything the grid asks for: filters, quick search, sort and paging.
 * The default runs on the database; a search engine adapter can replace it
 * for very large catalogues by aliasing this interface to another service.
 */
interface ProductSearchInterface
{
    /**
     * @return array{total: int, page: int, pageSize: int, locale: string, fields: string[], items: list<array>}
     */
    public function search(array $schema, array $config, ListingRequest $request): array;

    /**
     * Ids of every object matching the filters and search of the request, in its sort order.
     *
     * @return list<int>
     */
    public function ids(array $schema, array $config, ListingRequest $request, int $limit): array;
}
