<?php

declare(strict_types=1);

namespace Vezo\CatlynWorkspaceBundle\Controller\Api;

use Catlyn\Model\DataObject\ClassDefinition;
use Catlyn\Model\DataObject;
use InvalidArgumentException;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\Routing\Attribute\Route;
use Vezo\CatlynWorkspaceBundle\Completeness\ChannelRepository;
use Vezo\CatlynWorkspaceBundle\Completeness\CompletenessInput;
use Vezo\CatlynWorkspaceBundle\Completeness\CompletenessStore;
use Vezo\CatlynWorkspaceBundle\Completeness\RuleRepository;
use Vezo\CatlynWorkspaceBundle\Config\ConfigTransfer;
use Vezo\CatlynWorkspaceBundle\I18n\DataModelLabels;
use Vezo\CatlynWorkspaceBundle\Security\Permissions;

/**
 * Channels, completeness rules per class and the scores of one object.
 */
class CompletenessController extends AbstractApiController
{
    public function __construct(
        private ChannelRepository $channels,
        private RuleRepository $rules,
        private CompletenessStore $store,
        private ?DataModelLabels $labels = null,
    ) {
    }

    #[Route('/channels', name: 'catlyn_workspace_api_channels', methods: ['GET'])]
    public function channels(Request $request): JsonResponse
    {
        $this->guard($request);

        return $this->ok(['channels' => $this->labelled()]);
    }

    /** The channels, each with its name in the interface language as "label"; "name" stays as saved. */
    private function labelled(): array
    {
        return array_map(fn (array $c) => $c + ['label' => $this->labels ? $this->labels->label($c['name']) : $c['name']], $this->channels->all());
    }

    /** Body: {channels: [{code, name, icon?, locales[]}]}, replaces the list. */
    #[Route('/channels', name: 'catlyn_workspace_api_channels_save', methods: ['PUT'])]
    public function saveChannels(Request $request): JsonResponse
    {
        $this->guard($request, Permissions::CONFIGURE);
        try {
            $out = CompletenessInput::channels((array) ($this->body($request)['channels'] ?? []), $this->i18n);
        } catch (InvalidArgumentException $e) {
            throw new BadRequestHttpException($e->getMessage());
        }
        $this->channels->replace($out);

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
        try {
            $rules = CompletenessInput::rules($schema, (array) ($this->body($request)['rules'] ?? []), array_column($this->channels->all(), 'code'), $this->i18n);
        } catch (InvalidArgumentException $e) {
            throw new BadRequestHttpException($e->getMessage());
        }
        $this->rules->replace($schema['class']['id'], $rules);

        $definition = ClassDefinition::getById($schema['class']['id']);
        $count = $this->store->count($definition);
        $rebuilt = $count <= ConfigTransfer::INLINE_REBUILD_LIMIT ? $this->store->rebuild($definition) : null;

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

        return $this->ok(['channels' => $this->labelled(), 'scores' => $scores, 'hasRules' => (bool) $this->rules->forClass($object->getClassId())]);
    }
}
