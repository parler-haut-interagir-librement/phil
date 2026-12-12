<?php

declare(strict_types=1);

/*
 * Any bytes sent as a page: refused with InvalidLandingPage alone, or read into a page that writes back as it reads,
 * and renders into HTML without a <script>, an event attribute or a script address.
 *
 * Run by `phil-dev fuzz`, which sets PHIL_DEV_AUTOLOAD and gives this file the fuzzer's `$config`.
 */
use Phil\LandingPages\Exception\InvalidLandingPage;
use Phil\LandingPages\LandingPageJson;
use Phil\LandingPages\Limits;
use Phil\LandingPages\Rendering\FormEmbedder;
use Phil\LandingPages\Rendering\LandingPageRenderer;

$autoload = getenv('PHIL_DEV_AUTOLOAD');

if (!is_string($autoload)) {
    throw new RuntimeException('PHIL_DEV_AUTOLOAD names the autoloader: run this target through phil-dev fuzz.');
}

require $autoload;

$json = new LandingPageJson(new Limits(maxSections: 10, maxItems: 10, maxTextBytes: 500, maxDocumentBytes: 8_192));
$renderer = new LandingPageRenderer(new class implements FormEmbedder {
    public function embed(string $form): string
    {
        return '';
    }
});

/** @var PhpFuzzer\Config $config */
$config->setTarget(static function (string $input) use ($json, $renderer): void {
    try {
        $page = $json->decode($input);
    } catch (InvalidLandingPage) {
        return;
    }

    $written = $json->encode($page);

    if ($json->encode($json->decode($written)) !== $written) {
        throw new LogicException('A page does not write back as it reads.');
    }

    $html = $renderer->render($page);

    // Every attribute value is quoted and escaped: an event attribute would stand outside the quotes.
    if (1 === preg_match('/<script|<[a-z0-9]+(?:\s+[a-z-]+(?:="[^"]*")?)*\s+on[a-z]+=|(?:href|src)="[a-z]*script:/i', $html->body.$html->head)) {
        throw new LogicException('A page renders a script.');
    }
});
