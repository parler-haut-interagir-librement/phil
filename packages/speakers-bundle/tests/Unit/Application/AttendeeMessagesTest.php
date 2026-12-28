<?php

declare(strict_types=1);

namespace Phil\SpeakersBundle\Tests\Unit\Application;

use Override;
use Phil\SpeakersBundle\Application\Attendee;
use Phil\SpeakersBundle\Application\AttendeeMessages;
use Phil\SpeakersBundle\Application\Message\AnnounceToAttendees;
use Phil\SpeakersBundle\Application\Message\SendSpeakerLink;
use Phil\SpeakersBundle\Application\Message\SendToAttendee;
use Phil\SpeakersBundle\Domain\Enum\Refusal;
use Phil\SpeakersBundle\Domain\Event\AttendeesMessaged;
use Phil\SpeakersBundle\Domain\Model\AttendeeMessage;
use Phil\SpeakersBundle\Domain\Model\MessageDelivery;
use Phil\SpeakersBundle\Infrastructure\Doctrine\DoctrineMessageRepository;
use Phil\SpeakersBundle\Infrastructure\Mailer\SpeakerMail;
use Phil\SpeakersBundle\Infrastructure\Messenger\AnnounceToAttendeesHandler;
use Phil\SpeakersBundle\Infrastructure\Messenger\SendSpeakerLinkHandler;
use Phil\SpeakersBundle\Infrastructure\Messenger\SendToAttendeeHandler;
use Phil\SpeakersBundle\Tests\Unit\Fixture\Mailbox;
use Phil\SpeakersBundle\Tests\Unit\Fixture\Refused;
use Phil\SpeakersBundle\Tests\Unit\Fixture\World;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Symfony\Component\Messenger\Exception\HandlerFailedException;
use Symfony\Component\Messenger\Exception\TransportException;
use Symfony\Component\Messenger\Handler\HandlersLocator;
use Symfony\Component\Messenger\MessageBus;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Messenger\Middleware\HandleMessageMiddleware;
use Symfony\Component\Mime\Address;
use Symfony\Component\Mime\Email;
use Symfony\Component\Translation\Loader\PhpFileLoader;
use Symfony\Component\Translation\Translator;

/**
 * The messages to the attendees and the mails, from the space to the mailbox.
 */
#[CoversClass(AttendeeMessages::class)]
#[CoversClass(AttendeesMessaged::class)]
#[CoversClass(AnnounceToAttendees::class)]
#[CoversClass(AnnounceToAttendeesHandler::class)]
#[CoversClass(SendToAttendee::class)]
#[CoversClass(SendToAttendeeHandler::class)]
#[CoversClass(SendSpeakerLink::class)]
#[CoversClass(SendSpeakerLinkHandler::class)]
#[CoversClass(SpeakerMail::class)]
#[CoversClass(DoctrineMessageRepository::class)]
#[CoversClass(MessageDelivery::class)]
final class AttendeeMessagesTest extends TestCase
{
    use Refused;

    private World $world;

    private Mailbox $mailbox;

    private string $ana;

    private string $talk;

    #[Override]
    protected function setUp(): void
    {
        $this->world = World::inMemory();
        $this->mailbox = new Mailbox();
        $this->world->event();
        $this->ana = $this->world->speaker('Ana', 'spring')->id;
        $this->talk = $this->world->talk($this->ana)->id;
        $this->world->registrations->people = [new Attendee('zoe', 'Zoé', 'zoe@example.org', 'fr'), new Attendee('quiet', 'Quiet'), new Attendee('ben', 'Ben', 'ben@example.org')];
        $this->world->listeners->forget();
    }

    public function testAMessageGoesOnceToEachAttendeeWhoHasAnAddress(): void
    {
        $message = $this->world->messages->send(strtoupper($this->talk), $this->ana, "The room\r\nBcc: all@example.org", 'Come early.');
        self::assertEquals([new AttendeesMessaged($this->talk, $message->id)], $this->world->listeners->heard());
        self::assertEquals([new AnnounceToAttendees($message->id)], $this->world->bus->messages);

        $this->announce($message->id);
        self::assertEquals([new SendToAttendee($message->id, 'zoe'), new SendToAttendee($message->id, 'ben')], $this->world->bus->messages);

        foreach (['zoe', 'ben', 'zoe', 'quiet', 'gone'] as $attendee) {
            $this->deliver($message->id, $attendee);
        }

        [$french, $english] = $this->mailbox->sent;
        self::assertCount(2, $this->mailbox->sent);
        self::assertEquals([[new Address('zoe@example.org', 'Zoé')], [new Address('ben@example.org', 'Ben')]], [$french->getTo(), $english->getTo()]);
        self::assertSame('The room Bcc: all@example.org', $english->getSubject());
        self::assertEquals([new Address('team@example.org', 'The team')], $english->getFrom());
        self::assertSame("Come early.\n\n-- \n".$this->trans('mail.message.footer', 'en')."\n", $english->getTextBody());
        self::assertSame("Come early.\n\n-- \n".$this->trans('mail.message.footer', 'fr')."\n", $french->getTextBody());
        self::assertStringContainsString('Ana', $french->getTextBody());
        self::assertNotSame($english->getTextBody(), $french->getTextBody());
        self::assertStringNotContainsString('ana@example.org', $french->toString());
    }

    /**
     * A mail that fails gives its delivery back: Messenger tries again.
     */
    public function testAMailThatFailsIsSentAgain(): void
    {
        $message = $this->world->messages->send($this->talk, $this->ana, 'Hello', 'Come early.');
        $this->mailbox->down = true;

        try {
            $this->deliver($message->id, 'zoe');
            self::fail('The mail server answered.');
        } catch (RuntimeException $runtimeException) {
            self::assertSame('The mail server does not answer.', $runtimeException->getMessage());
        }

        $this->mailbox->down = false;
        $this->deliver($message->id, 'zoe');
        $this->deliver($message->id, 'zoe');
        self::assertCount(1, $this->mailbox->sent);
    }

    public function testNothingIsSentOfWhatIsGone(): void
    {
        $this->announce('unknown');
        $this->deliver('unknown', 'zoe');
        $message = $this->world->messages->send($this->talk, $this->ana, 'Hello', 'Come early.');
        $kept = $this->world->messages->send($this->talk, $this->ana, 'Hello', 'Come early.');
        $this->world->bus->messages = [];
        $this->world->talks->remove($this->talk);
        $this->announce($message->id);
        $this->deliver($message->id, 'zoe');
        self::assertSame([], $this->world->bus->messages);

        // A message whose talk went by another way, or whose speaker or event did.
        $this->world->entityManager->persist(new AttendeeMessage($kept->id, $this->talk, $this->ana, 'Hello', 'Come early.', $this->world->clock->now()));
        $this->world->entityManager->flush();
        $this->announce($kept->id);
        $this->deliver($kept->id, 'zoe');
        $talk = $this->world->talk($this->ana);
        $orphan = $this->world->messages->send($talk->id, $this->ana, 'Hello', 'Come early.');
        $this->world->bus->messages = [];
        $this->world->connection->executeStatement('DELETE FROM phil_speakers_event');
        $this->deliver($orphan->id, 'zoe');
        self::assertSame([[], []], [$this->world->bus->messages, $this->mailbox->sent]);
    }

    /**
     * The attendees are read by pages of 200, after the last one read.
     */
    public function testEveryPageOfTheAttendeesIsRead(): void
    {
        $this->world->registrations->people = array_map(static fn (int $number): Attendee => new Attendee('p'.$number, 'Person', 'p'.$number.'@example.org'), range(1, 201));
        $message = $this->world->messages->send($this->talk, $this->ana, 'Hello', 'Come early.');
        $this->announce($message->id);

        self::assertCount(201, $this->world->bus->messages);
        self::assertSame([[200, null], [200, 'p200'], [200, 'p201']], $this->world->registrations->pages);
    }

    /**
     * A directory that gives the same page whatever the cursor does not hold the worker for ever.
     */
    public function testADirectoryThatIgnoresTheCursorStops(): void
    {
        $this->world->registrations->ignoresTheCursor = true;
        $message = $this->world->messages->send($this->talk, $this->ana, 'Hello', 'Come early.');
        $this->announce($message->id);

        self::assertCount(2, $this->world->registrations->pages);
    }

    public function testATalkHasSoManyMessages(): void
    {
        for ($sent = 0; $sent < 5; ++$sent) {
            $this->world->messages->send($this->talk, $this->ana, 'Hello', 'Come early.');
        }

        self::assertRefused(Refusal::TooManyMessages, fn (): AttendeeMessage => $this->world->messages->send($this->talk, $this->ana, 'Hello', 'Come early.'), ['%max%' => 5]);
        self::assertCount(5, $this->world->bus->messages);
        self::assertNotFound('talk', fn (): AttendeeMessage => $this->world->messages->send('0192d3a4-5b6c-7def-8123-456789abcdef', $this->ana, 'Hello', 'Come early.'));
        self::assertSame([], $this->world->messageRows->counts([]));
    }

    public function testAMessageTheBusRefusedDoesNotCount(): void
    {
        $this->world->bus->failure = new TransportException('The transport does not answer.');

        try {
            $this->world->messages->send($this->talk, $this->ana, 'Hello', 'Come early.');
            self::fail('The transport answered.');
        } catch (TransportException $transportException) {
            self::assertSame('The transport does not answer.', $transportException->getMessage());
        }

        self::assertSame([], $this->world->messageRows->counts([$this->talk]));
        self::assertSame([], $this->world->listeners->heard());
    }

    /**
     * Without a transport, the mails leave while the speaker waits: one that fails neither holds the others back nor
     * gives the message back, or the speaker could write to those already served without end.
     */
    public function testAMailThatFailsWhileTheSpeakerWaitsNeitherStopsTheOthersNorGivesTheMessageBack(): void
    {
        $this->mailbox->failsFor = ['zoe@example.org'];
        $messages = new AttendeeMessages($this->world->messageRows, $this->world->clock, $this->world->registrations, $this->sameProcess(), perTalk: 2);

        foreach ([1, 2] as $sent) {
            try {
                $messages->send($this->talk, $this->ana, 'Hello', 'Come early.');
                self::fail('The mail server took the address.');
            } catch (HandlerFailedException $handlerFailedException) {
                self::assertStringContainsString('The mail server refuses zoe@example.org.', $handlerFailedException->getMessage());
            }

            self::assertSame([$this->talk => $sent], $this->world->messageRows->counts([$this->talk]));
            self::assertCount($sent, $this->mailbox->sent);
        }

        self::assertRefused(Refusal::TooManyMessages, fn (): AttendeeMessage => $messages->send($this->talk, $this->ana, 'Hello', 'Come early.'), ['%max%' => 2]);
        self::assertCount(2, $this->mailbox->sent);
    }

    public function testAnAnnouncementTriedAgainReachesOnlyThoseLeft(): void
    {
        $message = $this->world->messages->send($this->talk, $this->ana, 'Hello', 'Come early.');
        $this->mailbox->failsFor = ['zoe@example.org', 'dan@example.org'];
        $this->world->registrations->people[] = new Attendee('dan', 'Dan', 'dan@example.org');
        $bus = $this->sameProcess();

        try {
            $bus->dispatch(new AnnounceToAttendees($message->id));
            self::fail('The mail server took the addresses.');
        } catch (HandlerFailedException $handlerFailedException) {
            self::assertStringContainsString('refuses zoe@example.org.', $handlerFailedException->getMessage());
        }

        $this->mailbox->failsFor = [];
        $bus->dispatch(new AnnounceToAttendees($message->id));
        $bus->dispatch(new AnnounceToAttendees($message->id));

        self::assertSame(['ben@example.org', 'zoe@example.org', 'dan@example.org'], array_map(static fn (Email $mail): string => $mail->getTo()[0]->getAddress(), $this->mailbox->sent));
    }

    /**
     * A listener that fails does not take away a message already on its way.
     */
    public function testAListenerThatFailsLeavesTheMessage(): void
    {
        $this->world->listeners->failsOn = AttendeesMessaged::class;

        try {
            $this->world->messages->send($this->talk, $this->ana, 'Hello', 'Come early.');
            self::fail('The listener did not fail.');
        } catch (RuntimeException $runtimeException) {
            self::assertSame('A listener failed.', $runtimeException->getMessage());
        }

        self::assertSame([$this->talk => 1], $this->world->messageRows->counts([$this->talk]));
    }

    public function testTheMessagesAreOffWithoutWhatTheyNeed(): void
    {
        [$rows, $clock, $directory, $bus] = [$this->world->messageRows, $this->world->clock, $this->world->registrations, $this->world->bus];
        self::assertTrue(new AttendeeMessages($rows, $clock, $directory, $bus, perTalk: 1)->areOn());

        foreach ([new AttendeeMessages($rows, $clock, null, $bus), new AttendeeMessages($rows, $clock, $directory), new AttendeeMessages($rows, $clock, $directory, $bus, perTalk: 0)] as $messages) {
            self::assertFalse($messages->areOn());
            self::assertRefused(Refusal::MessagesOff, fn (): AttendeeMessage => $messages->send($this->talk, $this->ana, 'Hello', 'Come early.'));
        }
    }

    public function testTheOldMessagesAreRemovedWithTheirDeliveries(): void
    {
        $old = $this->world->messages->send($this->talk, $this->ana, 'Old', 'Come early.');
        $this->deliver($old->id, 'zoe');
        $limit = $this->world->clock->now()->modify('+1 day');
        $this->world->clock->modify('+1 day');
        $new = $this->world->messages->send($this->talk, $this->ana, 'New', 'Come early.');
        $this->deliver($new->id, 'zoe');

        self::assertSame(1, $this->world->messages->purge($limit));
        self::assertSame(0, $this->world->messages->purge($limit));
        self::assertNull($this->world->messageRows->get($old->id));
        self::assertNull($this->world->messageRows->get($new->id."\0"));
        self::assertSame('New', $this->world->messageRows->get($new->id)?->subject);
        self::assertSame(1, $this->world->entityManager->getRepository(MessageDelivery::class)->count());
        self::assertSame(1, $this->world->messageRows->forgetAttendee('zoe'));
        self::assertTrue($this->world->messageRows->remove($new->id));
        self::assertFalse($this->world->messageRows->remove($new->id));
    }

    public function testOnlyTheMessagesOfTheSpeakerAreForgotten(): void
    {
        $ben = $this->world->speaker('Ben', 'spring')->id;

        foreach ([$this->ana, $this->ana, $ben] as $speaker) {
            $this->world->messages->send($this->talk, $speaker, 'Hello', 'Come early.');
            $this->world->clock->modify('+1 minute');
        }

        self::assertCount(2, $this->world->messageRows->ofSpeaker(strtoupper($this->ana)));
        self::assertSame(2, $this->world->messageRows->forgetSpeaker(strtoupper($this->ana)));
        self::assertSame(0, $this->world->messageRows->forgetSpeaker($ben."\0"));
        self::assertSame([], $this->world->messageRows->ofSpeaker($ben."\0"));
        self::assertCount(1, $this->world->messageRows->ofSpeaker($ben));
    }

    public function testTheLinkIsMailedInTheLanguageOfTheSpeaker(): void
    {
        $participation = $this->world->events->participations('spring')[0]->id;
        $this->sendLink($participation);
        $this->world->speakers->contact($this->ana, 'ana@example.org', null, 'fr');
        $this->sendLink($participation, null);
        [$english, $french] = $this->mailbox->sent;

        self::assertEquals([new Address('ana@example.org', 'Ana')], $english->getTo());
        self::assertSame([$this->trans('mail.link.subject', 'en'), $this->trans('mail.link.subject', 'fr')], [$english->getSubject(), $french->getSubject()]);
        self::assertNotSame($english->getSubject(), $french->getSubject());
        self::assertSame([], $french->getFrom());

        foreach ([$english, $french] as $mail) {
            self::assertSame(1, preg_match('/^https:\/\/example\.org\/speakers\/space\?token=(\S+)$/m', (string) $mail->getTextBody(), $found));
            self::assertSame($this->ana, $this->world->links->open($found[1])?->speaker);
            self::assertStringContainsString('Ana', (string) $mail->getTextBody());
            self::assertStringNotContainsString('%', (string) $mail->getTextBody());
        }
    }

    public function testNoLinkIsMailedToWhoHasNoAddressOrIsNoLongerInvited(): void
    {
        $participation = $this->world->events->participations('spring')[0]->id;
        $this->world->speakers->contact($this->ana, null);
        $this->sendLink($participation);
        $this->world->speakers->contact($this->ana, 'ana@example.org');
        $this->world->connection->executeStatement('DELETE FROM phil_speakers_event');
        $this->sendLink($participation);
        $this->world->connection->executeStatement('DELETE FROM phil_speakers_speaker');
        $this->sendLink($participation);
        $this->world->events->withdraw('spring', $this->ana);
        $this->sendLink($participation);

        self::assertSame([], $this->mailbox->sent);
        self::assertSame(0, $this->world->count('phil_access_link'));
    }

    private function announce(string $message): void
    {
        $this->world->bus->messages = [];
        $this->announcer($this->world->bus)(new AnnounceToAttendees($message));
    }

    private function announcer(MessageBusInterface $bus): AnnounceToAttendeesHandler
    {
        return new AnnounceToAttendeesHandler($this->world->messageRows, $this->world->talkRows, $this->world->registrations, $bus);
    }

    /**
     * A bus without a transport, as Messenger has when no routing names the messages: it handles them at once.
     */
    private function sameProcess(): MessageBusInterface
    {
        $bus = null;

        return $bus = new MessageBus([new HandleMessageMiddleware(new HandlersLocator([
            AnnounceToAttendees::class => [function (AnnounceToAttendees $announcement) use (&$bus): void {
                self::assertInstanceOf(MessageBusInterface::class, $bus);
                $this->announcer($bus)($announcement);
            }],
            SendToAttendee::class => [fn (SendToAttendee $delivery) => $this->deliver($delivery->message, $delivery->attendee)],
        ]))]);
    }

    private function deliver(string $message, string $attendee): void
    {
        new SendToAttendeeHandler($this->world->messageRows, $this->world->talkRows, $this->world->speakerRows, $this->world->eventRows, $this->world->registrations, new SpeakerMail($this->translator(), new Address('team@example.org', 'The team')), $this->world->clock, $this->mailbox)(new SendToAttendee($message, $attendee));
    }

    private function sendLink(string $participation, ?string $from = 'team@example.org'): void
    {
        new SendSpeakerLinkHandler($this->world->participationRows, $this->world->speakerRows, $this->world->eventRows, $this->world->links, new SpeakerMail($this->translator(), null === $from ? null : new Address($from)), $this->mailbox)(new SendSpeakerLink($participation));
    }

    private function trans(string $key, string $locale): string
    {
        return $this->translator()->trans($key, ['%speaker%' => 'Ana', '%talk%' => 'Maps', '%event%' => 'Spring Days', '%name%' => 'Ana'], 'phil_speakers', $locale);
    }

    private function translator(): Translator
    {
        $translator = new Translator('fr');
        $translator->addLoader('php', new PhpFileLoader());

        foreach (['en', 'fr'] as $locale) {
            $translator->addResource('php', \dirname(__DIR__, 3).'/translations/phil_speakers.'.$locale.'.php', $locale, 'phil_speakers');
        }

        return $translator;
    }
}
