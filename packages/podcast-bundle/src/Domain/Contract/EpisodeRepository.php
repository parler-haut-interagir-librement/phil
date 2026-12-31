<?php

declare(strict_types=1);

namespace Phil\PodcastBundle\Domain\Contract;

use Closure;
use DateTimeImmutable;
use Phil\PodcastBundle\Domain\Exception\NotFound;
use Phil\PodcastBundle\Domain\Model\Chapters;
use Phil\PodcastBundle\Domain\Model\Episode;
use Phil\PodcastBundle\Domain\Model\Transcript;

/**
 * Where the episodes are kept, with their chapters and their transcripts.
 */
interface EpisodeRepository
{
    public function add(Episode $episode): void;

    public function get(string $id): ?Episode;

    public function bySlug(string $podcast, string $slug): ?Episode;

    /**
     * Every episode, the drafts first, then the newest.
     *
     * @return list<Episode>
     */
    public function ofPodcast(string $podcast, int $limit, int $offset): array;

    /**
     * The episodes out at an instant, the newest first.
     *
     * @param bool $withSubscribers whether those for the subscribers are among them
     * @param bool $oldestFirst     whether the oldest comes first instead
     *
     * @return list<Episode>
     */
    public function out(string $podcast, DateTimeImmutable $now, bool $withSubscribers, int $limit, int $offset, bool $oldestFirst): array;

    public function countOut(string $podcast, DateTimeImmutable $now, bool $withSubscribers): int;

    /**
     * The highest number among the full episodes of a season that are published, come out later or were withdrawn; a
     * draft never published does not count.
     *
     * @param int|null $season those without a season when null
     */
    public function lastNumber(string $podcast, ?int $season): ?int;

    /**
     * Changes an episode under its lock.
     *
     * @param Closure(Episode): void $change
     *
     * @throws NotFound
     */
    public function change(string $id, Closure $change): Episode;

    /**
     * Removes the episode, its chapters and its transcripts.
     */
    public function remove(string $id): bool;

    /**
     * Keeps a transcript in place of the one of the same language.
     *
     * @throws NotFound when the episode does not exist
     */
    public function saveTranscript(Transcript $transcript): void;

    public function removeTranscript(string $episode, string $language): bool;

    public function transcript(string $episode, string $language): ?Transcript;

    /**
     * The languages of the transcripts of each episode, sorted.
     *
     * @param list<string> $episodes
     *
     * @return array<string, list<string>>
     */
    public function transcriptLanguages(array $episodes): array;

    /**
     * As `transcriptLanguages()`, with whether each transcript is captions, by language.
     *
     * @param list<string> $episodes
     *
     * @return array<string, array<string, bool>>
     */
    public function captionsByLanguage(array $episodes): array;

    /**
     * Keeps chapters in place of those the episode has.
     *
     * @throws NotFound when the episode does not exist
     */
    public function saveChapters(Chapters $chapters): void;

    public function removeChapters(string $episode): bool;

    public function chapters(string $episode): ?Chapters;

    /**
     * Which of these episodes have chapters.
     *
     * @param list<string> $episodes
     *
     * @return list<string>
     */
    public function withChapters(array $episodes): array;
}
