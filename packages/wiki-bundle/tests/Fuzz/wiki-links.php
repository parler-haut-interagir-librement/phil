<?php

declare(strict_types=1);

/*
 * The reader of the `[[ ]]` links, the runs of inline HTML and the title matcher, on any text: none throws but on a text
 * longer than the longest content; each link read sits where it says, starts with "[[" and ends with "]]", and has a
 * valid slug; no more links than the bound are read; the titles found sit where they say and are found once each.
 *
 * The input is the text itself. Run by `phil-dev fuzz`, which sets PHIL_DEV_AUTOLOAD and gives this file the fuzzer's
 * `$config`.
 */

use Nikic\IncludeInterceptor\Stream;
use Phil\WikiBundle\Application\Linking\HtmlRuns;
use Phil\WikiBundle\Application\Linking\TitleMatcher;
use Phil\WikiBundle\Domain\Exception\InvalidWiki;
use Phil\WikiBundle\Domain\Identifier;
use Phil\WikiBundle\Domain\LinkSyntax;
use Phil\WikiBundle\Domain\Slugs;

$autoload = getenv('PHIL_DEV_AUTOLOAD');

if (!is_string($autoload)) {
    throw new RuntimeException('PHIL_DEV_AUTOLOAD names the autoloader: run this target through phil-dev fuzz.');
}

require $autoload;

// The instrumentation of php-fuzzer cannot rewrite the constant expressions of symfony/string: the slugger and the
// classes it loads are read once without it, then the instrumentation resumes for the code under test.
stream_wrapper_restore('file');
Slugs::of('Économie');
stream_wrapper_unregister('file');
stream_wrapper_register('file', Stream::class);

$matcher = new TitleMatcher(['algebra' => 'Algebra', 'r-d' => 'R&D', 'new-york' => 'New York', 'economie' => 'Économie']);

/** @var PhpFuzzer\Config $config */
$config->setTarget(static function (string $input) use ($matcher): void {
    foreach ([false, true] as $html) {
        try {
            $links = LinkSyntax::find($input, $html);
        } catch (InvalidWiki) {
            if (strlen($input) <= Identifier::MAX_CONTENT_BYTES && mb_check_encoding($input, 'UTF-8')) {
                throw new LogicException('A short UTF-8 text is refused.');
            }

            return;
        }

        if (count($links) > LinkSyntax::MAX_LINKS) {
            throw new LogicException('More links are read than the bound.');
        }

        foreach ($links as $link) {
            $written = substr($input, $link->offset, $link->length);

            if (!str_starts_with($written, '[[') || !str_ends_with($written, ']]')) {
                throw new LogicException('A link does not sit where it says.');
            }

            Identifier::slug($link->slug);
            Identifier::title($link->title);
        }
    }

    foreach (HtmlRuns::of($input, true) as [$offset, $text]) {
        if (substr($input, $offset, strlen($text)) !== $text) {
            throw new LogicException('A run does not sit where it says.');
        }
    }

    $seen = [];

    foreach ($matcher->find($input) as [$offset, $matched, $slug]) {
        if (isset($seen[$slug]) || substr($input, $offset, strlen($matched)) !== $matched) {
            throw new LogicException('A title is found twice, or does not sit where it says.');
        }

        $seen[$slug] = true;
    }
});
