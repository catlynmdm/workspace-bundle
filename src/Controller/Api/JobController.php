<?php

declare(strict_types=1);

namespace Vezo\CatlynWorkspaceBundle\Controller\Api;

use Catlyn\Model\User;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\ResponseHeaderBag;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Routing\Attribute\Route;
use Vezo\CatlynWorkspaceBundle\Job\JobRepository;
use Vezo\CatlynWorkspaceBundle\Job\JobService;
use Vezo\CatlynWorkspaceBundle\Job\Type\ExportJob;

/**
 * Bulk actions and exports run as jobs; the UI polls the list for progress.
 */
class JobController extends AbstractApiController
{
    public function __construct(
        private JobService $service,
        private JobRepository $jobs,
        private ExportJob $export,
    ) {
    }

    /** Body: {type, selection: {ids} | {all, filters, q, locale, channel, sort}, options}. */
    #[Route('/classes/{class}/jobs', name: 'catlyn_workspace_api_jobs_start', methods: ['POST'])]
    public function start(string $class, Request $request): JsonResponse
    {
        $user = $this->guard($request);
        $schema = $this->schemaFor($class);
        $body = $this->body($request);

        try {
            $job = $this->service->start((string) ($body['type'] ?? ''), $schema, (array) ($body['selection'] ?? []), (array) ($body['options'] ?? []), $user);
        } catch (\InvalidArgumentException $e) {
            return $this->ok(['error' => 422, 'message' => $e->getMessage()], 422);
        }

        return $this->ok(['job' => $this->public($this->jobs->find($job['id']) ?? $job)], 202);
    }

    #[Route('/jobs', name: 'catlyn_workspace_api_jobs', methods: ['GET'])]
    public function list(Request $request): JsonResponse
    {
        $user = $this->guard($request);

        return $this->ok(['jobs' => array_map($this->public(...), $this->jobs->recent($user->getId()))]);
    }

    #[Route('/jobs/{id}', name: 'catlyn_workspace_api_job', requirements: ['id' => '\d+'], methods: ['GET'])]
    public function show(int $id, Request $request): JsonResponse
    {
        return $this->ok(['job' => $this->public($this->own($id, $this->guard($request)))]);
    }

    #[Route('/jobs/{id}/cancel', name: 'catlyn_workspace_api_job_cancel', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function cancel(int $id, Request $request): JsonResponse
    {
        $job = $this->own($id, $this->guard($request));
        $this->jobs->cancel($job['id']);

        return $this->ok(['job' => $this->public($this->jobs->find($id))]);
    }

    #[Route('/jobs/{id}/download', name: 'catlyn_workspace_api_job_download', requirements: ['id' => '\d+'], methods: ['GET'])]
    public function download(int $id, Request $request): BinaryFileResponse
    {
        $job = $this->own($id, $this->guard($request));
        $path = $job['file'] ? $this->export->path($job['file']) : null;
        if (!$path) {
            throw new NotFoundHttpException('The file is gone; exports are kept for 7 days.');
        }

        return (new BinaryFileResponse($path))->setContentDisposition(ResponseHeaderBag::DISPOSITION_ATTACHMENT, $job['file']);
    }

    private function own(int $id, User $user): array
    {
        $job = $this->jobs->find($id);
        if (!$job || $job['userId'] !== $user->getId()) {
            throw new NotFoundHttpException('Job not found.');
        }

        return $job;
    }

    /** The id list stays on the server; it can be large. */
    private function public(array $job): array
    {
        unset($job['payload']['ids']);

        return $job;
    }
}
