<?php

declare(strict_types=1);

namespace Phil\GuardianConsentBundle\Tests\Functional;

use Override;
use Phil\GuardianConsent\CalendarDate;
use Phil\GuardianConsent\ConsentStatus;
use Phil\GuardianConsent\Feature;
use Phil\GuardianConsent\GuardianConsent;
use Phil\GuardianConsent\MemberId;
use Phil\GuardianConsentBundle\Domain\Model\MinorRecord;
use Phil\GuardianConsentBundle\Domain\Model\ProofRecord;
use Phil\GuardianConsentBundle\Domain\Model\RequestRecord;
use Phil\GuardianConsentBundle\Infrastructure\Console\SweepCommand;
use Phil\GuardianConsentBundle\Infrastructure\Http\ConfirmationController;
use Phil\GuardianConsentBundle\Infrastructure\Http\MemberController;
use Phil\GuardianConsentBundle\Infrastructure\Mailer\MailerNotifier;
use Phil\GuardianConsentBundle\PhilGuardianConsentBundle;
use Phil\GuardianConsentBundle\Tests\Functional\App\TestKernel;
use PHPUnit\Framework\Attributes\CoversClass;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\DomCrawler\Field\ChoiceFormField;
use Symfony\Component\DomCrawler\Form;
use Symfony\Component\Mime\Email;
use Symfony\Component\Security\Core\User\InMemoryUser;

/**
 * The consents in a site, followed as the people use them: the tables from the ORM's schema, a member below the age
 * of consent who asks, the email the holder of parental authority receives, the page its link opens and the answer
 * it posts, the member's own choices once they reach the age of consent, and the daily sweep.
 */
#[CoversClass(PhilGuardianConsentBundle::class)]
#[CoversClass(MemberController::class)]
#[CoversClass(ConfirmationController::class)]
#[CoversClass(MailerNotifier::class)]
#[CoversClass(SweepCommand::class)]
final class GuardianConsentFlowTest extends WebTestCase
{
    private KernelBrowser $client;

    #[Override]
    protected static function getKernelClass(): string
    {
        return TestKernel::class;
    }

    #[Override]
    protected function setUp(): void
    {
        $this->client = self::createClient();
        $this->client->disableReboot();
        $this->kernel()->resetDatabase();
        $this->consent()->register(new MemberId('member-1'), CalendarDate::fromString('2014-03-10'));
    }

    public function testTheTablesComeFromTheSchemaOfTheOrm(): void
    {
        self::assertTrue($this->kernel()->connection()->createSchemaManager()->tablesExist([MinorRecord::TABLE, RequestRecord::TABLE, ProofRecord::TABLE]));
    }

    public function testAGuardianGrantsWhatTheMemberAskedFromTheEmailedLink(): void
    {
        $this->client->loginUser(new InMemoryUser('member-1', 'x', ['ROLE_USER']));

        $form = $this->client->request('GET', '/guardian-consent/request');
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('h1', 'Ask your parent’s consent');

        $this->client->submit($form->selectButton('Send the request')->form(), [
            'guardian_email' => ' Parent@Example.org ',
            'features' => ['messages', 'public-profile'],
        ]);
        self::assertResponseRedirects('/guardian-consent/request?sent=1', 303);

        self::assertEmailCount(1);
        $email = self::getMailerMessage();
        self::assertInstanceOf(Email::class, $email);
        self::assertSame('Your consent is asked', $email->getSubject());
        self::assertSame('Parent@Example.org', $email->getTo()[0]->getAddress());
        self::assertSame(1, preg_match('~http://localhost/guardian-consent/confirm/[A-Za-z0-9_.-]+~', (string) $email->getTextBody(), $link));

        $this->client->followRedirect();
        self::assertSelectorTextContains('[role=status]', 'The request is sent.');
        self::assertSame(ConsentStatus::Pending, $this->consentTo('messages'));

        $this->client->getCookieJar()->clear();
        $page = $this->client->request('GET', $link[0]);
        self::assertResponseIsSuccessful();
        self::assertResponseHeaderSame('Referrer-Policy', 'no-referrer');
        self::assertSelectorTextContains('h1', 'A consent is asked of you');
        self::assertSame(ConsentStatus::Pending, $this->consentTo('messages'));

        $form = $page->selectButton('Send my answer')->form();
        $this->box($form, 0)->tick();
        $this->box($form, 1)->untick();
        $this->client->submit($form);
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('h1', 'Your answer is recorded');

        self::assertSame(ConsentStatus::Granted, $this->consentTo('messages'));
        self::assertSame(ConsentStatus::Refused, $this->consentTo('public-profile'));

        $this->client->request('GET', $link[0]);
        self::assertResponseStatusCodeSame(404);
    }

    public function testTheMemberConfirmsTheirOwnChoicesOnceTheyReachTheAgeOfConsent(): void
    {
        $clock = self::getContainer()->get('clock');
        self::assertInstanceOf(MockClock::class, $clock);
        $clock->modify('2028-03-10 12:00:00');

        $tester = new CommandTester(new Application($this->kernel())->find(SweepCommand::NAME));
        self::assertSame(0, $tester->execute([]));
        self::assertStringContainsString('0 members told of the handover, 1 without an address', $tester->getDisplay());
        self::assertSame(ConsentStatus::HandoverRequired, $this->consentTo('messages'));

        $this->client->loginUser(new InMemoryUser('member-1', 'x', ['ROLE_USER']));
        $page = $this->client->request('GET', '/guardian-consent/handover');
        self::assertResponseIsSuccessful();

        $form = $page->selectButton('Save my choices')->form();
        $this->box($form, 1)->tick();
        $this->client->submit($form);
        self::assertResponseRedirects('/guardian-consent/handover?saved=1', 303);

        self::assertSame(ConsentStatus::Refused, $this->consentTo('messages'));
        self::assertSame(ConsentStatus::Granted, $this->consentTo('public-profile'));
    }

    public function testAVisitorIsKeptOffTheMembersPages(): void
    {
        $this->client->request('GET', '/guardian-consent/request');

        self::assertResponseStatusCodeSame(401);
    }

    private function box(Form $form, int $index): ChoiceFormField
    {
        $boxes = $form['features'];
        self::assertIsArray($boxes);
        $box = $boxes[$index] ?? null;
        self::assertInstanceOf(ChoiceFormField::class, $box);

        return $box;
    }

    private function consentTo(string $feature): ConsentStatus
    {
        return $this->consent()->status(new MemberId('member-1'), new Feature($feature));
    }

    private function consent(): GuardianConsent
    {
        $consent = self::getContainer()->get(GuardianConsent::class);
        self::assertInstanceOf(GuardianConsent::class, $consent);

        return $consent;
    }

    private function kernel(): TestKernel
    {
        $kernel = $this->client->getKernel();
        self::assertInstanceOf(TestKernel::class, $kernel);

        return $kernel;
    }
}
