<?php

namespace App\Event;

use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Event\ResponseEvent;
use Symfony\Component\HttpKernel\KernelEvents;

/**
 * TLE records change about twice a day. Cache successful collection and record
 * reads so a CDN can answer repeat GETs without booting PHP.
 */
class TleCacheSubscriber implements EventSubscriberInterface
{
    public const MAX_AGE = 600;

    /**
     * @codeCoverageIgnore
     *
     * @return string[]
     */
    public static function getSubscribedEvents(): array
    {
        return [
            KernelEvents::RESPONSE => 'onResponse',
        ];
    }

    public function onResponse(ResponseEvent $event): void
    {
        if (!$event->isMainRequest()) {
            return;
        }

        $request = $event->getRequest();
        $path = $request->getPathInfo();
        if (!$request->isMethod('GET') || !str_starts_with($path, '/api/tle')) {
            return;
        }

        $response = $event->getResponse();

        // Pass predictions depend on the observer and the clock, so they stay uncached.
        if (Response::HTTP_OK !== $response->getStatusCode() || str_contains($path, '/propagate') || str_contains($path, '/flyover')) {
            $response->headers->set('Cache-Control', 'no-store');

            return;
        }

        $response->setPublic();
        $response->setMaxAge(self::MAX_AGE);
        $response->setSharedMaxAge(self::MAX_AGE);
        $response->headers->set('Cloudflare-CDN-Cache-Control', \sprintf('public, max-age=%d', self::MAX_AGE));
    }
}
