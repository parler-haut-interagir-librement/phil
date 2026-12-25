<?php

declare(strict_types=1);

namespace Phil\DigitalSignage\Mercure;

use Phil\DigitalSignage\Exception\InvalidSignage;
use Phil\DigitalSignage\Screen\Screen;
use Phil\DigitalSignage\Screen\ScreenUpdates;
use Phil\DigitalSignage\Screen\Snapshot;
use Symfony\Component\Mercure\HubInterface;
use Symfony\Component\Mercure\ProtocolVersion;
use Symfony\Component\Mercure\Update;

/**
 * Tells a screen through a Mercure hub that its content changed. The update is public and carries only the version and
 * the refresh time: the screen then reloads its page over HTTP, where the application's access rules apply, so that
 * no volunteer's name ever travels through the hub.
 */
final readonly class MercureScreenUpdates implements ScreenUpdates
{
    /**
     * @param string $topic the topic of a screen, `{id}` standing for its identifier
     *
     * @throws InvalidSignage
     */
    public function __construct(
        private HubInterface $hub,
        private string $topic = 'phil-digital-signage/screens/{id}',
    ) {
        if (!str_contains($topic, '{id}')) {
            throw InvalidSignage::because('The topic of a screen holds {id}.');
        }
    }

    public function topic(Screen $screen): string
    {
        return str_replace('{id}', $screen->id, $this->topic);
    }

    /**
     * The address a screen subscribes to, for ScreenPage::render().
     */
    public function subscribeUrl(Screen $screen): string
    {
        $url = $this->hub->getPublicUrl();
        $parameter = ProtocolVersion::Legacy === $this->hub->getProtocolVersion() ? 'topic' : 'match';

        return $url.(str_contains($url, '?') ? '&' : '?').$parameter.'='.rawurlencode($this->topic($screen));
    }

    public function publish(Snapshot $snapshot): void
    {
        $this->hub->publish(new Update(
            $this->topic($snapshot->screen),
            json_encode(['version' => $snapshot->version, 'refreshAt' => $snapshot->refreshAt->format(\DATE_ATOM)], \JSON_THROW_ON_ERROR),
        ));
    }
}
