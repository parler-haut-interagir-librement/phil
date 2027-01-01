<?php

declare(strict_types=1);

namespace Phil\NewsletterBundle\Tests\Functional;

use DateTimeImmutable;
use Doctrine\DBAL\Connection;
use Override;
use Phil\NewsletterBundle\Application\Campaigns;
use Phil\NewsletterBundle\Application\Consents;
use Phil\NewsletterBundle\Application\Exception\ApprovalRefused;
use Phil\NewsletterBundle\Application\Exception\SenderNotIdentified;
use Phil\NewsletterBundle\Application\Exception\SiteWithoutBaseUrl;
use Phil\NewsletterBundle\Application\SendRuns;
use Phil\NewsletterBundle\Application\SignedLinks;
use Phil\NewsletterBundle\Application\Subscriptions;
use Phil\NewsletterBundle\Domain\Contract\CampaignRepository;
use Phil\NewsletterBundle\Domain\Contract\MailingListRepository;
use Phil\NewsletterBundle\Domain\Contract\SubscriberRepository;
use Phil\NewsletterBundle\Domain\Enum\LinkPurpose;
use Phil\NewsletterBundle\Domain\Enum\MembershipStatus;
use Phil\NewsletterBundle\Domain\Enum\SendRunCounter;
use Phil\NewsletterBundle\Domain\Enum\SendRunStatus;
use Phil\NewsletterBundle\Domain\Enum\SubscriberStatus;
use Phil\NewsletterBundle\Domain\Model\Campaign;
use Phil\NewsletterBundle\Domain\Model\MailingList;
use Phil\NewsletterBundle\Domain\Model\Subscriber;
use Phil\NewsletterBundle\Domain\ValueObject\ConsentRecord;
use Phil\NewsletterBundle\Domain\ValueObject\Site;
use Phil\NewsletterBundle\Infrastructure\Dbal\NewsletterSchema;
use Phil\NewsletterBundle\Infrastructure\DependencyInjection\NewsletterServices;
use Phil\NewsletterBundle\Infrastructure\Http\ClickController;
use Phil\NewsletterBundle\Infrastructure\Http\PreviewController;
use Phil\NewsletterBundle\Infrastructure\Http\SubscriptionController;
use Phil\NewsletterBundle\PhilNewsletterBundle;
use Phil\NewsletterBundle\Tests\Functional\App\TestKernel;
use PHPUnit\Framework\Attributes\CoversClass;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Cache\Adapter\AdapterInterface;
use Symfony\Component\DomCrawler\Field\ChoiceFormField;
use Symfony\Component\HttpKernel\KernelInterface;
use Symfony\Component\Mime\Email;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;
use Symfony\Component\Security\Core\Authentication\Token\UsernamePasswordToken;
use Symfony\Component\Security\Core\User\InMemoryUser;

/**
 * The bundle in an application: the subscription form and its CSRF token, the double opt-in through Messenger and the
 * mailer, the confirmation and the unsubscription pages, the mail client's one-click unsubscription, the preference
 * center, a campaign sent and its tracked link followed, and the preview behind its role.
 */
#[CoversClass(PhilNewsletterBundle::class)]
#[CoversClass(NewsletterServices::class)]
#[CoversClass(SubscriptionController::class)]
#[CoversClass(ClickController::class)]
#[CoversClass(PreviewController::class)]
final class NewsletterBundleTest extends WebTestCase
{
    private KernelBrowser $client;

    /**
     * @param array<array-key, mixed> $options
     */
    #[Override]
    protected static function createKernel(array $options = []): KernelInterface
    {
        return new TestKernel('test', true);
    }

    #[Override]
    protected function setUp(): void
    {
        $this->client = self::createClient();
        $this->client->disableReboot();

        $limits = self::getContainer()->get('cache.rate_limiter');
        self::assertInstanceOf(AdapterInterface::class, $limits);
        $limits->clear();

        $connection = self::getContainer()->get('test.connection');
        self::assertInstanceOf(Connection::class, $connection);

        foreach (NewsletterSchema::TABLES as $table) {
            $connection->executeStatement('DROP TABLE IF EXISTS '.$table);
        }

        $manager = $connection->createSchemaManager();
        $manager->migrateSchema(NewsletterSchema::configure($manager->introspectSchema()));
        $this->service(MailingListRepository::class)->save(new MailingList('l1', Site::default(), 'news', 'News', true, 'default', new DateTimeImmutable()));
        $this->service(MailingListRepository::class)->save(new MailingList('l2', Site::default(), 'events', 'Events', false, 'default', new DateTimeImmutable()));
    }

    public function testADoubleOptInFromTheFormToTheConfirmation(): void
    {
        $crawler = $this->client->request('GET', '/newsletter/subscribe/news');
        self::assertResponseIsSuccessful();
        self::assertStringContainsString('no-store', (string) $this->client->getResponse()->headers->get('Cache-Control'));
        self::assertSame('noindex', $this->client->getResponse()->headers->get('X-Robots-Tag'));
        $text = 'By subscribing, you agree to receive News by email from Example Inc., 1 Main Street, Montréal QC H2X 1Y4, https://example.com/contact. You can unsubscribe at any time.';
        self::assertSelectorTextSame('#phil-newsletter-consent', $text);
        $form = $crawler->selectButton('Subscribe')->form(['email' => 'ada@example.com']);

        $this->client->submit($form);
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('[role=status]', 'Thank you.');
        self::assertEmailCount(1);
        $email = self::getMailerMessage();
        self::assertInstanceOf(Email::class, $email);
        self::assertSame('Confirm your subscription to News', $email->getSubject());
        $this->assertNothingQueued();
        self::assertSame(1, preg_match('#https://example\.com(/newsletter/confirm/[A-Za-z0-9_.-]+)#', (string) $email->getHtmlBody(), $link));

        $crawler = $this->client->request('GET', $link[1]);
        self::assertResponseIsSuccessful();
        self::assertSame(SubscriberStatus::Pending, $this->subscriber('ada@example.com')->status);
        $this->client->submit($crawler->selectButton('Confirm')->form());
        self::assertSelectorTextContains('h1', 'Your subscription is confirmed.');
        self::assertSame(SubscriberStatus::Active, $this->subscriber('ada@example.com')->status);
        self::assertSame([['l1', 'requested', 'form', $text, '1'], ['l1', 'given', 'confirmation', 'Please confirm that you want to receive News.', '1']], $this->consents('ada@example.com'));

        $this->client->request('GET', '/newsletter/confirm/forged.AAAAAAAAAAAAAAAAAAAAAA');
        self::assertResponseStatusCodeSame(404);
        $this->client->request('GET', '/newsletter/subscribe/none');
        self::assertResponseStatusCodeSame(404);
    }

    public function testAConsentWhoseTextChangedSinceThePageIsAskedAgain(): void
    {
        $crawler = $this->client->request('GET', '/newsletter/subscribe/news');
        $this->rename('l1', 'Weekly offers');
        $crawler = $this->client->submit($crawler->selectButton('Subscribe')->form(['email' => 'ada@example.com']));

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('[role=alert]', 'The text of this consent has changed.');
        self::assertSelectorTextContains('#phil-newsletter-consent', 'you agree to receive Weekly offers by email');
        self::assertSame([], $this->consents('ada@example.com'));
        self::assertEmailCount(0);

        // The page that comes back holds the address typed and the text it shows.
        $this->client->submit($crawler->selectButton('Subscribe')->form());
        self::assertResponseIsSuccessful();
        self::assertStringContainsString('Weekly offers', (string) $this->consents('ada@example.com')[0][3]);
        self::assertEmailCount(1);
    }

    public function testAFormWithoutTheTextItShowedIsRefused(): void
    {
        $token = $this->client->request('GET', '/newsletter/subscribe/news')->filter('input[name=_token]')->attr('value');
        $this->client->request('POST', '/newsletter/subscribe/news', ['email' => 'ada@example.com', '_token' => $token]);

        self::assertResponseStatusCodeSame(422);
        self::assertSame([], $this->consents('ada@example.com'));
    }

    public function testAConfirmationQuotesTheListItNamed(): void
    {
        $this->client->submit($this->client->request('GET', '/newsletter/subscribe/news')->selectButton('Subscribe')->form(['email' => 'ada@example.com']));
        $id = $this->subscriber('ada@example.com')->id;
        $url = '/newsletter/confirm/'.$this->service(SignedLinks::class)->sign(LinkPurpose::Confirm, $id, 'l1');
        $crawler = $this->client->request('GET', $url);
        self::assertSelectorTextSame('#phil-newsletter-consent', 'Please confirm that you want to receive News.');

        $this->rename('l1', 'Weekly offers');
        $crawler = $this->client->submit($crawler->selectButton('Confirm')->form());
        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('[role=alert]', 'The name of the list has changed.');
        self::assertSelectorTextSame('#phil-newsletter-consent', 'Please confirm that you want to receive Weekly offers.');
        self::assertSame(SubscriberStatus::Pending, $this->subscriber('ada@example.com')->status);

        $this->client->submit($crawler->selectButton('Confirm')->form());
        self::assertSame(['l1', 'given', 'confirmation', 'Please confirm that you want to receive Weekly offers.', '1'], array_last($this->consents('ada@example.com')));
    }

    public function testAConfirmationTemplateOfAnEarlierVersionProvesTheTitleItShows(): void
    {
        $this->client->submit($this->client->request('GET', '/newsletter/subscribe/news')->selectButton('Subscribe')->form(['email' => 'ada@example.com']));
        $links = $this->service(SignedLinks::class);
        $id = $this->subscriber('ada@example.com')->id;

        $this->client->request('POST', '/newsletter/confirm/'.$links->sign(LinkPurpose::Confirm, $id, 'l1'));
        self::assertResponseIsSuccessful();
        self::assertSame(['l1', 'given', 'confirmation', 'Confirm your subscription', '1'], array_last($this->consents('ada@example.com')));

        $this->client->request('GET', '/newsletter/confirm/'.$links->sign(LinkPurpose::Confirm, $id, 'gone'));
        self::assertResponseStatusCodeSame(404);
    }

    public function testAListIsNotAddedUnderANameThePreferenceCenterDidNotShow(): void
    {
        $this->client->submit($this->client->request('GET', '/newsletter/subscribe/events')->selectButton('Subscribe')->form(['email' => 'ada@example.com']));
        $id = $this->subscriber('ada@example.com')->id;
        $url = '/newsletter/preferences/'.$this->service(SignedLinks::class)->sign(LinkPurpose::Preferences, $id);
        $before = $this->consents('ada@example.com');
        $crawler = $this->client->request('GET', $url);
        $token = $crawler->filter('input[name=_token]')->attr('value');
        $shown = $crawler->filter('input[name=consent]')->attr('value');
        $this->rename('l1', 'Weekly offers');

        $this->client->request('POST', $url, ['action' => 'lists', 'lists' => ['news'], '_token' => $token, 'consent' => $shown]);
        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('[role=alert]', 'Nothing was saved: choose again.');
        self::assertSelectorNotExists('[role=status]');
        self::assertSame($before, $this->consents('ada@example.com'), 'The other list is not left either.');

        $this->client->request('POST', $url, ['action' => 'lists', 'lists' => ['news', 'events'], '_token' => $token]);
        self::assertResponseStatusCodeSame(422);

        $this->client->request('POST', $url, ['action' => 'lists', '_token' => $token, 'consent' => $shown]);
        self::assertResponseIsSuccessful();
        self::assertSame(MembershipStatus::Unsubscribed, $this->service(SubscriberRepository::class)->membership($id, 'l2')?->status, 'A departure is never held back.');
    }

    public function testAListWhoseSenderIsNotIdentifiedHasNoForm(): void
    {
        $this->service(MailingListRepository::class)->save(new MailingList('l3', Site::default(), 'anonymous', 'Anonymous', true, 'anonymous', new DateTimeImmutable()));
        $this->client->catchExceptions(false);

        $this->expectException(SenderNotIdentified::class);
        $this->client->request('GET', '/newsletter/subscribe/anonymous');
    }

    public function testTheFormRefusesABadAddressAnExpiredTokenAndRobots(): void
    {
        $crawler = $this->client->request('GET', '/newsletter/subscribe/news');
        $this->client->submit($crawler->selectButton('Subscribe')->form(['email' => 'not an address']));
        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('[role=alert]', 'This address cannot receive our messages.');
        self::assertSelectorTextContains('#phil-newsletter-consent', 'Example Inc.');

        $this->client->request('POST', '/newsletter/subscribe/news', ['email' => 'ada@example.com', '_token' => 'wrong']);
        self::assertResponseStatusCodeSame(400);
        self::assertSelectorTextContains('#phil-newsletter-consent', 'Example Inc.');

        $crawler = $this->client->request('GET', '/newsletter/subscribe/news');
        $this->client->submit($crawler->selectButton('Subscribe')->form(['email' => 'robot@example.com', 'website' => 'https://spam.example']));
        self::assertResponseIsSuccessful();
        self::assertNull($this->service(SubscriberRepository::class)->byEmail(Site::default(), 'robot@example.com'));
        self::assertEmailCount(0);
    }

    public function testTheFormIsLimitedByDefaultWithTheSameAnswerForAKnownAddress(): void
    {
        $crawler = $this->client->request('GET', '/newsletter/subscribe/news');
        $form = $crawler->selectButton('Subscribe')->form(['email' => 'ada@example.com']);

        $this->client->submit($form);
        self::assertResponseIsSuccessful();
        self::assertEmailCount(1);

        $this->client->submit($form, ['email' => ' ADA@example.com ']);
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('[role=status]', 'Thank you.');
        self::assertEmailCount(1, message: 'No confirmation goes again to the same address within the delay: the count is still that of the first.');

        foreach (['ada@example.com', 'ada@example.com', 'ada@example.com'] as $email) {
            $this->client->submit($form, ['email' => $email]);
            self::assertResponseIsSuccessful();
        }

        $this->client->submit($form, ['email' => 'ada@example.com']);
        self::assertResponseStatusCodeSame(429);
        self::assertSelectorTextContains('[role=alert]', 'Too many attempts: please try again later.');

        $this->client->submit($form, ['email' => 'nobody@example.com']);
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('[role=status]', 'Thank you.');

        foreach (range(1, 3) as $attempt) {
            $this->client->submit($form, ['email' => \sprintf('someone-%d@example.com', $attempt)]);
            self::assertResponseIsSuccessful();
        }

        $this->client->submit($form, ['email' => 'someone-else@example.com']);
        self::assertResponseStatusCodeSame(429, 'The client has posted 10 subscriptions in the hour.');
        self::assertNull($this->service(SubscriberRepository::class)->byEmail(Site::default(), 'someone-else@example.com'));
    }

    public function testACampaignIsSentAndItsLinkFollowedThenTheMailClientUnsubscribes(): void
    {
        $crawler = $this->client->request('GET', '/newsletter/subscribe/events');
        $this->client->submit($crawler->selectButton('Subscribe')->form(['email' => 'ada@example.com']));
        $campaign = new Campaign('c1', Site::default(), 'l2', 'Hello', '[Read](https://example.org/read)', author: 'admin');
        $this->service(CampaignRepository::class)->save($campaign);

        $this->signIn('admin', 'ROLE_ADMIN', 'ROLE_NEWSLETTER_APPROVER');

        try {
            $this->service(Campaigns::class)->approve($campaign);
            self::fail('Under the four-eyes rule, the author does not approve.');
        } catch (ApprovalRefused) {
            self::assertFalse($campaign->isApproved());
        }

        $this->signIn('editor', 'ROLE_NEWSLETTER_APPROVER');
        $this->service(Campaigns::class)->approve($campaign);
        self::assertSame('editor', $this->service(CampaignRepository::class)->get('c1')?->approval?->approver);

        $this->service(Campaigns::class)->sendNow($campaign);
        self::assertEmailCount(1);
        [$run] = $this->service(SendRuns::class)->ofCampaign('c1');
        self::assertSame([SendRunStatus::Completed, 1, 1], [$run->status, $run->queued, $run->count(SendRunCounter::Sent)]);
        $email = self::getMailerMessage();
        self::assertInstanceOf(Email::class, $email);
        self::assertStringStartsWith('bounces+', (string) $email->getReturnPath()?->getAddress());
        $this->assertNothingQueued();
        self::assertSame(1, preg_match('#https://example\.com(/newsletter/c/[A-Za-z0-9_.-]+)#', (string) $email->getHtmlBody(), $click));

        $this->client->request('GET', $click[1]);
        self::assertResponseRedirects('https://example.org/read', 302);
        $this->client->request('GET', '/newsletter/c/forged.AAAAAAAAAAAAAAAAAAAAAA');
        self::assertResponseStatusCodeSame(404);

        self::assertSame(1, preg_match('#<https://example\.com(/newsletter/unsubscribe/[^>]+)>#', (string) $email->getHeaders()->get('List-Unsubscribe')?->getBodyAsString(), $unsubscribe));
        $this->client->request('GET', $unsubscribe[1]);
        self::assertResponseIsSuccessful();
        self::assertSelectorExists('input[name=reason]');
        $this->client->request('POST', $unsubscribe[1], ['List-Unsubscribe' => 'One-Click']);
        self::assertResponseIsSuccessful();
        self::assertSame('', $this->client->getResponse()->getContent());
        self::assertSame(SubscriberStatus::Unsubscribed, $this->subscriber('ada@example.com')->status);

        $crawler = $this->client->request('GET', $unsubscribe[1]);
        $this->client->submit($crawler->selectButton('Unsubscribe')->form(['reason' => 'too_frequent']));
        self::assertSelectorTextContains('h1', 'You are unsubscribed.');
    }

    public function testThePreferenceCenter(): void
    {
        $crawler = $this->client->request('GET', '/newsletter/subscribe/events');
        $this->client->submit($crawler->selectButton('Subscribe')->form(['email' => 'ada@example.com']));
        $campaign = new Campaign('c1', Site::default(), 'l2', 'Hello', 'Hi', author: 'admin');
        $this->service(CampaignRepository::class)->save($campaign);
        $this->signIn('editor', 'ROLE_NEWSLETTER_APPROVER');
        $this->service(Campaigns::class)->approve($campaign);
        $this->service(Campaigns::class)->sendNow($campaign);
        $email = self::getMailerMessage();
        self::assertInstanceOf(Email::class, $email);
        self::assertSame(1, preg_match('#https://example\.com(/newsletter/preferences/[A-Za-z0-9_.-]+)#', (string) $email->getHtmlBody(), $link));
        $id = $this->subscriber('ada@example.com')->id;

        $crawler = $this->client->request('GET', $link[1]);
        self::assertResponseIsSuccessful();
        $form = $crawler->selectButton('Save')->form();
        $lists = $form['lists'];
        self::assertIsArray($lists);
        self::assertInstanceOf(ChoiceFormField::class, $lists[0]);
        self::assertInstanceOf(ChoiceFormField::class, $lists[1]);
        $lists[0]->untick();
        $lists[1]->tick();
        $this->client->submit($form);
        self::assertSelectorTextContains('[role=status]', 'Your preferences are saved.');
        $subscribers = $this->service(SubscriberRepository::class);
        self::assertSame(MembershipStatus::Unsubscribed, $subscribers->membership($id, 'l2')?->status);
        self::assertSame(MembershipStatus::Active, $subscribers->membership($id, 'l1')?->status);
        self::assertSame([['l1', 'given', 'preferences', 'The lists you receive — News', '1'], ['l2', 'withdrawn', 'preferences', null, null]], \array_slice($this->consents('ada@example.com'), 1));

        $crawler = $this->client->request('GET', $link[1]);
        $this->client->submit($crawler->selectButton('Pause')->form(['weeks' => '12']));
        self::assertSame(SubscriberStatus::Paused, $this->subscriber('ada@example.com')->status);
        $crawler = $this->client->request('GET', $link[1]);
        $this->client->submit($crawler->selectButton('Receive them again now')->form());
        self::assertSame(SubscriberStatus::Active, $this->subscriber('ada@example.com')->status);
        $crawler = $this->client->request('GET', $link[1]);
        $this->client->submit($crawler->selectButton('Unsubscribe from everything')->form(['reason' => 'other']));
        self::assertSame(SubscriberStatus::Unsubscribed, $this->subscriber('ada@example.com')->status);
        self::assertSame(['l1', 'withdrawn', 'preferences', null, null], array_last($this->consents('ada@example.com')));

        $this->client->request('POST', $link[1], ['action' => 'resume', '_token' => 'wrong']);
        self::assertResponseStatusCodeSame(400);
        $this->client->request('GET', '/newsletter/preferences/forged.AAAAAAAAAAAAAAAAAAAAAA');
        self::assertResponseStatusCodeSame(404);
    }

    public function testAnInactiveSubscriberSaysTheyStay(): void
    {
        $crawler = $this->client->request('GET', '/newsletter/subscribe/events');
        $this->client->submit($crawler->selectButton('Subscribe')->form(['email' => 'ada@example.com']));
        $ada = $this->subscriber('ada@example.com');
        $this->service(SubscriberRepository::class)->markAskedToStay($ada->id, new DateTimeImmutable());
        $page = '/newsletter/stay/'.$this->service(SignedLinks::class)->sign(LinkPurpose::Stay, $ada->id);

        $crawler = $this->client->request('GET', $page);
        self::assertResponseIsSuccessful();
        self::assertSelectorTextSame('h1', 'Do you want to stay?');
        self::assertSelectorTextSame('#phil-newsletter-consent', 'Please confirm that you want to keep receiving Events.');
        self::assertNotNull($this->subscriber('ada@example.com')->stayAskedAt, 'Following the link alone answers nothing.');

        $this->rename('l2', 'Meetings');
        $crawler = $this->client->submit($crawler->selectButton('Yes, I am staying')->form());
        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('[role=alert]', 'Your lists have changed.');
        self::assertNotNull($this->subscriber('ada@example.com')->stayAskedAt);

        $this->client->submit($crawler->selectButton('Yes, I am staying')->form());
        self::assertResponseIsSuccessful();
        self::assertSelectorTextSame('h1', 'Thank you, you are staying subscribed.');
        self::assertNull($this->subscriber('ada@example.com')->stayAskedAt);
        $consents = $this->consents('ada@example.com');
        self::assertSame(['l2', 'given', 'renewal', 'Please confirm that you want to keep receiving Meetings.', '1'], end($consents));

        $this->service(Subscriptions::class)->leave($ada->id);
        $this->client->request('GET', $page);
        self::assertSelectorTextSame('h1', 'You have no subscription any more');
        $this->service(Subscriptions::class)->forget($this->subscriber('ada@example.com'));
        $this->client->request('GET', $page);
        self::assertResponseStatusCodeSame(404);
        $this->client->request('GET', '/newsletter/stay/forged.AAAAAAAAAAAAAAAAAAAAAA');
        self::assertResponseStatusCodeSame(404);
    }

    public function testChoicesSavedAsTheyWereAnswerTheMessageToo(): void
    {
        $crawler = $this->client->request('GET', '/newsletter/subscribe/events');
        $this->client->submit($crawler->selectButton('Subscribe')->form(['email' => 'ada@example.com']));
        $ada = $this->subscriber('ada@example.com');
        $this->service(SubscriberRepository::class)->markAskedToStay($ada->id, new DateTimeImmutable());

        $crawler = $this->client->request('GET', '/newsletter/preferences/'.$this->service(SignedLinks::class)->sign(LinkPurpose::Preferences, $ada->id));
        self::assertNotNull($this->subscriber('ada@example.com')->stayAskedAt);
        $this->client->submit($crawler->selectButton('Save')->form());
        self::assertResponseIsSuccessful();
        self::assertNull($this->subscriber('ada@example.com')->stayAskedAt);
        self::assertSame(SubscriberStatus::Active, $this->subscriber('ada@example.com')->status);
    }

    public function testThePreviewAnswersItsRoleOnly(): void
    {
        $this->client->request('POST', '/newsletter/preview', ['markdown' => '# Title'], server: ['PHP_AUTH_USER' => 'reader', 'PHP_AUTH_PW' => 'reader']);
        self::assertResponseStatusCodeSame(403);

        $this->client->request('POST', '/newsletter/preview', ['markdown' => '# Title', 'subject' => 'S'], server: ['PHP_AUTH_USER' => 'admin', 'PHP_AUTH_PW' => 'admin']);
        self::assertResponseIsSuccessful();
        self::assertStringContainsString('Title</h1>', (string) $this->client->getResponse()->getContent());
        self::assertStringStartsWith('sandbox;', (string) $this->client->getResponse()->headers->get('Content-Security-Policy'));

        $this->client->request('POST', '/newsletter/preview', ['markdown' => str_repeat('x', 262_145)], server: ['PHP_AUTH_USER' => 'admin', 'PHP_AUTH_PW' => 'admin']);
        self::assertResponseStatusCodeSame(413);
        $this->client->request('POST', '/newsletter/preview', ['markdown' => 'x', 'template' => 'missing'], server: ['PHP_AUTH_USER' => 'admin', 'PHP_AUTH_PW' => 'admin']);
        self::assertResponseIsSuccessful();
    }

    private function subscriber(string $email): Subscriber
    {
        $subscriber = $this->service(SubscriberRepository::class)->byEmail(Site::default(), $email);
        self::assertInstanceOf(Subscriber::class, $subscriber);

        return $subscriber;
    }

    private function signIn(string $user, string ...$roles): void
    {
        $tokens = self::getContainer()->get('security.token_storage');
        self::assertInstanceOf(TokenStorageInterface::class, $tokens);
        $tokens->setToken(new UsernamePasswordToken(new InMemoryUser($user, null, array_values($roles)), 'main', array_values($roles)));
    }

    public function testAListOfASiteTheConfigurationGivesNoBaseAddressIsRefused(): void
    {
        $this->expectException(SiteWithoutBaseUrl::class);

        $this->service(MailingListRepository::class)->save(new MailingList('l-shop', Site::of('shop'), 'news', 'News', true, 'default', new DateTimeImmutable()));
    }

    /**
     * @template T of object
     *
     * @param class-string<T> $id
     *
     * @return T
     */
    private function service(string $id): object
    {
        $service = self::getContainer()->get($id);
        self::assertInstanceOf($id, $service);

        return $service;
    }

    /**
     * The handlers send through the Mailer transports: no `SendEmailMessage` holding an address or a signed link waits
     * in the Messenger queue the application routes it to.
     */
    private function assertNothingQueued(): void
    {
        self::assertQueuedEmailCount(0);
        self::assertQueuedMessageCount(0, 'async');
    }

    private function rename(string $id, string $name): void
    {
        $lists = $this->service(MailingListRepository::class);
        $list = $lists->get($id);
        self::assertInstanceOf(MailingList::class, $list);
        $list->change($name, $list->doubleOptIn, $list->senderProfile);
        $lists->save($list);
    }

    /**
     * @return list<array{string, string, string, ?string, ?string}>
     */
    private function consents(string $email): array
    {
        return array_map(static fn (ConsentRecord $record): array => [$record->listId, $record->act->value, $record->evidence->source->value, $record->evidence->wording, $record->evidence->formVersion], $this->service(Consents::class)->history(Site::default(), $email));
    }
}
