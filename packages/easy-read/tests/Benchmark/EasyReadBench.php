<?php

declare(strict_types=1);

namespace Phil\EasyRead\Tests\Benchmark;

use Phil\Bench\Attribute\Groups;
use Phil\EasyRead\Checker;
use Phil\EasyRead\Level;

/**
 * What a writer waits for at each save: a long page checked by every default rule, in plain language and in easy read.
 * The page holds two hundred paragraphs of three sentences, 12 000 words, each paragraph with something to find, so
 * that easy read reaches the bound of a thousand findings.
 */
#[Groups('easy-read')]
final readonly class EasyReadBench
{
    private Checker $checker;

    private string $page;

    public function __construct()
    {
        $this->checker = new Checker();
        $this->page = implode("\n\n", array_fill(0, 200, "La demande est traitée par le ministère dans un délai de trente jours ouvrables suivant la réception de l'ensemble des documents justificatifs exigés par la réglementation applicable. "
            .'La CNESST vous écrit; vous recevez une lettre à votre adresse dans deux semaines. '
            .'Lisez-la avec attention et gardez-la avec vos papiers importants, puis répondez avant la date indiquée sur la première page.'));
    }

    public function benchPlainLanguage(): void
    {
        $this->checker->check($this->page, Level::PlainLanguage, 'fr');
    }

    public function benchEasyRead(): void
    {
        $this->checker->check($this->page, Level::EasyRead, 'fr');
    }
}
