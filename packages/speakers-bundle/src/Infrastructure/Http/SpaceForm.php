<?php

declare(strict_types=1);

namespace Phil\SpeakersBundle\Infrastructure\Http;

use DateTimeImmutable;
use DateTimeZone;
use Phil\Reservation\Exception\InvalidInterval;
use Phil\Reservation\Interval;
use Phil\SpeakersBundle\Domain\Enum\Refusal;
use Phil\SpeakersBundle\Domain\Exception\InputRefused;
use Phil\SpeakersBundle\Domain\Model\Participation;
use Phil\SpeakersBundle\Domain\ValueObject\AvailabilityWindows;
use Phil\SpeakersBundle\Domain\ValueObject\ProfileLink;
use Phil\SpeakersBundle\Domain\ValueObject\SpeakerProfile;
use Symfony\Component\HttpFoundation\InputBag;

/**
 * Reads what the forms of the space post.
 *
 * @internal
 */
final class SpaceForm
{
    /** The fields of rows, posted as lists. */
    private const array ROWS = ['link_label', 'link_url', 'from', 'until'];

    /**
     * @param InputBag<bool|float|int|string> $fields
     *
     * @throws InputRefused
     */
    public static function profile(InputBag $fields): SpeakerProfile
    {
        $links = [];

        foreach (self::pairs($fields, 'link_label', 'link_url', SpeakerProfile::MAX_LINKS, Refusal::TooManyLinks) as [$label, $url]) {
            $links[] = new ProfileLink($label, $url);
        }

        return new SpeakerProfile($fields->getString('name'), $fields->getString('pronouns'), $fields->getString('headline'), $fields->getString('biography'), $links);
    }

    /**
     * The availability posted: `answer` is `windows`, with the rows `from[]` and `until[]` in the time zone of the
     * event, `never`, or anything else for no answer. Times typed while the answer stayed as the page showed it are
     * meant, not lost.
     *
     * @param InputBag<bool|float|int|string> $fields
     * @param AvailabilityWindows|null        $before the answer the page showed
     *
     * @throws InputRefused
     */
    public static function availability(InputBag $fields, DateTimeZone $timezone, ?AvailabilityWindows $before): ?AvailabilityWindows
    {
        $answer = $fields->getString('answer');
        $rows = self::pairs($fields, 'from', 'until', Participation::MAX_WINDOWS, Refusal::TooManyWindows);
        $shown = $before instanceof AvailabilityWindows ? 'never' : 'unknown';

        if ('windows' !== $answer && ([] === $rows || $answer !== $shown || false === $before?->isEmpty())) {
            return 'never' === $answer ? new AvailabilityWindows([]) : null;
        }

        $windows = [];

        foreach ($rows as [$from, $until]) {
            try {
                $windows[] = new Interval(self::moment($from, $timezone), self::moment($until, $timezone));
            } catch (InvalidInterval) {
                throw InputRefused::because(Refusal::Window);
            }
        }

        return [] === $windows ? throw InputRefused::because(Refusal::Window) : new AvailabilityWindows($windows);
    }

    /**
     * PHP drops the fields past `max_input_vars` without an error: each form ends with a field that says it is whole.
     *
     * @param InputBag<bool|float|int|string> $fields
     *
     * @throws InputRefused when it is not there
     */
    public static function checkComplete(InputBag $fields): void
    {
        if (!$fields->has('complete')) {
            throw InputRefused::because(Refusal::CutShort);
        }
    }

    /**
     * What was posted, to fill the form again after a refusal: lists of strings for the rows, strings for the rest, and
     * nothing of another shape, which no page posts. `null` for a form cut short: filled again without its end, it would
     * be saved without it.
     *
     * @param InputBag<bool|float|int|string> $fields
     *
     * @return array<array-key, list<string>|string>|null
     */
    public static function posted(InputBag $fields, InputRefused $refused): ?array
    {
        if (Refusal::CutShort === $refused->refusal) {
            return null;
        }

        $posted = [];

        foreach ($fields->all() as $name => $value) {
            $isRow = \in_array($name, self::ROWS, true);

            if (\is_string($value) && !$isRow) {
                $posted[$name] = $value;
            } elseif (\is_array($value) && $isRow) {
                $posted[$name] = array_map(static fn (mixed $one): string => \is_string($one) ? $one : '', array_values($value));
            }
        }

        return $posted;
    }

    /**
     * A local date and time as `datetime-local` posts it. An hour the clocks skip is refused, not moved.
     *
     * @throws InputRefused
     */
    private static function moment(string $text, DateTimeZone $timezone): DateTimeImmutable
    {
        $moment = DateTimeImmutable::createFromFormat('!Y-m-d\TH:i', $text, $timezone);

        return $moment instanceof DateTimeImmutable && $moment->format('Y-m-d\TH:i') === $text ? $moment : throw InputRefused::because(Refusal::Window);
    }

    /**
     * The rows of two columns, those left blank skipped.
     *
     * @param InputBag<bool|float|int|string> $fields
     *
     * @return list<array{string, string}>
     *
     * @throws InputRefused when there are more rows than the bound
     */
    private static function pairs(InputBag $fields, string $first, string $second, int $max, Refusal $tooMany): array
    {
        $posted = $fields->all();
        $firsts = \is_array($posted[$first] ?? null) ? array_values($posted[$first]) : [];
        $seconds = \is_array($posted[$second] ?? null) ? array_values($posted[$second]) : [];
        $pairs = [];

        foreach ($firsts as $row => $value) {
            $other = $seconds[$row] ?? '';
            $pair = [\is_string($value) ? trim($value) : '', \is_string($other) ? trim($other) : ''];

            if (['', ''] !== $pair) {
                $pairs[] = $pair;
            }

            if (\count($pairs) > $max) {
                throw InputRefused::because($tooMany, ['%max%' => $max]);
            }
        }

        return $pairs;
    }
}
