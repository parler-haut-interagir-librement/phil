<?php

declare(strict_types=1);

namespace Phil\SpeakersBundle\Domain\Enum;

/**
 * Why a value or a request is refused. The sentence shown is the translation `refusal.<value>` of the domain
 * `phil_speakers`.
 */
enum Refusal: string
{
    case Line = 'line';
    case Text = 'text';
    case Identifier = 'identifier';
    case Email = 'email';
    case EmailTaken = 'email_taken';
    case AccountTaken = 'account_taken';
    case Locale = 'locale';
    case Link = 'link';
    case TooManyLinks = 'too_many_links';
    case Timezone = 'timezone';
    case Period = 'period';
    case EventBusy = 'event_busy';
    case Window = 'window';
    case TooManyWindows = 'too_many_windows';
    case TooManySpeakers = 'too_many_speakers';
    case NotInvited = 'not_invited';
    case Closed = 'closed';
    case Stale = 'stale';
    case SlidesType = 'slides_type';
    case SlidesSize = 'slides_size';
    case SlidesUnsafe = 'slides_unsafe';
    case SlidesUpload = 'slides_upload';
    case TooManySlides = 'too_many_slides';
    case Rating = 'rating';
    case FeedbackClosed = 'feedback_closed';
    case NotAttendee = 'not_attendee';
    case MessagesOff = 'messages_off';
    case TooManyMessages = 'too_many_messages';
    case TooManyRequests = 'too_many_requests';
    case Csrf = 'csrf';
    case CutShort = 'cut_short';

    public function translationKey(): string
    {
        return 'refusal.'.$this->value;
    }
}
