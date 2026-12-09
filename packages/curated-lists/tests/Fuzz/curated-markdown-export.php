<?php

declare(strict_types=1);

/*
 * The Markdown export on any label, address and note: an entry is written on one line of its own; once every escaped
 * character is set aside, its label and its note hold no character that starts a construct — a link, an image, an
 * HTML tag, an emphasis, code —; and the only link is the one to the item's page, an absolute http or https address
 * without white space, `<` or `>`.
 *
 * Run by `phil-dev fuzz`, which sets PHIL_DEV_AUTOLOAD and gives this file the fuzzer's `$config`.
 */

use Phil\CuratedLists\Contract\ItemPresenterInterface;
use Phil\CuratedLists\CuratedList;
use Phil\CuratedLists\Entry;
use Phil\CuratedLists\Exception\InvalidCuratedList;
use Phil\CuratedLists\Export\MarkdownExport;
use Phil\CuratedLists\ItemRef;
use Phil\CuratedLists\ItemView;
use Phil\CuratedLists\ListDefinition;

$autoload = getenv('PHIL_DEV_AUTOLOAD');

if (!is_string($autoload)) {
    throw new RuntimeException('PHIL_DEV_AUTOLOAD names the autoloader: run this target through phil-dev fuzz.');
}

require $autoload;

/** @var PhpFuzzer\Config $config */
$config->setTarget(static function (string $input): void {
    try {
        $decoded = json_decode($input, true, 4, \JSON_THROW_ON_ERROR);
    } catch (JsonException) {
        return;
    }

    if (!is_array($decoded) || !is_string($decoded['label'] ?? null) || !is_string($decoded['note'] ?? '')) {
        return;
    }

    $url = $decoded['url'] ?? null;
    $view = new ItemView($decoded['label'], is_string($url) ? $url : null);
    $at = new DateTimeImmutable('2026-12-04T10:00:00+00:00');

    try {
        $entry = new Entry('01KBQ8Z0000000000000000001', '01KBQ8Z0000000000000000000', new ItemRef('book', '1'), $decoded['note'] ?? '', 'ada', $at, $at);
    } catch (InvalidCuratedList) {
        return;
    }

    $presenter = new readonly class($view) implements ItemPresenterInterface {
        public function __construct(private ItemView $view)
        {
        }

        public function present(ItemRef $item): ItemView
        {
            return $this->view;
        }
    };

    $list = new CuratedList('01KBQ8Z0000000000000000000', 'ada', new ListDefinition('Fuzz'), [], $at, $at);
    $lines = explode("\n", new MarkdownExport($presenter)->render($list, [$entry]));

    if (4 !== count($lines) || '# Fuzz' !== $lines[0] || '' !== $lines[1] || '' !== $lines[3] || !str_starts_with($lines[2], '- ')) {
        throw new LogicException('An entry is not written on one line of its own.');
    }

    $line = substr($lines[2], 2);

    if (null !== $view->url) {
        if (1 === preg_match('/[\s<>]/u', $view->url) || 1 !== preg_match('#^https?://#', $view->url)) {
            throw new LogicException('An address kept is not an absolute web address without white space or angle brackets.');
        }

        $link = '](<'.$view->url.'>)';
        $end = strpos($line, $link);

        if (!str_starts_with($line, '[') || false === $end) {
            throw new LogicException('An item with an address is not a link to it.');
        }

        $line = substr($line, 1, $end - 1).substr($line, $end + strlen($link));
    }

    if (1 === preg_match('/[\\\\`*_\[\]()<>!&#|~]/', (string) preg_replace('/\\\\./s', '', $line))) {
        throw new LogicException('A label or a note holds a character that starts a construct.');
    }
});
