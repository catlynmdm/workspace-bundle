<?php

declare(strict_types=1);

namespace Vezo\CatlynWorkspaceBundle\EventSubscriber;

use Catlyn\Event\DataObjectEvents;
use Catlyn\Event\Model\DataObjectEvent;
use Catlyn\Model\DataObject\Concrete;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Vezo\CatlynWorkspaceBundle\Completeness\CompletenessStore;

/** Keeps the stored scores current, whichever UI or import saved the object. */
class CompletenessSubscriber implements EventSubscriberInterface
{
    public function __construct(private CompletenessStore $store)
    {
    }

    public static function getSubscribedEvents(): array
    {
        return [
            DataObjectEvents::POST_ADD => 'onSave',
            DataObjectEvents::POST_UPDATE => 'onSave',
            DataObjectEvents::POST_DELETE => 'onDelete',
        ];
    }

    public function onSave(DataObjectEvent $event): void
    {
        $object = $event->getObject();
        // version-only saves and autosaves don't change the live data
        $args = $event->getArguments();
        if (!$object instanceof Concrete || !empty($args['saveVersionOnly']) || !empty($args['isAutoSave'])) {
            return;
        }
        $this->store->update($object);
    }

    public function onDelete(DataObjectEvent $event): void
    {
        $this->store->remove((int) $event->getObject()->getId());
    }
}
