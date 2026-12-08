<?php

declare(strict_types=1);

namespace Vezo\CatlynWorkspaceBundle\FieldType\Type;

use Catlyn\Model\DataObject\ClassDefinition\Data;
use Catlyn\Model\DataObject\ClassDefinition\Helper\OptionsProviderResolver;

final class OptionsHelper
{
    /** @return list<array{value: string, label: string}> */
    public static function options(Data $definition): array
    {
        $options = method_exists($definition, 'getOptions') ? ($definition->getOptions() ?? []) : [];

        if (method_exists($definition, 'getOptionsProviderClass') && $definition->getOptionsProviderClass()) {
            try {
                $provider = OptionsProviderResolver::resolveProvider(
                    $definition->getOptionsProviderClass(),
                    $definition instanceof Data\Multiselect ? OptionsProviderResolver::MODE_MULTISELECT : OptionsProviderResolver::MODE_SELECT
                );
                if ($provider) {
                    $options = $provider->getOptions(['fieldname' => $definition->getName()], $definition);
                }
            } catch (\Throwable) {
                // dynamic providers often need an object; leave the static list
            }
        }

        return array_values(array_map(
            static fn (array $o) => ['value' => (string) $o['value'], 'label' => (string) ($o['key'] ?? $o['value'])],
            array_filter($options, 'is_array')
        ));
    }
}
