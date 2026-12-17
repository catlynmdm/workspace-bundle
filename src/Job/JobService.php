<?php

declare(strict_types=1);

namespace Vezo\CatlynWorkspaceBundle\Job;

use Catlyn\Model\User;
use Symfony\Component\DependencyInjection\Attribute\TaggedIterator;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\Messenger\MessageBusInterface;
use Vezo\CatlynWorkspaceBundle\Config\ClassConfigProvider;
use Vezo\CatlynWorkspaceBundle\Query\ListingRequest;
use Vezo\CatlynWorkspaceBundle\Query\ProductSearchInterface;
use Vezo\CatlynWorkspaceBundle\I18n\UiTranslator;

/**
 * Starts jobs: freezes the selection into a list of ids, so later edits to the
 * filters or the data don't change what the job works on.
 */
class JobService
{
    public const MAX_OBJECTS = 50000;

    /** @var array<string, JobTypeInterface> */
    private array $types = [];

    public function __construct(
        #[TaggedIterator('catlyn_workspace.job_type')] iterable $types,
        private JobRepository $jobs,
        private ClassConfigProvider $configs,
        private ProductSearchInterface $search,
        private MessageBusInterface $bus,
        private UiTranslator $i18n,
    ) {
        foreach ($types as $type) {
            $this->types[$type->name()] = $type;
        }
    }

    public function type(string $name): JobTypeInterface
    {
        return $this->types[$name] ?? throw new \InvalidArgumentException($this->i18n->trans('Unknown job type "%type%".', ['%type%' => $name]));
    }

    /**
     * $selection: {ids: int[]} or {all: true, filters, q, locale, channel, sort}.
     */
    public function start(string $typeName, array $schema, array $selection, array $options, User $user): array
    {
        $type = $this->type($typeName);
        if (!$user->isAdmin() && !$user->isAllowed($type->permission())) {
            throw new AccessDeniedHttpException($this->i18n->trans('Missing permission "%permission%".', ['%permission%' => $type->permission()]));
        }
        $options = $type->validate($schema, $options, $user);

        $config = $this->configs->get($schema);
        $request = new ListingRequest(
            sortField: isset($selection['sort']) ? ltrim((string) $selection['sort'], '-') : null,
            sortDirection: str_starts_with((string) ($selection['sort'] ?? ''), '-') ? 'desc' : 'asc',
            locale: $selection['locale'] ?? null,
            filters: is_array($selection['filters'] ?? null) ? $selection['filters'] : [],
            query: isset($selection['q']) ? (string) $selection['q'] : null,
            channel: $selection['channel'] ?? null,
            ids: empty($selection['all']) ? array_values(array_map('intval', (array) ($selection['ids'] ?? []))) : null,
            userId: $user->getId(),
        );
        $ids = $this->search->ids($schema, $config, $request, self::MAX_OBJECTS + 1);
        if (!$ids) {
            throw new \InvalidArgumentException('Nothing selected.');
        }
        if (count($ids) > self::MAX_OBJECTS) {
            throw new \InvalidArgumentException($this->i18n->trans('At most %max% objects per job.', ['%max%' => self::MAX_OBJECTS]));
        }

        $id = $this->jobs->create($typeName, $user->getId(), $schema['class']['id'], $schema['class']['title'], count($ids), [
            'className' => $schema['class']['name'],
            'ids' => $ids,
            'options' => $options,
            'locale' => $request->locale,
            'channel' => $request->channel,
        ]);
        $this->bus->dispatch(new RunJobMessage($id));

        return $this->jobs->find($id);
    }

    /**
     * A job that works on ids of its own kind (assets, say) rather than on objects of a class.
     *
     * @param list<int> $ids
     */
    public function startOnIds(string $typeName, array $ids, array $options, User $user, string $label): array
    {
        $type = $this->type($typeName);
        if (!$user->isAdmin() && !$user->isAllowed($type->permission())) {
            throw new AccessDeniedHttpException($this->i18n->trans('Missing permission "%permission%".', ['%permission%' => $type->permission()]));
        }
        $options = $type->validate([], ['ids' => $ids] + $options, $user);
        $ids = $options['ids'];
        unset($options['ids']);
        if (!$ids) {
            throw new \InvalidArgumentException('Nothing selected.');
        }

        $id = $this->jobs->create($typeName, $user->getId(), null, $label, count($ids), ['ids' => $ids, 'options' => $options]);
        $this->bus->dispatch(new RunJobMessage($id));

        return $this->jobs->find($id);
    }
}
