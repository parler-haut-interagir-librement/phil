<?php

declare(strict_types=1);

/*
 * The reading, the linking and the spelling check on HTML nobody wrote: whatever they read, they never throw, every run
 * of text lies where its offset says, the linker only ever adds marks — removing them gives the text back — and every
 * proposal points at the text it found.
 *
 * Run by `phil-dev fuzz`, which sets PHIL_DEV_AUTOLOAD and gives this file the fuzzer's `$config`.
 */

use Phil\GlossaryBundle\Application\Matching\HtmlText;
use Phil\GlossaryBundle\Application\Matching\TermMatcher;
use Phil\GlossaryBundle\Application\Rendering\GlossaryLinker;
use Phil\GlossaryBundle\Application\Terminology\SpellingCheck;
use Phil\GlossaryBundle\Domain\ValueObject\GlossaryEntry;
use Phil\GlossaryBundle\Domain\ValueObject\GlossaryScope;
use Phil\GlossaryBundle\Infrastructure\Routing\NoTermUrls;

$autoload = getenv('PHIL_DEV_AUTOLOAD');

if (!is_string($autoload)) {
    throw new RuntimeException('PHIL_DEV_AUTOLOAD names the autoloader: run this target through phil-dev fuzz.');
}

require $autoload;

// The slugs are given: the fuzzer's instrumentation cannot load the slugger of symf/string.
$entries = [
    GlossaryEntry::create('isbn', 'ISBN', 'An identifier.', ['ISBNs']),
    GlossaryEntry::create('isbn-13', 'ISBN-13', 'Thirteen digits.'),
    GlossaryEntry::create('banq', 'BAnQ', 'A library.', discouraged: ['BANQ'], caseSensitive: true),
    GlossaryEntry::create('r-d', 'R&D', 'Research.'),
    GlossaryEntry::create('open-access', 'open access', 'Free.'),
    GlossaryEntry::create('la', 'l’a', 'A word.'),
    GlossaryEntry::create('ecole', 'École d’été', 'A school.', discouraged: ['Ecole d’été']),
    GlossaryEntry::create('net', '.NET', 'A platform.'),
];
$linking = TermMatcher::linking($entries);
$correcting = TermMatcher::correcting($entries);
$linker = new GlossaryLinker(new NoTermUrls(), firstOnly: false);
$check = new SpellingCheck();
$scope = GlossaryScope::of('default', 'en');

/** @var PhpFuzzer\Config $config */
$config->setTarget(static function (string $input) use ($linking, $correcting, $linker, $check, $scope): void {
    foreach (HtmlText::runs($input, ['code' => true]) as [$offset, $text]) {
        if (substr($input, $offset, strlen($text)) !== $text) {
            throw new LogicException(sprintf('No run at offset %d.', $offset));
        }
    }

    $linked = $linker->link($input, $linking, $scope);
    $unmarked = preg_replace('~<(?:span|abbr) class="glossary-term" data-glossary-term="[a-z0-9-]+"(?: title="[^"]*")?>(.*?)</(?:span|abbr)>~s', '$1', $linked);

    if ($unmarked !== $input && mb_check_encoding($input, 'UTF-8') && !str_contains($input, 'glossary-term')) {
        throw new LogicException('The linker changed more than its marks.');
    }

    $suggestions = $check->suggest($input, $correcting);

    foreach ($suggestions as $suggestion) {
        if (substr($input, $suggestion->offset, $suggestion->length()) !== $suggestion->found) {
            throw new LogicException(sprintf('No "%s" at offset %d.', $suggestion->found, $suggestion->offset));
        }
    }

    $check->apply($input, $suggestions);
});
$config->setMaxLen(4096);
