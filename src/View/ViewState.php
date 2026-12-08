<?php

declare(strict_types=1);

namespace Vezo\CatlynWorkspaceBundle\View;

/**
 * What a saved view stores. Kept loose on purpose: the listing validates
 * fields and filters again on every request.
 */
final class ViewState
{
    public static function clean(mixed $state): array
    {
        $state = is_array($state) ? $state : [];
        $out = [];

        if (isset($state['columns']) && is_array($state['columns'])) {
            $out['columns'] = array_values(array_slice(array_filter($state['columns'], 'is_string'), 0, 100));
        }
        if (isset($state['filters']) && is_array($state['filters'])) {
            $out['filters'] = array_filter($state['filters'], 'is_array');
        }
        if (isset($state['sort']) && is_string($state['sort'])) {
            $out['sort'] = mb_substr($state['sort'], 0, 100);
        }
        if (isset($state['pageSize']) && is_numeric($state['pageSize'])) {
            $out['pageSize'] = max(10, min(500, (int) $state['pageSize']));
        }
        if (isset($state['q']) && is_string($state['q']) && $state['q'] !== '') {
            $out['q'] = mb_substr($state['q'], 0, 200);
        }

        return $out;
    }
}
