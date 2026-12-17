<?php

declare(strict_types=1);

/*
 * The parser of the bodies on any bytes: a body is built into a template or refused with InvalidSyntax or
 * InvalidTemplate, nothing else; a template built fills without error, empty or with a value in each field, and its
 * text stays within 1 MiB.
 *
 * Run by `phil-dev fuzz`, which sets PHIL_DEV_AUTOLOAD and gives this file the fuzzer's `$config`.
 */

use Phil\ContentTemplates\Context;
use Phil\ContentTemplates\Exception\InvalidSyntax;
use Phil\ContentTemplates\Exception\InvalidTemplate;
use Phil\ContentTemplates\Field;
use Phil\ContentTemplates\Purpose;
use Phil\ContentTemplates\Template;
use Phil\ContentTemplates\TemplateRenderer;
use Symfony\Component\Clock\MockClock;

$autoload = getenv('PHIL_DEV_AUTOLOAD');

if (!is_string($autoload)) {
    throw new RuntimeException('PHIL_DEV_AUTOLOAD names the autoloader: run this target through phil-dev fuzz.');
}

require $autoload;

$renderer = new TemplateRenderer(new MockClock('2026-12-04 10:00:00'));
$fields = [
    Field::text('a', 'A'),
    Field::text('b', 'B'),
    Field::rows('r', 'R', [Field::text('c', 'C'), Field::text('a', 'A')]),
];

/** @var PhpFuzzer\Config $config */
$config->setTarget(static function (string $input) use ($renderer, $fields): void {
    try {
        $template = Template::of('fuzz', 'Fuzz', Purpose::Content, $input, $fields);
    } catch (InvalidSyntax|InvalidTemplate) {
        return;
    }

    $empty = $renderer->render($template)->text;
    $full = $renderer->render($template, ['a' => 'Zq*Wv', 'b' => 'Zq<Wv', 'r' => [['c' => '1', 'a' => 'Zq[Wv'], ['c' => '2']]], Context::of(['author.name' => 'Zq`Wv']))->text;

    if (strlen($empty) > TemplateRenderer::MAX_OUTPUT_BYTES || strlen($full) > TemplateRenderer::MAX_OUTPUT_BYTES) {
        throw new LogicException('A filled text breaks its bound.');
    }

    // The values hold `Zq`, which only the values can write when the body does not: none may come out unescaped.
    if (!str_contains($input, 'Zq') && 1 === preg_match('/Zq[*<\[`]Wv/', $full)) {
        throw new LogicException('A value was written unescaped.');
    }
});
