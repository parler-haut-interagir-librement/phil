<?php

declare(strict_types=1);

namespace Phil\ContentTemplatesBundle\Tests\Unit\Integration\Helpdesk;

use DateTimeImmutable;
use DateTimeZone;
use Phil\ContentTemplates\Field;
use Phil\ContentTemplates\Format;
use Phil\ContentTemplates\InMemoryTemplateStore;
use Phil\ContentTemplates\Purpose;
use Phil\ContentTemplates\Scope;
use Phil\ContentTemplates\Template;
use Phil\ContentTemplates\TemplateLibrary;
use Phil\ContentTemplates\TemplateRenderer;
use Phil\ContentTemplatesBundle\Integration\Helpdesk\TemplateCannedReplies;
use Phil\ConversationBundle\Domain\ValueObject\ConversationId;
use Phil\HelpdeskBundle\Application\CannedReply;
use Phil\HelpdeskBundle\Domain\Exception\CannedReplyNotFound;
use Phil\HelpdeskBundle\Domain\Model\Ticket;
use Phil\HelpdeskBundle\Domain\Ticket\Status;
use Phil\HelpdeskBundle\Domain\ValueObject\QueueName;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;

#[CoversClass(TemplateCannedReplies::class)]
final class TemplateCannedRepliesTest extends TestCase
{
    private InMemoryTemplateStore $store;

    private TemplateLibrary $library;

    protected function setUp(): void
    {
        $this->store = new InMemoryTemplateStore();
        // 03:00 in UTC is still the day before in Toronto.
        $this->library = new TemplateLibrary($this->store, new TemplateRenderer(new MockClock('2026-12-17 03:00:00', 'UTC')));
        $billing = Scope::container('helpdesk-queue', 'billing');

        $this->reply('thanks', 'Thanks', "  Thank you, {{ name }}.\n\n", fields: [Field::text('name', 'Name')]);
        $this->reply('refund', 'Refund on its way', ['en' => 'Refunded on {{ today }}.', 'fr' => 'Remboursé le {{ today }}.'], $billing);
        $this->reply('status', 'Status', 'Your request ({{ ticket.queue }}) is {{ ticket.status }}.', $billing);
        $this->reply('apology', 'apology', 'Sorry.', $billing);
        $this->reply('shipping', 'Shipping', 'Shipped.', Scope::container('helpdesk-queue', 'shipping'));
        $this->reply('markdown', 'Markdown', 'In *bold*.', format: Format::Markdown);
        $this->reply('filled', 'Filled', 'Order {{ order }}.', fields: [Field::text('order', 'Order', required: true)]);
        $this->store->save(Template::of('page', 'A page', Purpose::Content, 'A page.', format: Format::Text));
    }

    public function testTheRepliesOfTheQueueThenTheGlobalOnes(): void
    {
        $replies = new TemplateCannedReplies($this->library);

        self::assertEquals(
            [new CannedReply('apology', 'apology'), new CannedReply('refund', 'Refund on its way'), new CannedReply('status', 'Status'), new CannedReply('thanks', 'Thanks')],
            $replies->for($this->ticket('billing')),
        );
        self::assertEquals([new CannedReply('thanks', 'Thanks')], $replies->for($this->ticket('tech')));
    }

    public function testAReplyWrittenForTheRequest(): void
    {
        $replies = new TemplateCannedReplies($this->library);

        self::assertSame('Thank you, .', $replies->render('thanks', $this->ticket('billing')));
        self::assertSame('Refunded on 2026-12-17.', $replies->render('refund', $this->ticket('billing'), 'en_CA'));
        self::assertSame('Remboursé le 2026-12-17.', $replies->render('refund', $this->ticket('billing'), 'fr'));
        self::assertSame('Refunded on 2026-12-17.', $replies->render('refund', $this->ticket('billing')));
        self::assertSame('Your request (billing) is waiting.', $replies->render('status', $this->ticket('billing')));
    }

    public function testTheDatesInTheTimezoneGiven(): void
    {
        $replies = new TemplateCannedReplies($this->library, new DateTimeZone('America/Toronto'));

        self::assertSame('Refunded on 2026-12-16.', $replies->render('refund', $this->ticket('billing'), 'en'));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function notOffered(): iterable
    {
        yield 'unknown' => ['nothing'];
        yield 'of another queue' => ['shipping'];
        yield 'of another purpose' => ['page'];
        yield 'not in plain text' => ['markdown'];
        yield 'with a required field' => ['filled'];
    }

    #[DataProvider('notOffered')]
    public function testAReplyNotOfferedIsNotFound(string $id): void
    {
        $this->expectExceptionObject(CannedReplyNotFound::of($id));

        new TemplateCannedReplies($this->library)->render($id, $this->ticket('billing'));
    }

    public function testTheVariablesAReplyMayDeclare(): void
    {
        self::assertSame(['today', 'now', 'author.name', 'parent.title', 'ticket.queue', 'ticket.status'], array_keys(TemplateCannedReplies::variables()->all()));
        self::assertSame('helpdesk-queue:tech', TemplateCannedReplies::scope($this->ticket('tech'))->key());
    }

    /**
     * @param string|non-empty-array<string, string> $body
     * @param list<Field>                            $fields
     */
    private function reply(string $id, string $label, string|array $body, ?Scope $scope = null, Format $format = Format::Text, array $fields = []): void
    {
        $this->store->save(Template::of(
            $id,
            $label,
            Purpose::SupportReply,
            $body,
            $fields,
            $scope,
            $format,
            variables: TemplateCannedReplies::variables(),
        ));
    }

    private function ticket(string $queue): Ticket
    {
        return new Ticket(ConversationId::generate(), QueueName::fromString($queue), null, new DateTimeImmutable('2026-12-01'), Status::Waiting);
    }
}
