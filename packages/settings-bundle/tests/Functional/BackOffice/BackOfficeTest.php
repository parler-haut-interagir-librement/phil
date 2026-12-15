<?php

declare(strict_types=1);

namespace Phil\SettingsBundle\Tests\Functional\BackOffice;

use Override;
use Phil\SettingsBundle\Application\Settings;
use Phil\SettingsBundle\Infrastructure\Http\Routes;
use Phil\SettingsBundle\Infrastructure\Http\SettingsController;
use PHPUnit\Framework\Attributes\CoversNothing;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Routing\RouterInterface;

/**
 * The site's settings grafted on an EasyAdmin dashboard, followed as an administrator uses them: the menu's link, the
 * page in the dashboard's layout, a change saved, every link and redirection staying on the dashboard's route; each
 * setting still shown to its role only, and the preferences left out of the back office.
 */
#[CoversNothing]
final class BackOfficeTest extends WebTestCase
{
    private const array ADMIN = ['HTTP_X_ROLES' => 'ROLE_ADMIN,ROLE_EDITOR', 'HTTP_ORIGIN' => 'http://localhost'];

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
    }

    public function testTheSiteSettingsAreGraftedOnTheDashboard(): void
    {
        $router = self::getContainer()->get('router');
        self::assertInstanceOf(RouterInterface::class, $router);
        self::assertSame('/admin/settings', $router->generate('admin_settings_site'));
        self::assertSame('/admin/settings/site', $router->generate('admin_settings_site', ['section' => 'site']));

        $route = $router->getRouteCollection()->get('admin_settings_site');
        self::assertNotNull($route);
        self::assertSame(['GET', 'POST'], $route->getMethods());
        self::assertSame(Routes::SECTION, $route->getRequirement('section'));
        self::assertSame(SettingsController::class.'::site', $route->getDefault('_controller'));

        self::assertNull($router->getRouteCollection()->get(Routes::SITE), 'the application imports the routes of the bundle only if it wants them');
        self::assertNull($router->getRouteCollection()->get('admin_settings_preferences'), 'the preferences are not part of the back office');
    }

    public function testAnAdministratorChangesTheSiteSettingsInTheBackOffice(): void
    {
        $this->client->setServerParameters(self::ADMIN);
        $this->client->request('GET', '/admin/settings');
        self::assertResponseRedirects('/admin/settings/site');

        $page = $this->client->followRedirect();
        self::assertResponseIsSuccessful();
        self::assertSame('Site settings', $page->filter('title')->text());
        self::assertSame('Site settings', $page->filter('#main h1')->text(), 'the page fills the main block of the dashboard');
        self::assertCount(0, $page->filter('.content-header'), 'the page keeps its own heading');
        self::assertCount(1, $page->filter('.ea-sidebar-group-items a[href$="/admin/settings"]:contains("Site settings")'), 'the menu of the dashboard links to the page');
        self::assertCount(1, $page->filter('#main nav a[href="/admin/settings/site"][aria-current="page"]'), 'the sections link to the dashboard');
        self::assertCount(1, $page->filter('#main input[name="phil_settings[site-open]"]'));

        $this->client->submit($page->filter('#main form')->form(['phil_settings[site-motto]' => 'Welcome']));
        self::assertResponseRedirects('/admin/settings/site?saved=1', 303);
        self::assertSame('Welcome', $this->settings()->string('site.motto'));

        $saved = $this->client->followRedirect();
        self::assertCount(1, $saved->filter('#main [role="status"]'));
    }

    public function testAnEditorSeesOnlyTheSettingsOfTheirRole(): void
    {
        $page = $this->client->request('GET', '/admin/settings/site', server: ['HTTP_X_ROLES' => 'ROLE_EDITOR']);

        self::assertResponseIsSuccessful();
        self::assertCount(0, $page->filter('input[name="phil_settings[site-open]"]'));
        self::assertCount(1, $page->filter('input[name="phil_settings[site-motto]"]'));
    }

    public function testThePageStillNeedsARole(): void
    {
        $this->client->request('GET', '/admin/settings/site', server: ['HTTP_X_ROLES' => 'ROLE_USER']);

        self::assertResponseStatusCodeSame(403);
    }

    public function testThePreferencesKeepTheirOwnPage(): void
    {
        $page = $this->client->request('GET', '/preferences/display');

        self::assertResponseIsSuccessful();
        self::assertSame('Preferences', $page->filter('main h1')->text());
        self::assertCount(0, $page->filter('#main'), 'outside the dashboard, the template of the configuration');
    }

    private function settings(): Settings
    {
        $settings = self::getContainer()->get(Settings::class);
        self::assertInstanceOf(Settings::class, $settings);
        $settings->reset();

        return $settings;
    }
}
