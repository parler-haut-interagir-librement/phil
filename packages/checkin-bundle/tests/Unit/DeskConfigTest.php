<?php

declare(strict_types=1);

namespace Phil\CheckinBundle\Tests\Unit;

use Phil\Checkin\CheckpointId;
use Phil\Checkin\DeviceProfile;
use Phil\CheckinBundle\Infrastructure\Http\CheckinRequest;
use Phil\CheckinBundle\Infrastructure\Http\DeskConfig;
use Phil\CheckinBundle\Infrastructure\Http\Routes;
use Phil\CheckinBundle\Infrastructure\Profiles\ConfiguredDeviceProfiles;
use Phil\CheckinBundle\Tests\Unit\Fixture\FixedTokens;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Routing\Generator\UrlGenerator;
use Symfony\Component\Routing\RequestContext;
use Symfony\Component\Routing\Route;
use Symfony\Component\Routing\RouteCollection;

#[CoversClass(DeskConfig::class)]
#[CoversClass(Routes::class)]
#[CoversClass(ConfiguredDeviceProfiles::class)]
final class DeskConfigTest extends TestCase
{
    public function testTheConfigurationNamesTheEndpointsAndTheToken(): void
    {
        $config = new DeskConfig(new CheckinRequest(new FixedTokens()), $this->router(), true);

        self::assertSame([
            'checkpoint' => 'hall',
            'offline' => true,
            'batchLimit' => 500,
            'profile' => 'scanner',
            'actions' => ['check_in', 'check_out', 'work_offline', 'show_holder'],
            'urls' => ['scan' => '/_checkin/scan', 'manifest' => '/_checkin/manifest', 'sync' => '/_checkin/sync'],
            'csrfCookie' => 'csrf-token',
        ], $config->for(CheckpointId::of('hall')));
    }

    public function testWithoutACatalogOnlyTheScanIsNamed(): void
    {
        $config = new DeskConfig(new CheckinRequest(new FixedTokens()), $this->router());

        self::assertSame(['scan' => '/_checkin/scan', 'manifest' => null, 'sync' => null], $config->for(CheckpointId::of('hall'))['urls']);
        self::assertFalse($config->for(CheckpointId::of('hall'))['offline']);
    }

    public function testAKioskIsGivenNeitherTheOfflineEndpointsNorTheActionsItDoesNotHave(): void
    {
        $profiles = new ConfiguredDeviceProfiles(checkpoints: ['lobby' => DeviceProfile::Kiosk]);
        $config = new DeskConfig(new CheckinRequest(new FixedTokens()), $this->router(), true, $profiles);

        $kiosk = $config->for(CheckpointId::of('lobby'));

        self::assertFalse($kiosk['offline']);
        self::assertSame('kiosk', $kiosk['profile']);
        self::assertSame(['check_in'], $kiosk['actions']);
        self::assertSame(['scan' => '/_checkin/scan', 'manifest' => null, 'sync' => null], $kiosk['urls']);
        self::assertTrue($config->for(CheckpointId::of('hall'))['offline']);
    }

    public function testWithoutRoutingNoEndpointIsNamed(): void
    {
        self::assertNull(new DeskConfig(new CheckinRequest(new FixedTokens()))->for(CheckpointId::of('hall'))['urls']);
    }

    public function testTheDeskIsGivenHowManyScansTheServerTakesAtOnce(): void
    {
        $config = new DeskConfig(new CheckinRequest(new FixedTokens()), $this->router(), true, batchLimit: 50);

        self::assertSame(50, $config->for(CheckpointId::of('hall'))['batchLimit']);
    }

    private function router(): UrlGenerator
    {
        $routes = new RouteCollection();

        foreach (Routes::NAMES as $path => $name) {
            $routes->add($name, new Route('/_checkin/'.$path));
        }

        return new UrlGenerator($routes, new RequestContext());
    }
}
