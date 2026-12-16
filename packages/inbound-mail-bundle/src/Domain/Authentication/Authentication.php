<?php

declare(strict_types=1);

namespace Phil\InboundMailBundle\Domain\Authentication;

/**
 * The SPF, DKIM and DMARC results a trusted server wrote for a message, and the verdict they give for its author.
 */
final readonly class Authentication
{
    /**
     * @param list<MethodResult> $results the results of the trusted fields, in their order
     */
    public function __construct(
        public array $results = [],
    ) {
    }

    /**
     * The verdict for the author's domain, the domain of the message's only `From` address; null when the message has
     * none or several, which only DMARC's own failure can settle. DKIM and SPF align by the public suffix list when one
     * is given.
     */
    public function verdict(?string $authorDomain, ?PublicSuffixList $suffixes = null): Verdict
    {
        if ([] !== $this->of('dmarc', 'fail')) {
            return Verdict::Fail;
        }

        if (null === $authorDomain) {
            return Verdict::None;
        }

        foreach ($this->of('dmarc', 'pass') as $result) {
            if ($result->domain === $authorDomain) {
                return Verdict::Pass;
            }
        }

        foreach ([...$this->of('dkim', 'pass'), ...$this->of('spf', 'pass')] as $result) {
            if ($result->alignsWith($authorDomain, $suffixes)) {
                return Verdict::Pass;
            }
        }

        return Verdict::None;
    }

    /**
     * The results of a method, or of a method and a result.
     *
     * @return list<MethodResult>
     */
    public function of(string $method, ?string $result = null): array
    {
        return array_values(array_filter(
            $this->results,
            static fn (MethodResult $candidate): bool => $candidate->method === $method && (null === $result || $candidate->result === $result),
        ));
    }
}
