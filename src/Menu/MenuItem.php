<?php

declare(strict_types=1);

namespace Vezo\CatlynWorkspaceBundle\Menu;

/**
 * One entry of the sidebar. `label` is a UI message key or plain text; `icon` is the name
 * of a built-in icon or an image URL; `path` is inside the workspace, `href` goes anywhere.
 * `tag` marks an entry the UI labels, e.g. "demo" for an app that is only shown, not usable.
 * `group` folds entries of one section under a heading, like the class groups of the classic admin.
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
        public readonly ?string $tag = null,
        public readonly ?string $group = null,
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
            'tag' => $this->tag,
            'group' => $this->group,
        ], static fn ($v) => $v !== null);
    }
}
