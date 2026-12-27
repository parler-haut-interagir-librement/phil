<?php

declare(strict_types=1);

/*
 * Texts nobody wrote, as the paragraph of a document: its Markdown reads back as the same text.
 *
 * Run by `phil-dev fuzz`, which sets PHIL_DEV_AUTOLOAD and gives this file the fuzzer's `$config`.
 */
use Phil\ContentArchive\Markdown\MarkdownWriter;
use Phil\Markup\Reader\Markdown\MarkdownReader;
use Phil\Ujo\Block;
use Phil\Ujo\Document;

$autoload = getenv('PHIL_DEV_AUTOLOAD');

if (!is_string($autoload)) {
    throw new RuntimeException('PHIL_DEV_AUTOLOAD names the autoloader: run this target through phil-dev fuzz.');
}

require $autoload;

/** @var PhpFuzzer\Config $config */
$config->setTarget(static function (string $input): void {
    // A control character shows nothing, and a document holds UTF-8 only.
    $text = trim((string) preg_replace('/[\s\x00-\x20\x7F]+/', ' ', mb_scrub($input, 'UTF-8')));

    if ('' === $text) {
        return;
    }

    $document = new Document([new Block('a', 'paragraph', ['text' => htmlspecialchars($text, \ENT_QUOTES)])]);
    $blocks = new MarkdownReader()->read("\n".new MarkdownWriter()->write($document)->text)->document->blocks;
    $read = $blocks[0]->data['text'] ?? null;

    if (1 !== count($blocks) || 'paragraph' !== $blocks[0]->type || !is_string($read) || $text !== html_entity_decode($read, \ENT_QUOTES | \ENT_HTML5, 'UTF-8')) {
        throw new LogicException('A text does not read back the same.');
    }
});
$config->setMaxLen(256);
