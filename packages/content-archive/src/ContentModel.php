<?php

declare(strict_types=1);

namespace Phil\ContentArchive;

use Phil\ContentArchive\Exception\InvalidConfiguration;
use Phil\ContentTransfer\Exception\InvalidTransfer;
use Phil\ContentTransfer\Identifier;

/**
 * How the items of one kind are read: which field is the title, which holds the UJO document, which names the parent, what
 * the others must hold, and which are bookkeeping.
 *
 * - The body is a UJO document, as an array or as its JSON; null for a kind without one, or whose text is not UJO: its
 *   items get no Markdown file.
 * - The parent is a field holding the key of an item, `page:41`, or the identifier of an item of the same kind.
 * - A bookkeeping field — a view counter, the date and author of the last save — travels, but is never an editorial
 *   change: it makes neither an update nor a new version of the text.
 * - A closed model refuses a field it does not name.
 */
final readonly class ContentModel
{
    /**
     * @var array<string, FieldRule> by name
     */
    public array $rules;

    /**
     * @param list<FieldRule> $rules
     * @param list<string>    $bookkeeping
     */
    public function __construct(
        public string $kind,
        public string $title = 'title',
        public ?string $body = 'body',
        public ?string $parent = null,
        array $rules = [],
        public array $bookkeeping = [],
        public bool $closed = false,
    ) {
        try {
            Identifier::kind($kind);

            foreach ([$title, ...null === $body ? [] : [$body], ...null === $parent ? [] : [$parent], ...$bookkeeping] as $field) {
                Identifier::field($field);
            }
        } catch (InvalidTransfer $invalidTransfer) {
            throw InvalidConfiguration::because($invalidTransfer->getMessage());
        }

        $byName = [];

        foreach ($rules as $rule) {
            if (isset($byName[$rule->name])) {
                throw InvalidConfiguration::because(\sprintf('The model of "%s" has two rules for the field "%s".', $kind, $rule->name));
            }

            $byName[$rule->name] = $rule;
        }

        if (\in_array($title, $bookkeeping, true) || (null !== $body && \in_array($body, $bookkeeping, true))) {
            throw InvalidConfiguration::because('The title and the body are editorial, never bookkeeping.');
        }

        $this->rules = $byName;
    }

    public function isEditorial(string $field): bool
    {
        return !\in_array($field, $this->bookkeeping, true);
    }

    public function names(string $field): bool
    {
        return isset($this->rules[$field]) || \in_array($field, [$this->title, $this->body, $this->parent, ...$this->bookkeeping], true);
    }

    /**
     * The title of an item from its fields, on one line; an empty text when it has none.
     *
     * @param array<string, mixed> $fields
     */
    public function titleOf(array $fields): string
    {
        $title = $fields[$this->title] ?? null;

        return \is_string($title) ? trim(preg_replace('/[\s\p{C}]+/u', ' ', $title) ?? '') : '';
    }
}
