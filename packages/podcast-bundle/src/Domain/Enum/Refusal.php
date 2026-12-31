<?php

declare(strict_types=1);

namespace Phil\PodcastBundle\Domain\Enum;

/**
 * Why a value or a request is refused. The sentence shown is the translation `refusal.<value>` of the domain
 * `phil_podcast`.
 */
enum Refusal: string
{
    case Line = 'line';
    case Text = 'text';
    case Slug = 'slug';
    case SlugTaken = 'slug_taken';
    case Identifier = 'identifier';
    case Language = 'language';
    case Link = 'link';
    case Category = 'category';
    case TooMany = 'too_many';
    case Role = 'role';
    case Number = 'number';
    case DownloadCount = 'download_count';
    case Subscriber = 'subscriber';
    case AudioType = 'audio_type';
    case AudioSize = 'audio_size';
    case AudioDuration = 'audio_duration';
    case AudioMissing = 'audio_missing';
    case AudioElsewhere = 'audio_elsewhere';
    case TimedText = 'timed_text';
    case TimedTextEmpty = 'timed_text_empty';
    case MovedToItself = 'moved_to_itself';
    case PublishedAt = 'published_at';
    case Remote = 'remote';
    case FeedUnreadable = 'feed_unreadable';
    case FeedLocked = 'feed_locked';
    case FeedIncomplete = 'feed_incomplete';

    public function translationKey(): string
    {
        return 'refusal.'.$this->value;
    }
}
