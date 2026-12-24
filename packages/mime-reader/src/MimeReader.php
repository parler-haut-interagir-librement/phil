<?php

declare(strict_types=1);

namespace Phil\MimeReader;

use Phil\MimeReader\Exception\InvalidStream;
use Phil\MimeReader\Internal\Bytes;
use Phil\MimeReader\Internal\PartBudget;
use Phil\MimeReader\Internal\TransferDecoder;

/**
 * Reads an Internet message (RFC 5322) and its MIME structure (RFC 2045, 2046): header fields, media types and their
 * parameters, multiparts of any subtype split at their boundaries, `message/rfc822` and `message/global` read as the
 * message they hold, `multipart/digest` whose parts are messages by default. Bodies stay encoded until a part is asked
 * for them.
 *
 * It never throws on a message: what it cannot read is kept as text, and what lies beyond the limits is not read and
 * marks its part incomplete, as does a structure that another reader could read otherwise and find an attachment in.
 * It keeps no state between calls.
 */
final readonly class MimeReader
{
    private const array MESSAGE_TYPES = ['message/rfc822', 'message/global'];

    private const array ENCODED = ['base64', 'quoted-printable'];

    private const array ENCODINGS = ['', '7bit', '8bit', 'binary', ...self::ENCODED];

    private const array STRUCTURE = ['Content-Type', 'Content-Disposition', 'Content-Transfer-Encoding'];

    public function __construct(
        private Limits $limits = new Limits(),
    ) {
    }

    public function read(string $raw): Part
    {
        $incomplete = \strlen($raw) > $this->limits->maxBytes;
        $source = $incomplete ? substr($raw, 0, $this->limits->maxBytes) : $raw;

        return $this->part($source, 0, \strlen($source), 0, new PartBudget($this->limits->maxParts), 'text/plain', $incomplete);
    }

    /**
     * Reads a message from an open stream, from its current position, at most the octets of the limits.
     *
     * @param mixed $stream an open stream
     *
     * @throws InvalidStream when `$stream` is not an open stream
     */
    public function readStream(mixed $stream): Part
    {
        if (!\is_resource($stream) || 'stream' !== get_resource_type($stream)) {
            throw new InvalidStream('Read a message from an open stream.');
        }

        return $this->read((string) stream_get_contents($stream, $this->limits->maxBytes + 1));
    }

    private function part(string $source, int $start, int $end, int $depth, PartBudget $budget, string $defaultType, bool $incomplete): Part
    {
        $budget->take();
        [$headerEnd, $bodyStart] = $this->headerEnd($source, $start, $end);

        if ($headerEnd - $start > $this->limits->maxHeaderBytes) {
            $incomplete = true;
            $headerEnd = $this->lastFieldEnd($source, $start, $start + $this->limits->maxHeaderBytes);
        }

        $headers = Headers::parse(substr($source, $start, $headerEnd - $start), $this->limits->maxHeaders);
        $contentType = HeaderValue::parse($headers->get('Content-Type') ?? '', $this->limits->maxParameters);
        $given = strtolower($contentType->value);
        $valid = 1 === preg_match('/^[a-z0-9!#$&^_.+-]+\/[a-z0-9!#$&^_.+-]+$/', $given);
        $type = $valid ? $given : $defaultType;

        $parameters = $contentType->parameters;
        $encoding = strtolower(HeaderValue::parse($headers->get('Content-Transfer-Encoding') ?? '')->value);
        $boundary = $parameters['boundary'] ?? '';
        $multipart = str_starts_with($type, 'multipart/');
        $splittable = $multipart && 1 === preg_match('/^[ -~]{1,200}$/', $boundary);
        $container = $splittable || \in_array($type, self::MESSAGE_TYPES, true);
        $incomplete = $incomplete || $headers->incomplete || $contentType->incomplete
            || $this->hasUncertainStructure($headers)
            || (!$valid && 1 === preg_match('/^(?:multipart|message)/', $given))
            || $multipart !== $splittable
            || 'message/partial' === $type
            || !\in_array($encoding, self::ENCODINGS, true);
        $leaf = static fn (bool $cut, array $parts = [], ?Part $message = null): Part => Part::read($headers, $type, $parameters, $encoding, $source, $bodyStart, $end - $bodyStart, $parts, $message, $cut);

        if (!$container) {
            return $leaf($incomplete);
        }

        if ($depth + 1 >= $this->limits->maxDepth || 0 === $budget->left()) {
            return $leaf(true);
        }

        // A container should not be encoded; one that is gets decoded first, and its parts read from the decoded octets.
        [$inner, $innerStart, $innerEnd] = \in_array($encoding, self::ENCODED, true)
            ? $this->decoded($source, $bodyStart, $end, $encoding)
            : [$source, $bodyStart, $end];

        if (!$multipart) {
            return $leaf($incomplete, [], $this->part($inner, $innerStart, $innerEnd, $depth + 1, $budget, 'text/plain', false));
        }

        $children = [];
        [$ranges, $reopened] = $this->bodies($inner, $innerStart, $innerEnd, '--'.$boundary, $budget->left() + 1);
        $blank = strspn($inner, " \t\r\n", $innerStart, $innerEnd - $innerStart) === $innerEnd - $innerStart;
        $incomplete = $incomplete || $reopened || ([] === $ranges && !$blank);

        foreach ($ranges as [$childStart, $childEnd]) {
            if (!$budget->available()) {
                $incomplete = true;

                break;
            }

            $children[] = $this->part($inner, $childStart, $childEnd, $depth + 1, $budget, 'multipart/digest' === $type ? 'message/rfc822' : 'text/plain', false);
        }

        return $leaf($incomplete, $children);
    }

    /**
     * Whether a field that says how to read the part is given twice with different values, or its disposition cannot be
     * read whole.
     */
    private function hasUncertainStructure(Headers $headers): bool
    {
        foreach (self::STRUCTURE as $name) {
            if (\count(array_unique($headers->all($name))) > 1) {
                return true;
            }
        }

        // Part reads its disposition again with the default limit, whatever the limit here.
        return $headers->parameterized('Content-Disposition', min(32, $this->limits->maxParameters))->incomplete ?? false;
    }

    /**
     * Where the header lines end and where the body starts: at the first empty line, or at the end of the part when it
     * has none, as a part of header lines only.
     *
     * @return array{int, int}
     */
    private function headerEnd(string $source, int $start, int $end): array
    {
        foreach (["\n", "\r\n"] as $newline) {
            if (substr($source, $start, \strlen($newline)) === $newline) {
                return [$start, min($end, $start + \strlen($newline))];
            }
        }

        $lf = Bytes::find($source, "\n\n", $start, $end);
        $crlf = Bytes::find($source, "\n\r\n", $start, $lf ?? $end);

        return match (true) {
            null !== $crlf => [$crlf + 1, $crlf + 3],
            null !== $lf => [$lf + 1, $lf + 2],
            default => [$end, $end],
        };
    }

    /**
     * Where the last field that ends whole at `$end` or before ends, its folded lines included: a field cut in the
     * middle, such as a boundary, would be read as another value.
     */
    private function lastFieldEnd(string $source, int $start, int $end): int
    {
        while ($end > $start && ("\n" !== $source[$end - 1] || ' ' === $source[$end] || "\t" === $source[$end])) {
            --$end;
        }

        return $end;
    }

    /**
     * @return array{string, int, int}
     */
    private function decoded(string $source, int $start, int $end, string $encoding): array
    {
        $decoded = '';
        TransferDecoder::decode($source, $start, $end - $start, $encoding, static function (string $chunk) use (&$decoded): void {
            $decoded .= $chunk;
        });

        return [$decoded, 0, \strlen($decoded)];
    }

    /**
     * The ranges between the delimiter lines of a multipart, without its preamble and epilogue, at most `$limit`. A
     * delimiter counts at the start of a line followed by nothing but spaces; the line break before it belongs to it. A
     * multipart whose closing line is missing ends with its text. The second value says whether a delimiter opens
     * another part after the closing line, which some readers show.
     *
     * @param non-empty-string $delimiter
     *
     * @return array{list<array{int, int}>, bool}
     */
    private function bodies(string $source, int $start, int $end, string $delimiter, int $limit): array
    {
        $ranges = [];
        $current = null;
        $closed = false;
        $length = \strlen($delimiter);
        // Only the start of the body may open a delimiter line without a line break before it.
        $found = Bytes::find($source, $delimiter, $start, min($end, $start + $length))
            ?? $this->nextDelimiter($source, $delimiter, $start, $end);

        while (\count($ranges) < $limit && null !== $found) {
            $after = $found + $length;
            $closing = '--' === substr($source, $after, 2);
            $after += $closing ? 2 : 0;
            $lineEnd = $after + strspn($source, " \t\r", $after);

            if ($lineEnd >= $end || "\n" === $source[$lineEnd]) {
                if (null !== $current) {
                    $partEnd = $found - 1 - ("\r" === $source[$found - 2] ? 1 : 0);
                    $ranges[] = [$current, max($current, $partEnd)];
                }

                if ($closed && !$closing) {
                    return [$ranges, true];
                }

                $closed = $closed || $closing;
                $current = $closing ? null : min($lineEnd + 1, $end);
            }

            $found = $this->nextDelimiter($source, $delimiter, $lineEnd, $end);
        }

        if (null !== $current && \count($ranges) < $limit) {
            $ranges[] = [$current, $end];
        }

        return [$ranges, false];
    }

    /**
     * The next delimiter that follows a line break. Looking for both together passes over the delimiters inside a line
     * without reading that line again for each of them.
     *
     * @param non-empty-string $delimiter
     */
    private function nextDelimiter(string $source, string $delimiter, int $from, int $end): ?int
    {
        $break = Bytes::find($source, "\n".$delimiter, $from, $end);

        return null === $break ? null : $break + 1;
    }
}
