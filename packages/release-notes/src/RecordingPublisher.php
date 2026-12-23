<?php

declare(strict_types=1);

namespace Phil\ReleaseNotes;

use Override;
use Phil\Migration\Publisher;
use Phil\ReleaseNotes\Contract\ReleaseNotesStore;
use Phil\ReleaseNotes\Exception\InvalidReleaseNote;
use Psr\Clock\ClockInterface;

/**
 * The publisher of phil/migration that keeps the notes of a release for the « What's new » panel. Each transport it
 * records names the locale of its notes; a message sent on one is read line by line, and each item of a list becomes a
 * note, its title and blank lines left out. A message on any other transport goes to the publisher it wraps, the
 * chatter among them.
 *
 * A recording transport is a channel of phil/migration like the others, with `Content::Notes`, no title and a long
 * enough message that no note is cut: `new Channel('release_notes_fr', 'fr', maxLength: 100_000)`.
 */
final readonly class RecordingPublisher implements Publisher
{
    /** @var array<array-key, string> */
    private array $transports;

    /**
     * @param array<array-key, string> $transports the locale of the notes of each transport recorded
     *
     * @throws InvalidReleaseNote when a transport is unnamed or a locale malformed
     */
    public function __construct(
        private ReleaseNotesStore $store,
        array $transports,
        private ClockInterface $clock,
        private ?Publisher $next = null,
    ) {
        foreach ($transports as $transport => $locale) {
            if ('' === trim((string) $transport)) {
                throw InvalidReleaseNote::because('A recorded transport has a name.');
            }

            Locale::check($locale);
        }

        $this->transports = $transports;
    }

    /**
     * @throws InvalidReleaseNote when items of the message are not notes, once the others are kept, or no publisher
     *                            sends on the transport; phil/migration's announcer logs it and goes on with the
     *                            other channels
     */
    #[Override]
    public function publish(string $transport, string $message): void
    {
        $locale = $this->transports[$transport] ?? null;

        if (null === $locale) {
            if (!$this->next instanceof Publisher) {
                throw InvalidReleaseNote::because(\sprintf('No publisher sends on the transport "%s".', $transport));
            }

            $this->next->publish($transport, $message);

            return;
        }

        $now = $this->clock->now();
        $refused = [];

        foreach (explode("\n", $message) as $line) {
            try {
                $note = NoteLine::parse($line);
            } catch (InvalidReleaseNote $exception) {
                $refused[] = $exception->getMessage();

                continue;
            }

            if ($note instanceof NoteLine) {
                $this->store->add(new ReleaseNote($note, $locale, $now));
            }
        }

        if ([] !== $refused) {
            throw InvalidReleaseNote::because(\sprintf('%d notes are not kept: %s', \count($refused), implode(' ', $refused)));
        }
    }
}
