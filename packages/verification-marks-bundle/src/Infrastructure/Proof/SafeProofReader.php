<?php

declare(strict_types=1);

namespace Phil\VerificationMarksBundle\Infrastructure\Proof;

use Phil\SafeHttp\Exception\SafeHttpException;
use Phil\SafeHttp\ReadRule;
use Phil\SafeHttp\SafeHttpClient;
use Phil\SafeHttp\SafeResponse;
use Phil\VerificationMarks\DomainProof;
use Phil\VerificationMarksBundle\Application\Exception\ProofUnreachable;

/**
 * Reads the pages and the files a proof is looked for in, through phil/safe-http: an address a member typed never
 * reaches a private network, and its time, redirects and bytes stay within the client's limits.
 *
 * An answer with an error status is read as a page or a file that holds no proof; only an address that does not answer
 * at all, or that the client refuses, leaves the proof unknown.
 */
final readonly class SafeProofReader
{
    public function __construct(
        private SafeHttpClient $client,
    ) {
    }

    /**
     * The HTML page at the address, or an empty page when the site answered with an error status.
     *
     * @throws ProofUnreachable when the site did not answer, or the client refused its address
     */
    public function page(string $address): string
    {
        // The whole body, not its head alone: a `rel="me"` link is as often in the body, in the profile's links.
        $response = $this->get($address, new ReadRule('text/html, application/xhtml+xml;q=0.9', ['text/html', 'application/xhtml+xml']));

        return $response->isSuccessful() ? $response->body : '';
    }

    /**
     * The file of the domain proof, or null when the domain answered with an error status.
     *
     * @throws ProofUnreachable when the domain did not answer, or the client refused its address
     */
    public function file(DomainProof $proof): ?string
    {
        // Whatever its media type: a server may serve a `.txt` file as `application/octet-stream`.
        $response = $this->get($proof->wellKnownUrl(), new ReadRule('text/plain, */*;q=0.1'));

        return $response->isSuccessful() ? $response->body : null;
    }

    private function get(string $address, ReadRule $rule): SafeResponse
    {
        try {
            return $this->client->get($address, $rule);
        } catch (SafeHttpException $safeHttpException) {
            throw ProofUnreachable::site($address, $safeHttpException);
        }
    }
}
