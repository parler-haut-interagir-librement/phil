<?php

declare(strict_types=1);

namespace Phil\IdentityProviderBundle\Infrastructure\Federation;

use Symfony\Component\HttpFoundation\Response;

/**
 * The start of a sign-in with a federated provider: the answer that sends the person there, and the `state` it carries,
 * which the provider's answer brings back.
 */
final readonly class ExternalStart
{
    public function __construct(
        public Response $response,
        public string $state,
    ) {
    }
}
