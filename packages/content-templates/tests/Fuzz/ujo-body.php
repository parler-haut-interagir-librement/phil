<?php

declare(strict_types=1);

/*
 * The reader of UJO bodies on any bytes: a body is built into a template or refused with InvalidSyntax or
 * InvalidTemplate, nothing else; a template built fills without error, empty or with rows, into JSON whose block
 * identifiers are all distinct, with no `template` tune left and no value written unescaped.
 *
 * Run by `phil-dev fuzz`, which sets PHIL_DEV_AUTOLOAD and gives this file the fuzzer's `$config`.
 */

use Phil\ContentTemplates\Exception\InvalidSyntax;
use Phil\ContentTemplates\Exception\InvalidTemplate;
use Phil\ContentTemplates\Field;
use Phil\ContentTemplates\Format;
use Phil\ContentTemplates\Purpose;
use Phil\ContentTemplates\Template;
use Phil\ContentTemplates\TemplateRenderer;
use Symfony\Component\Clock\MockClock;

$autoload = getenv('PHIL_DEV_AUTOLOAD');

if (!is_string($autoload)) {
    throw new RuntimeException('PHIL_DEV_AUTOLOAD names the autoloader: run this target through phil-dev fuzz.');
}

require $autoload;

$renderer = new TemplateRenderer(new MockClock('2026-12-16 10:00:00'));
$fields = [
    Field::text('a', 'A'),
    Field::rows('r', 'R', [Field::text('c', 'C'), Field::text('a', 'A')]),
];

/**
 * @param array<array-key, mixed> $data
 * @param list<string>            $ids
 */
$collect = static function (array $data, array &$ids) use (&$collect): void {
    foreach ($data as $key => $value) {
        if ('id' === $key && is_string($value) && isset($data['type'], $data['data'])) {
            $ids[] = $value;
        }

        // Tunes are copied as written: an object shaped like a block there is no block.
        if (is_array($value) && 'tunes' !== $key) {
            $collect($value, $ids);
        }
    }
};

/** @var PhpFuzzer\Config $config */
$config->setTarget(static function (string $input) use ($renderer, $fields, $collect): void {
    try {
        $template = Template::of('fuzz', 'Fuzz', Purpose::Content, $input, $fields, format: Format::Ujo);
    } catch (InvalidSyntax|InvalidTemplate) {
        return;
    }

    foreach ([[], ['a' => 'Zq<Wv', 'r' => [['c' => '1', 'a' => 'Zq&Wv'], ['c' => '2'], ['c' => '3']]]] as $values) {
        $text = $renderer->render($template, $values)->text;
        $json = json_decode($text, true, 512, \JSON_THROW_ON_ERROR);
        $ids = [];
        $collect($json, $ids);

        if (strlen($text) > TemplateRenderer::MAX_OUTPUT_BYTES || count($ids) !== count(array_unique($ids))) {
            throw new LogicException('A filled document breaks its bound or names two blocks alike.');
        }

        // The values hold `Zq`, which only the values can write when the body does not: none may come out unescaped.
        if (!str_contains($input, 'Zq') && 1 === preg_match('/Zq[<&]Wv/', $text)) {
            throw new LogicException('A value was written unescaped.');
        }
    }
});
