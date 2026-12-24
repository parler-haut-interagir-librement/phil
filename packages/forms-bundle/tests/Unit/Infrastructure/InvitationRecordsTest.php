<?php

declare(strict_types=1);

namespace Phil\FormsBundle\Tests\Unit\Infrastructure;

use DateTimeImmutable;
use Override;
use Phil\AccessLinks\AccessLinks;
use Phil\AccessLinks\InMemoryInvitationStore;
use Phil\AccessLinks\TokenHasher;
use Phil\FormsBundle\Application\HmacEmailDigester;
use Phil\FormsBundle\Application\Retention;
use Phil\FormsBundle\Application\Submissions;
use Phil\FormsBundle\Domain\Model\Entry;
use Phil\FormsBundle\Domain\Model\Form;
use Phil\FormsBundle\Infrastructure\AccessLinks\AccessLinksPersonalLinks;
use Phil\FormsBundle\Infrastructure\AccessLinks\InvitationRecords;
use Phil\FormsBundle\Infrastructure\Console\PurgeEntriesCommand;
use Phil\FormsBundle\Infrastructure\Doctrine\DoctrineFormRepository;
use Phil\FormsBundle\Infrastructure\Privacy\FormEntriesPrivacy;
use Phil\FormsBundle\Tests\Unit\Fixtures\Database;
use Phil\FormsBundle\Tests\Unit\Fixtures\Forms;
use Phil\PrivacyBundle\Domain\Retention\ErasureEffect;
use Phil\PrivacyBundle\Domain\Subject\DataSubject;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\Routing\Generator\UrlGenerator;
use Symfony\Component\Routing\RequestContext;
use Symfony\Component\Routing\Route;
use Symfony\Component\Routing\RouteCollection;

/**
 * An invitation by a personal link names a person: it is exported, erased and purged as their entries are.
 */
#[CoversClass(InvitationRecords::class)]
#[CoversClass(FormEntriesPrivacy::class)]
#[CoversClass(PurgeEntriesCommand::class)]
#[CoversClass(Retention::class)]
final class InvitationRecordsTest extends TestCase
{
    private const string OTHER_CAMPAIGN = 'phil_poll:inscription';

    private MockClock $clock;

    private InMemoryInvitationStore $store;

    private DoctrineFormRepository $repository;

    private Form $form;

    private AccessLinksPersonalLinks $links;

    private InvitationRecords $records;

    private FormEntriesPrivacy $privacy;

    #[Override]
    protected function setUp(): void
    {
        $this->clock = new MockClock(new DateTimeImmutable('2026-12-01 12:00 UTC'), 'America/Toronto');
        $this->store = new InMemoryInvitationStore();
        $this->repository = new DoctrineFormRepository(Database::entityManager());
        $this->form = Forms::registration();
        $this->form->keepFor(3);

        $this->repository->save($this->form);
        $routes = new RouteCollection();
        $routes->add('phil_forms_form', new Route('/forms/{key}'));

        $this->links = new AccessLinksPersonalLinks($this->store, new TokenHasher(str_repeat('k', 32)), new UrlGenerator($routes, new RequestContext(host: 'jeux.example', scheme: 'https')), $this->clock);
        $this->records = new InvitationRecords($this->store, $this->clock);
        $this->privacy = new FormEntriesPrivacy($this->repository, new HmacEmailDigester('key'), links: $this->records);
    }

    public function testAnInvitationWithoutAnswerIsExported(): void
    {
        $this->invite('member-7', '+9 days');
        $this->invite('member-8', '+9 days');

        self::assertSame(['invitations' => [[
            'form' => 'inscription',
            'recipient' => 'member-7',
            'invited_at' => '2026-12-01T12:00:00+00:00',
            'opens_at' => '2026-12-01T12:00:00+00:00',
            'closes_at' => '2026-12-10T12:00:00+00:00',
            'expires_at' => '2026-12-10T12:00:00+00:00',
            'reminders_sent' => 0,
            'answered_at' => null,
            'answer' => null,
            'revoked_at' => null,
        ]]], $this->privacy->export(DataSubject::fromString('member-7')));
        self::assertSame([], $this->privacy->export(DataSubject::fromString('member-9')));
    }

    public function testTheAnswerAndTheRevocationAreExported(): void
    {
        $entry = $this->answer($this->invite('member-7', '+9 days'), 'member-7');
        $this->clock->modify('+1 hour');
        $this->library()->revoke($this->store->ofRecipient('member-7', '')[0]->id);

        $export = $this->privacy->export(DataSubject::fromString('member-7'));
        self::assertSame(['entries', 'invitations'], array_keys($export));
        $invitation = $this->records->about('member-7')[0];
        self::assertSame([$entry->id, '2026-12-01T12:00:00+00:00', '2026-12-01T13:00:00+00:00'], [$invitation['answer'], $invitation['answered_at'], $invitation['revoked_at']]);
    }

    public function testErasingClosesTheLinkAndLeavesTheOthers(): void
    {
        $token = $this->invite('member-7', '+9 days');
        $other = $this->invite('member-8', '+9 days');
        $this->library()->invite(self::OTHER_CAMPAIGN, 'member-7', $this->clock->now()->modify('+9 days'));

        $report = $this->privacy->erase(DataSubject::fromString('member-7'));

        self::assertSame(['phil_form_entry' => ErasureEffect::Deleted, 'phil_access_link_invitation' => ErasureEffect::Deleted], $report->effects);
        self::assertNull($this->links->open($this->form, $token));
        self::assertNotNull($this->links->open($this->form, $other));
        self::assertSame([self::OTHER_CAMPAIGN], array_column($this->store->ofRecipient('member-7', ''), 'campaign'), 'an invitation of another package is its own to erase');
        self::assertNotNull($this->links->open($this->form, $this->invite('member-7', '+9 days')), 'the person can be invited again');
    }

    /**
     * A data subject holds no whitespace: such a recipient is named by the key of their entries, which the invitation
     * does not have.
     */
    public function testErasingAnEntryTakesTheInvitationItAnswered(): void
    {
        $this->answer($this->invite('Jean Dupont', '+9 days'), 'Jean Dupont');

        $this->privacy->erase(DataSubject::fromString(Entry::subjectKey('Jean Dupont')));

        self::assertSame([], $this->records->about('Jean Dupont'));
        self::assertSame([], $this->repository->entries($this->form));
    }

    public function testAnEntryPurgedBeforeItsLinkExpiresTakesTheInvitation(): void
    {
        $this->answer($this->invite('member-7', '+1 month'), 'member-7');
        $this->invite('member-8', '+1 month');
        $this->clock->modify('+4 days');

        self::assertSame("1 entry(ies) deleted.\n", $this->purge());
        self::assertSame([], $this->records->about('member-7'));
        self::assertCount(1, $this->records->about('member-8'), 'a link without an answer stays open');
    }

    public function testExpiredInvitationsArePurgedABatchAtATime(): void
    {
        for ($n = 0; $n < 5; ++$n) {
            $this->invite('member-'.$n, '+1 day');
        }

        $this->invite('member-9', '+2 days');
        $this->library()->invite(self::OTHER_CAMPAIGN, 'member-7', $this->clock->now()->modify('+1 day'));

        $this->clock->modify('+86399 seconds');
        self::assertSame("0 entry(ies) deleted.\n", $this->purge());

        $this->clock->modify('+1 second');
        self::assertSame("0 entry(ies) deleted.\n5 expired personal link(s) deleted.\n", $this->purge());
        self::assertCount(1, $this->records->about('member-9'));
        self::assertCount(1, $this->store->ofRecipient('member-7', self::OTHER_CAMPAIGN));

        $this->clock->modify('+1 day');
        self::assertSame("0 entry(ies) deleted.\n1 expired personal link(s) deleted.\n", $this->purge());
    }

    public function testWithoutPersonalLinksThereIsNothingToPurge(): void
    {
        self::assertSame(0, new Retention($this->repository, $this->clock)->purgeLinks(1));
    }

    private function library(): AccessLinks
    {
        return $this->links->of($this->form);
    }

    private function invite(string $recipient, string $closes): string
    {
        $url = $this->links->invite($this->form, $recipient, $this->clock->now()->modify($closes));

        return substr($url, (int) strrpos($url, '=') + 1);
    }

    private function answer(string $token, string $recipient): Entry
    {
        $entry = new Submissions($this->repository, $this->clock, new HmacEmailDigester('key'))->submit($this->form, Forms::values(), 'fr', $recipient);
        $this->links->answered($this->form, $token, $entry);

        return $entry;
    }

    private function purge(): string
    {
        $tester = new CommandTester(new PurgeEntriesCommand(new Retention($this->repository, $this->clock, $this->records)));
        self::assertSame(Command::SUCCESS, $tester->execute(['--batch' => '2']));

        return $tester->getDisplay();
    }
}
