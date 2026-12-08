<?php

declare(strict_types=1);

namespace Vezo\CatlynWorkspaceBundle\Job;

/** Routed to the transport in catlyn_workspace.jobs_transport; handled right away when none is set. */
final class RunJobMessage
{
    public function __construct(public readonly int $jobId)
    {
    }
}
