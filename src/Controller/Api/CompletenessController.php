<?php

declare(strict_types=1);

namespace Vezo\CatlynWorkspaceBundle\Controller\Api;

use Catlyn\Model\DataObject;
use Catlyn\Model\DataObject\ClassDefinition;
use Catlyn\Tool;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\Routing\Attribute\Route;
use Vezo\CatlynWorkspaceBundle\Completeness\ChannelRepository;
use Vezo\CatlynWorkspaceBundle\Completeness\CompletenessStore;
use Vezo\CatlynWorkspaceBundle\Completeness\RuleRepository;
use Vezo\CatlynWorkspaceBundle\Security\Permissions;

/**
 * Channels, completeness rules per class and the scores of one object.
 */
class CompletenessController extends AbstractApiController
{
    /** Above this many objects a rule change asks for the console command instead. */
    private const INLINE_REBUILD_LIMIT = 3000;

    public function __construct(
        private ChannelRepository $channels,
        private RuleRepository $rules,
        private CompletenessStore $store,
    ) {
    }

    #[Route('/channels', name: 'catlyn_workspace_api_channels', methods: ['GET'])]
    public function channels(Request $request): JsonResponse
    {
        $this->guard($request);

        return $this->ok(['channels' => $this->channels->all()]);
    }

    /** Body: {channels: [{code, name, icon?, locales[]}]}, replaces the list. */
    #[Route('/channels', name: 'catlyn_workspace_api_channels_save', methods: ['PUT'])]
    public function saveChannels(Request $request): JsonResponse
    {
        $this->guard($request, Permissions::CONFIGURE);
        $valid = Tool::getValidLanguages();
        $out = [];
        foreach ((array) ($this->body($request)['channels'] ?? []) as $c) {
            $code = strtolower(trim((string) ($c['code'] ?? '')));
            $name = trim((string) ($c['name'] ?? ''));
            if (!preg_match('/^[a-z0-9_-]{1,50}$/', $code) || $name === '' || isset($out[$code])) {
                throw new BadRequestHttpException(sprintf('Invalid or duplicate channel code "%s".', $code));
            }
            $out[$code] = [
                'code' => $code,
                'name' => mb_substr($name, 0, 100),
                'icon' => isset($c['icon']) && $c['icon'] !== '' ? mb_substr((string) $c['icon'], 0, 255) : null,
                'locales' => array_values(array_intersect((array) ($c['locales'] ?? []), $valid)),
            ];
        }
        if (!$out) {
            throw new BadRequestHttpException('At least one channel is needed.');
        }
        $this->channels->replace(array_values($out));

        return $this->ok(['channels' => $this->channels->all()]);
    }

    #[Route('/classes/{class}/completeness', name: 'catlyn_workspace_api_completeness_rules', methods: ['GET'])]
    public function rules(string $class, Request $request): JsonResponse
    {
        $this->guard($request);
        $schema = $this->schemaFor($class);

        return $this->ok(['rules' => $this->rules->forClass($schema['class']['id']), 'channels' => $this->channels->all()]);
    }

    /** Body: {rules: [{channel, locale ("*" or a locale), fields: [{field, weight}]}]}. */
    #[Route('/classes/{class}/completeness', name: 'catlyn_workspace_api_completeness_rules_save', methods: ['PUT'])]
    public function saveRules(string $class, Request $request): JsonResponse
    {
        $this->guard($request, Permissions::CONFIGURE);
        $schema = $this->schemaFor($class);
        $locales = [RuleRepository::ALL_LOCALES, ...Tool::getValidLanguages()];

        $rules = [];
        foreach ((array) ($this->body($request)['rules'] ?? []) as $rule) {
            $channel = (string) ($rule['channel'] ?? '');
            $locale = (string) ($rule['locale'] ?? RuleRepository::ALL_LOCALES);
            if (!$this->channels->get($channel) || !in_array($locale, $locales, true)) {
                throw new BadRequestHttpException(sprintf('Unknown channel or locale "%s / %s".', $channel, $locale));
            }
            $fields = [];
            foreach ((array) ($rule['fields'] ?? []) as $f) {
                $name = (string) ($f['field'] ?? '');
                if (!isset($schema['fields'][$name]) || isset($fields[$name])) {
                    continue;
                }
                $fields[$name] = ['field' => $name, 'weight' => max(1, min(10, (int) ($f['weight'] ?? 1)))];
            }
            $rules[$channel . '|' . $locale] = ['channel' => $channel, 'locale' => $locale, 'fields' => array_values($fields)];
        }
        $this->rules->replace($schema['class']['id'], array_values($rules));

        $definition = ClassDefinition::getById($schema['class']['id']);
        $count = $this->store->count($definition);
        $rebuilt = $count <= self::INLINE_REBUILD_LIMIT ? $this->store->rebuild($definition) : null;

        return $this->ok([
            'rules' => $this->rules->forClass($schema['class']['id']),
            'channels' => $this->channels->all(),
            'rebuilt' => $rebuilt,
            'pending' => $rebuilt === null ? $count : 0,
        ]);
    }

    /** All channel × locale scores the user may see, with the missing fields. */
    #[Route('/objects/{id}/completeness', name: 'catlyn_workspace_api_object_completeness', requirements: ['id' => '\d+'], methods: ['GET'])]
    public function object(int $id, Request $request): JsonResponse
    {
        $user = $this->guard($request);
        $object = $this->load($id, $user);
        $scores = $this->store->forObject($id);
        if (!$scores && $this->rules->forClass($object->getClassId())) {
            $scores = $this->store->update($object);
        }

        $langs = DataObject\Service::getLanguagePermissions($object, $user, 'lView');
        $scores = array_values(array_filter($scores, static fn ($s) => $langs === null || isset($langs[$s['locale']])));

        return $this->ok(['channels' => $this->channels->all(), 'scores' => $scores, 'hasRules' => (bool) $this->rules->forClass($object->getClassId())]);
    }
}
