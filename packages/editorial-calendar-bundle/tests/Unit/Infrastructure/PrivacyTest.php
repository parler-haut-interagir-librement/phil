<?php

declare(strict_types=1);

namespace Phil\EditorialCalendarBundle\Tests\Unit\Infrastructure;

use Phil\EditorialCalendar\ItemState;
use Phil\EditorialCalendarBundle\Infrastructure\Privacy\EditorialCalendarPrivacy;
use Phil\EditorialCalendarBundle\Tests\Unit\Fixture\World;
use Phil\PrivacyBundle\Domain\Retention\ErasureEffect;
use Phil\PrivacyBundle\Domain\Subject\DataSubject;
use Phil\PrivacyBundle\Domain\Subject\ErasureReport;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(EditorialCalendarPrivacy::class)]
final class PrivacyTest extends TestCase
{
    private World $world;

    private EditorialCalendarPrivacy $privacy;

    protected function setUp(): void
    {
        $this->world = new World();
        $this->privacy = new EditorialCalendarPrivacy($this->world->calendar, $this->world->tokens);
    }

    public function testTheExport(): void
    {
        self::assertSame('editorial_calendar', $this->privacy->module()->value);
        self::assertSame([], $this->privacy->export(DataSubject::fromString('ada')));
        $this->world->item('Idea');
        $this->world->item('One', ItemState::Ready, '2026-05-07 12:00', section: 'news');
        $this->world->item('Other', author: 'bob');

        $items = [
            ['title' => 'Idea', 'content' => null, 'language' => 'en', 'section' => null, 'state' => 'idea', 'publish_at' => null],
            ['title' => 'One', 'content' => 'article:one', 'language' => 'en', 'section' => 'news', 'state' => 'ready', 'publish_at' => '2026-05-07T12:00:00+00:00'],
        ];
        self::assertSame(['items' => $items], $this->privacy->export(DataSubject::fromString('ada')));
        $this->world->feeds->issue('ada');
        self::assertSame(['items' => $items, 'feed_address_issued_at' => '2026-05-06T12:00:00+00:00'], $this->privacy->export(DataSubject::fromString('ada')));
    }

    public function testMoreThanABatchOfItems(): void
    {
        foreach (range(1, 201) as $number) {
            $this->world->planner->plan(World::input('Item '.$number));
        }

        $items = $this->privacy->export(DataSubject::fromString('ada'))['items'] ?? null;
        self::assertIsArray($items);
        self::assertCount(201, array_flip(array_filter(array_column($items, 'title'), is_string(...))));
    }

    /**
     * An address cannot be the author of an item, but an account may have it as its identifier.
     */
    public function testAnAccountNamedByAnAddress(): void
    {
        $subject = DataSubject::fromString('ada@site.example');
        $this->world->item();
        $this->world->feeds->issue('ada@site.example');
        self::assertSame(['feed_address_issued_at'], array_keys($this->privacy->export($subject)));
        $this->privacy->erase($subject);
        self::assertSame([], $this->privacy->export($subject));
        self::assertCount(1, (array) ($this->privacy->export(DataSubject::fromString('ada'))['items'] ?? []));
    }

    public function testTheErasureMayBeDoneAgain(): void
    {
        $id = $this->world->item()->id;
        $this->world->feeds->issue('ada');
        $report = ErasureReport::of('editorial_calendar', ['phil_editorial_item' => ErasureEffect::Redacted, 'phil_editorial_feed_token' => ErasureEffect::Deleted]);

        foreach (['ada', 'ada', 'erased'] as $person) {
            self::assertEquals($report, $this->privacy->erase(DataSubject::fromString($person)));
            $this->world->entityManager->clear();
            self::assertSame(['erased', 2], [$this->world->read($id)->item()->author->value, $this->world->read($id)->revision()]);
        }

        self::assertNull($this->world->feeds->issuedAt('ada'));
    }
}
