<?php

declare(strict_types=1);

namespace Vezo\CatlynWorkspaceBundle\Dashboard;

use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;

/**
 * Backend half of a dashboard widget; the frontend registers a component under the same name.
 * Any service implementing this is picked up automatically.
 */
#[AutoconfigureTag('catlyn_workspace.dashboard_widget')]
interface WidgetInterface
{
    public function name(): string;

    /**
     * Defaults for new instances: size (1-3 grid columns), whether it needs a class,
     * and option defaults. Example: ['size' => 1, 'class' => true, 'options' => ['threshold' => 60]]
     */
    public function describe(): array;

    /** JSON-ready data for one widget instance. */
    public function data(WidgetContext $context): array;
}
