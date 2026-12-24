<?php

declare(strict_types=1);

namespace Phil\Markup\Reader;

use Phil\Markup\Exception\InputTooComplex;
use Phil\Ujo\Block;
use Phil\Ujo\Document;
use Phil\Ujo\Exception\InputTooComplex as InlineTooComplex;
use Phil\Ujo\Exception\InvalidDocument;
use Phil\Ujo\Normalizer;
use Phil\Ujo\Type\BlockTypeRegistry;
use Phil\Ujo\Type\StandardTypes;

/**
 * The normalizer of the readers given none: every type of the default registry, and `raw`. A normalizer is a value,
 * built once and shared by every reader.
 *
 * @internal
 */
final class RawNormalizer
{
    private static ?Normalizer $shared = null;

    private function __construct()
    {
    }

    public static function get(): Normalizer
    {
        return self::$shared ??= new Normalizer(BlockTypeRegistry::default()->with(StandardTypes::raw()));
    }

    /**
     * The document of the blocks a source made. A document too large is the source's doing; any other refusal is a
     * fault of the reader, left as it is to be seen.
     *
     * @param list<Block> $blocks
     *
     * @throws InputTooComplex when the document passes a limit of `phil/ujo`
     */
    public static function document(?Normalizer $normalizer, array $blocks): Document
    {
        try {
            return ($normalizer ?? self::get())->normalize(new Document($blocks));
        } catch (InlineTooComplex $inlineTooComplex) {
            throw InputTooComplex::document($inlineTooComplex->limit, $inlineTooComplex);
        } catch (InvalidDocument $invalidDocument) {
            throw null === $invalidDocument->limit ? $invalidDocument : InputTooComplex::document($invalidDocument->limit, $invalidDocument);
        }
    }
}
