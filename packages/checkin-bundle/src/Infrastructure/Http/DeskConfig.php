<?php

declare(strict_types=1);

namespace Phil\CheckinBundle\Infrastructure\Http;

use Phil\Checkin\CheckpointId;
use Phil\Checkin\DeviceAction;
use Phil\Checkin\Offline\OfflineBatch;
use Phil\CheckinBundle\Application\Contract\DeviceProfiles;
use Phil\CheckinBundle\Infrastructure\Profiles\ConfiguredDeviceProfiles;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

/**
 * The configuration of the desk controller for one checkpoint: the endpoints' URLs when their routes are imported —
 * the offline ones only when the application has a catalog and the device's profile works offline —, the profile and
 * its actions, which the controller keeps to offline too, how many scans it sends at once, since the server refuses a
 * longer journal whole, and the name of the cookie that carries the controller's CSRF token.
 */
final readonly class DeskConfig
{
    public function __construct(
        private CheckinRequest $requests,
        private ?UrlGeneratorInterface $router = null,
        private bool $offline = false,
        private DeviceProfiles $profiles = new ConfiguredDeviceProfiles(),
        private int $batchLimit = OfflineBatch::LIMIT,
    ) {
    }

    /**
     * @return array{checkpoint: string, offline: bool, batchLimit: int, profile: string, actions: list<string>, urls: ?array{scan: string, manifest: ?string, sync: ?string}, csrfCookie: string}
     */
    public function for(CheckpointId $checkpoint): array
    {
        $router = $this->router;
        $profile = $this->profiles->profileAt($checkpoint);
        $offline = $this->offline && $profile->allows(DeviceAction::WorkOffline);

        return [
            'checkpoint' => $checkpoint->value,
            'offline' => $offline,
            'batchLimit' => $this->batchLimit,
            'profile' => $profile->value,
            'actions' => array_map(static fn (DeviceAction $action): string => $action->value, $profile->actions()),
            'urls' => $router instanceof UrlGeneratorInterface ? [
                'scan' => $router->generate(Routes::NAMES['scan']),
                'manifest' => $offline ? $router->generate(Routes::NAMES['manifest']) : null,
                'sync' => $offline ? $router->generate(Routes::NAMES['sync']) : null,
            ] : null,
            'csrfCookie' => $this->requests->cookieName(),
        ];
    }
}
