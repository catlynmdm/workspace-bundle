<?php

declare(strict_types=1);

namespace Vezo\CatlynWorkspaceBundle\ClassEditor;

use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * The icon the classic class editor shows for each field and layout type,
 * read from its stylesheet (.catlyn_icon_<type>), so both editors look alike.
 */
final class TypeIcons
{
    private const STYLESHEET = '/bundles/catlynadmin/css/icons.css';

    /** @var array<string, string>|null css class => image path */
    private ?array $map = null;

    public function __construct(#[Autowire('%kernel.project_dir%')] private string $projectDir)
    {
    }

    public function for(string $type): ?string
    {
        return $this->map()['catlyn_icon_' . $type] ?? null;
    }

    /** @return array<string, string> */
    private function map(): array
    {
        if ($this->map !== null) {
            return $this->map;
        }
        $this->map = [];
        $css = @file_get_contents($this->projectDir . '/public' . self::STYLESHEET);
        if ($css === false) {
            return $this->map;
        }
        preg_match_all('/([^{}]+)\{([^}]*)\}/', $css, $rules, PREG_SET_ORDER);
        foreach ($rules as [, $selectors, $body]) {
            if (!preg_match('/url\(\s*["\']?([^)"\']+)["\']?\s*\)/', $body, $url)) {
                continue;
            }
            foreach (explode(',', $selectors) as $selector) {
                if (preg_match('/^\s*\.(catlyn_icon_\w+)\s*$/', $selector, $m)) {
                    $this->map[$m[1]] ??= $url[1];
                }
            }
        }

        return $this->map;
    }
}
