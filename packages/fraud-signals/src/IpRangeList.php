<?php

declare(strict_types=1);

namespace Phil\FraudSignals;

use Phil\FraudSignals\Exception\InvalidConfiguration;
use Phil\FraudSignals\Exception\InvalidList;

/**
 * A list of IP addresses and networks, IPv4 and IPv6: the exit nodes of Tor, the networks of hosting providers and VPNs,
 * or any list the application downloads. The package distributes no list: the application fetches each one under its
 * licence, keeps its text, and reads it here.
 *
 * The text holds one address or network in CIDR notation per line, its first word; a line that starts with `#` or `;`
 * is a comment, as is what follows them on a line. An IPv4-mapped IPv6 network of /96 or longer is read as the IPv4
 * network it maps.
 *
 * The networks are merged and sorted when the list is read, so that a lookup is a binary search, whatever the length
 * of the list. Binary addresses are compared with `strcmp()`, never with `<`, which reads some of them as numbers.
 */
final readonly class IpRangeList
{
    public const int MAX_BYTES = 4 * 1024 * 1024;

    public const int MAX_RANGES = 200_000;

    /**
     * @param array{4: list<string>, 16: list<string>} $starts the first address of each range, by length in bytes
     * @param array{4: list<string>, 16: list<string>} $ends   the last address of each range, by length in bytes
     */
    private function __construct(private array $starts, private array $ends)
    {
    }

    /**
     * @param int $maxRanges the ranges the list may hold, from 1 to 200 000: an application may lower the bound
     *
     * @throws InvalidList          when the text is too long, holds too many ranges or a line that is not an address
     * @throws InvalidConfiguration when the bound is out of 1 to 200 000
     */
    public static function fromText(string $text, int $maxRanges = self::MAX_RANGES): self
    {
        Weight::check($maxRanges, 1, self::MAX_RANGES, 'bound of the ranges of a list');

        if (\strlen($text) > self::MAX_BYTES) {
            throw new InvalidList(\sprintf('The list is longer than %d bytes.', self::MAX_BYTES));
        }

        /** @var array{4: list<array{string, string}>, 16: list<array{string, string}>} $ranges */
        $ranges = [4 => [], 16 => []];
        $count = 0;

        foreach (explode("\n", $text) as $index => $line) {
            $entry = self::entry($line);

            if (null === $entry) {
                continue;
            }

            [$length, $first, $last] = self::range($entry, $index + 1);

            if (++$count > $maxRanges) {
                throw new InvalidList(\sprintf('The list holds more than %d ranges.', $maxRanges));
            }

            $ranges[$length][] = [$first, $last];
        }

        [$starts4, $ends4] = self::merged($ranges[4]);
        [$starts16, $ends16] = self::merged($ranges[16]);

        return new self([4 => $starts4, 16 => $starts16], [4 => $ends4, 16 => $ends16]);
    }

    /**
     * Whether the address lies in one of the ranges; false for a text that is not an address.
     */
    public function contains(string $ip): bool
    {
        $binary = IpAddress::binary($ip);

        if (null === $binary) {
            return false;
        }

        $length = 4 === \strlen($binary) ? 4 : 16;
        $starts = $this->starts[$length];
        $low = 0;
        $high = \count($starts) - 1;
        $found = -1;

        while ($low <= $high) {
            $middle = ($low + $high) >> 1;

            if (strcmp($starts[$middle], $binary) <= 0) {
                $found = $middle;
                $low = $middle + 1;
            } else {
                $high = $middle - 1;
            }
        }

        return -1 !== $found && strcmp($binary, $this->ends[$length][$found]) <= 0;
    }

    /**
     * The number of ranges once the overlapping ones are merged.
     */
    public function count(): int
    {
        return \count($this->starts[4]) + \count($this->starts[16]);
    }

    private static function entry(string $line): ?string
    {
        $content = trim(substr($line, 0, strcspn($line, '#;')));
        $first = substr($content, 0, strcspn($content, " \t\v\f\r"));

        return '' === $first ? null : $first;
    }

    /**
     * @return array{int, string, string} the length of the addresses in bytes, the first and the last address
     */
    private static function range(string $entry, int $line): array
    {
        $slash = strpos($entry, '/');
        $address = false === $slash ? $entry : substr($entry, 0, $slash);
        $binary = IpAddress::parse($address);

        if (null === $binary) {
            throw new InvalidList(\sprintf('Line %d holds no IP address or network.', $line), $line);
        }

        $bits = \strlen($binary) * 8;
        $prefix = $bits;

        if (false !== $slash) {
            $digits = substr($entry, $slash + 1);
            $prefix = (int) $digits;

            if (1 !== preg_match('/^\d{1,3}$/', $digits) || $prefix > $bits) {
                throw new InvalidList(\sprintf('Line %d holds a network prefix out of 0 to %d.', $line, $bits), $line);
            }
        }

        if (16 === \strlen($binary) && $prefix >= 96 && str_starts_with($binary, IpAddress::MAPPED_PREFIX)) {
            $binary = substr($binary, 12);
            $prefix -= 96;
        }

        return [\strlen($binary), ...IpAddress::range($binary, $prefix)];
    }

    /**
     * @param list<array{string, string}> $ranges
     *
     * @return array{list<string>, list<string>}
     */
    private static function merged(array $ranges): array
    {
        usort($ranges, static fn (array $a, array $b): int => strcmp($a[0], $b[0]));
        $starts = [];
        $ends = [];
        $last = -1;

        foreach ($ranges as [$start, $end]) {
            if ($last >= 0 && strcmp($start, $ends[$last]) <= 0) {
                if (strcmp($end, $ends[$last]) > 0) {
                    array_pop($ends);
                    $ends[] = $end;
                }

                continue;
            }

            $starts[] = $start;
            $ends[] = $end;
            ++$last;
        }

        return [$starts, $ends];
    }
}
