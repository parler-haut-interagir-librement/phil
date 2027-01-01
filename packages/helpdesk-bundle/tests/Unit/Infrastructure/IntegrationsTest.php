<?php

declare(strict_types=1);

namespace Phil\HelpdeskBundle\Tests\Unit\Infrastructure;

use DateTimeImmutable;
use Phil\ConversationBundle\Application\IdentifierDirectory;
use Phil\ConversationBundle\Domain\ValueObject\ConversationId;
use Phil\ConversationBundle\Infrastructure\Doctrine\DbalReceptionRepository;
use Phil\ConversationBundle\Infrastructure\Notifications\ConversationSubjects;
use Phil\ConversationBundle\Infrastructure\Privacy\ConversationPrivacy;
use Phil\HelpdeskBundle\Application\CannedReply;
use Phil\HelpdeskBundle\Application\Event\TicketAssigned;
use Phil\HelpdeskBundle\Application\Queue;
use Phil\HelpdeskBundle\Domain\Exception\CannedReplyNotFound;
use Phil\HelpdeskBundle\Domain\Model\Ticket;
use Phil\HelpdeskBundle\Infrastructure\Doctrine\DbalTicketRepository;
use Phil\HelpdeskBundle\Infrastructure\Doctrine\HelpdeskTables;
use Phil\HelpdeskBundle\Infrastructure\EasyAdmin\HelpdeskAdmin;
use Phil\HelpdeskBundle\Infrastructure\Http\TicketLinks;
use Phil\HelpdeskBundle\Infrastructure\Notifications\NotifyAssignee;
use Phil\HelpdeskBundle\Infrastructure\Privacy\HelpdeskPrivacy;
use Phil\HelpdeskBundle\Infrastructure\Security\RoleQueueAccess;
use Phil\HelpdeskBundle\Infrastructure\Twig\HelpdeskExtension;
use Phil\HelpdeskBundle\Infrastructure\Twig\KitComponents;
use Phil\HelpdeskBundle\Infrastructure\Twig\TwigCannedReplies;
use Phil\HelpdeskBundle\Tests\Unit\Fixture\Desk;
use Phil\HelpdeskBundle\Tests\Unit\Fixture\RecordingBus;
use Phil\NotificationsBundle\Application\Contract\RecipientDirectory;
use Phil\NotificationsBundle\Application\Handler\SendNotificationHandler;
use Phil\NotificationsBundle\Application\NotificationRenderer;
use Phil\NotificationsBundle\Application\Notifications;
use Phil\NotificationsBundle\Application\NotificationType;
use Phil\NotificationsBundle\Application\NotificationTypes;
use Phil\NotificationsBundle\Domain\Model\Notification;
use Phil\NotificationsBundle\Domain\Status\NotificationState;
use Phil\NotificationsBundle\Domain\ValueObject\NotificationData;
use Phil\NotificationsBundle\Domain\ValueObject\SubjectReference;
use Phil\PrivacyBundle\Domain\Retention\ErasureEffect;
use Phil\PrivacyBundle\Domain\Subject\DataSubject;
use Phil\PrivacyBundle\Infrastructure\Testing\AssertsRawErasure;
use Phil\PrivacyBundle\Infrastructure\Testing\PersonalColumns;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use Symfony\Component\Config\FileLocator;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Generator\UrlGenerator;
use Symfony\Component\Routing\Loader\PhpFileLoader;
use Symfony\Component\Routing\RequestContext;
use Symfony\Component\Routing\RouteCollection;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;
use Symfony\Component\Security\Core\Exception\AuthenticationCredentialsNotFoundException;
use Symfony\Component\Translation\Loader\PhpFileLoader as TranslationLoader;
use Symfony\Component\Translation\Translator;
use Twig\Environment;
use Twig\Loader\ArrayLoader;

#[CoversClass(RoleQueueAccess::class)]
#[CoversClass(TwigCannedReplies::class)]
#[CoversClass(HelpdeskPrivacy::class)]
#[CoversClass(NotifyAssignee::class)]
#[CoversClass(HelpdeskExtension::class)]
#[CoversClass(KitComponents::class)]
#[CoversClass(TicketLinks::class)]
#[CoversClass(HelpdeskAdmin::class)]
#[CoversClass(DbalTicketRepository::class)]
#[CoversClass(HelpdeskTables::class)]
final class IntegrationsTest extends TestCase
{
    use AssertsRawErasure;

    public function testAnAgentWorksTheQueuesOfAnyOfTheirRoles(): void
    {
        $queue = new Queue(Desk::queue('tech'), 'queue.tech', ['ROLE_TECH', 'ROLE_ADMIN']);

        self::assertTrue(new RoleQueueAccess($this->granted(['ROLE_ADMIN']))->mayWork($queue));
        self::assertTrue(new RoleQueueAccess($this->granted(['ROLE_TECH']))->mayWork($queue));
        self::assertFalse(new RoleQueueAccess($this->granted(['ROLE_BILLING']))->mayWork($queue));
        self::assertFalse(new RoleQueueAccess(null)->mayWork($queue));
        self::assertFalse(new RoleQueueAccess($this->granted([], true))->mayWork($queue), 'nobody works a queue without a token');
    }

    public function testTheCannedRepliesAreTemplatesOfTheApplication(): void
    {
        $twig = new Environment(new ArrayLoader([
            'thanks.txt.twig' => "\n  Thanks, your request in {{ ticket.queue.value }} is noted ({{ locale ?? 'none' }}).\n",
            'refund.txt.twig' => 'Refund',
        ]));
        $replies = new TwigCannedReplies($twig, [
            'thanks' => ['label' => 'canned.thanks', 'template' => 'thanks.txt.twig', 'queues' => []],
            'refund' => ['label' => 'canned.refund', 'template' => 'refund.txt.twig', 'queues' => ['billing']],
        ]);
        $billing = new Ticket(ConversationId::generate(), Desk::queue('billing'), Desk::id('ada'), new DateTimeImmutable());
        $tech = new Ticket(ConversationId::generate(), Desk::queue('tech'), Desk::id('ada'), new DateTimeImmutable());

        self::assertSame([['thanks', 'canned.thanks'], ['refund', 'canned.refund']], array_map(static fn (CannedReply $reply): array => [$reply->id, $reply->label], $replies->for($billing)));
        self::assertSame(['thanks'], array_map(static fn (CannedReply $reply): string => $reply->id, $replies->for($tech)));
        self::assertSame('Thanks, your request in tech is noted (fr).', $replies->render('thanks', $tech, 'fr'));
        self::assertSame('Thanks, your request in billing is noted (none).', $replies->render('thanks', $billing));
        self::assertSame('Refund', $replies->render('refund', $billing));

        foreach ([['refund', $tech], ['unknown', $billing]] as [$id, $ticket]) {
            try {
                $replies->render($id, $ticket);
                self::fail('A canned reply was written where it is not offered.');
            } catch (CannedReplyNotFound $cannedReplyNotFound) {
                self::assertSame('No canned reply "'.$id.'" for this request.', $cannedReplyNotFound->getMessage());
            }
        }
    }

    public function testTheRequestsOfAPersonAreExportedAndErased(): void
    {
        $desk = new Desk(['billing']);
        $asked = $desk->open('ada');
        $handled = $desk->open('bob');
        $helped = $desk->open('cy');
        $desk->helpdesk->assign($handled, Desk::id('ada'), Desk::id('lead'));
        $desk->helpdesk->reply($helped, Desk::id('agent-1'), 'Hi');
        $desk->helpdesk->reply($helped, Desk::id('ada'), 'Me too');
        $desk->helpdesk->noteMail($asked, 'asked-1@mail.example');
        $desk->helpdesk->noteMail($handled, 'handled-1@mail.example');

        $privacy = new HelpdeskPrivacy($desk->tickets, $desk->mails, $desk->conversationStore);
        $now = '2026-11-13T10:00:00+00:00';

        self::assertSame('helpdesk', $privacy->module()->value);
        self::assertSame([
            'requests' => [
                ['conversation' => $asked->value, 'role' => 'requester', 'queue' => 'billing', 'status' => 'new', 'opened_at' => $now, 'updated_at' => $now, 'closed_at' => null],
                ['conversation' => $handled->value, 'role' => 'assignee', 'queue' => 'billing', 'status' => 'open', 'opened_at' => $now, 'updated_at' => $now, 'closed_at' => null],
                ['conversation' => $helped->value, 'role' => 'agent', 'queue' => 'billing', 'status' => 'waiting', 'opened_at' => $now, 'updated_at' => $now, 'closed_at' => null],
            ],
            'mails' => [['message_id' => 'asked-1@mail.example', 'conversation' => $asked->value, 'noted_at' => $now]],
        ], $privacy->export(DataSubject::fromString('ada')));
        self::assertSame([], $privacy->export(DataSubject::fromString('nobody')));
        self::assertSame([], $privacy->export(DataSubject::fromString('ada@example.org')));

        $report = $privacy->erase(DataSubject::fromString('ada'));
        self::assertSame(['helpdesk', [
            'phil_helpdesk_ticket' => ErasureEffect::Redacted,
            'phil_helpdesk_mail' => ErasureEffect::Deleted,
            'phil_helpdesk_agent' => ErasureEffect::Deleted,
        ]], [$report->module->value, $report->effects]);
        self::assertSame([[$asked->value, 'participant'], [$handled->value, 'participant'], [$helped->value, 'participant']], $this->roles($privacy, 'ada'), 'their conversations still hold them until phil/conversation-bundle erases them');
        new ConversationPrivacy($desk->conversationStore, new DbalReceptionRepository($desk->connection))->erase(DataSubject::fromString('ada'));
        self::assertSame([], $privacy->export(DataSubject::fromString('ada')));
        self::assertNull($desk->tickets->find($asked)?->requester());
        self::assertSame(['handled-1@mail.example'], $desk->connection->fetchFirstColumn('SELECT message_id FROM phil_helpdesk_mail'), 'the mails of a request that was only assigned to them stay');
        self::assertSame('helpdesk', $privacy->erase(DataSubject::fromString('ada@example.org'))->module->value);
    }

    public function testTheRequestsAnAgentWasTakenOutOfAreExported(): void
    {
        $desk = new Desk(['billing']);
        $left = $desk->open('ada');
        $desk->helpdesk->reply($left, Desk::id('agent-1'), 'Looking into it.');
        $desk->helpdesk->releaseAgent(Desk::id('agent-1'));

        $current = $desk->open('bob');
        $desk->helpdesk->reply($current, Desk::id('agent-2'), 'Hi');
        $desk->helpdesk->reply($current, Desk::id('agent-1'), 'Hi too');
        $desk->conversations->startGroup(Desk::id('agent-1'), [Desk::id('cy')], 'Lunch?', 'Noon?');

        self::assertSame([[$current->value, 'agent'], [$left->value, 'participant']], $this->roles(new HelpdeskPrivacy($desk->tickets, $desk->mails, $desk->conversationStore), 'agent-1'));
    }

    /**
     * Read in the raw rows: the person is neither the requester, the assignee nor an agent of any request left.
     */
    public function testTheErasureLeavesTheRequestsWithoutThePersonInTheRawRows(): void
    {
        $desk = new Desk(['billing']);
        $asked = $desk->open('ada');
        $desk->helpdesk->noteMail($asked, 'ada-1@mail.example');
        $desk->helpdesk->noteMail($desk->open('ada'), 'ada-2@mail.example');

        $handled = $desk->open('bob');
        $desk->helpdesk->assign($handled, Desk::id('ada'), Desk::id('lead'));

        self::assertErasureLeavesNoPersonalValue(
            $desk->connection,
            new HelpdeskPrivacy($desk->tickets, $desk->mails, $desk->conversationStore),
            DataSubject::fromString('ada'),
            PersonalColumns::named(HelpdeskTables::TICKET, HelpdeskTables::TICKET, ['requester'], ['requester' => 'ada']),
            PersonalColumns::named(HelpdeskTables::TICKET, HelpdeskTables::TICKET, ['assignee'], ['assignee' => 'ada']),
            PersonalColumns::named(HelpdeskTables::MAIL, HelpdeskTables::MAIL, ['message_id'], ['message_id' => 'ada-1@mail.example']),
            PersonalColumns::named(HelpdeskTables::AGENT, HelpdeskTables::AGENT, ['agent'], ['agent' => 'ada']),
        );
        self::assertSame(['bob'], $desk->connection->fetchFirstColumn('SELECT requester FROM '.HelpdeskTables::TICKET.' WHERE requester IS NOT NULL'));
        self::assertSame([], $desk->connection->fetchFirstColumn('SELECT message_id FROM '.HelpdeskTables::MAIL), 'the mails of each of their requests');
    }

    /**
     * The subject is what the requester wrote: phil/conversation-bundle wipes it with them, whichever eraser runs first.
     */
    #[TestWith([true])]
    #[TestWith([false])]
    public function testTheSubjectOfAnErasedRequesterIsGoneWhicheverEraserRunsFirst(bool $helpdeskFirst): void
    {
        $desk = new Desk();
        $id = $desk->open('ada');
        $desk->helpdesk->reply($id, Desk::id('agent-1'), 'Looking into it.');
        $erasers = [new HelpdeskPrivacy($desk->tickets, $desk->mails, $desk->conversationStore), new ConversationPrivacy($desk->conversationStore, new DbalReceptionRepository($desk->connection))];

        foreach ($helpdeskFirst ? $erasers : array_reverse($erasers) as $eraser) {
            $eraser->erase(DataSubject::fromString('ada'));
        }

        self::assertSame([['subject' => null, 'subject_key' => null]], $desk->connection->fetchAllAssociative('SELECT subject, subject_key FROM phil_conversation'));
        self::assertNull($desk->tickets->find($id)?->requester());
    }

    public function testTheNotificationOfAnAssignmentSaysSomethingInBothLanguages(): void
    {
        $desk = new Desk();
        $id = $desk->open('ada');
        $translator = new Translator('en');
        $translator->addLoader('php', new TranslationLoader());

        foreach (['en', 'fr'] as $locale) {
            $translator->addResource('php', __DIR__.'/../../../translations/phil_notifications.'.$locale.'.php', $locale, 'phil_notifications');
        }

        $renderer = new NotificationRenderer($translator, new NotificationTypes(new NotificationType(NotifyAssignee::TYPE)), self::createStub(RecipientDirectory::class), [new ConversationSubjects($desk->conversations, new IdentifierDirectory())]);
        $said = [];

        foreach (['en', 'fr'] as $locale) {
            $rendered = $renderer->render($this->notification($id), $locale);
            $said[] = [$rendered->title, $rendered->body];
        }

        self::assertSame([
            ['A request is assigned to you: Invoice', 'Open it to read the conversation and answer.'],
            ['Une demande vous est assignée : Invoice', 'Ouvrez-la pour lire la conversation et y répondre.'],
        ], $said);
    }

    public function testAnAgentIsNotifiedOfARequestAssignedToThemBySomeoneElse(): void
    {
        $bus = new RecordingBus();
        $handler = new ReflectionClass(SendNotificationHandler::class)->newInstanceWithoutConstructor();
        $notify = new NotifyAssignee(new Notifications(new NotificationTypes(new NotificationType('site.assigned')), $handler, $bus), 'site.assigned');

        $notify(new TicketAssigned('c1', 'agent-1', 'lead'));
        $notify(new TicketAssigned('c2', 'agent-1', 'agent-1'));
        $notify(new TicketAssigned('c3', null, 'lead'));

        self::assertCount(1, $bus->messages);
        $message = $bus->messages[0];
        self::assertSame(['site.assigned', ['agent-1'], 'phil_conversation.conversation', 'c1', [], 'lead'], [$message->type, $message->recipients, $message->subjectType, $message->subjectId, $message->data, $message->actor]);
        self::assertSame(['phil_helpdesk.assigned', 'phil_conversation.conversation'], [NotifyAssignee::TYPE, NotifyAssignee::SUBJECT]);
    }

    public function testTheTwigFunctionsNameTheRecipesAndTheParticipants(): void
    {
        $extension = new HelpdeskExtension(new KitComponents('/ui/'), new IdentifierDirectory(), new TicketLinks($this->urls()));

        self::assertSame('ui:Button', $extension->kit('Button'));
        self::assertSame('Badge', new KitComponents()->name('Badge'));
        self::assertSame('ui:forms:Field', new KitComponents('ui/forms')->name('Field'), 'a nested directory names its recipes with colons');
        self::assertSame('ada', $extension->name(Desk::id('ada')));
        self::assertNull($extension->name(null));

        $ticket = new Ticket(ConversationId::fromString('0193a3c4-1111-7000-8000-000000000001'), Desk::queue('billing'), Desk::id('ada'), new DateTimeImmutable('2026-11-13 10:00:00 UTC'));
        self::assertSame('https://desk.example/help/0193a3c4-1111-7000-8000-000000000001', $extension->link($ticket, Desk::id('ada')));
    }

    public function testTheLinkOfARequestOpensItWhereTheRecipientMayReadIt(): void
    {
        $links = new TicketLinks($this->urls());
        $id = '0193a3c4-1111-7000-8000-000000000001';
        $ticket = new Ticket(ConversationId::fromString($id), Desk::queue('billing'), Desk::id('ada'), new DateTimeImmutable('2026-11-13 10:00:00 UTC'));
        $forgotten = new Ticket(ConversationId::fromString($id), Desk::queue('billing'), null, new DateTimeImmutable('2026-11-13 10:00:00 UTC'));

        self::assertSame('https://desk.example/help/'.$id, $links->for($ticket, Desk::id('ada')), "the requester's page, absolute");
        self::assertSame('https://desk.example/admin/helpdesk/'.$id, $links->for($ticket, Desk::id('agent-1')), "the agents' page for anyone else");
        self::assertSame('https://desk.example/admin/helpdesk/'.$id, $links->for($forgotten, Desk::id('ada')), "a requester forgotten is nobody's");
    }

    /**
     * The requests exported for a person, each with their role in it.
     *
     * @return list<array{mixed, mixed}>
     */
    private function roles(HelpdeskPrivacy $privacy, string $person): array
    {
        $requests = $privacy->export(DataSubject::fromString($person))['requests'];
        self::assertIsArray($requests);
        $roles = [];

        foreach ($requests as $request) {
            self::assertIsArray($request);
            $roles[] = [$request['conversation'], $request['role']];
        }

        return $roles;
    }

    private function notification(ConversationId $id): Notification
    {
        $moment = new DateTimeImmutable('2026-11-13 10:00:00 UTC');

        return Notification::restore('n1', NotifyAssignee::TYPE, 'agent-1', new SubjectReference(NotifyAssignee::SUBJECT, $id->value), $moment, 'lead', NotificationData::none(), null, NotificationState::Unread, 1, $moment, null);
    }

    private function urls(): UrlGenerator
    {
        $loader = new PhpFileLoader(new FileLocator(\dirname(__DIR__, 3).'/config'));
        $routes = new RouteCollection();
        $requesters = $loader->load('routes.php');
        $requesters->addPrefix('/help');

        $agents = $loader->load('routes_agents.php');
        $agents->addPrefix('/admin/helpdesk');

        $routes->addCollection($requesters);
        $routes->addCollection($agents);

        return new UrlGenerator($routes, new RequestContext('', 'GET', 'desk.example', 'https'));
    }

    public function testTheDeskIsLinkedFromAnEasyAdminDashboard(): void
    {
        self::assertSame('admin_helpdesk_desk', HelpdeskAdmin::menuItem()->getAsDto()->getRouteName());
        self::assertSame('back_helpdesk_desk', HelpdeskAdmin::menuItem('back', 'Support', null)->getAsDto()->getRouteName());
        self::assertNull(HelpdeskAdmin::dashboardRoute(new Request()));
    }

    /**
     * @param list<string> $roles
     */
    private function granted(array $roles, bool $withoutToken = false): AuthorizationCheckerInterface
    {
        return new readonly class($roles, $withoutToken) implements AuthorizationCheckerInterface {
            /**
             * @param list<string> $roles
             */
            public function __construct(
                private array $roles,
                private bool $withoutToken,
            ) {
            }

            public function isGranted(mixed $attribute, mixed $subject = null, mixed $accessDecision = null): bool
            {
                if ($this->withoutToken) {
                    throw new AuthenticationCredentialsNotFoundException();
                }

                return null === $subject && \in_array($attribute, $this->roles, true);
            }
        };
    }
}
