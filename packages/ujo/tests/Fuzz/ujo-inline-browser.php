<?php

declare(strict_types=1);

/*
 * The output of the inline sanitizer as a browser reads it, on inputs nobody wrote: each profile's output, parsed by
 * the HTML5 parser of PHP (`Dom\HTMLDocument`, the one browsers follow), holds only elements a tool of the profile
 * writes, each attribute one the tool keeps with a value its type keeps unchanged, and the class of the tool. What
 * the sanitizer reads with regular expressions is thus checked against what a browser builds of what it writes:
 * an element, an event handler or a link a browser finds that the sanitizer did not mean to write is a finding.
 *
 * Run by `phil-dev fuzz`, which sets PHIL_DEV_AUTOLOAD and gives this file the fuzzer's `$config`.
 */

use Dom\HTMLDocument;
use Phil\Ujo\Exception\InputTooComplex;
use Phil\Ujo\Html\InlineSanitizer;
use Phil\Ujo\Html\InlineTool;

$autoload = getenv('PHIL_DEV_AUTOLOAD');

if (!is_string($autoload)) {
    throw new RuntimeException('PHIL_DEV_AUTOLOAD names the autoloader: run this target through phil-dev fuzz.');
}

require $autoload;

$sanitizer = new InlineSanitizer(maxBytes: 1024, maxTokens: 64, maxDepth: 16);

/** @var array<string, array<string, list<InlineTool>>> $tools the tools of each profile, by the tag they write */
$tools = [];

foreach (['rich', 'plain', 'mathml', 'raw'] as $profile) {
    $tools[$profile] = [];

    foreach ($sanitizer->profile($profile)->tools as $tool) {
        $tools[$profile][$tool->tag][] = $tool;
    }
}

/*
 * Whether one of the tools writing an element keeps the attribute with this value: the class it writes, or an
 * attribute it names whose type keeps the value as it is.
 *
 * @param list<InlineTool> $candidates
 */
$keeps = (static fn (array $candidates, string $name, string $value): bool => array_any($candidates, static fn ($tool): bool => 'class' === $name ? $tool->class === $value : $value === ($tool->attributes[$name] ?? null)?->clean($value)));

/** @var PhpFuzzer\Config $config */
$config->setTarget(static function (string $input) use ($sanitizer, $tools, $keeps): void {
    if (strlen($input) > 1024) {
        return;
    }

    foreach ($tools as $profile => $byTag) {
        try {
            $clean = $sanitizer->sanitize($input, $profile);
        } catch (InputTooComplex) {
            return;
        }

        $document = HTMLDocument::createFromString('<!DOCTYPE html><html><head></head><body>'.$clean.'</body></html>', \LIBXML_NOERROR);

        foreach ($document->body?->querySelectorAll('*') ?? [] as $element) {
            $tag = $element->localName;

            if (!isset($byTag[$tag])) {
                throw new LogicException(sprintf('A browser finds <%s> in the output of the %s profile: %s', $tag, $profile, $clean));
            }

            foreach ($element->attributes as $attribute) {
                if (!$keeps($byTag[$tag], $attribute->name, $attribute->value)) {
                    throw new LogicException(sprintf('A browser finds %s="%s" on <%s> in the output of the %s profile: %s', $attribute->name, $attribute->value, $tag, $profile, $clean));
                }
            }
        }
    }
});
$config->setMaxLen(2048);
