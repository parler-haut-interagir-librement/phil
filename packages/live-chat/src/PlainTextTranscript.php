<?php

declare(strict_types=1);

namespace Phil\LiveChat;

use DateTimeZone;

/**
 * A transcript as plain text, for the body of an email: one message per paragraph, headed by its moment and its
 * speaker, in the time zone and with the labels the application gives. Control characters other than line breaks are
 * taken out of every text, and each line of a message is indented, so that no message passes for another.
 *
 * The labels are those of the speakers — `visitor`, `staff` and `erased` —, `erased_message`, written in place of an
 * erased message, and `truncated`, the line that opens a transcript whose earlier messages are left out.
 */
final readonly class PlainTextTranscript
{
    /**
     * @param array{visitor?: string, staff?: string, erased?: string, erased_message?: string, truncated?: string} $labels
     */
    public function __construct(
        private DateTimeZone $timezone = new DateTimeZone('UTC'),
        private array $labels = [],
    ) {
    }

    public function render(Transcript $transcript): string
    {
        $text = $transcript->truncated ? $this->label('truncated', 'Earlier messages are left out.')."\n\n" : '';

        foreach ($transcript->lines as $line) {
            $text .= \sprintf(
                "[%s] %s:\n",
                $line->at->setTimezone($this->timezone)->format('Y-m-d H:i'),
                $this->label($line->speaker->value, ucfirst($line->speaker->value)),
            );
            $body = $line->body ?? $this->label('erased_message', '(erased)');

            foreach (explode("\n", $this->clean($body)) as $row) {
                $text .= '    '.$row."\n";
            }

            $text .= "\n";
        }

        return $text;
    }

    private function label(string $key, string $default): string
    {
        return str_replace("\n", ' ', $this->clean($this->labels[$key] ?? $default));
    }

    private function clean(string $text): string
    {
        $text = str_replace(["\r\n", "\r"], "\n", mb_scrub($text, 'UTF-8'));

        return (string) preg_replace('/[^\P{C}\n]|[\x{2028}\x{2029}]/u', '', $text);
    }
}
