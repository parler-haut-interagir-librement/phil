<?php

declare(strict_types=1);

namespace Phil\GlossaryBundle\Application;

use Override;
use Phil\GlossaryBundle\Application\Audit\Conflict;
use Phil\GlossaryBundle\Application\Audit\GlossaryAudit;
use Phil\GlossaryBundle\Application\Contract\TermSourceInterface;
use Phil\GlossaryBundle\Application\Contract\TermUrlsInterface;
use Phil\GlossaryBundle\Application\Rendering\GlossaryLinker;
use Phil\GlossaryBundle\Application\Rendering\LinkTarget;
use Phil\GlossaryBundle\Application\Terminology\SpellingCheck;
use Phil\GlossaryBundle\Application\Terminology\SpellingSuggestion;
use Phil\GlossaryBundle\Domain\ValueObject\GlossaryEntry;
use Phil\GlossaryBundle\Domain\ValueObject\GlossaryScope;
use Symfony\Contracts\Cache\CacheInterface;
use Symfony\Contracts\Cache\ItemInterface;
use Symfony\Contracts\Service\ResetInterface;

/**
 * The glossaries of the application, read: their entries in alphabetical order, the address of each term, the terms
 * linked in a text, and the spellings to correct in a draft.
 *
 * A scope is read from the source and compiled once, then kept in the cache pool when one is given, so that a page
 * links its text without a query nor a compilation; `forget()` drops it after a change. It is also kept for the rest of
 * the request, then forgotten when the kernel resets the service, so that a long-running worker reads each change on
 * its next request.
 */
final class Glossary implements ResetInterface
{
    /** @var array<string, CompiledGlossary> */
    private array $memory = [];

    public function __construct(
        private readonly TermSourceInterface $source,
        private readonly TermUrlsInterface $urls,
        private readonly GlossaryLinker $linker,
        private readonly SpellingCheck $spellingCheck,
        private readonly string $defaultGlossary = 'default',
        private readonly ?CacheInterface $cache = null,
        private readonly int $lifetime = 3600,
    ) {
    }

    /**
     * The scope of a glossary in a locale, the default glossary when none is named.
     */
    public function scope(string $locale, ?string $glossary = null): GlossaryScope
    {
        return GlossaryScope::of($glossary ?? $this->defaultGlossary, $locale);
    }

    /**
     * The entries of a glossary, in the alphabetical order of the locale.
     *
     * @return list<GlossaryEntry>
     *
     * @phpstan-impure
     */
    public function entries(GlossaryScope $scope): array
    {
        return $this->compiled($scope)->entries;
    }

    /**
     * @phpstan-impure
     */
    public function entry(GlossaryScope $scope, string $slug): ?GlossaryEntry
    {
        return $this->compiled($scope)->entry($slug);
    }

    /**
     * The address of a term on the glossary page, when it has a safe one.
     */
    public function url(GlossaryEntry $entry, GlossaryScope $scope): ?string
    {
        return LinkTarget::safe($this->urls->url($entry, $scope));
    }

    /**
     * An HTML text with the terms of the glossary linked.
     *
     * @param list<string> $except the slugs of the terms not linked, as the term a page defines
     */
    public function link(string $html, GlossaryScope $scope, array $except = []): string
    {
        return $this->linker->link($html, $this->compiled($scope)->linking, $scope, $except);
    }

    /**
     * The mark of one term, linked to its definition, around the given text or its label; null for a slug the glossary
     * lacks.
     */
    public function mark(string $slug, GlossaryScope $scope, ?string $text = null): ?string
    {
        $entry = $this->entry($scope, $slug);

        return $entry instanceof GlossaryEntry ? $this->linker->mark($entry, $scope, htmlspecialchars($text ?? $entry->label->text, \ENT_QUOTES | \ENT_SUBSTITUTE | \ENT_HTML5)) : null;
    }

    /**
     * @return list<SpellingSuggestion>
     */
    public function suggestSpellings(string $html, GlossaryScope $scope): array
    {
        return $this->spellingCheck->suggest($html, $this->compiled($scope)->correcting);
    }

    /**
     * @param list<SpellingSuggestion> $accepted
     */
    public function applySpellings(string $html, array $accepted): string
    {
        return $this->spellingCheck->apply($html, $accepted);
    }

    /**
     * @return list<Conflict>
     */
    public function conflicts(GlossaryScope $scope): array
    {
        return GlossaryAudit::conflicts($this->entries($scope));
    }

    /**
     * Forgets a scope — here, in the cache pool and in the source — after one of its terms changed.
     */
    public function forget(GlossaryScope $scope): void
    {
        unset($this->memory[$scope->key()]);
        $this->cache?->delete($this->key($scope));
        $this->source->invalidate($scope);
    }

    #[Override]
    public function reset(): void
    {
        $this->memory = [];
    }

    private function compiled(GlossaryScope $scope): CompiledGlossary
    {
        if (isset($this->memory[$scope->key()])) {
            return $this->memory[$scope->key()];
        }

        $compile = fn (): CompiledGlossary => CompiledGlossary::compile($this->source->entries($scope), $scope->locale);

        return $this->memory[$scope->key()] = $this->cache?->get($this->key($scope), function (ItemInterface $item) use ($compile): CompiledGlossary {
            $item->expiresAfter($this->lifetime);

            return $compile();
        }) ?? $compile();
    }

    private function key(GlossaryScope $scope): string
    {
        return 'phil_glossary.'.hash('xxh128', $scope->key());
    }
}
