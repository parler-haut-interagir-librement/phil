<?php

declare(strict_types=1);

namespace Phil\ContentExpiry\Tests\Unit\Content;

use Phil\ContentBundle\Application\Publication\Publication;
use Phil\ContentExpiry\Content\ContentManagerInspector;
use Phil\ContentExpiry\Contract\ContentFacts;
use Phil\ContentExpiry\Tests\Functional\ExpiryTestCase;
use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass(ContentManagerInspector::class)]
#[CoversClass(ContentFacts::class)]
final class ContentManagerInspectorTest extends ExpiryTestCase
{
    public function testEachLanguageStandsOnItsOwn(): void
    {
        $inspector = $this->service(ContentManagerInspector::class);
        $article = $this->written('article', 'en', 'fr');
        self::assertEquals(new ContentFacts(null, null, true), $inspector->inspect(Publication::of($article, 'fr')));

        $this->contents()->publish($article, 'fr');

        self::assertEquals(new ContentFacts(1, self::at('2027-03-01 12:00:00 UTC'), false), $inspector->inspect(Publication::of($article, 'fr')));
        self::assertEquals(new ContentFacts(null, null, true), $inspector->inspect(Publication::of($article, 'en')));
        // Its readers are served the French text, and it is not online for all that.
        self::assertEquals(new ContentFacts(null, null, false), $inspector->inspect(Publication::of($article, 'fr_CA')));

        $this->contents()->edit($article, 'fr', ['excerptTitle' => 'Autre']);
        self::assertEquals(new ContentFacts(1, self::at('2027-03-01 12:00:00 UTC'), true), $inspector->inspect(Publication::of($article, 'fr')));
    }

    public function testTheLanguagesOfAContentAreListed(): void
    {
        $inspector = $this->service(ContentManagerInspector::class);
        $article = $this->online('article', 'fr');
        $this->contents()->edit($article, 'en', ['excerptTitle' => 'Draft']);
        $other = $this->written('article', 'en');
        $this->online('procedure', 'en');

        self::assertEqualsCanonicalizing(['en', 'fr'], array_map(static fn (Publication $publication): string => $publication->locale->value, $inspector->languagesOf($article)));
        self::assertEquals([Publication::of($article, 'fr')], iterator_to_array($inspector->online('article'), false));

        $this->contents()->delete($other);
        self::assertNull($inspector->inspect(Publication::of($other, 'en')));
        self::assertSame([], $inspector->languagesOf($other));
    }
}
