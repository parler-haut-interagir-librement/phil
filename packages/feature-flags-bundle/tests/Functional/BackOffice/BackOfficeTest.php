<?php

declare(strict_types=1);

namespace Phil\FeatureFlagsBundle\Tests\Functional\BackOffice;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Schema\Schema;
use Override;
use Phil\FeatureFlagsBundle\Infrastructure\Doctrine\FlagTables;
use Phil\FeatureFlagsBundle\Tests\Unit\Fixture\RecordingAuditor;
use PHPUnit\Framework\Attributes\CoversNothing;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Routing\RouterInterface;

/**
 * The admin screens grafted on an EasyAdmin dashboard, followed as an operator uses them: the menu's link, the list
 * in the dashboard's layout, a flag and its toggle, then a flag created and edited, every link and redirection
 * staying on the dashboard's routes.
 */
#[CoversNothing]
final class BackOfficeTest extends WebTestCase
{
    private const array OPERATOR = ['HTTP_X_OPERATOR' => 'operator', 'HTTP_SEC_FETCH_SITE' => 'same-origin'];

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

        foreach ([FlagTables::DEFINITIONS, FlagTables::STATES] as $table) {
            if ($schemaManager->tablesExist([$table])) {
                $schemaManager->dropTable($table);
            }
        }

        foreach (FlagTables::configure(Schema::editor()->create())->toSql($connection->getDatabasePlatform()) as $sql) {
            $connection->executeStatement($sql);
        }
    }

    public function testTheScreensAreGraftedOnTheDashboard(): void
    {
        $router = self::getContainer()->get('router');
        self::assertInstanceOf(RouterInterface::class, $router);
        self::assertSame('/admin/flags', $router->generate('admin_flags_list'));
        self::assertSame('/admin/flags/_new', $router->generate('admin_flags_create'));
        self::assertSame('/admin/flags/beta', $router->generate('admin_flags_show', ['name' => 'beta']));
        self::assertSame('/admin/flags/beta/edit', $router->generate('admin_flags_edit', ['name' => 'beta']));
        self::assertSame(['POST'], $router->getRouteCollection()->get('admin_flags_toggle')?->getMethods());
        self::assertSame(['GET', 'POST'], $router->getRouteCollection()->get('admin_flags_create')?->getMethods());
        self::assertSame('[a-z0-9]+(?:[._-][a-z0-9]+)*', $router->getRouteCollection()->get('admin_flags_show')?->getRequirement('name'));
        self::assertNull($router->getRouteCollection()->get('phil_feature_flags_admin_list'), 'the application imports the routes of the bundle only if it wants them');
    }

    public function testAnOperatorTogglesAFlagInTheBackOffice(): void
    {
        $this->client->setServerParameters(self::OPERATOR);
        $list = $this->client->request('GET', '/admin/flags');
        self::assertResponseIsSuccessful();
        self::assertSame('Feature flags', $list->filter('title')->text());
        self::assertSame('Feature flags', $list->filter('#main h1')->text(), 'the screen fills the main block of the dashboard');
        self::assertCount(0, $list->filter('.content-header'), 'the screen keeps its own heading');
        self::assertCount(1, $list->filter('.ea-sidebar-group-items a[href$="/admin/flags"]'), 'the menu of the dashboard links to the list');
        self::assertCount(1, $list->filter('a[href="/admin/flags/_new"]'));

        $page = $this->client->click($list->filter('a[href="/admin/flags/new-checkout"]')->link());
        self::assertResponseIsSuccessful();
        self::assertSame('new-checkout — Feature flags', $page->filter('title')->text());
        self::assertCount(1, $page->filter('a[href="/admin/flags"]:contains("All flags")'));

        $this->client->submit($page->filter('form[action="/admin/flags/new-checkout/toggle"]')->form(['reason' => 'Opening the checkout.']));
        self::assertResponseRedirects('/admin/flags/new-checkout?done=toggled', 303);

        $auditor = self::getContainer()->get(RecordingAuditor::class);
        self::assertInstanceOf(RecordingAuditor::class, $auditor);
        self::assertCount(1, $auditor->records);
    }

    public function testAnOperatorCreatesThenEditsAFlagInTheBackOffice(): void
    {
        $this->client->setServerParameters(self::OPERATOR);
        $form = $this->client->request('GET', '/admin/flags/_new');
        self::assertResponseIsSuccessful();

        $this->client->submit($form->filter('form[action="/admin/flags/_new"]')->form(['name' => 'beta', 'reason' => 'Starting the beta.']));
        self::assertResponseRedirects('/admin/flags/beta?done=created', 303);

        $page = $this->client->request('GET', '/admin/flags/beta');
        $edit = $this->client->click($page->filter('a[href="/admin/flags/beta/edit"]')->link());
        self::assertResponseIsSuccessful();

        $this->client->submit($edit->filter('form[action="/admin/flags/beta/edit"]')->form(['owner' => 'beta-team', 'reason' => 'Naming the owner.']));
        self::assertResponseRedirects('/admin/flags/beta?done=edited', 303);
    }

    public function testTheScreensStillNeedAnOperator(): void
    {
        $this->client->request('GET', '/admin/flags');

        self::assertResponseStatusCodeSame(403);
    }
}
