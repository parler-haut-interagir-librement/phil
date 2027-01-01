<?php

declare(strict_types=1);

namespace Phil\Citations;

use Normalizer;
use Phil\Citations\Exception\InvalidReference;
use Phil\Citations\Exception\UnknownReference;
use Phil\Citations\Internal\Creators;
use Phil\Citations\Model\DateVariable;
use Phil\Citations\Model\Reference;

/**
 * The references a text may cite, without duplicates: a reference with the DOI of one already listed, or with its
 * title, year and first author when it has no DOI, is the same document under another id. Citing either id
 * cites the first, and the bibliography lists it once. Two different references under one id are refused; the same
 * reference given twice is kept once.
 */
final readonly class ReferenceList
{
    /** @var array<string, Reference> */
    private array $references;

    /** @var array<string, string> */
    private array $aliases;

    /**
     * @param iterable<Reference> $references
     *
     * @throws InvalidReference two different references under one id
     */
    public function __construct(iterable $references)
    {
        $json = new CslJson();
        $given = [];
        $kept = [];
        $aliases = [];
        $byKey = [];

        foreach ($references as $reference) {
            $id = $reference->id;

            if (isset($given[$id])) {
                if ($json->encode([$given[$id]]) !== $json->encode([$reference])) {
                    throw InvalidReference::because(\sprintf('two different references share the id "%s": %s', $id, self::toldApart($given[$id], $reference)));
                }

                continue;
            }

            $given[$id] = $reference;
            $key = $this->key($reference);
            $canonical = $byKey[$key] ?? $id;
            $byKey[$key] = $canonical;
            $aliases[$id] = $canonical;

            if ($canonical === $id) {
                $kept[$id] = $reference;
            }
        }

        $this->references = $kept;
        $this->aliases = $aliases;
    }

    /**
     * The reference an id names, or the one it duplicates.
     *
     * @throws UnknownReference
     */
    public function get(string $id): Reference
    {
        return $this->references[$this->aliases[$id] ?? ''] ?? throw UnknownReference::id($id);
    }

    public function has(string $id): bool
    {
        return isset($this->aliases[$id]);
    }

    /**
     * The references without duplicates, in the order given.
     *
     * @return list<Reference>
     */
    public function all(): array
    {
        return array_values($this->references);
    }

    /**
     * The two references by their title; by their year too, then their first author, when that is what differs.
     */
    private static function toldApart(Reference $first, Reference $second): string
    {
        $titles = [self::title($first), self::title($second)];
        $years = [$first->date(DateVariable::Issued)?->startYear(), $second->date(DateVariable::Issued)?->startYear()];
        $authors = [self::firstAuthor($first), self::firstAuthor($second)];

        if ($titles[0] !== $titles[1] || ($years[0] === $years[1] && $authors[0] === $authors[1])) {
            return implode(' and ', $titles);
        }

        if ($years[0] !== $years[1]) {
            $authors = [null, null];
        }

        $named = [];

        foreach ($titles as $index => $title) {
            $details = implode(', ', array_filter([$years[$index], $authors[$index]], static fn (int|string|null $detail): bool => null !== $detail));
            $named[] = '' === $details ? $title : $title.' ('.$details.')';
        }

        return implode(' and ', $named);
    }

    private static function title(Reference $reference): string
    {
        $title = self::printable($reference->title());

        return null === $title ? 'an untitled reference' : '"'.$title.'"';
    }

    private static function firstAuthor(Reference $reference): ?string
    {
        return self::printable((Creators::of($reference)[0] ?? null)?->familyName());
    }

    /**
     * One line of at most 120 columns, for a message; null when nothing is left to read.
     */
    private static function printable(?string $text): ?string
    {
        $text = trim((string) preg_replace('/[\p{C}\s]+/u', ' ', $text ?? ''));

        return '' === $text ? null : mb_strimwidth($text, 0, 120, '…', 'UTF-8');
    }

    private function key(Reference $reference): string
    {
        $doi = strtolower(trim((string) $reference->field('DOI')));

        if ('' !== $doi) {
            return 'doi:'.preg_replace('#^(?:https?://(?:dx\.)?doi\.org/|doi:)#', '', $doi);
        }

        $title = $this->folded((string) $reference->title());

        if ('' === $title) {
            return 'id:'.$reference->id;
        }

        $first = Creators::of($reference)[0] ?? null;

        return 'work:'.implode('|', [
            $title,
            (string) $reference->date(DateVariable::Issued)?->startYear(),
            $this->folded((string) $first?->familyName()),
        ]);
    }

    private function folded(string $text): string
    {
        $decomposed = (string) Normalizer::normalize(mb_strtolower($text), Normalizer::FORM_D);

        return (string) preg_replace('/[^\p{Ll}\p{Lo}\p{N}]+/u', '', $decomposed);
    }
}
