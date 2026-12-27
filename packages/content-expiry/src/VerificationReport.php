<?php

declare(strict_types=1);

namespace Phil\ContentExpiry;

use Phil\ContentExpiry\Exception\ContentExpiryException;
use Phil\ContentExpiry\Record\ExpiryRecord;

/**
 * What a verification of several languages did: a language left out, or refused, keeps its own date.
 */
final readonly class VerificationReport
{
    /**
     * @param array<string, ExpiryRecord>           $verified by language
     * @param array<string, ContentExpiryException> $refused  by language
     * @param list<string>                          $pending  the languages of the content that were not selected
     */
    public function __construct(
        public array $verified,
        public array $refused,
        public array $pending,
    ) {
    }
}
