<?php

declare(strict_types=1);

namespace Phil\ContentExpiry\Tests\Unit\Action;

use Phil\ContentBundle\Application\ContentStatus;
use Phil\ContentBundle\Application\Publication\Publication;
use Phil\ContentExpiry\Action\MoveToSection;
use Phil\ContentExpiry\Action\UnpublishContent;
use Phil\ContentExpiry\Exception\ActionRefused;
use Phil\ContentExpiry\Exception\ContentGone;
use Phil\ContentExpiry\Tests\Functional\ExpiryTestCase;
use Phil\ContentExpiry\Tests\Unit\Fixture\World;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\TestWith;

#[CoversClass(MoveToSection::class)]
#[CoversClass(UnpublishContent::class)]
final class MoveToSectionTest extends ExpiryTestCase
{
    /**
     * An edit of one language puts every other in `draft`: the second one was always refused, and the section its
     * languages share was not published there.
     */
    #[TestWith(['article'])]
    #[TestWith(['procedure'])]
    public function testEveryLanguageMoves(string $kind): void
    {
        $move = $this->service(MoveToSection::class);
        $content = $this->online($kind, 'en', 'fr');

        foreach (['en', 'fr'] as $locale) {
            $move->apply(Publication::of($content, $locale), 'archives');
            $live = $this->contents()->live($content, $locale);
            self::assertSame(['archives', 'Secret '.$locale], [$live['section'], $live['excerptTitle']]);
        }

        $versions = $this->contents()->status($content);
        $move->apply(Publication::of($content, 'fr'), 'archives');
        self::assertEquals($versions, $this->contents()->status($content));
    }

    /**
     * Publishing it would put unfinished work online.
     *
     * @param array<string, mixed> $data
     */
    #[TestWith(['fr', ['excerptTitle' => 'Pas fini'], 'fr'])]
    #[TestWith(['en', ['excerptImage' => 'shared.png'], 'fr'])]
    public function testADraftInProgressIsNotPublished(string $edited, array $data, string $moved): void
    {
        $content = $this->online('article', 'en', 'fr');
        $this->contents()->edit($content, $edited, $data);

        try {
            $this->service(MoveToSection::class)->apply(Publication::of($content, $moved), 'archives');
            self::fail('A draft is in progress.');
        } catch (ActionRefused $actionRefused) {
            self::assertSame('The content has a draft in progress, which the move would publish.', $actionRefused->getMessage());
            self::assertNull($this->contents()->live($content, $moved)['section']);
            self::assertNull($this->contents()->draft($content, $moved)['section']);
        }
    }

    public function testAContentThatIsGoneIsNeitherMovedNorTakenOffline(): void
    {
        $gone = World::page(kind: 'article');
        $this->service(UnpublishContent::class)->apply($gone, null);

        $this->expectExceptionObject(ContentGone::named('article:1@en'));
        $this->service(MoveToSection::class)->apply($gone, 'archives');
    }

    public function testAContentOfflineIsFiledWithoutBeingPublished(): void
    {
        $content = $this->written('article', 'en');
        $move = $this->service(MoveToSection::class);
        $move->apply(Publication::of($content, 'en'), 'archives');
        $move->apply(Publication::of($content, 'en'), 'archives');

        self::assertSame('archives', $this->contents()->draft($content, 'en')['section']);
        self::assertNull($this->contents()->status($content)[0]->liveVersion);
        self::assertSame(['move', false], [$move->name(), $move->hides()]);
    }

    public function testAMoveNeedsASection(): void
    {
        $this->expectExceptionObject(ActionRefused::because('A move needs the section to move to.'));

        $this->service(MoveToSection::class)->apply(Publication::of($this->online('article', 'en'), 'en'), null);
    }

    public function testAContentIsTakenOfflineOnce(): void
    {
        $content = $this->online('article', 'en', 'fr');
        $unpublish = $this->service(UnpublishContent::class);
        $unpublish->apply(Publication::of($content, 'en'), null);
        $unpublish->apply(Publication::of($content, 'en'), null);

        self::assertEqualsCanonicalizing([['en', null], ['fr', 1]], array_map(static fn (ContentStatus $status): array => [$status->locale, $status->liveVersion], $this->contents()->status($content)));
        self::assertSame('Secret en', $this->contents()->draft($content, 'en')['excerptTitle']);
        self::assertSame(['unpublish', true], [$unpublish->name(), $unpublish->hides()]);
    }
}
