<?php

declare(strict_types=1);

namespace Vezo\CatlynWorkspaceBundle\EventSubscriber;

use Catlyn\Event\DataObjectEvents;
use Catlyn\Event\Model\DataObjectEvent;
use Catlyn\Model\DataObject\Concrete;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Exception\TableNotFoundException;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpFoundation\RequestStack;

/**
 * Remembers where each object was created (this workspace, the classic admin, an API call
 * or a script/import) for the "created by source" widget.
 */
class ObjectSourceSubscriber implements EventSubscriberInterface
{
    public const TABLE = 'catlyn_workspace_object_source';
    public const SOURCES = ['workspace', 'admin', 'api', 'import'];

    public function __construct(private Connection $db, private RequestStack $requests, private string $routePrefix)
    {
    }

    public static function getSubscribedEvents(): array
    {
        return [
            DataObjectEvents::POST_ADD => 'onAdd',
            DataObjectEvents::POST_DELETE => 'onDelete',
        ];
    }

    public function onAdd(DataObjectEvent $event): void
    {
        $object = $event->getObject();
        if (!$object instanceof Concrete) {
            return;
        }
        try {
            $this->db->executeStatement(
                'INSERT IGNORE INTO ' . self::TABLE . ' (object_id, source) VALUES (?, ?)',
                [$object->getId(), $this->source()]
            );
        } catch (TableNotFoundException) {
            // bundle installed but not migrated yet
        }
    }

    public function onDelete(DataObjectEvent $event): void
    {
        try {
            $this->db->executeStatement('DELETE FROM ' . self::TABLE . ' WHERE object_id = ?', [$event->getObject()->getId()]);
        } catch (TableNotFoundException) {
        }
    }

    private function source(): string
    {
        $request = $this->requests->getMainRequest();
        if (!$request) {
            return 'import';
        }
        $path = $request->getPathInfo();

        return match (true) {
            str_starts_with($path, rtrim($this->routePrefix, '/') . '/') => 'workspace',
            str_starts_with($path, '/admin') => 'admin',
            default => 'api',
        };
    }
}
