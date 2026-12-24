<?php

declare(strict_types=1);

namespace Phil\SecretSantaBundle\Infrastructure\Privacy;

use Override;
use Phil\PrivacyBundle\Application\Contract\PersonalDataEraser;
use Phil\PrivacyBundle\Application\Contract\PersonalDataExporter;
use Phil\PrivacyBundle\Domain\Retention\ErasureEffect;
use Phil\PrivacyBundle\Domain\Subject\DataSubject;
use Phil\PrivacyBundle\Domain\Subject\ErasureReport;
use Phil\PrivacyBundle\Domain\Subject\ModuleName;
use Phil\SecretSantaBundle\Application\GiftExchanges;
use Phil\SecretSantaBundle\Application\PersonalPart;
use Phil\SecretSantaBundle\Application\QuestionView;
use Phil\SecretSantaBundle\Infrastructure\Doctrine\SecretSantaTables;

/**
 * The exchanges' part of an access or erasure request of phil/privacy-bundle, the data subject being the identifier of
 * a participant or an organizer.
 *
 * The erasure takes the person's address, their questions and their answers. Their identifier stays with the exchange
 * and in its sealed draw, which is one value for everyone, until the exchange is closed; the report says so.
 */
final readonly class SecretSantaPrivacy implements PersonalDataExporter, PersonalDataEraser
{
    public const string MODULE = 'secret_santa';

    public function __construct(
        private GiftExchanges $exchanges,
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
        $parts = array_map(static fn (PersonalPart $part): array => [
            'exchange' => $part->exchange,
            'organizer' => $part->organizes,
            'participant' => $part->takesPart,
            'address' => $part->address,
            'questions_asked' => self::texts($part->asked),
            'questions_received' => self::texts($part->received),
        ], $this->exchanges->partsOf($subject->value));

        return [] === $parts ? [] : ['exchanges' => $parts];
    }

    #[Override]
    public function erase(DataSubject $subject): ErasureReport
    {
        $this->exchanges->forget($subject->value);

        return ErasureReport::of(self::MODULE, [
            SecretSantaTables::EXCHANGE => ErasureEffect::Survives,
            SecretSantaTables::PARTICIPANT => ErasureEffect::Redacted,
            SecretSantaTables::QUESTION => ErasureEffect::Redacted,
        ]);
    }

    /**
     * @param list<QuestionView> $questions
     *
     * @return list<array{question: string, answer: string|null}>
     */
    private static function texts(array $questions): array
    {
        return array_map(static fn (QuestionView $view): array => ['question' => $view->question, 'answer' => $view->answer], $questions);
    }
}
