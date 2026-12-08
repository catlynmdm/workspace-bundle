<?php

declare(strict_types=1);

namespace Vezo\CatlynWorkspaceBundle\EventSubscriber;

use Catlyn\Event\DataObjectClassDefinitionEvents;
use Catlyn\Event\FieldcollectionDefinitionEvents;
use Catlyn\Event\ObjectbrickDefinitionEvents;
use Catlyn\Model\DataObject\ClassDefinition;
use Catlyn\Event\Model\DataObject\ClassDefinitionEvent;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Vezo\CatlynWorkspaceBundle\Schema\SchemaProvider;

class ClassDefinitionSubscriber implements EventSubscriberInterface
{
    public function __construct(private SchemaProvider $schemas)
    {
    }

    public static function getSubscribedEvents(): array
    {
        return [
            DataObjectClassDefinitionEvents::POST_ADD => 'invalidate',
            DataObjectClassDefinitionEvents::POST_UPDATE => 'invalidate',
            DataObjectClassDefinitionEvents::POST_DELETE => 'invalidate',
            // class schemas embed brick and collection fields
            ObjectbrickDefinitionEvents::POST_ADD => 'invalidateAll',
            ObjectbrickDefinitionEvents::POST_UPDATE => 'invalidateAll',
            ObjectbrickDefinitionEvents::POST_DELETE => 'invalidateAll',
            FieldcollectionDefinitionEvents::POST_ADD => 'invalidateAll',
            FieldcollectionDefinitionEvents::POST_UPDATE => 'invalidateAll',
            FieldcollectionDefinitionEvents::POST_DELETE => 'invalidateAll',
        ];
    }

    public function invalidate(ClassDefinitionEvent $event): void
    {
        $this->schemas->invalidate($event->getClassDefinition()->getId());
    }

    public function invalidateAll(): void
    {
        foreach ((new ClassDefinition\Listing())->load() as $class) {
            $this->schemas->invalidate($class->getId());
        }
    }
}
