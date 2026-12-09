<?php

declare(strict_types=1);

namespace Phil\TermsBundle\Infrastructure\Privacy;

use DateTimeInterface;
use Override;
use Phil\PrivacyBundle\Application\Contract\PersonalDataEraser;
use Phil\PrivacyBundle\Application\Contract\PersonalDataExporter;
use Phil\PrivacyBundle\Domain\Retention\ErasureEffect;
use Phil\PrivacyBundle\Domain\Subject\DataSubject;
use Phil\PrivacyBundle\Domain\Subject\ErasureReport;
use Phil\PrivacyBundle\Domain\Subject\ModuleName;
use Phil\TermsBundle\Domain\Contract\AcceptanceRepository;
use Phil\TermsBundle\Domain\Contract\ReminderLog;
use Phil\TermsBundle\Domain\ValueObject\Acceptance;

/**
 * The terms' part of an access or erasure request: the acceptances of the member the subject names — which policy,
 * which version, when, where, the network when one was kept, the locale of the text shown and the SHA-256 of its HTML.
 * Erasing deletes them, and the reminders the scheduled run noted for the member.
 */
final readonly class AcceptancesPrivacy implements PersonalDataExporter, PersonalDataEraser
{
    public const string MODULE = 'terms';

    public function __construct(
        private AcceptanceRepository $acceptances,
        private ?ReminderLog $reminders = null,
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
        $acceptances = $this->acceptances->ofMember($subject->value);

        return [] === $acceptances ? [] : ['acceptances' => array_map(static fn (Acceptance $acceptance): array => [
            'policy' => $acceptance->policy,
            'version' => $acceptance->version,
            'accepted_at' => $acceptance->acceptedAt->format(DateTimeInterface::ATOM),
            'channel' => $acceptance->channel->value,
            'network' => $acceptance->network,
            'locale' => $acceptance->locale,
            'text_sha256' => $acceptance->textSha256,
        ], $acceptances)];
    }

    #[Override]
    public function erase(DataSubject $subject): ErasureReport
    {
        $this->acceptances->erase($subject->value);
        $effects = ['phil_terms_acceptance' => ErasureEffect::Deleted];

        if ($this->reminders instanceof ReminderLog) {
            $this->reminders->erase($subject->value);
            $effects['phil_terms_reminder'] = ErasureEffect::Deleted;
        }

        return ErasureReport::of(self::MODULE, $effects);
    }
}
