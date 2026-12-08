<?php

declare(strict_types=1);

namespace Vezo\CatlynWorkspaceBundle\Event;

use Symfony\Contracts\EventDispatcher\Event;
use Vezo\CatlynWorkspaceBundle\Detail\DetailContext;

/**
 * Lets other bundles add to or change what the detail and edit pages receive,
 * e.g. extra header actions under "extensions".
 */
final class DetailPayloadEvent extends Event
{
    public const NAME = 'catlyn_workspace.detail.payload';

    public function __construct(public readonly DetailContext $context, public array $payload)
    {
    }
}
