<?php

declare(strict_types=1);

namespace Phil\JsonCanvas;

use JsonException;
use Phil\JsonCanvas\Exception\InvalidCanvas;

/**
 * Reads and writes `.canvas` files, after JSON Canvas 1.0 (https://jsoncanvas.org/spec/1.0/).
 */
final class JsonCanvas
{
    /** Deep enough for any extension a canvas carries, shallow enough to refuse a file built to exhaust the stack. */
    private const int DEPTH = 64;

    /**
     * @throws InvalidCanvas when the text is not JSON or not a canvas
     */
    public static function decode(string $json): Canvas
    {
        try {
            // As objects, so that an empty object in an extension is written back as {}, not [].
            $data = json_decode($json, false, self::DEPTH, \JSON_THROW_ON_ERROR);
        } catch (JsonException $jsonException) {
            throw InvalidCanvas::notJson($jsonException->getMessage());
        }

        return Canvas::fromArray($data);
    }

    /**
     * @throws InvalidCanvas when a string of the canvas is not UTF-8
     */
    public static function encode(Canvas $canvas, bool $pretty = true): string
    {
        $flags = \JSON_THROW_ON_ERROR | \JSON_UNESCAPED_SLASHES | \JSON_UNESCAPED_UNICODE | \JSON_PRESERVE_ZERO_FRACTION;

        try {
            $json = json_encode($canvas->toArray(), $pretty ? $flags | \JSON_PRETTY_PRINT : $flags);
        } catch (JsonException $jsonException) {
            throw InvalidCanvas::notEncodable($jsonException->getMessage());
        }

        // Obsidian indents with tabs: a file it wrote, written back unchanged, then differs only by what changed.
        return $pretty ? preg_replace_callback('/^(?: {4})+/m', static fn (array $indent): string => str_repeat("\t", intdiv(\strlen($indent[0]), 4)), $json) ?? $json : $json;
    }
}
