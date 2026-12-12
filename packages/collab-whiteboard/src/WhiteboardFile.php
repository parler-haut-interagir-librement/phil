<?php

declare(strict_types=1);

namespace Phil\CollabWhiteboard;

use Phil\CollabWhiteboard\Exception\InvalidWhiteboard;
use Phil\JsonCanvas\Exception\InvalidCanvas;
use Phil\JsonCanvas\JsonCanvas;

/**
 * Reads and writes a board as a `.canvas` file of JSON Canvas 1.0: Obsidian and other readers open its cards and
 * connections, and a canvas they wrote opens as a board.
 */
final class WhiteboardFile
{
    /**
     * @throws InvalidWhiteboard when the text is not a canvas, or goes past a limit
     */
    public static function decode(string $json, Limits $limits = new Limits()): Scene
    {
        $limits->checkFile($json);

        try {
            $scene = Scene::fromCanvas(JsonCanvas::decode($json));
        } catch (InvalidCanvas $invalidCanvas) {
            throw InvalidWhiteboard::fromCanvas($invalidCanvas);
        }

        $limits->check($scene);

        return $scene;
    }

    /**
     * @param bool $pretty indented with tabs as Obsidian writes, or compact
     *
     * @throws InvalidWhiteboard when a text is not UTF-8
     */
    public static function encode(Scene $scene, bool $pretty = true): string
    {
        try {
            return JsonCanvas::encode($scene->toCanvas(), $pretty);
        } catch (InvalidCanvas $invalidCanvas) {
            throw InvalidWhiteboard::fromCanvas($invalidCanvas);
        }
    }
}
