<?php

declare(strict_types=1);

namespace Phil\SmsBundle\Infrastructure\Privacy;

use DateTimeInterface;
use Override;
use Phil\Phone\PhoneNumber;
use Phil\PrivacyBundle\Application\Contract\PersonalDataEraser;
use Phil\PrivacyBundle\Application\Contract\PersonalDataExporter;
use Phil\PrivacyBundle\Domain\Retention\ErasureEffect;
use Phil\PrivacyBundle\Domain\Subject\DataSubject;
use Phil\PrivacyBundle\Domain\Subject\ErasureReport;
use Phil\PrivacyBundle\Domain\Subject\ModuleName;
use Phil\SmsBundle\Application\Consents;
use Phil\SmsBundle\Application\Contract\SubjectPhones;
use Phil\SmsBundle\Domain\ConsentRecord;
use Phil\SmsBundle\Domain\ConsentSource;

/**
 * The texts' part of an access or erasure request of phil/privacy-bundle: the export gives every change of consent of
 * each number of the person, the digest of the message left out.
 *
 * The erasure withdraws a consent that still holds and keeps the history: it proves the consent of the texts already
 * sent, and a number without a record counts as consenting, so that deleting its withdrawal would let the next text
 * through. Running it again adds nothing and reports the same.
 */
final readonly class SmsPrivacy implements PersonalDataExporter, PersonalDataEraser
{
    public const string MODULE = 'sms';

    public const string ERASURE_EVIDENCE = "Erasure of the person's data, requested through phil/privacy-bundle.";

    private const string STORE = 'phil_sms_consent';

    public function __construct(
        private SubjectPhones $phones,
        private Consents $consents,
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
        $consents = [];

        foreach ($this->numbersOf($subject) as $phone) {
            array_push($consents, ...array_map($this->consent(...), $this->consents->history($phone)));
        }

        return [] === $consents ? [] : ['consents' => $consents];
    }

    #[Override]
    public function erase(DataSubject $subject): ErasureReport
    {
        foreach ($this->numbersOf($subject) as $phone) {
            if ([] !== $this->consents->history($phone) && !$this->consents->isOptedOut($phone)) {
                $this->consents->optOut($phone, ConsentSource::Erasure, self::ERASURE_EVIDENCE);
            }
        }

        return ErasureReport::of(self::MODULE, [self::STORE => ErasureEffect::Survives]);
    }

    /**
     * @return array<string, PhoneNumber> each number once, whatever its extension
     */
    private function numbersOf(DataSubject $subject): array
    {
        $numbers = [];

        foreach ($this->phones->phonesOf($subject->value) as $phone) {
            $numbers[Consents::key($phone)] = $phone;
        }

        return $numbers;
    }

    /**
     * @return array<string, ?string>
     */
    private function consent(ConsentRecord $record): array
    {
        return [
            'phone' => $record->phone,
            'status' => $record->status->value,
            'at' => $record->at->format(DateTimeInterface::ATOM),
            'source' => $record->source->value,
            'evidence' => $record->evidence,
            'message_at' => $record->messageAt?->format(DateTimeInterface::ATOM),
        ];
    }
}
