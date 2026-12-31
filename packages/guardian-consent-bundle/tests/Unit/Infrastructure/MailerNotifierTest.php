<?php

declare(strict_types=1);

namespace Phil\GuardianConsentBundle\Tests\Unit\Infrastructure;

use DateTimeImmutable;
use Phil\GuardianConsent\ConfirmationToken;
use Phil\GuardianConsent\ConsentRequest;
use Phil\GuardianConsent\Feature;
use Phil\GuardianConsent\Guardian;
use Phil\GuardianConsent\GuardianId;
use Phil\GuardianConsent\MemberId;
use Phil\GuardianConsent\NoticeVersion;
use Phil\GuardianConsentBundle\Application\FeatureCatalog;
use Phil\GuardianConsentBundle\Infrastructure\Mailer\MailerNotifier;
use Phil\GuardianConsentBundle\Tests\Unit\Support\FixedMembers;
use Phil\GuardianConsentBundle\Tests\Unit\Support\RecordingTransport;
use Phil\GuardianConsentBundle\Tests\Unit\Support\Web;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Mime\Address;
use Twig\Environment;
use Twig\Extension\CoreExtension;
use Twig\Loader\ArrayLoader;
use Twig\Loader\ChainLoader;

#[CoversClass(MailerNotifier::class)]
final class MailerNotifierTest extends TestCase
{
    private RecordingTransport $transport;

    protected function setUp(): void
    {
        $this->transport = new RecordingTransport();
    }

    public function testTheGuardianIsSentTheLinkOfTheRequest(): void
    {
        $token = ConfirmationToken::generate();
        $request = new ConsentRequest($token->requestId, new MemberId('member-1'), new Guardian(new GuardianId('guardian-1'), 'parent@example.org'), [new Feature('messages'), new Feature('classifieds')], new NoticeVersion('2026-01'), new DateTimeImmutable('2026-06-01 10:00:00 UTC'), new DateTimeImmutable('2026-06-08 10:00:00 UTC'), 'hash');

        $this->notifier()->sendConfirmation($request, $token);

        self::assertCount(1, $this->transport->sent);
        $email = $this->transport->sent[0];
        $link = 'https://example.org/guardian-consent/confirm/'.$token->toString();
        self::assertSame('no-reply@example.org', $email->getFrom()[0]->getAddress());
        self::assertSame(['parent@example.org'], array_map(static fn (Address $address): string => $address->getAddress(), $email->getTo()));
        self::assertSame('Your consent is asked', $email->getSubject());
        self::assertSame(
            "Ada, below the age of consent, asks your consent, as holder of parental authority, to use these parts of the site:\n\n- Private messages\n- classifieds\n\nRead the request and answer\n".$link."\n\nThe request may be answered until 2026-06-08 10:00 UTC.\nWithout your answer, nothing is granted.\n",
            $email->getTextBody(),
        );
        self::assertStringContainsString('<a href="'.$link.'">Read the request and answer</a>', (string) $email->getHtmlBody());
        self::assertStringContainsString('<li>Private messages</li>', (string) $email->getHtmlBody());
    }

    public function testTheMemberWhoReachedTheAgeOfConsentIsTold(): void
    {
        self::assertTrue($this->notifier()->sendHandoverNotice(new MemberId('member-1')));

        self::assertCount(1, $this->transport->sent);
        $email = $this->transport->sent[0];
        self::assertSame('ada@example.org', $email->getTo()[0]->getAddress());
        self::assertSame('You now decide for yourself', $email->getSubject());
        self::assertStringContainsString("Confirm my choices\nhttps://example.org/guardian-consent/handover\n", (string) $email->getTextBody());
        self::assertStringContainsString('<a href="https://example.org/guardian-consent/handover">Confirm my choices</a>', (string) $email->getHtmlBody());
    }

    public function testAMemberWithoutAnAddressIsToldNothing(): void
    {
        self::assertFalse($this->notifier(new FixedMembers(address: null))->sendHandoverNotice(new MemberId('member-1')));

        self::assertSame([], $this->transport->sent);
    }

    public function testTheSubjectAndTheTextShowNamesLabelsAndLinksAsTheyAre(): void
    {
        $name = 'Ada O\'Neil & <b>';
        $urls = Web::urls();
        $urls->getContext()->setBaseUrl('/a&b');
        $token = ConfirmationToken::generate();
        $notifier = new MailerNotifier($this->transport, Web::twig(), $urls, new FeatureCatalog(['messages' => 'Photos & messages']), new FixedMembers(name: $name), 'no-reply@example.org');

        $notifier->sendConfirmation($this->request($token), $token);
        $notifier->sendHandoverNotice(new MemberId('member-1'));

        [$confirmation, $handover] = $this->transport->sent;
        self::assertStringStartsWith($name.', below the age of consent, asks', (string) $confirmation->getTextBody());
        self::assertStringContainsString("\n- Photos & messages\n", (string) $confirmation->getTextBody());
        self::assertStringContainsString("\nhttps://example.org/a&b/guardian-consent/confirm/".$token->toString()."\n", (string) $confirmation->getTextBody());
        self::assertStringContainsString("\nhttps://example.org/a&b/guardian-consent/handover\n", (string) $handover->getTextBody());

        self::assertStringContainsString('<p>Ada O&#039;Neil &amp; &lt;b&gt;, below', (string) $confirmation->getHtmlBody());
        self::assertStringContainsString('<li>Photos &amp; messages</li>', (string) $confirmation->getHtmlBody());
        self::assertStringContainsString('href="https://example.org/a&amp;b/guardian-consent/handover"', (string) $handover->getHtmlBody());
    }

    public function testAnExpiryTellsTheTwoHoursOfTheNightTheClocksGoBackApart(): void
    {
        $twig = Web::twig();
        $twig->getExtension(CoreExtension::class)->setTimezone('America/Toronto');

        foreach (['2026-11-01 05:30:00 UTC' => '2026-11-01 01:30 EDT', '2026-11-01 06:30:00 UTC' => '2026-11-01 01:30 EST'] as $instant => $shown) {
            $token = ConfirmationToken::generate();
            $this->notifier(twig: $twig)->sendConfirmation($this->request($token, $instant), $token);
            $email = array_last($this->transport->sent);

            self::assertStringContainsString('until '.$shown.'.', (string) $email?->getTextBody());
            self::assertStringContainsString('until '.$shown.'.', (string) $email?->getHtmlBody());
        }
    }

    public function testTheSubjectOfATemplateOfTheApplicationIsTrimmed(): void
    {
        $twig = Web::twig();
        $twig->setLoader(new ChainLoader([
            new ArrayLoader(['@PhilGuardianConsent/email/handover.html.twig' => "{% block subject %}\n  Your choices now\n{% endblock %}{% block text %}Text{% endblock %}{% block html %}<p>Html</p>{% endblock %}"]),
            $twig->getLoader(),
        ]));

        $this->notifier(twig: $twig)->sendHandoverNotice(new MemberId('member-1'));

        self::assertSame('Your choices now', $this->transport->sent[0]->getSubject());
    }

    private function request(ConfirmationToken $token, string $expiresAt = '2026-11-01 10:00:00 UTC'): ConsentRequest
    {
        return new ConsentRequest($token->requestId, new MemberId('member-1'), new Guardian(new GuardianId('guardian-1'), 'parent@example.org'), [new Feature('messages')], new NoticeVersion('2026-01'), new DateTimeImmutable('2026-10-25 10:00:00 UTC'), new DateTimeImmutable($expiresAt), 'hash');
    }

    private function notifier(FixedMembers $directory = new FixedMembers(), ?Environment $twig = null): MailerNotifier
    {
        return new MailerNotifier($this->transport, $twig ?? Web::twig(), Web::urls(), new FeatureCatalog(['messages' => 'Private messages']), $directory, 'no-reply@example.org');
    }
}
