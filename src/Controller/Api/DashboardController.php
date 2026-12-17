<?php

declare(strict_types=1);

namespace Vezo\CatlynWorkspaceBundle\Controller\Api;

use Catlyn\Tool;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\HttpKernel\Exception\UnprocessableEntityHttpException;
use Symfony\Component\Routing\Attribute\Route;
use Vezo\CatlynWorkspaceBundle\Dashboard\DashboardService;
use Vezo\CatlynWorkspaceBundle\Dashboard\WidgetContext;

#[Route('/dashboard')]
class DashboardController extends AbstractApiController
{
    public function __construct(private DashboardService $dashboard)
    {
    }

    #[Route('', name: 'catlyn_workspace_api_dashboard', methods: ['GET'])]
    public function get(Request $request): JsonResponse
    {
        $user = $this->guard($request);

        return $this->ok(['types' => $this->dashboard->available()] + $this->dashboard->layout($user));
    }

    #[Route('', name: 'catlyn_workspace_api_dashboard_save', methods: ['PUT'])]
    public function save(Request $request): JsonResponse
    {
        $user = $this->guard($request);
        $widgets = $this->body($request)['widgets'] ?? null;
        if (!is_array($widgets)) {
            throw new UnprocessableEntityHttpException('Expected "widgets".');
        }

        return $this->ok($this->dashboard->save($user, $widgets));
    }

    #[Route('', name: 'catlyn_workspace_api_dashboard_reset', methods: ['DELETE'])]
    public function reset(Request $request): JsonResponse
    {
        return $this->ok($this->dashboard->reset($this->guard($request)));
    }

    /** Data for one widget instance: ?class=&range=&from=&to=&locale=&channel=&options={json} */
    #[Route('/widgets/{type}', name: 'catlyn_workspace_api_dashboard_widget', methods: ['GET'])]
    public function widget(string $type, Request $request): JsonResponse
    {
        $user = $this->guard($request);
        $widget = $this->dashboard->widget($type) ?? throw new NotFoundHttpException($this->i18n->trans('Unknown widget "%widget%".', ['%widget%' => $type]));

        $class = $request->query->get('class');
        $schema = $class ? $this->schemaFor($class) : null;
        $range = $request->query->get('range', '30d');
        if (!in_array($range, DashboardService::RANGES, true)) {
            throw new UnprocessableEntityHttpException('Unknown range.');
        }
        [$from, $to] = $this->dashboard->range($range, $request->query->get('from'), $request->query->get('to'));
        $options = json_decode($request->query->get('options', '{}'), true);
        $locale = $request->query->get('locale');

        $context = new WidgetContext(
            $schema,
            $from,
            $to,
            is_array($options) ? $options : [],
            $user,
            in_array($locale, Tool::getValidLanguages(), true) ? $locale : (Tool::getValidLanguages()[0] ?? 'en'),
            $request->query->get('channel') ?: null,
        );

        try {
            $data = $widget->data($context);
        } catch (\InvalidArgumentException $e) {
            throw new UnprocessableEntityHttpException($e->getMessage());
        }

        $response = $this->ok($data + ['range' => ['from' => $from, 'to' => $to]]);
        $response->setPrivate();
        $response->setMaxAge(30);

        return $response;
    }
}
