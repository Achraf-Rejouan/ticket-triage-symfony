<?php

declare(strict_types=1);

namespace App\Infrastructure\Security;

use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\KernelEvents;

/**
 * Protects /api routes with a shared key sent in X-API-Key. The health
 * endpoint stays open so an orchestrator can probe it without a secret.
 */
final readonly class ApiKeySubscriber implements EventSubscriberInterface
{
    public function __construct(private string $apiKey)
    {
    }

    public static function getSubscribedEvents(): array
    {
        return [KernelEvents::REQUEST => 'onKernelRequest'];
    }

    public function onKernelRequest(RequestEvent $event): void
    {
        if (!$event->isMainRequest()) {
            return;
        }

        $path = $event->getRequest()->getPathInfo();

        if (1 !== preg_match('#^/api(/|$)#', $path)) {
            return;
        }

        $provided = $event->getRequest()->headers->get('X-API-Key');

        if (null === $provided || '' === $provided) {
            $event->setResponse(new JsonResponse(['error' => 'The X-API-Key header is required.'], Response::HTTP_UNAUTHORIZED));

            return;
        }

        if (!hash_equals($this->apiKey, $provided)) {
            $event->setResponse(new JsonResponse(['error' => 'Invalid API key.'], Response::HTTP_UNAUTHORIZED));
        }
    }
}
