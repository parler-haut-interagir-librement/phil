<?php

declare(strict_types=1);

namespace Phil\IdentityProviderBundle\Infrastructure\Http;

use Phil\IdentityProviderBundle\Application\Activity\RecentActivity;
use Phil\IdentityProviderBundle\Application\Sessions;
use Phil\IdentityProviderBundle\Infrastructure\Security\SessionListener;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * The recent activity of the account, grouped as it happened: each event with its date, the device of its session —
 * as the session holds it while open, as its opening recorded it after —, and this session marked, so that the owner
 * sees what they did not do. It shows where and when the account is used, so it needs a recent proof, as a sensitive
 * action does.
 */
final readonly class ActivityController
{
    public const string PAGE = 'phil_identity_provider_activity';

    public function __construct(
        private Pages $pages,
        private RecentActivity $activity,
        private ?Sessions $sessions = null,
    ) {
    }

    public function page(Request $request): Response
    {
        $account = $this->pages->requireStepUp();
        $entries = $this->activity->of($account);
        $devices = [];

        foreach ($this->sessions?->openFor($account) ?? [] as $session) {
            $devices[$session->id()] = $session->device();
        }

        foreach ($entries as $entry) {
            $session = $entry->session();
            $device = $entry->device();

            if (null !== $session && null !== $device) {
                $devices[$session] ??= $device;
            }
        }

        return $this->pages->render('activity/activity', [
            'entries' => $entries,
            'devices' => $devices,
            'current' => SessionListener::id($request),
        ]);
    }
}
