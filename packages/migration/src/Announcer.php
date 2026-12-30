<?php

declare(strict_types=1);

namespace Phil\Migration;

use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;
use Throwable;

/**
 * Announces a release on every channel. A message that is refused does not hold back the next ones, nor the other
 * channels, and the migrations, which already ran, are not undone: the log says, once per channel, how many are missing.
 */
final readonly class Announcer
{
    private LoggerInterface $logger;

    /**
     * @param list<Channel> $channels
     */
    public function __construct(
        private array $channels,
        private Publisher $publisher,
        ?LoggerInterface $logger = null,
    ) {
        $this->logger = $logger ?? new NullLogger();
    }

    public function announce(Release $release): void
    {
        foreach ($this->channels as $channel) {
            $messages = $channel->messages($release);
            $failures = [];

            foreach ($messages as $message) {
                try {
                    $this->publisher->publish($channel->transport, $message);
                } catch (Throwable $throwable) {
                    $failures[] = $throwable;
                }
            }

            if ([] !== $failures) {
                $this->logger->error('{missing} of the {total} messages of the release are missing on {transport}: {reason}', [
                    'missing' => \count($failures),
                    'total' => \count($messages),
                    'transport' => $channel->transport,
                    'reason' => implode(' | ', array_unique(array_map(static fn (Throwable $failure): string => $failure->getMessage(), $failures))),
                    'exception' => $failures[0],
                ]);
            }
        }
    }
}
