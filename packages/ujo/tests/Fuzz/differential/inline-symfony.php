<?php

declare(strict_types=1);

/*
 * The trial of question 109, family F8: InlineSanitizer and symfony/html-sanitizer on the same inputs, nobody wrote,
 * for the `rich` and `raw` profiles. Symfony is configured as close to each profile as its configuration allows: the
 * same elements and attribute names, unknown elements unwrapped (`HtmlSanitizerAction::Block`), the elements of
 * `InlineSanitizer::DROPPED` dropped with their content, the link and media schemes of `SafeUrl`.
 *
 * Both outputs are read again by the HTML5 parser of PHP, as a browser reads them, and compared: the text a reader
 * sees, then the elements and attributes. Each output is also checked for what a browser would run: an element that
 * is not allowed, an event handler, a style, or a link whose scheme is not allowed. The counts and the first examples
 * of each kind of divergence are printed; nothing is changed. The first divergences of each kind are reduced, piece
 * by piece, to the shortest input that still diverges, and the reduced inputs counted: they name the causes.
 *
 *     php packages/ujo/tests/Fuzz/differential/inline-symfony.php [runs] [seed]
 *
 * Run from the root of the monorepo, whose autoloader holds both libraries.
 */

use Dom\HTMLDocument;
use Phil\Ujo\Exception\InputTooComplex;
use Phil\Ujo\Html\InlineSanitizer;
use Phil\Ujo\Html\SafeUrl;
use Random\Engine\Mt19937;
use Random\Randomizer;
use Symfony\Component\HtmlSanitizer\HtmlSanitizer;
use Symfony\Component\HtmlSanitizer\HtmlSanitizerAction;
use Symfony\Component\HtmlSanitizer\HtmlSanitizerConfig;

require dirname(__DIR__, 5).'/vendor/autoload.php';

$runs = (int) ($argv[1] ?? 100_000);
$random = new Randomizer(new Mt19937((int) ($argv[2] ?? 109)));

$ujo = new InlineSanitizer(maxBytes: 4096, maxTokens: 1000, maxDepth: 64);

/** @var array<string, array{HtmlSanitizer, array<string, true>}> $symfony each profile's sanitizer and the tags it writes */
$symfony = [];

foreach (['rich', 'raw'] as $profile) {
    $config = new HtmlSanitizerConfig()
        ->defaultAction(HtmlSanitizerAction::Block)
        ->allowLinkSchemes(SafeUrl::LINK)
        ->allowMediaSchemes(SafeUrl::MEDIA)
        ->allowRelativeLinks()
        ->allowRelativeMedias()
        ->withMaxInputLength(4096);
    $attributes = [];

    foreach ($ujo->profile($profile)->tools as $tool) {
        $attributes[$tool->tag] = [...$attributes[$tool->tag] ?? [], ...array_keys($tool->attributes), ...(null === $tool->class ? [] : ['class'])];
    }

    foreach ($attributes as $tag => $names) {
        $config = $config->allowElement($tag, array_values(array_unique($names)));
    }

    foreach (InlineSanitizer::DROPPED as $tag) {
        if (!isset($attributes[$tag])) {
            $config = $config->dropElement($tag);
        }
    }

    $symfony[$profile] = [new HtmlSanitizer($config), array_fill_keys(array_keys($attributes), true)];
}

/** The pieces the inputs are built of: allowed, dropped and unknown elements, odd attributes, comments, entities. */
$pieces = [
    '<b>', '</b>', '<i>', '</i>', '<strong>', '<em>', '<a href="https://e.x/">', '<a href=/rel>', '<a href="javascript:alert(1)">',
    '<a href="java&#x09;script:x">', '<a data-mention="user:42">', '</a>', '<br>', '<br/>', '</br>', '<span lang="fr">', '<span class="text-color" data-color="red">',
    '</span>', '<code>', '</code>', '<mark>', '<ruby>', '<rt>', '<rp>', '</ruby>', '<math>', '<mi>', '</mi>', '<mtext>', '</math>',
    '<mglyph>', '<malignmark>', '<annotation-xml encoding="text/html">', '<svg>', '</svg>', '<foreignObject>', '<style>', '</style>',
    '<script>', '</script>', '<noscript>', '</noscript>', '<textarea>', '</textarea>', '<title>', '<template>', '</template>',
    '<xmp>', '</xmp>', '<plaintext>', '<iframe>', '<select>', '<option>', '<table>', '<td>', '<tr>', '</table>', '<p>', '</p>',
    '<div>', '<img src="/a.png" alt="a">', '<img src=x onerror=alert(1)>', '<img src="data:image/png;base64,AA">', '<h1>', '<li>',
    '<!-- c -->', '<!--', '-->', '--!>', '<!-->', '<![CDATA[x]]>', '<!doctype html>', '<?php ?>', '</ a>', '<a/b>', '<b/>',
    '<b title=">">', "<b title='>'>", '<b title=x>y>', '<b <i>', '<b', '>', '<', '"', "'", '=', '`', '&amp;', '&lt;', '&gt;',
    '&quot;', '&#0;', '&#x3c;', '&nbsp;', '&notin;', '&amp', '&', "\0", "\r\n", "\t", ' ', 'text', 'é', '漢', 'x y',
    '<B>', '<SCRIPT>', '<sCrIpT>', '<b onclick="x">', '<a href="https://e.x/" target="_blank" rel="noopener">', '<abbr title="t">',
    '<sup data-footnote="n1">', '<span data-hspace="2em">', '<bdo dir="rtl">', '<del>', '<s>', '<u>', '<details>', '<summary>',
];

/**
 * The tree a browser builds of a fragment, as the text it shows and a list of its elements with their attributes.
 *
 * @return array{string, list<string>, list<string>} the text, the elements, and what a browser would run
 */
$read = static function (string $html, array $allowed): array {
    $document = HTMLDocument::createFromString('<!DOCTYPE html><html><head></head><body>'.$html.'</body></html>', \LIBXML_NOERROR);
    $elements = [];
    $unsafe = [];

    foreach ($document->body?->querySelectorAll('*') ?? [] as $element) {
        $tag = $element->localName;
        $names = [];

        if (!isset($allowed[$tag])) {
            $unsafe[] = '<'.$tag.'>';
        }

        foreach ($element->attributes as $attribute) {
            $names[] = $attribute->name.'='.$attribute->value;

            if (str_starts_with($attribute->name, 'on') || 'style' === $attribute->name) {
                $unsafe[] = $tag.'['.$attribute->name.']';
            }

            if (in_array($attribute->name, ['href', 'src'], true) && !SafeUrl::isSafe($attribute->value, 'href' === $attribute->name ? SafeUrl::LINK : SafeUrl::MEDIA)) {
                $unsafe[] = $tag.'['.$attribute->name.'='.$attribute->value.']';
            }
        }

        sort($names);
        $elements[] = $tag.'('.implode(' ', $names).')';
    }

    return [preg_replace('/\s+/u', ' ', trim($document->body->textContent ?? '')) ?? '', $elements, $unsafe];
};

/*
 * What kind of divergence an input shows for a profile: null when both outputs read the same.
 */
$compare = static function (string $input, string $profile) use ($ujo, $symfony, $read): ?string {
    [$sanitizer, $allowed] = $symfony[$profile];

    try {
        $u = $ujo->sanitize($input, $profile);
    } catch (InputTooComplex) {
        return null;
    }

    [$textU, $elementsU, $unsafeU] = $read($u, $allowed);
    [$textS, $elementsS, $unsafeS] = $read($sanitizer->sanitize($input), $allowed);

    return match (true) {
        [] !== $unsafeU => 'ujo unsafe '.$unsafeU[0],
        [] !== $unsafeS => 'symfony unsafe '.$unsafeS[0],
        $textU !== $textS => 'text differs',
        $elementsU !== $elementsS => 'same text, elements differ',
        default => null,
    };
};

/*
 * The input reduced, one piece at a time, while it still shows the same kind of divergence.
 *
 * @param list<string> $kept
 */
$reduce = static function (array $kept, string $profile, string $kind) use ($compare): string {
    do {
        $shorter = false;

        foreach (array_keys($kept) as $at) {
            $without = $kept;
            unset($without[$at]);

            if ($kind === $compare(implode('', $without), $profile)) {
                $kept = $without;
                $shorter = true;
            }
        }
    } while ($shorter);

    return implode('', $kept);
};

$counts = [];
$examples = [];
$causes = [];
$note = static function (string $kind, array $used, string $profile, string $u, string $s) use (&$counts, &$examples, &$causes, $reduce): void {
    $counts[$kind] = ($counts[$kind] ?? 0) + 1;
    $input = implode('', $used);

    if (count($examples[$kind] ?? []) < 4) {
        $examples[$kind][] = ['input' => $input, 'ujo' => $u, 'symfony' => $s];
    }

    if ($counts[$kind] <= 1000) {
        $reduced = $reduce($used, $profile, substr($kind, strlen($profile) + 2));
        $causes[$kind][$reduced] = ($causes[$kind][$reduced] ?? 0) + 1;
    }
};

$started = hrtime(true);
$timeUjo = 0;
$timeSymfony = 0;

for ($run = 0; $run < $runs; ++$run) {
    $used = [];

    for ($n = $random->getInt(1, 24); $n > 0; --$n) {
        $used[] = $pieces[$random->getInt(0, count($pieces) - 1)];
    }

    $input = implode('', $used);

    foreach ($symfony as $profile => [$sanitizer, $allowed]) {
        try {
            $t = hrtime(true);
            $u = $ujo->sanitize($input, $profile);
            $timeUjo += hrtime(true) - $t;
        } catch (InputTooComplex) {
            continue;
        }

        $t = hrtime(true);
        $s = $sanitizer->sanitize($input);
        $timeSymfony += hrtime(true) - $t;
        [$textU, $elementsU, $unsafeU] = $read($u, $allowed);
        [$textS, $elementsS, $unsafeS] = $read($s, $allowed);

        $counts[$profile.' runs'] = ($counts[$profile.' runs'] ?? 0) + 1;

        if ([] !== $unsafeU) {
            $note($profile.': ujo unsafe '.$unsafeU[0], $used, $profile, $u, $s);
        }

        if ([] !== $unsafeS) {
            $note($profile.': symfony unsafe '.$unsafeS[0], $used, $profile, $u, $s);
        }

        if ($textU !== $textS) {
            $note($profile.': text differs', $used, $profile, $u, $s);
        } elseif ($elementsU !== $elementsS) {
            $note($profile.': same text, elements differ', $used, $profile, $u, $s);
        } else {
            $counts[$profile.' same'] = ($counts[$profile.' same'] ?? 0) + 1;
        }
    }
}

ksort($counts);
printf("%d inputs in %.1f s; sanitizing: ujo %.2f s, symfony %.2f s\n\n", $runs, (hrtime(true) - $started) / 1e9, $timeUjo / 1e9, $timeSymfony / 1e9);

foreach ($counts as $kind => $count) {
    printf("%-60s %8d\n", $kind, $count);
}

foreach ($causes as $kind => $reduced) {
    arsort($reduced);
    printf("\n%s, the first %d reduced, by cause:\n", $kind, array_sum($reduced));

    foreach (array_slice($reduced, 0, 25, true) as $cause => $count) {
        printf("%6d  %s\n", $count, json_encode($cause, \JSON_UNESCAPED_UNICODE | \JSON_UNESCAPED_SLASHES | \JSON_INVALID_UTF8_SUBSTITUTE));
    }
}

echo "\n", json_encode($examples, \JSON_PRETTY_PRINT | \JSON_UNESCAPED_UNICODE | \JSON_UNESCAPED_SLASHES | \JSON_INVALID_UTF8_SUBSTITUTE), "\n";
