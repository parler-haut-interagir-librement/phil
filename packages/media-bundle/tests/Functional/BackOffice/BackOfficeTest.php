<?php

declare(strict_types=1);

namespace Phil\MediaBundle\Tests\Functional\BackOffice;

use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\SchemaTool;
use Override;
use PHPUnit\Framework\Attributes\CoversNothing;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\BrowserKit\Cookie;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\Routing\RouterInterface;

/**
 * The file explorer grafted on an EasyAdmin dashboard, followed as an editor uses it: the menu's links, a collection
 * created, a file uploaded, renamed and deleted, every link and redirection staying on the dashboard's routes.
 */
#[CoversNothing]
final class BackOfficeTest extends WebTestCase
{
    private const string TOKEN = 'a-token-of-24-characters';

    private const array ADMIN = ['HTTP_X_ROLES' => 'ROLE_ADMIN', 'HTTP_SEC_FETCH_SITE' => 'same-origin'];

    private KernelBrowser $client;

    #[Override]
    protected static function getKernelClass(): string
    {
        return BackOfficeKernel::class;
    }

    #[Override]
    protected function setUp(): void
    {
        $this->client = self::createClient();
        $this->client->disableReboot();
        $this->client->getCookieJar()->set(new Cookie('csrf-token_'.self::TOKEN, 'csrf-token'));

        $entityManager = self::getContainer()->get('doctrine.orm.entity_manager');
        self::assertInstanceOf(EntityManagerInterface::class, $entityManager);
        $tool = new SchemaTool($entityManager);
        $metadata = $entityManager->getMetadataFactory()->getAllMetadata();
        $tool->dropSchema($metadata);
        $tool->createSchema($metadata);
    }

    public function testTheExplorerIsGraftedOnTheDashboard(): void
    {
        $router = self::getContainer()->get('router');
        self::assertInstanceOf(RouterInterface::class, $router);
        $routes = $router->getRouteCollection();
        $id = '019a5c3e-1f2b-7c4d-8e9f-0a1b2c3d4e5f';

        self::assertSame('/admin/media', $router->generate('admin_media_index'));
        self::assertSame('/admin/media/upload', $router->generate('admin_media_upload'));
        self::assertSame('/admin/media/collections', $router->generate('admin_media_collection'));
        self::assertSame('/admin/media/'.$id.'/rename', $router->generate('admin_media_rename', ['id' => $id]));
        self::assertSame('/admin/media/'.$id.'/move', $router->generate('admin_media_move', ['id' => $id]));
        self::assertSame('/admin/media/'.$id.'/attachments', $router->generate('admin_media_attachments', ['id' => $id]));
        self::assertSame('/admin/media/'.$id.'/delete', $router->generate('admin_media_delete', ['id' => $id]));
        self::assertSame(['GET'], $routes->get('admin_media_index')?->getMethods());
        self::assertSame(['POST'], $routes->get('admin_media_upload')?->getMethods());
        self::assertSame(['GET'], $routes->get('admin_media_attachments')?->getMethods());
        self::assertSame('[0-9a-f-]{36}', $routes->get('admin_media_delete')?->getRequirement('id'));
        self::assertNull($routes->get('phil_media_admin'), "the bundle's own routes are the application's to import");
    }

    public function testTheMenuLinksToTheExplorer(): void
    {
        $crawler = $this->client->request('GET', '/admin/media', server: self::ADMIN);
        self::assertResponseIsSuccessful();

        self::assertCount(1, $crawler->filter('.ea-sidebar-group-items a[href$="/admin/media"]:contains("Media")'));
        self::assertCount(1, $crawler->filter('.ea-sidebar-group-items a[href$="/admin/media?collection=covers"]:contains("Covers")'), 'opened on a collection');
    }

    public function testAnEditorManagesTheMediaOnTheDashboard(): void
    {
        $crawler = $this->client->request('GET', '/admin/media', server: self::ADMIN);
        self::assertResponseIsSuccessful();
        self::assertSelectorTextSame('title', 'Media');
        self::assertCount(1, $crawler->filter('#main .phil-media-explorer h1'), "the explorer in EasyAdmin's main block");
        self::assertCount(0, $crawler->filter('.content-header'), 'the explorer keeps its own heading');
        self::assertSame('/admin/media/collections', $crawler->filter('.phil-media-collection-form')->attr('action'));
        self::assertSame('/admin/media/upload', $crawler->filter('.phil-media-upload')->attr('action'));
        self::assertSame('/admin/media?view=list', $crawler->filter('.phil-media-views a')->eq(1)->attr('href'));

        $this->client->request('POST', '/admin/media/collections', ['key' => 'covers', 'name' => 'Covers', '_csrf_token' => self::TOKEN], server: self::ADMIN);
        self::assertResponseRedirects('/admin/media?collection=covers&done=created', 303);

        $path = (string) tempnam(sys_get_temp_dir(), 'phil-media-');
        file_put_contents($path, 'Some notes.');
        $this->client->request('POST', '/admin/media/upload', ['collection' => 'covers', 'view' => 'list', '_csrf_token' => self::TOKEN], ['files' => [new UploadedFile($path, 'notes.txt', 'text/plain', test: true)]], self::ADMIN);
        self::assertResponseRedirects('/admin/media?collection=covers&view=list&done=uploaded', 303);

        $crawler = $this->client->request('GET', '/admin/media?collection=covers&view=list', server: self::ADMIN);
        self::assertSelectorTextSame('title', 'Media · Covers');
        self::assertSelectorTextContains('.phil-media-item', 'notes.txt');
        $rename = (string) $crawler->filter('.phil-media-item form')->first()->attr('action');
        self::assertMatchesRegularExpression('{^/admin/media/[0-9a-f-]{36}/rename$}', $rename);
        self::assertSame('/admin/media?collection=covers&view=list', $crawler->filter('.phil-media-collections a')->eq(1)->attr('href'));

        $this->client->request('POST', $rename, ['filename' => 'read-me.txt', '_csrf_token' => self::TOKEN], server: self::ADMIN);
        self::assertResponseRedirects('/admin/media?collection=covers&done=renamed', 303);

        $this->client->request('GET', str_replace('/rename', '/attachments', $rename), server: self::ADMIN);
        self::assertResponseStatusCodeSame(404, 'a text file carries no attachment');

        $this->client->request('POST', str_replace('/rename', '/delete', $rename), ['_csrf_token' => self::TOKEN], server: self::ADMIN);
        self::assertResponseRedirects('/admin/media?collection=covers&done=deleted', 303);
        $this->client->followRedirect();
        self::assertSelectorTextContains('.phil-media-done', 'The file was deleted.');
    }

    public function testThePickerOfAFormOnTheDashboardOpensTheDashboardsExplorer(): void
    {
        $crawler = $this->client->request('GET', '/admin/cover', server: self::ADMIN);
        self::assertResponseIsSuccessful();
        self::assertSame('/admin/media?picker=1&collection=covers', $crawler->filter('[data-phil--media-bundle--picker-url-value]')->attr('data-phil--media-bundle--picker-url-value'), "the explorer's own routes are not imported");

        $this->client->request('GET', '/admin/media?picker=1&collection=covers', server: self::ADMIN);
        self::assertResponseIsSuccessful();
        self::assertSelectorExists('.phil-media-picker');
    }

    public function testTheExplorerKeepsItsAccessOnTheDashboard(): void
    {
        $this->client->request('GET', '/admin/media', server: ['HTTP_X_ROLES' => 'ROLE_EDITOR']);
        self::assertResponseStatusCodeSame(403);

        $this->client->request('POST', '/admin/media/collections', ['key' => 'covers', 'name' => 'Covers', '_csrf_token' => self::TOKEN], server: ['HTTP_X_ROLES' => 'ROLE_ADMIN', 'HTTP_SEC_FETCH_SITE' => 'cross-site']);
        self::assertResponseStatusCodeSame(403);
    }
}
