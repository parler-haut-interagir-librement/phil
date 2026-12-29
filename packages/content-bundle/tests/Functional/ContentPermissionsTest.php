<?php

declare(strict_types=1);

namespace Phil\ContentBundle\Tests\Functional;

use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\SchemaTool;
use Override;
use Phil\ContentBundle\Application\ContentManager;
use Phil\ContentBundle\Domain\ValueObject\ContentReference;
use Phil\ContentBundle\Infrastructure\Http\ContentAdminController;
use Phil\ContentBundle\Infrastructure\Security\ContentVoter;
use Phil\ContentBundle\Tests\Functional\App\ContentOwnersByName;
use Phil\ContentBundle\Tests\Functional\App\TestKernel;
use PHPUnit\Framework\Attributes\CoversClass;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\Security\Core\User\UserProviderInterface;

/**
 * The rights of `phil_content.permissions` in the administration: a static page of the test kernel is seen and saved by
 * its owner, and created, published, deleted, looked back on and handled for others by a chief editor alone.
 */
#[CoversClass(ContentAdminController::class)]
#[CoversClass(ContentVoter::class)]
final class ContentPermissionsTest extends WebTestCase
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
        // The owners set below are the ones the next requests read.
        $this->client->disableReboot();

        $entityManager = self::getContainer()->get('doctrine.orm.entity_manager');
        self::assertInstanceOf(EntityManagerInterface::class, $entityManager);
        $schemaTool = new SchemaTool($entityManager);
        $metadata = $entityManager->getMetadataFactory()->getAllMetadata();
        $schemaTool->dropSchema($metadata);
        $schemaTool->createSchema($metadata);
    }

    public function testViewingTheHistoryAsksTheRightProvided(): void
    {
        $page = $this->pageOf('alice', 'Première version');
        $this->contents()->edit($page, 'fr', ['bodySource' => 'Seconde version']);
        $this->contents()->publish($page, 'fr');
        $history = $this->page($page).'/history';

        $this->client->request('GET', $history);
        self::assertResponseStatusCodeSame(401);

        foreach (['reader', 'alice', 'bob'] as $user) {
            $this->signIn($user);

            foreach ([$history, $history.'?from=1&to=2'] as $url) {
                $this->client->request('GET', $url);

                self::assertResponseStatusCodeSame(403, $user.' '.$url);
            }
        }

        $this->signIn('alice');
        self::assertCount(0, $this->client->request('GET', $this->page($page))->filter('#phil-content-history'), 'The link is not shown without the right.');

        $this->signIn('dora');
        $crawler = $this->client->request('GET', $this->page($page));
        self::assertSame($history, $crawler->filter('#phil-content-history')->attr('href'));

        $crawler = $this->client->request('GET', $history.'?from=1&to=2');

        self::assertResponseIsSuccessful();
        self::assertStringContainsString('no-store', (string) $this->client->getResponse()->headers->get('Cache-Control'));
        self::assertSame(['2', '1'], $crawler->filter('tbody tr td:first-child')->each(static fn (Crawler $cell): string => $cell->text()));
        self::assertContains('bodySource', $crawler->filter('dl dt')->each(static fn (Crawler $term): string => $term->text()));
        self::assertStringContainsString('Première version', implode(' ', $crawler->filter('dl del')->each(static fn (Crawler $value): string => $value->text())));
        self::assertStringContainsString('Seconde version', implode(' ', $crawler->filter('dl ins')->each(static fn (Crawler $value): string => $value->text())));
    }

    public function testTheHistoryOfAnEditorWhoHoldsTheRightCoversEveryKind(): void
    {
        $news = $this->contents()->create('news', 'fr', ['slug' => 'ouverture', 'excerptTitle' => 'Ouverture']);
        $this->contents()->publish($news, 'fr');
        $this->contents()->edit($news, 'fr', ['excerptTitle' => 'Ouverture du site']);
        $this->contents()->publish($news, 'fr');
        $this->signIn('bob');

        $crawler = $this->client->request('GET', $this->page($news).'/history?from=2&to=2');

        self::assertResponseIsSuccessful();
        self::assertCount(2, $crawler->filter('tbody tr'));
        self::assertCount(1, $crawler->filter('#phil-content-changes'));
        self::assertCount(0, $crawler->filter('dl'), 'A version compared with itself changes nothing.');

        $this->client->request('GET', $this->page($news).'/history?from=1&to=9');
        self::assertResponseStatusCodeSame(404);

        $this->client->request('GET', '/admin/contents/'.$news->toString().'/de/history');
        self::assertResponseStatusCodeSame(404, 'A locale not served.');

        $crawler = $this->client->request('GET', '/admin/contents/'.$news->toString().'/en/history');
        self::assertResponseIsSuccessful();
        self::assertCount(0, $crawler->filter('table'), 'A locale never published has no history.');
    }

    public function testEachRightOfTheEditingPageIsRefusedWithoutIt(): void
    {
        $page = $this->pageOf('alice', 'À propos');
        $this->signIn('alice');
        $crawler = $this->client->request('GET', $this->page($page));

        self::assertResponseIsSuccessful();
        self::assertCount(1, $crawler->selectButton('Save the draft'));
        self::assertCount(0, $crawler->selectButton('Publish'));
        self::assertCount(0, $crawler->selectButton('Take offline'));
        self::assertCount(0, $crawler->filter('#phil-content-delete'));
        $token = $crawler->filter('input[name=_token]')->attr('value');
        $revision = $crawler->filter('input[name=revision]')->attr('value');

        foreach (['publish', 'unpublish', 'schedule', 'cancel_schedule', 'delete'] as $action) {
            $this->client->request('POST', $this->page($page), ['_token' => $token, 'action' => $action, 'transition' => 'publish', 'at' => '2026-12-01T08:00']);

            self::assertResponseStatusCodeSame(403, $action);
        }

        self::assertTrue($this->contents()->exists($page));
        self::assertSame('published', $this->contents()->status($page)[0]->place);

        $this->client->request('POST', $this->page($page), ['_token' => $token, 'revision' => $revision, 'action' => 'save', 'content' => ['bodySource' => 'Qui sommes-nous']]);
        self::assertResponseRedirects($this->page($page).'?done=saved');
        self::assertSame('Qui sommes-nous', $this->contents()->draft($page, 'fr')['bodySource']);

        $this->signIn('dora');
        $crawler = $this->client->request('GET', $this->page($page));
        $this->client->submit($crawler->selectButton('Publish')->form());
        self::assertResponseRedirects($this->page($page).'?done=published');
        $live = $this->contents()->live($page, 'fr')['bodySource'];
        self::assertIsString($live);
        self::assertStringContainsString('Qui sommes-nous', $live);

        $crawler = $this->client->request('GET', $this->page($page));
        $this->client->submit($crawler->selectButton('Delete for good')->form());
        self::assertResponseRedirects('/admin/contents/');
        self::assertFalse($this->contents()->exists($page));
    }

    public function testTheContentOfOthersAsksTheRightOthers(): void
    {
        $page = $this->pageOf('alice', 'À propos');
        $nobodys = $this->contents()->create('static_page', 'fr', ['slug' => 'contact']);
        $this->signIn('alice');
        $token = $this->client->request('GET', $this->page($page))->filter('input[name=_token]')->attr('value');

        $this->signIn('bob');
        $crawler = $this->client->request('GET', '/admin/contents/');
        self::assertCount(1, $crawler->filter('#phil-content-admin-static_page'));
        self::assertStringNotContainsString($page->toString(), $crawler->filter('body')->html(), 'Another editor does not see it listed.');

        $this->client->request('GET', $this->page($page));
        self::assertResponseStatusCodeSame(403);
        $this->client->request('POST', $this->page($page), ['_token' => $token, 'action' => 'save', 'content' => ['bodySource' => 'Pris']]);
        self::assertResponseStatusCodeSame(403);
        $this->client->request('POST', $this->page($page).'/autosave', ['_token' => $token, 'content' => ['bodySource' => 'Pris']]);
        self::assertResponseStatusCodeSame(403);
        self::assertSame('À propos', $this->contents()->draft($page, 'fr')['bodySource']);

        $this->signIn('alice');
        $this->client->request('GET', $this->page($nobodys));
        self::assertResponseStatusCodeSame(403, "A content nobody owns is someone else's.");

        $this->signIn('dora');
        $crawler = $this->client->request('GET', '/admin/contents/');
        self::assertStringContainsString($page->toString(), $crawler->filter('#phil-content-admin-static_page')->ancestors()->first()->html());
        $this->client->request('GET', $this->page($page));
        self::assertResponseIsSuccessful();
    }

    public function testCreatingAsksTheRightOfTheKind(): void
    {
        $this->signIn('alice');
        $crawler = $this->client->request('GET', '/admin/contents/');

        self::assertCount(1, $crawler->filter('a[href="/admin/contents/new/news"]'));
        self::assertCount(0, $crawler->filter('a[href="/admin/contents/new/static_page"]'));

        $this->client->request('GET', '/admin/contents/new/static_page');
        self::assertResponseStatusCodeSame(403);
        $this->client->request('POST', '/admin/contents/new/static_page', ['locale' => 'fr', 'slug' => 'a-propos']);
        self::assertResponseStatusCodeSame(403);
        self::assertSame([], $this->contents()->list('static_page'));

        $this->signIn('dora');
        $this->client->request('GET', '/admin/contents/new/static_page');
        self::assertResponseIsSuccessful();
    }

    /**
     * A static page published once in French with the text `$text`, owned by `$owner`.
     */
    private function pageOf(string $owner, string $text): ContentReference
    {
        $page = $this->contents()->create('static_page', 'fr', ['slug' => 'a-propos', 'bodyFormat' => 'bbcode', 'bodySource' => $text]);
        $this->contents()->publish($page, 'fr');
        $owners = self::getContainer()->get(ContentOwnersByName::class);
        self::assertInstanceOf(ContentOwnersByName::class, $owners);
        $owners->owners[$page->toString()] = $owner;

        return $page;
    }

    private function signIn(string $user): void
    {
        $provider = self::getContainer()->get('security.user.provider.concrete.editors');
        self::assertInstanceOf(UserProviderInterface::class, $provider);
        $this->client->loginUser($provider->loadUserByIdentifier($user));
    }

    private function page(ContentReference $content): string
    {
        return '/admin/contents/'.$content->toString().'/fr';
    }

    private function contents(): ContentManager
    {
        $service = self::getContainer()->get(ContentManager::class);
        self::assertInstanceOf(ContentManager::class, $service);
        $entityManager = self::getContainer()->get('doctrine.orm.entity_manager');
        self::assertInstanceOf(EntityManagerInterface::class, $entityManager);
        $entityManager->clear();

        return $service;
    }
}
