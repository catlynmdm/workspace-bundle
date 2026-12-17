<?php

declare(strict_types=1);

namespace Vezo\CatlynWorkspaceBundle\Controller\Api;

use Catlyn\Model\DataObject\ClassDefinition;
use Catlyn\Model\User;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Routing\Attribute\Route;
use Vezo\CatlynWorkspaceBundle\Detail\ValidationFailed;
use Vezo\CatlynWorkspaceBundle\Report\ReportDefinition;
use Vezo\CatlynWorkspaceBundle\Report\ReportFields;
use Vezo\CatlynWorkspaceBundle\Report\ReportRepository;
use Vezo\CatlynWorkspaceBundle\Report\ReportRunner;
use Vezo\CatlynWorkspaceBundle\Security\Permissions;

/** Reports: saved definitions, their results as JSON or CSV, and the editor's field lists. */
class ReportController extends AbstractApiController
{
    public function __construct(private ReportRepository $reports, private ReportRunner $runner)
    {
    }

    #[Route('/reports', name: 'catlyn_workspace_api_reports', methods: ['GET'])]
    public function list(Request $request): JsonResponse
    {
        $user = $this->reader($request);
        $reports = array_values(array_filter($this->reports->all(), static fn (array $r) => ClassDefinition::getByName($r['class']) !== null));

        return $this->ok([
            'reports' => array_map(static fn (array $r) => array_intersect_key($r, array_flip(['id', 'name', 'group', 'description', 'class', 'type', 'chart'])), $reports),
            'canManage' => $user->isAllowed(Permissions::MANAGE_REPORTS),
        ]);
    }

    #[Route('/reports/fields', name: 'catlyn_workspace_api_report_fields', methods: ['GET'])]
    public function fields(Request $request): JsonResponse
    {
        $this->manager($request);
        $classes = [];
        foreach ((new ClassDefinition\Listing())->load() as $class) {
            $classes[] = ['name' => (string) $class->getName(), 'title' => (string) ($class->getTitle() ?: $class->getName()), 'fields' => ReportFields::public($class)];
        }
        usort($classes, static fn (array $a, array $b) => strcasecmp($a['title'], $b['title']));

        return $this->ok(['classes' => $classes]);
    }

    #[Route('/reports/{id}', name: 'catlyn_workspace_api_report_get', methods: ['GET'], requirements: ['id' => '[a-z0-9-]+'])]
    public function get(string $id, Request $request): JsonResponse
    {
        $this->reader($request);

        return $this->ok(['report' => $this->find($id)]);
    }

    #[Route('/reports/{id}/data', name: 'catlyn_workspace_api_report_data', methods: ['GET'], requirements: ['id' => '[a-z0-9-]+'])]
    public function data(string $id, Request $request): JsonResponse
    {
        $this->reader($request);
        $report = $this->find($id);

        return $this->ok(['report' => $report, 'result' => $this->runner->run($report, $this->classOf($report), (string) $request->query->get('locale', ''))]);
    }

    /** Runs a definition without saving it, for the editor's preview. */
    #[Route('/reports/preview', name: 'catlyn_workspace_api_report_preview', methods: ['POST'])]
    public function preview(Request $request): JsonResponse
    {
        $this->manager($request);
        try {
            $report = ReportDefinition::normalize($this->body($request), ClassDefinition::getByName(...));
        } catch (ValidationFailed $e) {
            return $this->ok(['message' => $e->getMessage(), 'errors' => $e->errors], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        return $this->ok(['result' => $this->runner->run($report, $this->classOf($report), (string) $request->query->get('locale', ''))]);
    }

    #[Route('/reports/{id}/export.csv', name: 'catlyn_workspace_api_report_export', methods: ['GET'], requirements: ['id' => '[a-z0-9-]+'])]
    public function export(string $id, Request $request): Response
    {
        $this->reader($request);
        $report = $this->find($id);
        if ($report['type'] === 'list') {
            $report['limit'] = 10000;
        }
        $result = $this->runner->run($report, $this->classOf($report), (string) $request->query->get('locale', ''));

        $response = new StreamedResponse(static function () use ($result) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF"); // so spreadsheet apps read UTF-8
            // a leading =, +, - or @ would run as a formula in a spreadsheet
            $safe = static fn (mixed $v) => is_string($v) && preg_match('/^[=+\-@\t\r]/', $v) ? "'" . $v : (is_bool($v) ? ($v ? 'yes' : 'no') : $v);
            if ($result['type'] === 'list') {
                fputcsv($out, ['id', 'key', ...array_column($result['columns'], 'title')], ',', '"', '');
                foreach ($result['rows'] as $row) {
                    fputcsv($out, array_map($safe, [$row['id'], $row['key'], ...array_values($row['cells'])]), ',', '"', '');
                }
            } else {
                fputcsv($out, [$result['field']['title'], $result['metric']['fn'] === 'count' ? 'count' : $result['metric']['fn'] . ' ' . $result['metric']['field']['title']], ',', '"', '');
                foreach ($result['rows'] as $row) {
                    fputcsv($out, array_map($safe, [$row['label'] ?? '', $row['value']]), ',', '"', '');
                }
            }
            fclose($out);
        });
        $response->headers->set('Content-Type', 'text/csv; charset=UTF-8');
        $response->headers->set('Content-Disposition', $response->headers->makeDisposition('attachment', $report['id'] . '.csv'));

        return $response;
    }

    #[Route('/reports', name: 'catlyn_workspace_api_report_create', methods: ['POST'])]
    public function create(Request $request): JsonResponse
    {
        $user = $this->manager($request);
        $data = $this->body($request);
        unset($data['id']);

        return $this->store($data, $user, Response::HTTP_CREATED);
    }

    #[Route('/reports/{id}', name: 'catlyn_workspace_api_report_update', methods: ['PUT'], requirements: ['id' => '[a-z0-9-]+'])]
    public function update(string $id, Request $request): JsonResponse
    {
        $user = $this->manager($request);
        $this->find($id);

        return $this->store(['id' => $id] + $this->body($request), $user);
    }

    #[Route('/reports/{id}', name: 'catlyn_workspace_api_report_delete', methods: ['DELETE'], requirements: ['id' => '[a-z0-9-]+'])]
    public function delete(string $id, Request $request): JsonResponse
    {
        $this->manager($request);
        $this->find($id);
        $this->reports->delete($id);

        return $this->ok(['deleted' => $id]);
    }

    private function store(array $data, User $user, int $status = Response::HTTP_OK): JsonResponse
    {
        try {
            $report = ReportDefinition::normalize($data, ClassDefinition::getByName(...));
        } catch (ValidationFailed $e) {
            return $this->ok(['message' => $e->getMessage(), 'errors' => $e->errors], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        return $this->ok(['report' => $this->reports->save($report, $user->getId())], $status);
    }

    private function find(string $id): array
    {
        $report = $this->reports->find($id);
        if (!$report) {
            throw new NotFoundHttpException('Report not found.');
        }

        return $report;
    }

    private function classOf(array $report): ClassDefinition
    {
        $class = ClassDefinition::getByName($report['class']);
        if (!$class) {
            throw new NotFoundHttpException($this->i18n->trans('The class "%class%" of this report no longer exists.', ['%class%' => (string) $report['class']]));
        }

        return $class;
    }

    private function reader(Request $request): User
    {
        $user = $this->guard($request);
        if (!$user->isAllowed(Permissions::REPORTS) && !$user->isAllowed(Permissions::MANAGE_REPORTS)) {
            throw new AccessDeniedHttpException($this->i18n->trans('Missing permission "%permission%".', ['%permission%' => Permissions::REPORTS]));
        }

        return $user;
    }

    private function manager(Request $request): User
    {
        return $this->guard($request, Permissions::MANAGE_REPORTS);
    }
}
