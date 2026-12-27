<?php

declare(strict_types=1);

namespace Phil\ReputationBundle\Application;

use Phil\Reputation\HistoryLine;
use Phil\Reputation\Reputation;
use Phil\ReputationBundle\Application\Contract\SubjectDirectoryInterface;

/**
 * The histories of phil/reputation, with the contributions shown only to a reader who may still see them.
 */
final readonly class Histories
{
    public function __construct(
        private Reputation $reputation,
        private SubjectDirectoryInterface $subjects,
    ) {
    }

    /**
     * The member's history, newest first, as the reader may see it. It never names a peer.
     *
     * @return list<HistoryEntry>
     */
    public function of(string $member, string $reader, int $limit = 50): array
    {
        $lines = $this->reputation->historyOf($member, $limit);
        $views = $this->views($reader, array_map(static fn (HistoryLine $line): ?string => $line->subject, $lines));

        return array_map(static function (HistoryLine $line) use ($views): HistoryEntry {
            $view = null === $line->subject ? null : $views[$line->subject] ?? null;

            return new HistoryEntry($line->type, $line->points, $line->counted, $line->at, $line->annulled, $line->kind, $view, null !== $line->subject && !$view instanceof SubjectView, $line->reason);
        }, $lines);
    }

    /**
     * The member's contributions that peers found not helpful, for the member alone, the most marked first. Those the
     * member may no longer see are left out.
     *
     * @return list<array{subject: SubjectView, count: int}>
     */
    public function notHelpfulOf(string $member): array
    {
        $counts = $this->reputation->notHelpfulOf($member);
        arsort($counts);
        $subjects = array_map(strval(...), array_keys($counts));
        $views = $this->views($member, $subjects);
        $shown = [];

        foreach ($subjects as $subject) {
            if (isset($views[$subject])) {
                $shown[] = ['subject' => $views[$subject], 'count' => $counts[$subject]];
            }
        }

        return $shown;
    }

    /**
     * @param list<string|null> $subjects
     *
     * @return array<string, SubjectView>
     */
    private function views(string $reader, array $subjects): array
    {
        $named = array_values(array_unique(array_filter($subjects, is_string(...))));

        return [] === $named ? [] : $this->subjects->visibleTo($reader, $named);
    }
}
