<?php

declare(strict_types=1);

namespace Phil\PrivacyBundle\Tests\Unit\Infrastructure\Mailer;

use DateTimeImmutable;
use Phil\PrivacyBundle\Domain\GuestRequest\GuestRectification;
use Phil\PrivacyBundle\Infrastructure\Mailer\MailerRectificationInbox;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Mime\Email;
use Twig\Environment;
use Twig\Loader\ArrayLoader;
use Twig\Loader\FilesystemLoader;
use Twig\TwigFilter;

#[CoversClass(MailerRectificationInbox::class)]
final class MailerRectificationInboxTest extends TestCase
{
    public function testTheCorrectionGoesToTheMailboxAndTheAnswerToThePerson(): void
    {
        $transport = new MemoryTransport();
        $twig = new Environment(new ArrayLoader([MailerRectificationInbox::TEMPLATE => "{% block subject %} Subject {{ id }} {% endblock %}\n{{ email }} {{ requested_at|date('H:i') }} {{ confirmed_at|date('H:i') }}: {{ correction }}"]));
        $requested = new DateTimeImmutable('2026-12-09T12:00:00Z');

        new MailerRectificationInbox($transport, $twig, 'Privacy <privacy@example.org>', 'Site <site@example.org>')
            ->receive(new GuestRectification('the-id', 'eloise@example.org', 'My name is Éloïse.', $requested, $requested->modify('+5 minutes')));

        self::assertCount(1, $transport->sent);
        $email = $transport->sent[0];
        self::assertInstanceOf(Email::class, $email);
        self::assertSame('Subject the-id', $email->getSubject());
        self::assertSame('privacy@example.org', $email->getTo()[0]->getAddress());
        self::assertSame('Privacy', $email->getTo()[0]->getName());
        self::assertSame('eloise@example.org', $email->getReplyTo()[0]->getAddress());
        self::assertSame('site@example.org', $email->getFrom()[0]->getAddress());
        self::assertSame(' Subject the-id eloise@example.org 12:00 12:05: My name is Éloïse.', $email->getTextBody());
    }

    public function testWithoutSenderTheEmailLeavesFromToTheMailer(): void
    {
        $transport = new MemoryTransport();
        $twig = new Environment(new ArrayLoader([MailerRectificationInbox::TEMPLATE => '{% block subject %}S{% endblock %}']));
        $at = new DateTimeImmutable('2026-12-09T12:00:00Z');

        new MailerRectificationInbox($transport, $twig, 'privacy@example.org', null)
            ->receive(new GuestRectification('the-id', 'eloise@example.org', 'x', $at, $at));

        $email = $transport->sent[0];
        self::assertInstanceOf(Email::class, $email);
        self::assertSame([], $email->getFrom());
    }

    public function testTheTemplateOfTheBundleGivesTheDelayToAnswer(): void
    {
        $transport = new MemoryTransport();
        $loader = new FilesystemLoader();
        $loader->addPath(\dirname(__DIR__, 4).'/templates', 'PhilPrivacy');

        $twig = new Environment($loader, ['strict_variables' => true]);
        $twig->addFilter(new TwigFilter('trans', static fn (string $key, array $parameters = []): string => $key.json_encode($parameters, \JSON_UNESCAPED_UNICODE)));

        $at = new DateTimeImmutable('2026-12-09T23:30:00-05:00');

        new MailerRectificationInbox($transport, $twig, 'privacy@example.org', null)
            ->receive(new GuestRectification('the-id', 'eloise@example.org', 'My name is <Éloïse>.', $at, $at));

        $email = $transport->sent[0];
        self::assertInstanceOf(Email::class, $email);
        self::assertSame('guest.rectification.email.subject{"%id%":"the-id"}', $email->getSubject());
        $body = (string) $email->getTextBody();
        self::assertStringContainsString('guest.rectification.email.intro{"%email%":"eloise@example.org","%date%":"2026-12-10 04:30"}', $body);
        self::assertStringContainsString("\nMy name is <Éloïse>.\n", $body, 'The text is plain: nothing is escaped.');
        self::assertStringContainsString('guest.rectification.email.delay{"%date%":"2027-01-09"}', $body);
        self::assertStringContainsString('guest.rectification.email.reply[]', $body);
    }
}
