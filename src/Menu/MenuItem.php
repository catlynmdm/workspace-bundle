<?php

declare(strict_types=1);

namespace Vezo\CatlynWorkspaceBundle\Menu;

/**
 * One entry of the sidebar. `label` is a UI message key or plain text; `icon` is the name
 * of a built-in icon or an image URL; `path` is inside the workspace, `href` goes anywhere.
 */
final class MenuItem
{
    public function __construct(
        public readonly string $id,
        public readonly string $section,
        public readonly string $label,
        public readonly ?string $path = null,
        public readonly ?string $href = null,
        public readonly ?string $icon = null,
        public readonly ?string $permission = null,
        public readonly int $order = 100,
        public readonly ?int $count = null,
    ) {
    }

    public function toArray(): array
    {
        return array_filter([
            'id' => $this->id,
            'label' => $this->label,
            'path' => $this->path,
            'href' => $this->href,
            'icon' => $this->icon,
            'count' => $this->count,
        ], static fn ($v) => $v !== null);
    }
}
