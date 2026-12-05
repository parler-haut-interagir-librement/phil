<?php

declare(strict_types=1);

namespace Phil\SuggestedEdits\Exception;

use RuntimeException;

/**
 * The member may not make this gesture on this suggestion or this target. The refusals come in a fixed order: who the
 * member is to the suggestion, then whether it is still waiting, then the policy.
 */
final class SuggestionRefused extends RuntimeException implements SuggestedEditsExceptionInterface
{
    public const string OWN = 'own';

    public const string NOT_AUTHOR = 'not_author';

    public const string DECIDED = 'decided';

    public const string POLICY = 'policy';

    public function __construct(public readonly string $reason, string $message)
    {
        parent::__construct($message);
    }

    public static function own(): self
    {
        return new self(self::OWN, 'A member never reviews their own suggestion.');
    }

    public static function notAuthor(): self
    {
        return new self(self::NOT_AUTHOR, 'Only the author withdraws a suggestion.');
    }

    public static function decided(): self
    {
        return new self(self::DECIDED, 'The suggestion is no longer waiting for a review.');
    }

    public static function policy(): self
    {
        return new self(self::POLICY, 'The policy does not let this member do this.');
    }
}
