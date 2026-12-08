<?php

declare(strict_types=1);

namespace Vezo\CatlynWorkspaceBundle\Completeness;

use Catlyn\Model\DataObject\ClassDefinition;
use Catlyn\Model\DataObject\Concrete;
use Catlyn\Model\DataObject\Localizedfield;

/**
 * Scores one object for every channel and locale that has a rule. Emptiness is
 * Pimcore's own isEmpty() of the data type; language fallbacks don't count.
 */
class CompletenessCalculator
{
    public function __construct(
        private ChannelRepository $channels,
        private RuleRepository $rules,
    ) {
    }

    /** @return list<array{channel: string, locale: string, score: int, missing: list<string>}> */
    public function calculate(Concrete $object): array
    {
        $class = $object->getClass();
        if (!$this->rules->forClass($class->getId())) {
            return [];
        }

        $fallback = Localizedfield::getGetFallbackValues();
        Localizedfield::setGetFallbackValues(false);
        try {
            $out = [];
            foreach ($this->channels->all() as $channel) {
                foreach ($channel['activeLocales'] as $locale) {
                    $rule = $this->rules->find($class->getId(), $channel['code'], $locale);
                    if ($rule && $rule['fields']) {
                        $out[] = ['channel' => $channel['code'], 'locale' => $locale] + $this->score($object, $class, $rule['fields'], $locale);
                    }
                }
            }

            return $out;
        } finally {
            Localizedfield::setGetFallbackValues($fallback);
        }
    }

    private function score(Concrete $object, ClassDefinition $class, array $fields, string $locale): array
    {
        $total = 0;
        $filled = 0;
        $missing = [];
        foreach ($fields as $rule) {
            [$definition, $localized] = $this->definition($class, $rule['field']);
            if (!$definition) {
                continue;
            }
            $weight = max(1, (int) ($rule['weight'] ?? 1));
            $total += $weight;
            $value = $localized ? $object->get($rule['field'], $locale) : $object->get($rule['field']);
            if ($definition->isEmpty($value)) {
                $missing[] = $rule['field'];
            } else {
                $filled += $weight;
            }
        }

        return ['score' => $total ? (int) floor($filled * 100 / $total) : 100, 'missing' => $missing];
    }

    /** @return array{0: ?ClassDefinition\Data, 1: bool} */
    private function definition(ClassDefinition $class, string $field): array
    {
        $localized = $class->getFieldDefinition('localizedfields');
        if ($localized instanceof ClassDefinition\Data\Localizedfields && $localized->getFieldDefinition($field)) {
            return [$localized->getFieldDefinition($field), true];
        }

        return [$class->getFieldDefinition($field), false];
    }
}
