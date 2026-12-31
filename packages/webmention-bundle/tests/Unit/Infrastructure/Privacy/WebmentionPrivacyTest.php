<?php

declare(strict_types=1);

namespace Phil\WebmentionBundle\Tests\Unit\Infrastructure\Privacy;

use Phil\PrivacyBundle\Domain\Retention\ErasureEffect;
use Phil\PrivacyBundle\Domain\Subject\DataSubject;
use Phil\PrivacyBundle\Domain\Subject\ErasureReport;
use Phil\WebmentionBundle\Application\AddressSubjects;
use Phil\WebmentionBundle\Application\AuthorMentions;
use Phil\WebmentionBundle\Application\Event\MentionWithdrawn;
use Phil\WebmentionBundle\Application\MentionEvents;
use Phil\WebmentionBundle\Application\Mentions;
use Phil\WebmentionBundle\Domain\MentionKind;
use Phil\WebmentionBundle\Domain\ValueObject\Author;
use Phil\WebmentionBundle\Infrastructure\Memory\InMemoryMentionStore;
use Phil\WebmentionBundle\Infrastructure\Privacy\WebmentionPrivacy;
use Phil\WebmentionBundle\Tests\Fixtures\RecordedEvents;
use Phil\WebmentionBundle\Tests\Fixtures\Web;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(WebmentionPrivacy::class)]
final class WebmentionPrivacyTest extends TestCase
{
    private const string BOB = 'bbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbb';

    private InMemoryMentionStore $store;

    private RecordedEvents $events;

    private WebmentionPrivacy $privacy;

    protected function setUp(): void
    {
        $this->store = new InMemoryMentionStore();
        $this->events = new RecordedEvents();
        $this->privacy = new WebmentionPrivacy(new AuthorMentions($this->store, new Mentions($this->store, new MentionEvents($this->events))), new AddressSubjects());
        $this->store->save(Web::mention()->verified(MentionKind::Reply, Author::of('Ada', 'https://source.example/'), 'Hello', Web::at('2026-12-04 09:00:00'), true, Web::at('2026-12-05 11:00:00')));
        $this->store->save(Web::mention('https://source.example/notes/2', id: str_repeat('a', 32)));
        $this->store->save(Web::mention('https://other.example/', id: self::BOB));
    }

    public function testTheExportGivesWhatIsKeptOfThePagesOfThePerson(): void
    {
        self::assertSame('webmention', $this->privacy->module()->value);
        self::assertSame(['mentions' => [
            [
                'source' => Web::SOURCE,
                'target' => Web::TARGET,
                'kind' => 'reply',
                'author' => ['name' => 'Ada', 'url' => 'https://source.example/'],
                'content' => 'Hello',
                'published' => '2026-12-04T09:00:00+00:00',
                'received_at' => '2026-12-05T10:00:00+00:00',
                'verified_at' => '2026-12-05T11:00:00+00:00',
            ],
            [
                'source' => 'https://source.example/notes/2',
                'target' => Web::TARGET,
                'kind' => 'mention',
                'author' => null,
                'content' => '',
                'published' => null,
                'received_at' => '2026-12-05T10:00:00+00:00',
                'verified_at' => null,
            ],
        ]], $this->privacy->export(DataSubject::fromString('https://source.example')));
        self::assertSame([], $this->privacy->export(DataSubject::fromString('user:42')));
    }

    public function testTheErasureDeletesThemAndWithdrawsThoseShown(): void
    {
        $subject = DataSubject::fromString('https://source.example');
        $report = ErasureReport::of('webmention', ['phil_webmention_mentions' => ErasureEffect::Deleted]);

        self::assertEquals($report, $this->privacy->erase($subject));
        self::assertEquals([$this->store->find(self::BOB)], $this->store->after(null, 10));
        self::assertCount(1, $this->events->events);
        self::assertInstanceOf(MentionWithdrawn::class, $this->events->events[0]);
        self::assertEquals($report, $this->privacy->erase($subject));
        self::assertSame([], $this->privacy->export($subject));
    }
}
