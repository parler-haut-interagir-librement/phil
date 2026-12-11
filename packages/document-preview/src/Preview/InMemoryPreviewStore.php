<?php

declare(strict_types=1);

namespace Phil\DocumentPreview\Preview;

use Override;
use Phil\DocumentPreview\Exception\PreviewFailed;

/**
 * Previews kept for the life of the process: for tests, and for a worker that previews and serves in one run.
 */
final class InMemoryPreviewStore implements PreviewStore
{
    /** @var array<string, array<string, array{preview: StoredPreview, files: array<string, string>}>> by media, then key */
    private array $previews = [];

    #[Override]
    public function find(PreviewKey $key): ?StoredPreview
    {
        return ($this->previews[$key->mediaId][$key->name()] ?? null)['preview'] ?? null;
    }

    #[Override]
    public function save(PreviewKey $key, GeneratedPreview $preview): StoredPreview
    {
        $this->previews[$key->mediaId][$key->name()] ??= ['preview' => StoredPreview::named($key, $preview), 'files' => StoredPreview::files($preview)];

        return $this->previews[$key->mediaId][$key->name()]['preview'];
    }

    #[Override]
    public function read(PreviewKey $key, string $name): string
    {
        $file = ($this->previews[$key->mediaId][$key->name()] ?? null)['files'][$name] ?? null;
        if (null === $file) {
            throw PreviewFailed::because(\sprintf('The preview "%s" of the media "%s" holds no file "%s".', $key->name(), $key->mediaId, $name));
        }

        return $file;
    }

    #[Override]
    public function forget(string $mediaId): void
    {
        unset($this->previews[$mediaId]);
    }
}
