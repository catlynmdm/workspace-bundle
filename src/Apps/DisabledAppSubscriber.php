<?php

declare(strict_types=1);

namespace Vezo\CatlynWorkspaceBundle\Apps;

use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpKernel\Event\ControllerEvent;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\HttpKernel\KernelEvents;
use Vezo\CatlynWorkspaceBundle\I18n\UiTranslator;

/** Closes the pages and API of an app that is switched off in the marketplace, or only shown in a demo. */
class DisabledAppSubscriber implements EventSubscriberInterface
{
    public function __construct(
        private AppManager $apps,
        #[Autowire('%catlyn_workspace.route_prefix%')]
        private string $routePrefix,
        private UiTranslator $i18n,
    ) {
    }

    public static function getSubscribedEvents(): array
    {
        return [KernelEvents::CONTROLLER => 'onController'];
    }

    public function onController(ControllerEvent $event): void
    {
        $controller = $event->getController();
        $object = is_array($controller) ? $controller[0] : $controller;
        $app = is_object($object) ? $this->apps->ownerOf($object::class) : null;
        if (!$app || $this->apps->isEnabled($app['id'])) {
            return;
        }

        $request = $event->getRequest();
        $page = $event->isMainRequest() && $request->isMethod('GET') && !$request->isXmlHttpRequest()
            && in_array('text/html', $request->getAcceptableContentTypes(), true);
        if (!$page) {
            throw new NotFoundHttpException($this->i18n->trans('The app "%app%" is switched off.', ['%app%' => (string) AppCatalog::localize($app, $this->i18n->locale())['name']]));
        }
        // a demo-only app has a page that says so; an app that is off leads back to the marketplace
        $target = $this->routePrefix . ($this->apps->isRestricted($app['id']) ? '/apps/open/' : '/apps?off=') . rawurlencode($app['id']);
        $event->setController(static fn () => new RedirectResponse($target));
    }
}
