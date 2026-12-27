<?php

declare(strict_types=1);

namespace Phil\TranslationUi\Tests\Unit\Fixture;

use Closure;
use Override;
use Phil\TranslationBundle\Application\TranslationPolicy;
use Phil\TranslationMemory\LanguageTag;

/**
 * The rights a test gives.
 */
final class Policy implements TranslationPolicy
{
    /** @var list<string>|null the languages of the person; `null` for every one */
    public ?array $languages = null;

    public bool $canReview = true;

    /** How many times the right to approve was asked. */
    public int $asked = 0;

    /** @var Closure(): void|null what happens while it is asked */
    public ?Closure $meanwhile = null;

    /** @var list<string> */
    public array $hidden = [];

    #[Override]
    public function canTranslate(string $document, LanguageTag $targetLanguage): bool
    {
        return !\in_array($document, $this->hidden, true) && (null === $this->languages || \in_array($targetLanguage->value, $this->languages, true));
    }

    #[Override]
    public function canReview(string $document, LanguageTag $targetLanguage): bool
    {
        ++$this->asked;
        $this->meanwhile?->__invoke();

        return $this->canReview;
    }

    #[Override]
    public function canEditGlossary(LanguageTag $sourceLanguage, LanguageTag $targetLanguage): bool
    {
        return true;
    }
}
