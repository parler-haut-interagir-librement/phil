<?php

declare(strict_types=1);

namespace Phil\ModerationBundle\Tests\Unit\Domain;

use DateTimeImmutable;
use Phil\ModerationBundle\Domain\Exception\InvalidModeration;
use Phil\ModerationBundle\Domain\Identifiers;
use Phil\ModerationBundle\Domain\Status\AppealOutcome;
use Phil\ModerationBundle\Domain\Status\DecisionAction;
use Phil\ModerationBundle\Domain\Status\Ground;
use Phil\ModerationBundle\Domain\Status\ReportSource;
use Phil\ModerationBundle\Domain\ValueObject\Appeal;
use Phil\ModerationBundle\Domain\ValueObject\Decision;
use Phil\ModerationBundle\Domain\ValueObject\Deferral;
use Phil\ModerationBundle\Domain\ValueObject\MemberId;
use Phil\ModerationBundle\Domain\ValueObject\MemberNote;
use Phil\ModerationBundle\Domain\ValueObject\QueueItem;
use Phil\ModerationBundle\Domain\ValueObject\Report;
use Phil\ModerationBundle\Domain\ValueObject\StatementOfReasons;
use Phil\ModerationBundle\Domain\ValueObject\TargetReference;
use Phil\ModerationBundle\Tests\Fixture\Refusals;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(MemberId::class)]
#[CoversClass(TargetReference::class)]
#[CoversClass(Identifiers::class)]
#[CoversClass(Report::class)]
#[CoversClass(Decision::class)]
#[CoversClass(MemberNote::class)]
#[CoversClass(QueueItem::class)]
#[CoversClass(DecisionAction::class)]
#[CoversClass(Ground::class)]
#[CoversClass(StatementOfReasons::class)]
#[CoversClass(InvalidModeration::class)]
#[CoversClass(Appeal::class)]
#[CoversClass(Deferral::class)]
#[CoversClass(AppealOutcome::class)]
final class DomainTest extends TestCase
{
    use Refusals;

    private const string ID = '0123456789abcdef0123456789abcdef';

    private const string UUID = '01890a5d-ac96-774b-bcce-b302099a8057';

    private const string UUID_V7 = '/^[0-9a-f]{8}-[0-9a-f]{4}-7[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/D';

    public function testAMemberIsAStableIdentifier(): void
    {
        self::assertSame('m-1', MemberId::of('m-1')->value);
        self::assertSame(str_repeat('x', 190), MemberId::of(str_repeat('x', 190))->value);
        self::assertSame('a@b', MemberId::of('a@b')->value);
        self::assertSame('a@b.c@d', MemberId::of('a@b.c@d')->value);
        self::assertSame('a@b@c.d', MemberId::of('a@b@c.d')->value);
        self::assertNull(MemberId::orNull(null));
        self::assertSame('m-2', MemberId::orNull('m-2')?->value);
        self::assertTrue(MemberId::of('m-1')->equals(MemberId::of('m-1')));
        self::assertFalse(MemberId::of('m-1')->equals(MemberId::of('m-2')));
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function badMembers(): iterable
    {
        yield 'empty' => ['', 'visible characters'];
        yield 'too long' => [str_repeat('x', 191), 'visible characters'];
        yield 'a space' => ['a b', 'visible characters'];
        yield 'a final space' => ['ann ', 'visible characters'];
        yield 'a delete' => ["a\x7F", 'visible characters'];
        yield 'an address' => ['someone@example.org', 'never an e-mail address'];
    }

    #[DataProvider('badMembers')]
    public function testAMemberIsRefused(string $value, string $message): void
    {
        self::assertRefused(InvalidModeration::class, $message, static fn (): MemberId => MemberId::of($value));
    }

    public function testATargetIsATypeAndAnIdentifier(): void
    {
        $target = TargetReference::of('forum.post', '42');

        self::assertSame('forum.post', $target->type);
        self::assertSame('42', $target->id);
        self::assertTrue($target->equals(TargetReference::of('forum.post', '42')));
        self::assertFalse($target->equals(TargetReference::of('forum.post', '43')));
        self::assertFalse($target->equals(TargetReference::of('comment', '42')));
        self::assertSame(str_repeat('9', 190), TargetReference::of('a', str_repeat('9', 190))->id);
        self::assertSame('a_b-c.d', TargetReference::of('a_b-c.d', '1')->type);
    }

    /**
     * @return iterable<string, array{string, string, string}>
     */
    public static function badTargets(): iterable
    {
        yield 'an uppercase type' => ['Post', '1', 'is not a target type'];
        yield 'a type too long' => ['a'.str_repeat('b', 64), '1', 'is not a target type'];
        yield 'a type with a newline' => ["post\n", '1', 'is not a target type'];
        yield 'an empty identifier' => ['post', '', 'visible characters'];
        yield 'an identifier too long' => ['post', str_repeat('9', 191), 'visible characters'];
        yield 'an identifier with a space' => ['post', '4 2', 'visible characters'];
        yield 'an identifier with a final space' => ['post', '42 ', 'visible characters'];
    }

    #[DataProvider('badTargets')]
    public function testATargetIsRefused(string $type, string $id, string $message): void
    {
        self::assertRefused(InvalidModeration::class, $message, static fn (): TargetReference => TargetReference::of($type, $id));
    }

    public function testTheIdentifiersAndCodes(): void
    {
        self::assertMatchesRegularExpression(self::UUID_V7, Identifiers::generate());
        self::assertSame(self::UUID, Identifiers::check(self::UUID, 'A thing'));
        self::assertRefused(InvalidModeration::class, 'A thing is identified by a lowercase UUID, or 32 lowercase hexadecimal characters.', static fn (): string => Identifiers::check(strtoupper(self::UUID), 'A thing'));
        self::assertRefused(InvalidModeration::class, 'A thing is identified by a lowercase UUID, or 32 lowercase hexadecimal characters.', static fn (): string => Identifiers::check('g'.self::UUID, 'A thing'));
        self::assertRefused(InvalidModeration::class, 'A thing is identified by a lowercase UUID, or 32 lowercase hexadecimal characters.', static fn (): string => Identifiers::check(self::UUID."\n", 'A thing'));
        self::assertNotSame(Identifiers::generate(), Identifiers::generate());
        self::assertSame(self::ID, Identifiers::check(self::ID, 'A thing'));
        self::assertRefused(InvalidModeration::class, 'A thing is identified by a lowercase UUID, or 32 lowercase hexadecimal characters.', static fn (): string => Identifiers::check('g'.self::ID, 'A thing'));
        self::assertSame('a_b-1', Identifiers::code('a_b-1', 'a code'));
        self::assertNull(Identifiers::text('   ', 10, 'A text'));
        self::assertNull(Identifiers::text(null, 10, 'A text'));
        self::assertSame('éééééééééé', Identifiers::text(' éééééééééé ', 10, 'A text'));
        self::assertRefused(InvalidModeration::class, 'A thing is identified by a lowercase UUID, or 32 lowercase hexadecimal characters.', static fn (): string => Identifiers::check(self::ID."\n", 'A thing'));
        self::assertRefused(InvalidModeration::class, '"A" is not a code', static fn (): string => Identifiers::code('A', 'a code'));
        self::assertRefused(InvalidModeration::class, 'A text has at most 10 characters.', static fn (): ?string => Identifiers::text(str_repeat('é', 11), 10, 'A text'));
    }

    public function testAReport(): void
    {
        $at = new DateTimeImmutable('2026-11-13 10:00:00 UTC');
        $report = Report::file(TargetReference::of('comment', '7'), ReportSource::Member, 'spam', MemberId::of('m-1'), '  Buy now  ', $at);

        self::assertMatchesRegularExpression(self::UUID_V7, $report->id);
        self::assertSame('Buy now', $report->comment);
        self::assertSame($at, $report->reportedAt);
        self::assertSame('spam', $report->reason);
        self::assertSame(ReportSource::Member, $report->source);
        self::assertTrue($report->isOpen());
        self::assertFalse(new Report(self::ID, $report->target, ReportSource::Member, 'spam', null, null, $at, self::ID)->isOpen());
        self::assertSame(1000, mb_strlen(new Report(self::ID, $report->target, ReportSource::Member, 'spam', null, str_repeat('é', 1000), $at)->comment ?? ''));
        self::assertRefused(InvalidModeration::class, 'A comment has at most 1000 characters.', static fn (): Report => new Report(self::ID, $report->target, ReportSource::Member, 'spam', null, str_repeat('é', 1001), $at));
        self::assertRefused(InvalidModeration::class, 'is not a reason', static fn (): Report => new Report(self::ID, $report->target, ReportSource::Member, 'Spam', null, null, $at));
        self::assertRefused(InvalidModeration::class, 'A decision is identified', static fn (): Report => new Report(self::ID, $report->target, ReportSource::Member, 'spam', null, null, $at, 'x'));
        self::assertRefused(InvalidModeration::class, 'A report is identified', static fn (): Report => new Report('x', $report->target, ReportSource::Member, 'spam', null, null, $at));
    }

    public function testADecision(): void
    {
        $at = new DateTimeImmutable('2026-11-13 10:00:00 UTC');
        $target = TargetReference::of('comment', '7');
        $decision = new Decision(self::ID, $target, DecisionAction::Hide, MemberId::of('m-1'), 'moderator', ' Off topic ', ' Third time ', MemberId::of('m-2'), $at);

        self::assertSame('Off topic', $decision->publicReason);
        self::assertSame('Third time', $decision->note);
        self::assertTrue($decision->public);
        self::assertFalse(new Decision(self::ID, $target, DecisionAction::Hide, null, 'moderator', null, null, null, $at, false)->public);
        self::assertSame(500, mb_strlen(new Decision(self::ID, $target, DecisionAction::Hide, null, 'moderator', str_repeat('é', 500), str_repeat('é', 2000), null, $at)->publicReason ?? ''));
        self::assertRefused(InvalidModeration::class, 'A public reason has at most 500', static fn (): Decision => new Decision(self::ID, $target, DecisionAction::Hide, null, 'moderator', str_repeat('é', 501), null, null, $at));
        self::assertRefused(InvalidModeration::class, 'A note has at most 2000', static fn (): Decision => new Decision(self::ID, $target, DecisionAction::Hide, null, 'moderator', null, str_repeat('é', 2001), null, $at));
        self::assertRefused(InvalidModeration::class, 'is not a role', static fn (): Decision => new Decision(self::ID, $target, DecisionAction::Hide, null, 'Moderator', null, null, null, $at));
        self::assertRefused(InvalidModeration::class, 'A decision is identified', static fn (): Decision => new Decision('x', $target, DecisionAction::Hide, null, 'moderator', null, null, null, $at));
    }

    public function testANote(): void
    {
        $at = new DateTimeImmutable('2026-11-13 10:00:00 UTC');
        $note = new MemberNote(self::ID, MemberId::of('m-2'), MemberId::of('m-1'), '  Warned twice  ', $at);

        self::assertSame('Warned twice', $note->body);
        self::assertSame(5000, mb_strlen(new MemberNote(self::ID, MemberId::of('m-2'), null, str_repeat('é', 5000), $at)->body));
        self::assertRefused(InvalidModeration::class, 'A note is not empty.', static fn (): MemberNote => new MemberNote(self::ID, MemberId::of('m-2'), null, '  ', $at));
        self::assertRefused(InvalidModeration::class, 'A note has at most 5000', static fn (): MemberNote => new MemberNote(self::ID, MemberId::of('m-2'), null, str_repeat('é', 5001), $at));
        self::assertRefused(InvalidModeration::class, 'A note is identified', static fn (): MemberNote => new MemberNote('x', MemberId::of('m-2'), null, 'Hi', $at));
    }

    public function testWhatChangesATargetAndWhatIsHeld(): void
    {
        self::assertSame(
            ['approve', 'hide', 'restore', 'remove'],
            array_values(array_map(static fn (DecisionAction $action): string => $action->value, array_filter(DecisionAction::cases(), static fn (DecisionAction $action): bool => $action->changesTarget()))),
        );

        $at = new DateTimeImmutable('2026-11-13 10:00:00 UTC');
        $target = TargetReference::of('comment', '7');
        self::assertFalse(new QueueItem($target, 1, $at, $at, ['spam'], [ReportSource::Member, ReportSource::TrustedHide])->isHeld());
        self::assertTrue(new QueueItem($target, 1, $at, $at, [], [ReportSource::Sandbox])->isHeld());
        self::assertTrue(new QueueItem($target, 1, $at, $at, [], [ReportSource::Member, ReportSource::WatchedWords])->isHeld());
    }

    public function testWhatRestrictsTheAuthor(): void
    {
        self::assertSame(
            ['hide', 'remove', 'warn'],
            array_values(array_map(static fn (DecisionAction $action): string => $action->value, array_filter(DecisionAction::cases(), static fn (DecisionAction $action): bool => $action->restricts()))),
        );
        self::assertSame(['terms', 'illegal'], array_map(static fn (Ground $ground): string => $ground->value, Ground::cases()));
    }

    public function testAnAppeal(): void
    {
        $filed = Appeal::file(str_repeat('d', 32), TargetReference::of('forum.post', '1'), MemberId::of('author'), '  Wrong.  ', new DateTimeImmutable('2026-11-13 10:00 UTC'));

        self::assertMatchesRegularExpression(Identifiers::PATTERN, $filed->id);
        self::assertSame('Wrong.', $filed->statement);
        self::assertTrue($filed->isOpen());
        self::assertNull($filed->response);
        self::assertSame(str_repeat('é', 2000), Appeal::file(str_repeat('d', 32), TargetReference::of('forum.post', '1'), MemberId::of('author'), str_repeat('é', 2000), new DateTimeImmutable())->statement);

        $resolved = $filed->resolve(AppealOutcome::Upheld, MemberId::of('admin-1'), 'administrator', ' It stands. ', new DateTimeImmutable('2026-11-14 10:00 UTC'));
        self::assertFalse($resolved->isOpen());
        self::assertSame('It stands.', $resolved->response);
        self::assertSame($filed->id, $resolved->id);
        self::assertSame($filed->filedAt, $resolved->filedAt);
        self::assertSame(str_repeat('é', 2000), $filed->resolve(AppealOutcome::Upheld, MemberId::of('admin-1'), 'administrator', str_repeat('é', 2000), new DateTimeImmutable())->response);

        $at = new DateTimeImmutable();
        $target = TargetReference::of('forum.post', '1');
        $author = MemberId::of('author');
        $id = str_repeat('a', 32);
        $decision = str_repeat('d', 32);
        foreach ([
            ['An appeal says why the decision is contested.', static fn (): Appeal => new Appeal($id, $decision, $target, $author, ' ', $at)],
            ['An appeal has at most 2000 characters.', static fn (): Appeal => new Appeal($id, $decision, $target, $author, str_repeat('é', 2001), $at)],
            ['An appeal is identified', static fn (): Appeal => new Appeal('nope', $decision, $target, $author, 'Wrong.', $at)],
            ['A decision is identified', static fn (): Appeal => new Appeal($id, 'nope', $target, $author, 'Wrong.', $at)],
            ['An open appeal has no answer yet.', static fn (): Appeal => new Appeal($id, $decision, $target, $author, 'Wrong.', $at, reviewerRole: 'administrator')],
            ['An open appeal has no answer yet.', static fn (): Appeal => new Appeal($id, $decision, $target, $author, 'Wrong.', $at, response: 'Yes.')],
            ['An open appeal has no answer yet.', static fn (): Appeal => new Appeal($id, $decision, $target, $author, 'Wrong.', $at, resolvedAt: $at)],
            ['A resolved appeal has the role that reviewed it', static fn (): Appeal => new Appeal($id, $decision, $target, $author, 'Wrong.', $at, AppealOutcome::Upheld, null, null, 'Yes.', $at)],
            ['A resolved appeal has the role that reviewed it', static fn (): Appeal => new Appeal($id, $decision, $target, $author, 'Wrong.', $at, AppealOutcome::Upheld, null, 'administrator', null, $at)],
            ['A resolved appeal has the role that reviewed it', static fn (): Appeal => new Appeal($id, $decision, $target, $author, 'Wrong.', $at, AppealOutcome::Upheld, null, 'administrator', 'Yes.')],
            ['is not a role', static fn (): Appeal => new Appeal($id, $decision, $target, $author, 'Wrong.', $at, AppealOutcome::Upheld, null, 'Admin', 'Yes.', $at)],
            ['An answer has at most 2000 characters.', static fn (): Appeal => $filed->resolve(AppealOutcome::Upheld, $author, 'administrator', str_repeat('é', 2001), $at)],
            ['The answer to an appeal tells the member why.', static fn (): Appeal => $filed->resolve(AppealOutcome::Upheld, $author, 'administrator', null, $at)],
            ['The appeal is already resolved.', static fn (): Appeal => $resolved->resolve(AppealOutcome::Reversed, $author, 'administrator', 'Yes.', $at)],
        ] as [$message, $build]) {
            self::assertRefused(InvalidModeration::class, $message, $build);
        }
    }

    public function testADeferral(): void
    {
        $at = new DateTimeImmutable('2026-11-13 10:00 UTC');
        $target = TargetReference::of('forum.post', '1');
        $deferral = new Deferral($target, '  Court.  ', $at->modify('+90 days'), null, 'moderator', $at);

        self::assertSame('Court.', $deferral->reason);
        self::assertTrue($deferral->isPendingAt($at->modify('+90 days -1 second')));
        self::assertFalse($deferral->isPendingAt($at->modify('+90 days')));
        self::assertSame(str_repeat('é', 500), new Deferral($target, str_repeat('é', 500), $at->modify('+1 second'), null, 'moderator', $at)->reason);

        foreach ([
            ['A deferral says why the reports wait.', static fn (): Deferral => new Deferral($target, null, $at->modify('+1 day'), null, 'moderator', $at)],
            ['A motive has at most 500 characters.', static fn (): Deferral => new Deferral($target, str_repeat('é', 501), $at->modify('+1 day'), null, 'moderator', $at)],
            ['A deferral resumes after the moment it is made.', static fn (): Deferral => new Deferral($target, 'Court.', $at, null, 'moderator', $at)],
            ['A deferral resumes within 90 days.', static fn (): Deferral => new Deferral($target, 'Court.', $at->modify('+90 days +1 second'), null, 'moderator', $at)],
            ['is not a role', static fn (): Deferral => new Deferral($target, 'Court.', $at->modify('+1 day'), null, 'Moderator', $at)],
        ] as [$message, $build]) {
            self::assertRefused(InvalidModeration::class, $message, $build);
        }
    }

    public function testAStatementOfReasons(): void
    {
        $at = new DateTimeImmutable('2026-11-13 10:00:00 UTC');
        $make = static fn (string $id = self::ID, string $decision = self::ID, DecisionAction $action = DecisionAction::Hide, string $reason = 'spam', Ground $ground = Ground::Terms, ?string $reference = null, ?string $explanation = ' Facts '): StatementOfReasons => new StatementOfReasons($id, $decision, MemberId::of('m-1'), TargetReference::of('comment', '7'), $action, $reason, $ground, $reference, $explanation, true, false, $at);

        $statement = $make(reference: '  ');

        self::assertSame('Facts', $statement->explanation);
        self::assertNull($statement->reference);
        self::assertSame('A law', $make(ground: Ground::Illegal, reference: ' A law ')->reference);
        self::assertSame(str_repeat('é', 255), $make(reference: str_repeat('é', 255))->reference);
        self::assertSame(str_repeat('é', 2000), $make(explanation: str_repeat('é', 2000))->explanation);

        self::assertRefused(InvalidModeration::class, 'A statement of reasons is identified', static fn (): StatementOfReasons => $make(id: 'x'));
        self::assertRefused(InvalidModeration::class, 'A decision is identified', static fn (): StatementOfReasons => $make(decision: 'x'));
        self::assertRefused(InvalidModeration::class, 'is not a reason', static fn (): StatementOfReasons => $make(reason: 'Spam'));
        self::assertRefused(InvalidModeration::class, 'The action "restore" restricts nothing: no statement of reasons follows it.', static fn (): StatementOfReasons => $make(action: DecisionAction::Restore));
        self::assertRefused(InvalidModeration::class, 'A reference has at most 255', static fn (): StatementOfReasons => $make(reference: str_repeat('é', 256)));
        self::assertRefused(InvalidModeration::class, 'An explanation has at most 2000', static fn (): StatementOfReasons => $make(explanation: str_repeat('é', 2001)));
        self::assertRefused(InvalidModeration::class, 'A statement of reasons explains the facts the decision rests on.', static fn (): StatementOfReasons => $make(explanation: null));
        self::assertRefused(InvalidModeration::class, 'A restriction for illegal content names the law it rests on.', static fn (): StatementOfReasons => $make(ground: Ground::Illegal, reference: ' '));
    }
}
