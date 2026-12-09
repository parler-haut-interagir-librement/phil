<?php

declare(strict_types=1);

namespace Phil\EasyRead\Exception;

use RuntimeException;

/**
 * The version is submitted while rules still find something in it and nobody justified keeping it.
 */
final class ChecksNotPassed extends RuntimeException implements EasyReadExceptionInterface
{
    /**
     * @param list<string> $rules the rules that still find something, without a justification
     */
    public function __construct(
        string $message,
        public readonly array $rules,
    ) {
        parent::__construct($message);
    }

    /**
     * @param list<string> $rules
     */
    public static function for(array $rules): self
    {
        return new self(\sprintf('The checks still find something under %s: revise the text or justify keeping it.', implode(', ', $rules)), $rules);
    }
}
