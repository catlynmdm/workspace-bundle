<?php

declare(strict_types=1);

namespace Vezo\CatlynWorkspaceBundle\EventSubscriber;

use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpKernel\Event\ExceptionEvent;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Symfony\Component\HttpKernel\KernelEvents;
use Vezo\CatlynWorkspaceBundle\I18n\UiTranslator;

/**
 * API errors as JSON instead of the HTML error page. Unexpected errors keep a
 * generic message; details stay in the log. Messages come in the interface language.
 */
class ApiExceptionSubscriber implements EventSubscriberInterface
{
    public function __construct(
        private string $routePrefix,
        #[Autowire('%kernel.debug%')] private bool $debug,
        private UiTranslator $i18n,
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
            $event->setResponse(new JsonResponse($this->i18n->translatePayload(['error' => $e->getStatusCode(), 'message' => $e->getMessage()]), $e->getStatusCode()));

            return;
        }
        if (!$this->debug) {
            $event->setResponse(new JsonResponse($this->i18n->translatePayload(['error' => 500, 'message' => 'Unexpected error.']), 500));
        }
    }
}
