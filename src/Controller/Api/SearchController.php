<?php

declare(strict_types=1);

namespace Vezo\CatlynWorkspaceBundle\Controller\Api;

use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;
use Vezo\CatlynWorkspaceBundle\Search\GlobalSearch;

class SearchController extends AbstractApiController
{
    #[Route('/search', name: 'catlyn_workspace_api_search', methods: ['GET'])]
    public function search(Request $request, GlobalSearch $search): JsonResponse
    {
        $user = $this->account($request);

        return $this->ok($search->search(
            $user,
            mb_substr((string) $request->query->get('q', ''), 0, 200),
            $request->query->has('locale') ? (string) $request->query->get('locale') : null,
        ));
    }
}
