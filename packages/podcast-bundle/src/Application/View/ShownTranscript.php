<?php

declare(strict_types=1);

namespace Phil\PodcastBundle\Application\View;

/**
 * A transcript as the page of an episode offers it: the addresses of its files, and its text for the one shown whole.
 */
final readonly class ShownTranscript
{
    /**
     * @param array<string, string> $files the address of each file, by its extension
     * @param list<TranscriptPart>  $parts empty when only its files are offered
     */
    public function __construct(
        public string $language,
        public array $files,
        public array $parts,
    ) {
    }
}
