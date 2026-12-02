<?php

declare(strict_types=1);

namespace Phil\GlossaryBundle\Tests\Unit\Application;

use Phil\GlossaryBundle\Application\Glossary;
use Phil\GlossaryBundle\Application\Rendering\GlossaryLinker;
use Phil\GlossaryBundle\Application\Terminology\SpellingCheck;
use Phil\GlossaryBundle\Domain\Exception\InvalidTerm;
use Phil\GlossaryBundle\Domain\ValueObject\GlossaryEntry;
use Phil\GlossaryBundle\Domain\ValueObject\GlossaryScope;
use Phil\GlossaryBundle\Tests\Unit\Fixture\CountingSource;
use Phil\GlossaryBundle\Tests\Unit\Fixture\Entries;
use Phil\GlossaryBundle\Tests\Unit\Fixture\FixedUrls;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Contracts\Cache\CacheInterface;
use Symfony\Contracts\Cache\ItemInterface;

#[CoversClass(Glossary::class)]
final class GlossaryTest extends TestCase
{
    private function glossary(CountingSource $source, ?FixedUrls $urls = null, string $default = 'default'): Glossary
    {
        $urls ??= new FixedUrls();

        return new Glossary($source, $urls, new GlossaryLinker($urls), new SpellingCheck(), $default);
    }

    public function testTheScopeOfTheDefaultGlossary(): void
    {
        $glossary = $this->glossary(new CountingSource(), default: 'library');

        self::assertEquals(GlossaryScope::of('library', 'fr'), $glossary->scope('fr'));
        self::assertEquals(GlossaryScope::of('rules', 'fr'), $glossary->scope('fr', 'rules'));

        $this->expectException(InvalidTerm::class);
        $glossary->scope('not a locale');
    }

    public function testTheEntriesAreReadOnceUntilReset(): void
    {
        $source = new CountingSource(['default.fr' => Entries::library()]);
        $glossary = $this->glossary($source);
        $scope = GlossaryScope::of('default', 'fr');

        $glossary->entries($scope);
        $glossary->link('ISBN', $scope);
        $glossary->link('ISBN', $scope);
        $glossary->suggestSpellings('BANQ', $scope);
        $glossary->entry($scope, 'isbn');
        self::assertSame(1, $source->reads);

        $glossary->entries(GlossaryScope::of('default', 'en'));
        self::assertSame(2, $source->reads);

        $glossary->reset();
        $glossary->entries($scope);
        self::assertSame(3, $source->reads);
    }

    public function testForgettingAScopeReadsItAgainAndInvalidatesTheSource(): void
    {
        $source = new CountingSource(['default.fr' => Entries::library()]);
        $glossary = $this->glossary($source);
        $scope = GlossaryScope::of('default', 'fr');

        self::assertCount(4, $glossary->entries($scope));
        $source->entries['default.fr'] = [];
        $glossary->entries(GlossaryScope::of('default', 'en'));
        $glossary->forget($scope);

        self::assertSame(['default.fr'], $source->invalidated);
        self::assertSame([], $glossary->entries($scope));
        self::assertSame('ISBN', $glossary->link('ISBN', $scope));
        self::assertSame(3, $source->reads);
    }

    public function testTheCachePoolKeepsTheCompiledGlossaryUntilForgotten(): void
    {
        $source = new CountingSource(['default.fr' => Entries::library()]);
        $urls = new FixedUrls();
        $pool = new ArrayAdapter(0, true);
        $scope = GlossaryScope::of('default', 'fr');
        $first = new Glossary($source, $urls, new GlossaryLinker($urls), new SpellingCheck(), 'default', $pool, 60);
        $second = new Glossary($source, $urls, new GlossaryLinker($urls), new SpellingCheck(), 'default', $pool, 60);

        self::assertCount(4, $first->entries($scope));
        self::assertCount(4, $second->entries($scope));
        self::assertSame(1, $source->reads);

        $source->entries['default.fr'] = [];
        $first->forget($scope);
        self::assertSame([], $first->entries($scope));
        self::assertSame(2, $source->reads);
        // The other service keeps what it read for the rest of its request.
        self::assertCount(4, $second->entries($scope));
        $second->reset();
        self::assertSame([], $second->entries($scope));
        self::assertSame(2, $source->reads);
    }

    public function testTheLifetimeInThePool(): void
    {
        $item = $this->createMock(ItemInterface::class);
        $item->expects($this->once())->method('expiresAfter')->with(120)->willReturnSelf();
        $cache = $this->createMock(CacheInterface::class);
        $cache->expects($this->once())->method('get')
            ->with('phil_glossary.'.hash('xxh128', 'default.fr'))
            ->willReturnCallback(static fn (string $key, callable $compute): mixed => $compute($item));
        $cache->expects($this->once())->method('delete')->with('phil_glossary.'.hash('xxh128', 'default.fr'));
        $urls = new FixedUrls();
        $glossary = new Glossary(new CountingSource(), $urls, new GlossaryLinker($urls), new SpellingCheck(), 'default', $cache, 120);

        self::assertSame([], $glossary->entries(GlossaryScope::of('default', 'fr')));
        $glossary->forget(GlossaryScope::of('default', 'fr'));
    }

    public function testAnEntryByItsSlug(): void
    {
        $glossary = $this->glossary(new CountingSource(['default.fr' => Entries::library()]));
        $scope = GlossaryScope::of('default', 'fr');

        self::assertSame('ISBN-13', $glossary->entry($scope, 'isbn-13')?->label->text);
        self::assertNull($glossary->entry($scope, 'nothing'));
    }

    public function testLinkingAndMarking(): void
    {
        $glossary = $this->glossary(new CountingSource(['default.fr' => Entries::library()]));
        $scope = GlossaryScope::of('default', 'fr');

        self::assertSame('<a class="glossary-term" href="/fr/glossary#isbn-13" data-glossary-term="isbn-13">ISBN-13</a> ISBN', $glossary->link('ISBN-13 ISBN', $scope, ['isbn']));
        self::assertSame('<a class="glossary-term" href="/fr/glossary#banq" data-glossary-term="banq">la &lt;BAnQ&gt;</a>', $glossary->mark('banq', $scope, 'la <BAnQ>'));
        self::assertSame('<a class="glossary-term" href="/fr/glossary#r-d" data-glossary-term="r-d">R&amp;D</a>', $glossary->mark('r-d', $scope));
        self::assertNull($glossary->mark('nothing', $scope));
    }

    public function testTheAddressOfATermIsSafeOrNone(): void
    {
        $entry = Entries::library()[0];
        $scope = GlossaryScope::of('default', 'fr');

        self::assertSame('/fr/glossary#isbn', $this->glossary(new CountingSource())->url($entry, $scope));
        self::assertNull($this->glossary(new CountingSource(), new FixedUrls('javascript:x'))->url($entry, $scope));
    }

    public function testSpellingsAreProposedAndApplied(): void
    {
        $glossary = $this->glossary(new CountingSource(['default.fr' => Entries::library()]));
        $scope = GlossaryScope::of('default', 'fr');
        $suggestions = $glossary->suggestSpellings('La BANQ.', $scope);

        self::assertCount(1, $suggestions);
        self::assertSame('La BAnQ.', $glossary->applySpellings('La BANQ.', $suggestions));
    }

    public function testTheConflictsOfAGlossary(): void
    {
        $glossary = $this->glossary(new CountingSource(['default.fr' => [
            GlossaryEntry::create('a', 'Same', 'A.'),
            GlossaryEntry::create('b', 'same', 'B.'),
        ]]));

        self::assertCount(1, $glossary->conflicts(GlossaryScope::of('default', 'fr')));
        self::assertSame([], $glossary->conflicts(GlossaryScope::of('default', 'en')));
    }

    public function testTheDefaultLifetimeInThePool(): void
    {
        $item = $this->createMock(ItemInterface::class);
        $item->expects($this->once())->method('expiresAfter')->with(3600)->willReturnSelf();
        $cache = $this->createMock(CacheInterface::class);
        $cache->expects($this->once())->method('get')->willReturnCallback(static fn (string $key, callable $compute): mixed => $compute($item));
        $urls = new FixedUrls();
        $glossary = new Glossary(new CountingSource(), $urls, new GlossaryLinker($urls), new SpellingCheck(), 'default', $cache);

        self::assertSame([], $glossary->entries(GlossaryScope::of('default', 'fr')));
    }

    public function testTheTextOfAMarkIsEscapedAsHtml5Does(): void
    {
        $glossary = $this->glossary(new CountingSource(['default.fr' => Entries::library()]));

        self::assertSame(
            '<a class="glossary-term" href="/fr/glossary#banq" data-glossary-term="banq">l&apos;&quot;BAnQ&quot;</a>',
            $glossary->mark('banq', GlossaryScope::of('default', 'fr'), 'l\'"BAnQ"'),
        );
    }
}
