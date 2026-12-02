<?php

declare(strict_types=1);

/*
 * The filter reader and the keyword matcher on any JSON: a filter is read or refused with InvalidUserBlock, nothing
 * else; a filter read keeps its bounds, reads back the same through toArray(), and judges any text without an error of
 * the regular expression engine.
 *
 * The input is `{"filter": {...}, "text": "..."}`. Run by `phil-dev fuzz`, which sets PHIL_DEV_AUTOLOAD and gives this
 * file the fuzzer's `$config`.
 */

use Phil\UserBlocks\Content;
use Phil\UserBlocks\Context;
use Phil\UserBlocks\Exception\InvalidUserBlock;
use Phil\UserBlocks\FilterDefinition;
use Phil\UserBlocks\Keyword;
use Phil\UserBlocks\KeywordFilter;

$autoload = getenv('PHIL_DEV_AUTOLOAD');

if (!is_string($autoload)) {
    throw new RuntimeException('PHIL_DEV_AUTOLOAD names the autoloader: run this target through phil-dev fuzz.');
}

require $autoload;

/** @var PhpFuzzer\Config $config */
$config->setTarget(static function (string $input): void {
    try {
        $decoded = json_decode($input, true, 16, \JSON_THROW_ON_ERROR);
    } catch (JsonException) {
        return;
    }

    if (!is_array($decoded) || !is_array($decoded['filter'] ?? null)) {
        return;
    }

    try {
        $definition = FilterDefinition::fromArray($decoded['filter']);
    } catch (InvalidUserBlock) {
        return;
    }

    $keywords = count($definition->keywords);

    if ($keywords < 1 || $keywords > FilterDefinition::MAX_KEYWORDS || [] === $definition->contexts || count($definition->contexts) > count(Context::cases())) {
        throw new LogicException('A filter read breaks the bounds on its keywords or its contexts.');
    }

    foreach ($definition->keywords as $keyword) {
        if ('' === $keyword->text || mb_strlen($keyword->text, 'UTF-8') > Keyword::MAX_LENGTH) {
            throw new LogicException('A filter read holds a keyword out of its bounds.');
        }
    }

    if (FilterDefinition::fromArray($definition->toArray())->toArray() !== $definition->toArray()) {
        throw new LogicException('A filter does not read back the same.');
    }

    $text = is_string($decoded['text'] ?? null) ? $decoded['text'] : '';
    $filter = new KeywordFilter('01JFUZZ', 'fuzz', $definition, new DateTimeImmutable('2026-12-02'));
    $filter->matches(new Content('author', $text)->text);

    if (\PREG_NO_ERROR !== preg_last_error()) {
        throw new LogicException('Matching a filter failed: '.preg_last_error_msg());
    }

    foreach ($definition->keywords as $keyword) {
        if (!$filter->matches($keyword->text)) {
            throw new LogicException('A filter does not match its own keyword.');
        }
    }
});
