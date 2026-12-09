<?php

declare(strict_types=1);

namespace Phil\PrivacyBundle\Domain\AnonymizationRegister;

use DateTimeImmutable;
use Phil\PrivacyBundle\Domain\Exception\InvalidPrivacyValue;
use Phil\PrivacyBundle\Domain\Identifier;
use Phil\PrivacyBundle\Domain\Incident\Incident;

/**
 * One line of the register of anonymizations that section 9 of the Québec *Regulation respecting the anonymization of
 * personal information* (chapter A-2.1, r. 0.1) asks an organisation to keep: what was anonymized, for which purposes
 * (section 3), under whose supervision (section 4), by which techniques and protection measures (section 6), when the
 * analysis of the re-identification risks was completed (section 7), last reassessed and is to be reassessed next
 * (section 8).
 *
 * The bundle computes no risk: it keeps what the person who did the analysis records. A line without an analysis is
 * not anonymized information, and says so.
 */
final readonly class AnonymizationEntry
{
    public const int MAX_SUPERVISOR = 255;

    /**
     * @param string                 $information        a description of the personal information anonymized (section 9)
     * @param string                 $purposes           what the anonymized information is to be used for, set before it was anonymized (section 3)
     * @param string                 $supervisor         the person qualified in the field who supervises the process (section 4)
     * @param string                 $techniques         the anonymization techniques used and the protection and security measures (section 6), required once analysed
     * @param DateTimeImmutable|null $analysedAt         when the analysis of the re-identification risks was completed (section 7)
     * @param DateTimeImmutable|null $reassessedAt       when that analysis was last updated (section 8)
     * @param DateTimeImmutable|null $nextReassessmentAt when it is to be reassessed next, required once analysed (section 8)
     * @param DateTimeImmutable      $recordedAt         when the line was last written
     */
    public function __construct(
        public string $id,
        public string $information,
        public string $purposes,
        public string $supervisor,
        public string $techniques,
        public ?DateTimeImmutable $analysedAt,
        public ?DateTimeImmutable $reassessedAt,
        public ?DateTimeImmutable $nextReassessmentAt,
        public DateTimeImmutable $recordedAt,
    ) {
        if (1 !== preg_match(Identifier::PATTERN, $id)) {
            throw InvalidPrivacyValue::because('An identifier of the register of anonymizations is a lowercase UUID, or 32 lowercase hexadecimal characters.');
        }

        foreach (['description of the information' => $information, 'purposes' => $purposes] as $what => $text) {
            if ('' === trim($text) || mb_strlen($text) > Incident::MAX_TEXT) {
                throw InvalidPrivacyValue::because(\sprintf('A line of the register of anonymizations gives its %s, in at most %d characters.', $what, Incident::MAX_TEXT));
            }
        }

        if ('' === trim($supervisor) || mb_strlen($supervisor) > self::MAX_SUPERVISOR) {
            throw InvalidPrivacyValue::because(\sprintf('A line of the register of anonymizations names the qualified person who supervises the process (section 4), in at most %d characters.', self::MAX_SUPERVISOR));
        }

        if (mb_strlen($techniques) > Incident::MAX_TEXT) {
            throw InvalidPrivacyValue::because(\sprintf('The techniques and measures of a line of the register of anonymizations are at most %d characters.', Incident::MAX_TEXT));
        }

        $analysedAt instanceof DateTimeImmutable ? $this->checkAnalysis($analysedAt) : $this->checkNoAnalysis();
    }

    public function status(DateTimeImmutable $today): AnonymizationStatus
    {
        return match (true) {
            !$this->nextReassessmentAt instanceof DateTimeImmutable => AnonymizationStatus::NotAnonymised,
            $this->nextReassessmentAt <= $today => AnonymizationStatus::ReassessmentDue,
            default => AnonymizationStatus::Anonymised,
        };
    }

    /**
     * When the risks were last analysed: the latest reassessment, or the first analysis.
     */
    public function assessedAt(): ?DateTimeImmutable
    {
        return $this->reassessedAt ?? $this->analysedAt;
    }

    private function checkAnalysis(DateTimeImmutable $analysedAt): void
    {
        if ('' === trim($this->techniques)) {
            throw InvalidPrivacyValue::because('An analysed line of the register of anonymizations gives the techniques used and the protection and security measures (section 6).');
        }

        if (!$this->nextReassessmentAt instanceof DateTimeImmutable) {
            throw InvalidPrivacyValue::because('An analysed line of the register of anonymizations sets when its risks are to be reassessed (section 8).');
        }

        if ($this->reassessedAt instanceof DateTimeImmutable && $this->reassessedAt < $analysedAt) {
            throw InvalidPrivacyValue::because('A reassessment of the risks cannot come before their first analysis.');
        }

        $assessedAt = $this->reassessedAt ?? $analysedAt;

        if ($assessedAt > $this->recordedAt) {
            throw InvalidPrivacyValue::because('The register of anonymizations records an analysis once it is completed, never ahead of time.');
        }

        if ($this->nextReassessmentAt <= $assessedAt) {
            throw InvalidPrivacyValue::because('The next reassessment of the risks comes after the last analysis.');
        }
    }

    private function checkNoAnalysis(): void
    {
        if ($this->reassessedAt instanceof DateTimeImmutable || $this->nextReassessmentAt instanceof DateTimeImmutable) {
            throw InvalidPrivacyValue::because('Only a line whose risks were analysed (section 7) is reassessed (section 8).');
        }
    }
}
