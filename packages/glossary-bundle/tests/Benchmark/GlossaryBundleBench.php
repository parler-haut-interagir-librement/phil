<?php

declare(strict_types=1);

namespace Phil\GlossaryBundle\Tests\Benchmark;

use Phil\Bench\Attribute\Groups;
use Phil\Bench\Attribute\Iterations;
use Phil\Bench\Attribute\Revs;
use Phil\GlossaryBundle\Application\Matching\TermMatcher;
use Phil\GlossaryBundle\Application\Rendering\GlossaryLinker;
use Phil\GlossaryBundle\Application\Terminology\SpellingCheck;
use Phil\GlossaryBundle\Domain\ValueObject\GlossaryEntry;
use Phil\GlossaryBundle\Domain\ValueObject\GlossaryScope;
use Phil\GlossaryBundle\Infrastructure\Routing\NoTermUrls;

/**
 * The paths a site takes on each page: a glossary of 2,000 terms (two spellings each, one to correct) compiled, then
 * an article of about 6 KB with headings, links and code linked and checked against it.
 */
#[Groups('glossary-bundle')]
final readonly class GlossaryBundleBench
{
    /** @var list<GlossaryEntry> */
    private array $entries;

    private TermMatcher $linking;

    private TermMatcher $correcting;

    private GlossaryLinker $linker;

    private string $article;

    public function __construct()
    {
        $entries = [];

        for ($i = 0; $i < 2000; ++$i) {
            $word = $this->word($i);
            $entries[] = GlossaryEntry::create('term-'.$i, $word.' term', 'Definition '.$i.'.', [$word.' terms'], [strtoupper($word).' TERM']);
        }

        $this->entries = $entries;
        $this->linking = TermMatcher::linking($entries);
        $this->correcting = TermMatcher::correcting($entries);
        $this->linker = new GlossaryLinker(new NoTermUrls());
        $paragraph = '<h2>'.$this->word(3).' term</h2><p>A paragraph naming '.$this->word(12).' terms, a <a href="/x">'.$this->word(40).' term</a>, '
            .'some <code>'.$this->word(7).' term</code> and '.strtoupper($this->word(99)).' TERM in a sentence of ordinary words that match nothing at all.</p>';
        $this->article = str_repeat($paragraph, 25);
    }

    /**
     * A made-up word of three syllables, a different one for each number below 4,096.
     */
    private function word(int $number): string
    {
        $syllables = ['ba', 'ke', 'lo', 'mi', 'nu', 'pa', 're', 'si', 'to', 'vu', 'za', 'do', 'fe', 'gi', 'ho', 'ju'];

        return $syllables[$number % 16].$syllables[intdiv($number, 16) % 16].$syllables[intdiv($number, 256) % 16];
    }

    #[Revs(20)]
    #[Iterations(5)]
    public function benchCompileTheMatcher(): void
    {
        TermMatcher::linking($this->entries);
    }

    #[Revs(200)]
    #[Iterations(5)]
    public function benchLinkAnArticle(): void
    {
        $this->linker->link($this->article, $this->linking, GlossaryScope::of('default', 'en'));
    }

    #[Revs(200)]
    #[Iterations(5)]
    public function benchCheckTheSpellingsOfAnArticle(): void
    {
        new SpellingCheck()->suggest($this->article, $this->correcting);
    }
}
