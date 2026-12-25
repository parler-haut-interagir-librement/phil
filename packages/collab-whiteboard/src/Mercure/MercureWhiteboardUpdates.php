<?php

declare(strict_types=1);

namespace Phil\CollabWhiteboard\Mercure;

use Phil\CollabWhiteboard\Collaboration\Change;
use Phil\CollabWhiteboard\Collaboration\LaserPointer;
use Phil\CollabWhiteboard\Collaboration\PresenterView;
use Phil\CollabWhiteboard\Collaboration\WhiteboardUpdates;
use Phil\CollabWhiteboard\Exception\InvalidWhiteboard;
use Symfony\Component\Mercure\HubInterface;
use Symfony\Component\Mercure\ProtocolVersion;
use Symfony\Component\Mercure\Update;

/**
 * Sends what happens on a board through a Mercure hub, on one topic per board. The updates are private: they carry the
 * board's content, so only a subscriber the application authorized for the topic receives them.
 */
final readonly class MercureWhiteboardUpdates implements WhiteboardUpdates
{
    /**
     * @param string $topic the topic of a board, `{id}` standing for its id
     *
     * @throws InvalidWhiteboard
     */
    public function __construct(
        private HubInterface $hub,
        private string $topic = 'phil-collab-whiteboard/boards/{id}',
    ) {
        if (!str_contains($topic, '{id}')) {
            throw InvalidWhiteboard::because('The topic of a board holds {id}.');
        }
    }

    /**
     * The topic of a board, which the application authorizes its participants to subscribe to.
     */
    public function topic(string $boardId): string
    {
        return str_replace('{id}', rawurlencode($boardId), $this->topic);
    }

    /**
     * The address a participant's browser subscribes to.
     */
    public function subscribeUrl(string $boardId): string
    {
        $url = $this->hub->getPublicUrl();
        $parameter = ProtocolVersion::Legacy === $this->hub->getProtocolVersion() ? 'topic' : 'match';

        return $url.(str_contains($url, '?') ? '&' : '?').$parameter.'='.rawurlencode($this->topic($boardId));
    }

    public function changed(Change $change): void
    {
        $this->publish($change->boardId, $change->toArray());
    }

    public function pointed(LaserPointer $laser): void
    {
        $this->publish($laser->boardId, $laser->toArray());
    }

    public function presented(PresenterView $view): void
    {
        $this->publish($view->boardId, $view->toArray());
    }

    /**
     * @param array<string, mixed> $message
     */
    private function publish(string $boardId, array $message): void
    {
        $this->hub->publish(new Update(
            $this->topic($boardId),
            json_encode($message, \JSON_THROW_ON_ERROR | \JSON_UNESCAPED_SLASHES | \JSON_UNESCAPED_UNICODE),
            private: true,
        ));
    }
}
