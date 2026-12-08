<?php

declare(strict_types=1);

namespace Phil\BrowserSecurityBundle\Infrastructure\Http;

use Phil\BrowserSecurityBundle\Application\FetchMetadataPolicy;
use Phil\BrowserSecurityBundle\Application\RequestState;
use Phil\BrowserSecurityBundle\Domain\Enum\FetchMetadataMode;
use Phil\BrowserSecurityBundle\Domain\Enum\Protection;
use Psr\Log\LoggerInterface;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Event\RequestEvent;

/**
 * Applies the Fetch Metadata policy to the main request once its route is known and before the firewall reads it, so
 * that a form posted from another site never reaches a login, a logout or a controller.
 *
 * The warning names the route rather than the path, which can carry a token.
 */
final readonly class FetchMetadataListener
{
    /**
     * @param list<string> $excludedPaths prefixes of the paths other sites may reach, such as an API that answers CORS
     */
    public function __construct(
        private FetchMetadataPolicy $policy = new FetchMetadataPolicy(),
        private FetchMetadataMode $mode = FetchMetadataMode::Enforce,
        private array $excludedPaths = [],
        private ?LoggerInterface $logger = null,
    ) {
    }

    public function onKernelRequest(RequestEvent $event): void
    {
        $request = $event->getRequest();

        if (!$event->isMainRequest()) {
            return;
        }

        $mode = RequestState::of($request)->protection(Protection::FetchMetadata, $this->mode->value);

        if (!\is_string($mode) || array_any($this->excludedPaths, static fn (string $prefix): bool => str_starts_with($request->getPathInfo(), $prefix))) {
            return;
        }

        $headers = $request->headers;
        $site = $headers->get('Sec-Fetch-Site');
        $fetchMode = $headers->get('Sec-Fetch-Mode');
        $destination = $headers->get('Sec-Fetch-Dest');
        $method = $request->getRealMethod();

        if ($this->policy->allows($site, $fetchMode, $destination, $method)) {
            return;
        }

        $this->logger?->warning('A request from another site is not a navigation.', [
            'route' => $request->attributes->get('_route'),
            'method' => $method,
            'site' => $site,
            'mode' => $fetchMode,
            'destination' => $destination,
            'action' => $mode,
        ]);

        if (FetchMetadataMode::Enforce->value === $mode) {
            $event->setResponse(new Response('', Response::HTTP_FORBIDDEN));
        }
    }
}
