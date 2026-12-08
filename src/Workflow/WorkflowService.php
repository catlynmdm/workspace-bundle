<?php

declare(strict_types=1);

namespace Vezo\CatlynWorkspaceBundle\Workflow;

use Catlyn\Model\DataObject\Concrete;
use Catlyn\Model\User;
use Catlyn\Workflow\EventSubscriber\NotesSubscriber;
use Catlyn\Workflow\Manager;
use Catlyn\Workflow\Transition;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\ParameterType;
use Symfony\Component\Workflow\WorkflowInterface;

/**
 * The Pimcore workflows that apply to an object: places in config order with
 * their configured label and colours, and the transitions open right now.
 */
class WorkflowService
{
    public function __construct(private Manager $manager, private Connection $db)
    {
    }

    public function describe(Concrete $object, bool $canChange): array
    {
        $out = [];
        foreach ($this->manager->getAllWorkflowsForSubject($object) as $workflow) {
            $this->manager->ensureInitialPlace($workflow->getName(), $object);
            $marking = $workflow->getMarking($object);
            $places = [];
            foreach ($this->manager->getPlaceConfigsByWorkflowName($workflow->getName()) as $config) {
                $places[] = [
                    'place' => $config->getPlace(),
                    'label' => $config->getLabel() ?: $config->getPlace(),
                    'title' => $config->getTitle() ?: null,
                    'color' => $config->getColor() ?: null,
                    'active' => $marking->has($config->getPlace()),
                ];
            }
            // places without config still count when they are marked
            foreach (array_keys($marking->getPlaces()) as $place) {
                if (!in_array($place, array_column($places, 'place'), true)) {
                    $places[] = ['place' => $place, 'label' => $place, 'title' => null, 'color' => null, 'active' => true];
                }
            }

            $transitions = [];
            if ($canChange) {
                foreach ($workflow->getEnabledTransitions($object) as $transition) {
                    $transitions[] = [
                        'name' => $transition->getName(),
                        'label' => $transition instanceof Transition ? $transition->getLabel() : $transition->getName(),
                        'to' => array_values($transition->getTos()),
                        'commentRequired' => $transition instanceof Transition && $transition->getNotesCommentRequired(),
                        'commentEnabled' => $transition instanceof Transition && ($transition->getOptions()['notes']['commentEnabled'] ?? false),
                    ];
                }
            }

            $config = $this->manager->getWorkflowConfig($workflow->getName());
            $out[] = [
                'name' => $workflow->getName(),
                'label' => $config->getLabel() ?: $workflow->getName(),
                'places' => $places,
                'transitions' => $transitions,
                'note' => $this->lastNote($object, $workflow),
            ];
        }

        return $out;
    }

    /** The latest comment left on one of the workflow's transitions, e.g. the reviewer's note. */
    private function lastNote(Concrete $object, WorkflowInterface $workflow): ?array
    {
        $types = $titles = [];
        foreach ($workflow->getDefinition()->getTransitions() as $transition) {
            if ($transition instanceof Transition) {
                $types[] = $transition->getNotesType();
                $titles[] = $transition->getNotesTitle();
            }
        }
        if (!$types || !$object->getId()) {
            return null;
        }
        $rows = $this->db->fetchAllAssociative(
            "SELECT title, description, `user`, `date` FROM notes WHERE cid = ? AND ctype = 'object' AND description <> '' AND type IN (?) ORDER BY `date` DESC, id DESC LIMIT 10",
            [$object->getId(), array_values(array_unique($types))],
            [ParameterType::INTEGER, ArrayParameterType::STRING]
        );
        foreach ($rows as $row) {
            if (in_array($row['title'], $titles, true)) {
                $user = $row['user'] ? User::getById((int) $row['user']) : null;

                return [
                    'text' => (string) $row['description'],
                    'title' => (string) $row['title'],
                    'user' => $user ? (trim($user->getFirstname() . ' ' . $user->getLastname()) ?: $user->getName()) : null,
                    'date' => (int) $row['date'],
                ];
            }
        }

        return null;
    }

    /**
     * @throws \InvalidArgumentException when the transition is not open
     * @throws \Catlyn\Model\Element\ValidationException when saving the object fails validation
     */
    public function apply(Concrete $object, string $workflowName, string $transition, string $note): void
    {
        $workflow = $this->manager->getWorkflowIfExists($object, $workflowName);
        if (!$workflow instanceof WorkflowInterface || !$workflow->can($object, $transition)) {
            throw new \InvalidArgumentException('This transition is not available.');
        }
        $definition = $this->manager->getTransitionByName($workflowName, $transition);
        if ($definition instanceof Transition && $definition->getNotesCommentRequired() && trim($note) === '') {
            throw new \InvalidArgumentException('A comment is required for this transition.');
        }

        $this->manager->applyWithAdditionalData($workflow, $object, $transition, [
            NotesSubscriber::ADDITIONAL_DATA_NOTES_COMMENT => $note,
        ], true);
    }

    /** Workflows of a class with all their transitions, for bulk actions on the list. */
    public function forClass(string $className): array
    {
        $fqcn = 'Catlyn\\Model\\DataObject\\' . ucfirst($className);
        if (!class_exists($fqcn)) {
            return [];
        }
        $out = [];
        foreach ($this->manager->getAllWorkflowsForSubject(new $fqcn()) as $workflow) {
            $transitions = [];
            foreach ($workflow->getDefinition()->getTransitions() as $transition) {
                $transitions[$transition->getName()] ??= [
                    'name' => $transition->getName(),
                    'label' => $transition instanceof Transition ? $transition->getLabel() : $transition->getName(),
                    'commentRequired' => $transition instanceof Transition && $transition->getNotesCommentRequired(),
                ];
            }
            $configs = [];
            foreach ($this->manager->getPlaceConfigsByWorkflowName($workflow->getName()) as $config) {
                $configs[$config->getPlace()] = $config;
            }
            $places = [];
            foreach ($workflow->getDefinition()->getPlaces() as $place) {
                $config = $configs[$place] ?? null;
                $places[] = ['place' => $place, 'label' => $config?->getLabel() ?: $place, 'color' => $config?->getColor() ?: null];
            }
            $out[] = [
                'name' => $workflow->getName(),
                'label' => $this->manager->getWorkflowConfig($workflow->getName())->getLabel() ?: $workflow->getName(),
                'places' => $places,
                'initial' => array_values($workflow->getDefinition()->getInitialPlaces()),
                'transitions' => array_values($transitions),
            ];
        }

        return $out;
    }
}
