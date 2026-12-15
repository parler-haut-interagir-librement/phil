<?php

declare(strict_types=1);

namespace Phil\TermsBundle\Tests\Functional\BackOffice;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Schema\Schema;
use Override;
use Phil\TermsBundle\Application\VersionCatalog;
use Phil\TermsBundle\Infrastructure\Doctrine\TermsTables;
use PHPUnit\Framework\Attributes\CoversNothing;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Routing\RouterInterface;

/**
 * The administration grafted on an EasyAdmin dashboard, followed as a legal officer uses it: the menu's link, the
 * policies in the dashboard's layout, then a version published, every link and redirection staying on the dashboard's
 * routes.
 */
#[CoversNothing]
final class BackOfficeTest extends WebTestCase
{
    private const array LEGAL = ['HTTP_X_ROLES' => 'ROLE_LEGAL'];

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

        $connection = self::getContainer()->get('doctrine.dbal.default_connection');
        self::assertInstanceOf(Connection::class, $connection);
        $schemaManager = $connection->createSchemaManager();

        foreach ([TermsTables::VERSIONS, TermsTables::ACCEPTANCES, TermsTables::REMINDERS] as $table) {
            if ($schemaManager->tablesExist([$table])) {
                $schemaManager->dropTable($table);
            }
        }

        foreach (TermsTables::configure(Schema::editor()->create())->toSql($connection->getDatabasePlatform()) as $sql) {
            $connection->executeStatement($sql);
        }
    }

    public function testThePagesAreGraftedOnTheDashboard(): void
    {
        $router = self::getContainer()->get('router');
        self::assertInstanceOf(RouterInterface::class, $router);
        self::assertSame('/admin/terms', $router->generate('admin_terms_list'));
        self::assertSame('/admin/terms/privacy/publish', $router->generate('admin_terms_publish', ['policy' => 'privacy']));
        self::assertSame(['GET'], $router->getRouteCollection()->get('admin_terms_list')?->getMethods());
        $publish = $router->getRouteCollection()->get('admin_terms_publish');
        self::assertNotNull($publish);
        self::assertSame(['GET', 'POST'], $publish->getMethods());
        self::assertSame('[a-z][a-z0-9_-]{0,63}', $publish->getRequirement('policy'));
        self::assertNull($router->getRouteCollection()->get('phil_terms_admin_list'), 'the application imports the routes of the bundle only if it wants them');
    }

    public function testALegalOfficerPublishesAVersionInTheBackOffice(): void
    {
        $this->client->setServerParameters(self::LEGAL);
        $list = $this->client->request('GET', '/admin/terms');
        self::assertResponseIsSuccessful();
        self::assertSame('Terms and policies', $list->filter('title')->text());
        self::assertSame('Terms and policies', $list->filter('#main h1')->text(), 'the page fills the main block of the dashboard');
        self::assertCount(0, $list->filter('.content-header'), 'the page keeps its own heading');
        self::assertCount(1, $list->filter('.ea-sidebar-group-items a[href$="/admin/terms"]:contains("Terms and policies")'), 'the menu of the dashboard links to the list');

        $form = $this->client->click($list->filter('a[href="/admin/terms/terms/publish"]')->link());
        self::assertResponseIsSuccessful();
        self::assertCount(1, $form->filter('#main a[href="/admin/terms"]'));

        $this->client->submit($form->filter('#main form')->form(['texts[en]' => 'The terms.']));
        self::assertResponseRedirects('/admin/terms?done=published', 303);

        $catalog = self::getContainer()->get(VersionCatalog::class);
        self::assertInstanceOf(VersionCatalog::class, $catalog);
        self::assertSame(1, $catalog->latest('terms')?->number);

        $published = $this->client->followRedirect();
        self::assertCount(1, $published->filter('#main [data-slot="alert"]'));
    }

    public function testAnUnknownPolicyLeadsBackToTheListOfTheDashboard(): void
    {
        $this->client->setServerParameters(self::LEGAL);
        $this->client->request('GET', '/admin/terms/unknown/publish');

        self::assertResponseRedirects('/admin/terms', 303);
    }

    public function testThePagesStillNeedTheRole(): void
    {
        $this->client->request('GET', '/admin/terms', server: ['HTTP_X_ROLES' => 'ROLE_USER']);

        self::assertResponseStatusCodeSame(403);
    }
}
