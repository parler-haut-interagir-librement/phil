<?php

declare(strict_types=1);

namespace Phil\SpeakersBundle\Infrastructure\Privacy;

use DateTimeInterface;
use Override;
use Phil\PrivacyBundle\Application\Contract\PersonalDataEraser;
use Phil\PrivacyBundle\Application\Contract\PersonalDataExporter;
use Phil\PrivacyBundle\Domain\Retention\ErasureEffect;
use Phil\PrivacyBundle\Domain\Subject\DataSubject;
use Phil\PrivacyBundle\Domain\Subject\ErasureReport;
use Phil\PrivacyBundle\Domain\Subject\ModuleName;
use Phil\Reservation\Interval;
use Phil\Resource\ResourceReference;
use Phil\SpeakersBundle\Application\Feedbacks;
use Phil\SpeakersBundle\Application\Speakers;
use Phil\SpeakersBundle\Domain\Contract\MessageRepository;
use Phil\SpeakersBundle\Domain\Contract\ParticipationRepository;
use Phil\SpeakersBundle\Domain\Contract\SpeakerRepository;
use Phil\SpeakersBundle\Domain\Contract\TalkRepository;
use Phil\SpeakersBundle\Domain\Exception\InputRefused;
use Phil\SpeakersBundle\Domain\Model\AttendeeMessage;
use Phil\SpeakersBundle\Domain\Model\Feedback;
use Phil\SpeakersBundle\Domain\Model\MessageDelivery;
use Phil\SpeakersBundle\Domain\Model\Participation;
use Phil\SpeakersBundle\Domain\Model\Speaker;
use Phil\SpeakersBundle\Domain\Model\Talk;
use Phil\SpeakersBundle\Domain\Model\TalkSpeaker;
use Phil\SpeakersBundle\Domain\Text;
use Phil\SpeakersBundle\Domain\ValueObject\ProfileLink;

/**
 * The bundle's part of an access or erasure request, through the contracts of `phil/privacy-bundle`. The person is a
 * member — an account of the kind configured, `user` by default — or, without an account, an address.
 *
 * The export gives their speaker profile, their availability, their talks, the messages they wrote and the feedback
 * they gave. The erasure deletes the profile and what hangs from it, their feedback, and the record of the messages
 * they received; a talk stays in the programme without their name.
 */
final readonly class SpeakersPrivacy implements PersonalDataExporter, PersonalDataEraser
{
    public const string MODULE = 'speakers';

    public function __construct(
        private Speakers $speakers,
        private SpeakerRepository $repository,
        private ParticipationRepository $participations,
        private TalkRepository $talks,
        private MessageRepository $messages,
        private ?Feedbacks $feedback = null,
        private string $accountKind = 'user',
    ) {
    }

    #[Override]
    public function module(): ModuleName
    {
        return ModuleName::fromString(self::MODULE);
    }

    #[Override]
    public function export(DataSubject $subject): array
    {
        $speaker = $this->speaker($subject);
        $feedback = array_map(static fn (Feedback $one): array => [
            'talk' => $one->talk,
            'rating' => $one->rating(),
            'comment' => $one->comment(),
            'signature' => $one->signature(),
            'given_at' => $one->givenAt()->format(DateTimeInterface::ATOM),
        ], $this->feedback?->ofPerson($subject->value) ?? []);

        return array_filter([
            'speaker' => $speaker instanceof Speaker ? $this->profile($speaker) : [],
            'feedback' => $feedback,
        ], static fn (array $part): bool => [] !== $part);
    }

    #[Override]
    public function erase(DataSubject $subject): ErasureReport
    {
        $speaker = $this->speaker($subject);

        if ($speaker instanceof Speaker) {
            $this->speakers->erase($speaker->id);
        }

        $this->feedback?->forgetPerson($subject->value);
        $this->messages->forgetAttendee($subject->value);

        return ErasureReport::of(self::MODULE, [
            Speaker::TABLE => ErasureEffect::Deleted,
            Participation::TABLE => ErasureEffect::Deleted,
            TalkSpeaker::TABLE => ErasureEffect::Deleted,
            AttendeeMessage::TABLE => ErasureEffect::Deleted,
            MessageDelivery::TABLE => ErasureEffect::Deleted,
            Feedback::TABLE => ErasureEffect::Deleted,
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function profile(Speaker $speaker): array
    {
        $profile = $speaker->profile();
        $utc = Text::timezone('UTC');

        return [
            'name' => $profile->name,
            'pronouns' => $profile->pronouns,
            'headline' => $profile->headline,
            'biography' => $profile->biography,
            'links' => array_map(static fn (ProfileLink $link): array => ['label' => $link->label, 'url' => $link->url], $profile->links),
            'email' => $speaker->email(),
            'account' => $speaker->account()?->toString(),
            'locale' => $speaker->locale(),
            'public_page' => $speaker->isPublished(),
            'created_at' => $speaker->createdAt()->format(DateTimeInterface::ATOM),
            'updated_at' => $speaker->updatedAt()->format(DateTimeInterface::ATOM),
            'events' => array_map(static fn (Participation $one): array => [
                'event' => $one->event,
                'biography' => $one->biography(),
                'added_at' => $one->addedAt()->format(DateTimeInterface::ATOM),
                'availability' => array_map(static fn (Interval $window): array => [$window->start->format(DateTimeInterface::ATOM), $window->end->format(DateTimeInterface::ATOM)], $one->availability($utc)->intervals ?? []),
            ], $this->participations->ofSpeaker($speaker->id)),
            'talks' => array_map(static fn (Talk $talk): array => ['event' => $talk->event, 'title' => $talk->title(), 'description' => $talk->description()], $this->talks->ofSpeaker($speaker->id)),
            'messages' => array_map(static fn (AttendeeMessage $message): array => ['talk' => $message->talk, 'subject' => $message->subject, 'body' => $message->body, 'sent_at' => $message->sentAt->format(DateTimeInterface::ATOM)], $this->messages->ofSpeaker($speaker->id)),
        ];
    }

    private function speaker(DataSubject $subject): ?Speaker
    {
        $member = $this->repository->byAccount(ResourceReference::of($this->accountKind, $subject->value));

        // An account may be known by an address too: an address is looked for once no account has it.
        if ($member instanceof Speaker || !str_contains($subject->value, '@')) {
            return $member;
        }

        try {
            return $this->repository->byEmail((string) Speaker::address($subject->value));
        } catch (InputRefused) {
            return null;
        }
    }
}
