<?php

declare(strict_types=1);

namespace Vezo\CatlynWorkspaceBundle\Config;

/**
 * Stored configuration, or a default derived from the class schema when none
 * is saved. Both pass through the normalizer, so a class change never breaks the grid.
 */
class ClassConfigProvider
{
    public function __construct(
        private ClassConfigRepository $repository,
        private DefaultConfigFactory $defaults,
        private ConfigNormalizer $normalizer,
    ) {
    }

    public function get(array $schema): array
    {
        $stored = $this->repository->find($schema['class']['id']);
        $default = $this->defaults->create($schema);

        $config = $default;
        if ($stored) {
            // sections replace the default as a whole, missing sections keep it
            foreach (['grid', 'filters', 'search', 'detail', 'menu'] as $section) {
                if (isset($stored[$section])) {
                    $config[$section] = $section === 'grid' ? $stored[$section] + $default['grid'] : $stored[$section];
                }
            }
            if (!isset($stored['filters'])) {
                $config['filters'] = $this->defaults->filters($schema, $config['grid']['columns']);
            }
        }

        $config = $this->normalizer->normalize($schema, $config);
        $config['isDefault'] = $stored === null;

        return $config;
    }

    public function save(array $schema, array $config, ?int $userId): array
    {
        unset($config['isDefault']);
        $this->repository->save($schema['class']['id'], $this->normalizer->normalize($schema, $config), $userId);

        return $this->get($schema);
    }

    public function reset(array $schema): array
    {
        $this->repository->delete($schema['class']['id']);

        return $this->get($schema);
    }
}
