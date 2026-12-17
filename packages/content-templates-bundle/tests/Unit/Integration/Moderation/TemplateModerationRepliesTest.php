<?php

declare(strict_types=1);

namespace Phil\ContentTemplatesBundle\Tests\Unit\Integration\Moderation;

use DateTimeZone;
use Override;
use Phil\ContentTemplates\Exception\MissingFields;
use Phil\ContentTemplates\Exception\UnknownTemplate;
use Phil\ContentTemplates\Field;
use Phil\ContentTemplates\Format;
use Phil\ContentTemplates\InMemoryTemplateStore;
use Phil\ContentTemplates\Purpose;
use Phil\ContentTemplates\Scope;
use Phil\ContentTemplates\Template;
use Phil\ContentTemplates\TemplateLibrary;
use Phil\ContentTemplates\TemplateRenderer;
use Phil\ContentTemplatesBundle\Integration\Moderation\TemplateModerationReplies;
use Phil\ModerationBundle\Application\Contract\CurrentModerator;
use Phil\ModerationBundle\Application\Exception\ModerationRefused;
use Phil\ModerationBundle\Application\Grounds;
use Phil\ModerationBundle\Application\Moderator;
use Phil\ModerationBundle\Application\Role;
use Phil\ModerationBundle\Domain\ValueObject\MemberId;
use Phil\ModerationBundle\Domain\ValueObject\TargetReference;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;

#[CoversClass(TemplateModerationReplies::class)]
final class TemplateModerationRepliesTest extends TestCase
{
    private InMemoryTemplateStore $store;

    private TemplateLibrary $library;

    protected function setUp(): void
    {
        $this->store = new InMemoryTemplateStore();
        // 03:00 in UTC is still the day before in Toronto.
        $this->library = new TemplateLibrary($this->store, new TemplateRenderer(new MockClock('2026-12-17 03:00:00', 'UTC')));
        $forum = Scope::container('moderation-role', 'forum');

        $this->reply('spam', 'Spam', "  Removed on {{ today }} as {{ reason }} ({{ target.type }}, {{ moderator.role }}): {{ facts }}\n", $forum, [Field::text('facts', 'Facts', required: true)]);
        $this->reply('abuse', 'abuse', 'Abuse.', $forum);
        $this->reply('generic', 'Generic', 'Against the rules.');
        $this->reply('wiki', 'Wiki', 'Wiki.', Scope::container('moderation-role', 'wiki'));
        // Between two replies of the role, so that leaving it out leaves no gap in the list.
        $this->reply('markdown', 'Markdown', 'In *bold*.', $forum, format: Format::Markdown);
        $this->store->save(Template::of('canned', 'Canned', Purpose::SupportReply, 'Thanks.', format: Format::Text));
    }

    public function testTheRepliesOfTheRoleThenTheGlobalOnes(): void
    {
        $ids = array_map(static fn (Template $template): string => $template->id, $this->replies('forum')->offered());

        self::assertSame(['abuse', 'spam', 'generic'], $ids);
        self::assertSame(['generic'], array_map(static fn (Template $template): string => $template->id, $this->replies('events')->offered()));
    }

    public function testNoReplyToWhoIsNoModerator(): void
    {
        self::assertSame([], $this->replies(null)->offered());
    }

    public function testAReplyWrittenForTheDecision(): void
    {
        self::assertSame(
            'Removed on 2026-12-17 as spam (forum.post, forum): links to a shop',
            $this->replies('forum')->write('spam', 'spam', TargetReference::of('forum.post', '42'), ['facts' => 'links to a shop']),
        );
    }

    public function testTheDatesInTheTimezoneGiven(): void
    {
        $replies = new TemplateModerationReplies($this->library, $this->moderator('forum'), new DateTimeZone('America/Toronto'));

        self::assertStringStartsWith('Removed on 2026-12-16 ', $replies->write('spam', 'spam', TargetReference::of('forum.post', '42'), ['facts' => 'ads']));
    }

    public function testTheGroundsOfADecision(): void
    {
        $target = TargetReference::of('forum.post', '42');

        self::assertEquals(new Grounds('harassment', 'Abuse.', 'Terms 4.2'), $this->replies('forum')->grounds('abuse', 'harassment', $target, reference: 'Terms 4.2'));
        self::assertEquals(new Grounds('spam', 'Against the rules.'), $this->replies('forum')->grounds('generic', 'spam', $target));
    }

    public function testTheRequiredFieldsLeftBlank(): void
    {
        $this->expectExceptionObject(MissingFields::named(['facts']));

        $this->replies('forum')->write('spam', 'spam', TargetReference::of('forum.post', '42'));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function notOffered(): iterable
    {
        yield 'unknown' => ['nothing'];
        yield 'of another role' => ['wiki'];
        yield 'of another purpose' => ['canned'];
        yield 'not in plain text' => ['markdown'];
    }

    #[DataProvider('notOffered')]
    public function testAReplyNotOfferedIsUnknown(string $id): void
    {
        $this->expectExceptionObject(UnknownTemplate::of($id));

        $this->replies('forum')->write($id, 'spam', TargetReference::of('forum.post', '42'));
    }

    public function testOnlyAModeratorAnswers(): void
    {
        $this->expectExceptionObject(ModerationRefused::because('Only a moderator answers.'));

        $this->replies(null)->write('generic', 'spam', TargetReference::of('forum.post', '42'));
    }

    public function testOnlyOnTheTypesOfTheirRole(): void
    {
        $this->expectExceptionObject(ModerationRefused::because('The role "forum" does not decide on "comment".'));

        $this->replies('forum')->write('generic', 'spam', TargetReference::of('comment', '42'));
    }

    public function testTheVariablesAReplyMayDeclare(): void
    {
        self::assertSame(['today', 'now', 'author.name', 'parent.title', 'reason', 'target.type', 'moderator.role'], array_keys(TemplateModerationReplies::variables()->all()));
        self::assertSame('moderation-role:wiki', TemplateModerationReplies::scope(new Role('wiki', 'ROLE_WIKI'))->key());
    }

    /**
     * @param list<Field> $fields
     */
    private function reply(string $id, string $label, string $body, ?Scope $scope = null, array $fields = [], Format $format = Format::Text): void
    {
        $this->store->save(Template::of($id, $label, Purpose::ModerationReply, $body, $fields, $scope, $format, variables: TemplateModerationReplies::variables()));
    }

    private function replies(?string $role): TemplateModerationReplies
    {
        return new TemplateModerationReplies($this->library, $this->moderator($role));
    }

    private function moderator(?string $role): CurrentModerator
    {
        $moderator = null === $role ? null : new Moderator(MemberId::of('ana'), new Role($role, 'ROLE_MODERATOR', ['forum.post', 'forum.thread']));

        return new readonly class($moderator) implements CurrentModerator {
            public function __construct(private ?Moderator $moderator)
            {
            }

            #[Override]
            public function moderator(): ?Moderator
            {
                return $this->moderator;
            }
        };
    }
}
