<?php

declare(strict_types=1);

namespace Phil\UserBlocks;

use BackedEnum;
use Phil\UserBlocks\Exception\InvalidUserBlock;

/**
 * What a member asks of a keyword filter: a title shown in its warnings, 1 to 30 keywords, the contexts where it
 * applies, its action, and how long it lasts.
 */
final readonly class FilterDefinition
{
    public const int MAX_TITLE_LENGTH = 100;

    public const int MAX_KEYWORDS = 30;

    /** Five minutes: the shortest life of a filter that expires. */
    public const int MIN_EXPIRES_IN = 300;

    /** About ten years: the longest life of a filter that expires; a longer one is kept for good. */
    public const int MAX_EXPIRES_IN = 315_360_000;

    private const array KEYS = ['title', 'keywords', 'contexts', 'action', 'expires_in'];

    private const array KEYWORD_KEYS = ['keyword', 'whole_word'];

    public string $title;

    /** @var list<Keyword> */
    public array $keywords;

    /** @var list<Context> */
    public array $contexts;

    /**
     * @param list<Keyword> $keywords  each once, whatever its case
     * @param list<Context> $contexts  at least one; a context named twice counts once
     * @param int|null      $expiresIn the seconds the filter lasts, from when it is saved; null for good
     */
    public function __construct(
        string $title,
        array $keywords,
        array $contexts,
        public FilterAction $action = FilterAction::Warn,
        public ?int $expiresIn = null,
    ) {
        $title = trim($title);

        if ('' === $title || !mb_check_encoding($title, 'UTF-8') || mb_strlen($title, 'UTF-8') > self::MAX_TITLE_LENGTH || 1 === preg_match('/\p{Cc}/u', $title)) {
            throw InvalidUserBlock::because(\sprintf('The title of a filter is 1 to %d characters of UTF-8, without control characters.', self::MAX_TITLE_LENGTH));
        }

        if ([] === $keywords || \count($keywords) > self::MAX_KEYWORDS) {
            throw InvalidUserBlock::because(\sprintf('A filter looks for 1 to %d keywords.', self::MAX_KEYWORDS));
        }

        $seen = [];

        foreach ($keywords as $keyword) {
            $key = mb_strtolower($keyword->text, 'UTF-8');

            if (\in_array($key, $seen, true)) {
                throw InvalidUserBlock::because(\sprintf('The keyword "%s" is named twice.', $keyword->text));
            }

            $seen[] = $key;
        }

        if ([] === $contexts) {
            throw InvalidUserBlock::because('A filter applies in at least one context.');
        }

        if (null !== $expiresIn && ($expiresIn < self::MIN_EXPIRES_IN || $expiresIn > self::MAX_EXPIRES_IN)) {
            throw InvalidUserBlock::because(\sprintf('A filter that expires lasts %d to %d seconds.', self::MIN_EXPIRES_IN, self::MAX_EXPIRES_IN));
        }

        $unique = [];

        foreach ($contexts as $context) {
            $unique[$context->value] = $context;
        }

        $this->title = $title;
        $this->keywords = $keywords;
        $this->contexts = array_values($unique);
    }

    /**
     * Reads a filter from a form, an API request or an import, strictly: an unknown key, a value of the wrong type or out
     * of its bounds is refused. A keyword is a string, a whole word, or `{keyword, whole_word}`.
     *
     * @param array<array-key, mixed> $data
     */
    public static function fromArray(array $data): self
    {
        self::onlyKeys($data, self::KEYS, 'filter');

        $title = $data['title'] ?? null;
        $keywords = $data['keywords'] ?? null;
        $contexts = $data['contexts'] ?? null;
        $action = $data['action'] ?? FilterAction::Warn->value;
        $expiresIn = $data['expires_in'] ?? null;

        if (!\is_string($title)) {
            throw InvalidUserBlock::because('The "title" of a filter is a string.');
        }

        if (!\is_array($keywords) || !array_is_list($keywords) || \count($keywords) > self::MAX_KEYWORDS) {
            throw InvalidUserBlock::because(\sprintf('The "keywords" of a filter are a list of 1 to %d keywords.', self::MAX_KEYWORDS));
        }

        if (!\is_array($contexts) || !array_is_list($contexts) || \count($contexts) > \count(Context::cases())) {
            throw InvalidUserBlock::because(\sprintf('The "contexts" of a filter are a list of: %s.', self::names(Context::cases())));
        }

        if (!\is_string($action) || !FilterAction::tryFrom($action) instanceof FilterAction) {
            throw InvalidUserBlock::because(\sprintf('The "action" of a filter is one of: %s.', self::names(FilterAction::cases())));
        }

        if (null !== $expiresIn && !\is_int($expiresIn)) {
            throw InvalidUserBlock::because('The "expires_in" of a filter is a number of seconds, or null.');
        }

        return new self(
            $title,
            array_map(self::keyword(...), $keywords),
            array_map(self::context(...), $contexts),
            FilterAction::from($action),
            $expiresIn,
        );
    }

    /**
     * The filter as `fromArray()` reads it, for an export or an API response.
     *
     * @return array{title: string, keywords: list<array{keyword: string, whole_word: bool}>, contexts: list<string>, action: string, expires_in: int|null}
     */
    public function toArray(): array
    {
        return [
            'title' => $this->title,
            'keywords' => array_map(static fn (Keyword $keyword): array => ['keyword' => $keyword->text, 'whole_word' => $keyword->wholeWord], $this->keywords),
            'contexts' => array_map(static fn (Context $context): string => $context->value, $this->contexts),
            'action' => $this->action->value,
            'expires_in' => $this->expiresIn,
        ];
    }

    public function appliesIn(Context $context): bool
    {
        return \in_array($context, $this->contexts, true);
    }

    private static function keyword(mixed $keyword): Keyword
    {
        if (\is_string($keyword)) {
            return new Keyword($keyword);
        }

        if (!\is_array($keyword)) {
            throw InvalidUserBlock::because('A keyword is a string, or {keyword, whole_word}.');
        }

        self::onlyKeys($keyword, self::KEYWORD_KEYS, 'keyword');
        $text = $keyword['keyword'] ?? null;
        $wholeWord = $keyword['whole_word'] ?? true;

        if (!\is_string($text) || !\is_bool($wholeWord)) {
            throw InvalidUserBlock::because('A keyword is a string, or {keyword, whole_word}.');
        }

        return new Keyword($text, $wholeWord);
    }

    private static function context(mixed $context): Context
    {
        $known = \is_string($context) ? Context::tryFrom($context) : null;

        if (!$known instanceof Context) {
            throw InvalidUserBlock::because(\sprintf('A context is one of: %s.', self::names(Context::cases())));
        }

        return $known;
    }

    /**
     * @param array<array-key, mixed> $data
     * @param list<string>            $keys
     */
    private static function onlyKeys(array $data, array $keys, string $what): void
    {
        foreach (array_keys($data) as $key) {
            if (!\in_array($key, $keys, true)) {
                throw InvalidUserBlock::because(\sprintf('A %s takes only the keys: %s.', $what, implode(', ', $keys)));
            }
        }
    }

    /**
     * @param list<BackedEnum> $cases
     */
    private static function names(array $cases): string
    {
        return implode(', ', array_column($cases, 'value'));
    }
}
