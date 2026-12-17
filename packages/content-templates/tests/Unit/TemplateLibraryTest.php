<?php

declare(strict_types=1);

namespace Phil\ContentTemplates\Tests\Unit;

use Phil\ContentTemplates\Context;
use Phil\ContentTemplates\Exception\UnknownTemplate;
use Phil\ContentTemplates\Field;
use Phil\ContentTemplates\InMemoryTemplateStore;
use Phil\ContentTemplates\Purpose;
use Phil\ContentTemplates\Scope;
use Phil\ContentTemplates\Template;
use Phil\ContentTemplates\TemplateLibrary;
use Phil\ContentTemplates\TemplateRenderer;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;

#[CoversClass(TemplateLibrary::class)]
#[CoversClass(UnknownTemplate::class)]
final class TemplateLibraryTest extends TestCase
{
    private InMemoryTemplateStore $store;

    private TemplateLibrary $library;

    private Scope $billing;

    private Scope $access;

    protected function setUp(): void
    {
        $this->billing = Scope::container('queue', 'billing');
        $this->access = Scope::container('queue', 'access');
        $this->store = new InMemoryTemplateStore(
            Template::of('refund', 'Refund sent', Purpose::SupportReply, 'Hello {{ author.name }}, the refund of {{ amount }} is sent.', [Field::text('amount', 'Amount', required: true)], $this->billing),
            Template::of('invoice', 'invoice copy', Purpose::SupportReply, 'Here is the invoice.', scope: $this->billing),
            Template::of('reset', 'Password reset', Purpose::SupportReply, 'Use the reset link.', scope: $this->access),
            Template::of('thanks', 'Thanks', Purpose::SupportReply, 'Thank you!'),
            Template::of('closing', 'Closing', Purpose::SupportReply, 'Closing this request.'),
            Template::of('closing-b', 'closing', Purpose::SupportReply, 'Closing.'),
            Template::of('spam', 'Removed as spam', Purpose::ModerationReply, 'Removed under rule {{ rule }}.', [Field::text('rule', 'Rule')]),
            Template::of('page', 'Page', Purpose::Content, '# {{ parent.title }}', scope: Scope::container('book', '1')),
        );
        $this->library = new TemplateLibrary($this->store, new TemplateRenderer(new MockClock('2026-12-04 10:00:00')));
    }

    public function testTheContainersOwnFirstThenTheGlobalOnesByLabel(): void
    {
        self::assertSame(['invoice', 'refund', 'closing', 'closing-b', 'thanks'], $this->ids($this->library->offered(Purpose::SupportReply, $this->billing)));
        self::assertSame(['reset', 'closing', 'closing-b', 'thanks'], $this->ids($this->library->offered(Purpose::SupportReply, $this->access)));
        self::assertSame(['closing', 'closing-b', 'thanks'], $this->ids($this->library->offered(Purpose::SupportReply)));
        self::assertSame(['closing', 'closing-b', 'thanks'], $this->ids($this->library->offered(Purpose::SupportReply, Scope::global())));
        self::assertSame(['spam'], $this->ids($this->library->offered(Purpose::ModerationReply, $this->billing)));
        self::assertSame([], $this->ids($this->library->offered(Purpose::Content, $this->billing)));
        self::assertSame(['page'], $this->ids($this->library->offered(Purpose::Content, Scope::container('book', '1'))));
    }

    public function testLabelsAreSortedWithoutCase(): void
    {
        $store = new InMemoryTemplateStore(
            Template::of('a', 'Étape', Purpose::Content, ''),
            Template::of('b', 'éclair', Purpose::Content, ''),
            Template::of('c', 'Ésope', Purpose::Content, ''),
            Template::of('d', 'ébène', Purpose::Content, ''),
        );
        $library = new TemplateLibrary($store, new TemplateRenderer(new MockClock()));

        self::assertSame(['d', 'b', 'c', 'a'], $this->ids($library->offered(Purpose::Content)));
    }

    public function testATemplateIsOfferedOnlyInItsContainerAndForItsPurpose(): void
    {
        self::assertSame('refund', $this->library->get('refund', Purpose::SupportReply, $this->billing)->id);
        self::assertSame('thanks', $this->library->get('thanks', Purpose::SupportReply, $this->billing)->id);
        self::assertSame('thanks', $this->library->get('thanks', Purpose::SupportReply)->id);

        foreach ([
            ['refund', Purpose::SupportReply, $this->access],
            ['refund', Purpose::SupportReply, null],
            ['refund', Purpose::ModerationReply, $this->billing],
            ['spam', Purpose::SupportReply, null],
            ['missing', Purpose::SupportReply, $this->billing],
        ] as [$id, $purpose, $container]) {
            try {
                $this->library->get($id, $purpose, $container);
                self::fail(\sprintf('"%s" was offered.', $id));
            } catch (UnknownTemplate $exception) {
                self::assertSame(\sprintf('No template "%s" is offered here.', $id), $exception->getMessage());
            }
        }
    }

    public function testUsingATemplateGivesACopy(): void
    {
        $content = $this->library->use('refund', Purpose::SupportReply, $this->billing, ['amount' => '12 $'], Context::of(['author.name' => 'Ana']), 'fr');

        self::assertSame('Hello Ana, the refund of 12 $ is sent.', $content->text);
        self::assertSame('refund', $content->templateId);

        $this->store->save(Template::of('refund', 'Refund sent', Purpose::SupportReply, 'Changed.', scope: $this->billing));
        self::assertSame('Hello Ana, the refund of 12 $ is sent.', $content->text);
        self::assertSame('Changed.', $this->library->use('refund', Purpose::SupportReply, $this->billing)->text);
    }

    public function testATemplateOfAnotherContainerIsNeverUsed(): void
    {
        $this->expectException(UnknownTemplate::class);

        $this->library->use('refund', Purpose::SupportReply, $this->access, ['amount' => '1']);
    }

    public function testTheDefaultOfTheContainerThenTheGlobalOne(): void
    {
        self::assertNull($this->defaultId(Purpose::SupportReply, $this->billing));

        $this->library->setDefault(Purpose::SupportReply, Scope::global(), 'thanks');
        self::assertSame('thanks', $this->defaultId(Purpose::SupportReply, $this->billing));
        self::assertSame('thanks', $this->defaultId(Purpose::SupportReply));

        $this->library->setDefault(Purpose::SupportReply, $this->billing, 'invoice');
        self::assertSame('invoice', $this->defaultId(Purpose::SupportReply, $this->billing));
        self::assertSame('thanks', $this->defaultId(Purpose::SupportReply, $this->access));
        self::assertNull($this->defaultId(Purpose::ModerationReply, $this->billing));

        $this->library->setDefault(Purpose::SupportReply, $this->billing, 'closing');
        self::assertSame('closing', $this->defaultId(Purpose::SupportReply, $this->billing));

        $this->library->setDefault(Purpose::SupportReply, $this->billing, null);
        self::assertSame('thanks', $this->defaultId(Purpose::SupportReply, $this->billing));
    }

    public function testADefaultNoLongerOfferedIsPassedOver(): void
    {
        $this->library->setDefault(Purpose::SupportReply, Scope::global(), 'thanks');
        $this->library->setDefault(Purpose::SupportReply, $this->billing, 'invoice');

        $this->store->save(Template::of('invoice', 'Invoice copy', Purpose::SupportReply, 'x', scope: $this->access));
        self::assertSame('thanks', $this->defaultId(Purpose::SupportReply, $this->billing));

        $this->store->save(Template::of('invoice', 'Invoice copy', Purpose::ModerationReply, 'x', scope: $this->billing));
        self::assertSame('thanks', $this->defaultId(Purpose::SupportReply, $this->billing));

        $this->store->setDefault($this->billing, Purpose::SupportReply, 'gone');
        self::assertSame('thanks', $this->defaultId(Purpose::SupportReply, $this->billing));
    }

    public function testAGlobalDefaultMustBeGlobal(): void
    {
        $this->store->setDefault(Scope::global(), Purpose::SupportReply, 'refund');

        self::assertNull($this->defaultId(Purpose::SupportReply, $this->billing));
    }

    public function testADefaultMustBeOfferedInItsScope(): void
    {
        $this->expectException(UnknownTemplate::class);
        $this->expectExceptionMessageIsOrContains('No template "reset" is offered here.');

        try {
            $this->library->setDefault(Purpose::SupportReply, $this->billing, 'reset');
        } finally {
            self::assertNull($this->store->defaultOf($this->billing, Purpose::SupportReply));
        }
    }

    public function testAContainerTemplateCannotBeTheGlobalDefault(): void
    {
        $this->expectException(UnknownTemplate::class);

        $this->library->setDefault(Purpose::SupportReply, Scope::global(), 'refund');
    }

    private function defaultId(Purpose $purpose, ?Scope $container = null): ?string
    {
        return $this->library->defaultFor($purpose, $container)?->id;
    }

    /**
     * @param list<Template> $templates
     *
     * @return list<string>
     */
    private function ids(array $templates): array
    {
        return array_map(static fn (Template $template): string => $template->id, $templates);
    }
}
