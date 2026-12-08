<?php

declare(strict_types=1);

namespace Vezo\CatlynWorkspaceBundle\Job;

use Catlyn\Model\User;
use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;

/**
 * One kind of background job (bulk edit, export...). Register your own by
 * implementing this interface; the runner finds it by name().
 */
#[AutoconfigureTag('catlyn_workspace.job_type')]
interface JobTypeInterface
{
    public function name(): string;

    /** Bundle permission the user needs to start it, besides object permissions. */
    public function permission(): string;

    /** Checks and normalizes the options sent by the UI; throws \InvalidArgumentException. */
    public function validate(array $schema, array $options, User $user): array;

    /** Runs the whole job; report progress through $ctx and stop when $ctx->cancelled(). */
    public function run(JobContext $ctx): void;
}
