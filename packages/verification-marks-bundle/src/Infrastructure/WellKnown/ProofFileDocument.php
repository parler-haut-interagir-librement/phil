<?php

declare(strict_types=1);

namespace Phil\VerificationMarksBundle\Infrastructure\WellKnown;

use Override;
use Phil\VerificationMarks\DomainProof;
use Phil\WellKnownBundle\Application\Contract\WellKnownDocument;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * `/.well-known/<name>.txt` on this site, served by phil/well-known-bundle: the file that proves the site's own domain to
 * another site of verification marks, which gave the tokens. One line `<name>=<token>` per token of the host asked for,
 * else per token of every host; a `404` when there is none. It serves only the tokens of the configuration: a challenge a
 * member starts here is proven by that member's own domain, never by this file.
 */
final readonly class ProofFileDocument implements WellKnownDocument
{
    /**
     * @param list<string>                $tokens the tokens served on every host the configuration does not name
     * @param array<string, list<string>> $hosts  the tokens of each host, keyed by the host in lowercase, as the request
     *                                            gives it
     */
    public function __construct(
        private string $name = DomainProof::DEFAULT_NAME,
        private array $tokens = [],
        private array $hosts = [],
    ) {
    }

    #[Override]
    public function serve(Request $request): Response
    {
        $tokens = $this->hosts[$request->getHost()] ?? $this->tokens;
        $headers = ['Content-Type' => 'text/plain; charset=utf-8'];

        if ([] === $tokens) {
            return new Response('', Response::HTTP_NOT_FOUND, $headers);
        }

        return new Response(implode('', array_map(fn (string $token): string => $this->name.'='.$token."\n", $tokens)), Response::HTTP_OK, $headers);
    }
}
