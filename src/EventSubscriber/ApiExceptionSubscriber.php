<?php

declare(strict_types=1);

namespace Vezo\CatlynWorkspaceBundle\EventSubscriber;

use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpKernel\Event\ExceptionEvent;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Symfony\Component\HttpKernel\KernelEvents;

/**
 * API errors as JSON instead of the HTML error page. Unexpected errors keep a
 * generic message; details stay in the log.
 */
class ApiExceptionSubscriber implements EventSubscriberInterface
{
    public function __construct(
        private string $routePrefix,
        #[Autowire('%kernel.debug%')] private bool $debug,
    ) {
    }

    public static function getSubscribedEvents(): array
    {
        return [KernelEvents::EXCEPTION => ['onException', -10]];
    }

    public function onException(ExceptionEvent $event): void
    {
        if (!str_starts_with($event->getRequest()->getPathInfo(), $this->routePrefix . '/api/')) {
            return;
        }
        $e = $event->getThrowable();
        if ($e instanceof HttpExceptionInterface) {
            $event->setResponse(new JsonResponse(['error' => $e->getStatusCode(), 'message' => $e->getMessage()], $e->getStatusCode()));

            return;
        }
        if (!$this->debug) {
            $event->setResponse(new JsonResponse(['error' => 500, 'message' => 'Unexpected error.'], 500));
        }
    }
}
