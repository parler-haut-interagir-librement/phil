<?php

declare(strict_types=1);

namespace Phil\SearchQuery;

/**
 * Something of a typed text the parser could not read as it is, and where.
 */
final readonly class Problem
{
    /** The domain of the messages in `translations/`, whose keys are the values of `ProblemKind`. */
    public const string DOMAIN = 'phil_search_query';

    /** @var array<string, string> what the message names */
    public array $parameters;

    /**
     * @param string                $text       the part of the typed text, as it was typed: escape it in a page
     * @param array<string, string> $parameters
     */
    public function __construct(
        public ProblemKind $kind,
        public Span $span,
        public string $text = '',
        array $parameters = [],
    ) {
        $this->parameters = ['text' => $text, ...$parameters];
    }

    /**
     * The message in English. In another language, translate `kind` with the parameters.
     */
    public function message(): string
    {
        $replaced = [];

        foreach ($this->parameters as $name => $value) {
            $replaced['{'.$name.'}'] = $value;
        }

        return strtr($this->kind->english(), $replaced);
    }
}
