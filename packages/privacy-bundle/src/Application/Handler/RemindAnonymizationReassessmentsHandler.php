<?php

declare(strict_types=1);

namespace Phil\PrivacyBundle\Application\Handler;

use DateTimeImmutable;
use Phil\PrivacyBundle\Application\Contract\AnonymizationRegister;
use Psr\Clock\ClockInterface;
use Psr\Log\LoggerInterface;

/**
 * Handles `RemindAnonymizationReassessments`: a warning for each line of the register of anonymizations whose next
 * reassessment has come (section 8 of the Québec *Regulation respecting the anonymization of personal information*),
 * every tick until it is recorded. Nothing personal is logged: a line is named by its identifier.
 */
final readonly class RemindAnonymizationReassessmentsHandler
{
    public function __construct(
        private AnonymizationRegister $register,
        private ClockInterface $clock,
        private LoggerInterface $logger,
    ) {
    }

    public function __invoke(): void
    {
        foreach ($this->register->dueBy($this->clock->now()) as $entry) {
            // A store that lists a line never analysed has nothing to remind: no reassessment is due on it.
            if (!$entry->nextReassessmentAt instanceof DateTimeImmutable) {
                continue;
            }

            $this->logger->warning('The re-identification risks of anonymized information {id} were to be reassessed on {due} (section 8 of the Regulation respecting the anonymization of personal information): reassess them, then record it with phil:privacy:anonymization --id={id} --reassessed=<date>.', [
                'id' => $entry->id,
                'due' => $entry->nextReassessmentAt->format(\DATE_ATOM),
            ]);
        }
    }
}
