<?php

declare(strict_types=1);

namespace Phil\Url\Tests\Benchmark;

use Phil\Bench\Attribute\Revs;
use Phil\Url\PublicSuffixList;
use Phil\Url\Url;

/**
 * The Public Suffix List read by each process that needs it — under PHP-FPM, by each request —, then asked about two
 * hosts. The list is made here, of the size and the shape of Mozilla's: some 10 000 rules, one in twenty of them
 * international, with comments and empty lines.
 */
final readonly class PublicSuffixListBench
{
    private string $text;

    private PublicSuffixList $list;

    private Url $first;

    private Url $second;

    public function __construct()
    {
        $lines = ['// ===BEGIN ICANN DOMAINS===', 'com', 'co.uk', '*.ck', '!www.ck'];

        for ($rule = 0; $rule < 10_000; ++$rule) {
            $lines[] = match (true) {
                0 === $rule % 20 => 'préfecture'.$rule.'.example',
                0 === $rule % 7 => '// registry '.$rule."\n\nregistry".$rule,
                default => 'city'.$rule.'.region'.($rule % 47).'.example',
            };
        }

        $this->text = implode("\n", $lines);
        $this->list = PublicSuffixList::fromString($this->text);
        $this->first = Url::fromString('https://shop.example.co.uk/');
        $this->second = Url::fromString('https://www.example.co.uk/');
    }

    #[Revs(2)]
    public function benchFromString(): void
    {
        PublicSuffixList::fromString($this->text);
    }

    #[Revs(500)]
    public function benchSameSite(): void
    {
        $this->list->sameSite($this->first, $this->second);
    }
}
