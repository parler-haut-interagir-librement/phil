<?php

declare(strict_types=1);

namespace Phil\WatchedWords\Tests\Benchmark;

use Phil\WatchedWords\Action;
use Phil\WatchedWords\Evasion;
use Phil\WatchedWords\JsonCodec;
use Phil\WatchedWords\PatternKind;
use Phil\WatchedWords\Scanner;
use Phil\WatchedWords\WatchedWord;
use Phil\WatchedWords\WatchList;

/**
 * The hot paths of a busy forum: a post of a few hundred words and a text of 100 KB, the most a scanner reads by
 * default, scanned against a list of a thousand entries (nine hundred words, eighty phrases and wildcards, twenty
 * regular expressions) with every trick of evasion seen through; 100 KB of letters spelled out; the same list compiled; and a stored list decoded.
 */
final readonly class ScannerBench
{
    private Scanner $scanner;

    private Scanner $spacedLetters;

    private WatchList $list;

    private string $post;

    private string $long;

    private string $letters;

    private string $encoded;

    public function __construct()
    {
        $entries = [];

        for ($i = 0; $i < 900; ++$i) {
            $entries[] = new WatchedWord('w'.$i, 'word'.$this->lettersOf($i), 0 === $i % 3 ? Action::Censor : Action::Flag);
        }

        for ($i = 0; $i < 40; ++$i) {
            $entries[] = new WatchedWord('p'.$i, 'buy '.$this->lettersOf($i).' now', Action::Hold);
            $entries[] = new WatchedWord('s'.$i, '*'.$this->lettersOf($i).'spam*', Action::Tag, 'spam');
        }

        for ($i = 0; $i < 20; ++$i) {
            $entries[] = new WatchedWord('r'.$i, 'code-'.$i.'\d{4}', Action::Hold, null, PatternKind::Regex);
        }

        $this->list = new WatchList($entries, ['wordsmith', 'antispam']);
        $this->scanner = new Scanner($this->list);
        $this->spacedLetters = new Scanner(new WatchList($entries, ['wordsmith', 'antispam'], new Evasion(spacedLetters: true)));
        $sentence = 'The quick brown fox jumps over the lazy dog, then writes wordbaz and $h!7 in a f00rum p0st. ';
        $this->post = str_repeat($sentence, 20);
        $this->long = substr(str_repeat($sentence.'Ünïcödé wörds and ѕрам too! ', 1_000), 0, Scanner::DEFAULT_MAX_BYTES);
        $this->letters = substr(str_repeat('w o r d c b  s.p.a.m ', 5_000), 0, Scanner::DEFAULT_MAX_BYTES);
        $this->encoded = new JsonCodec()->encode($this->list);
    }

    public function benchScanAPost(): int
    {
        return \count($this->scanner->scan($this->post)->hits);
    }

    public function benchScanAndRewriteAPost(): int
    {
        return \strlen($this->scanner->scan($this->post)->rewritten());
    }

    public function benchScan100Kilobytes(): int
    {
        return \count($this->scanner->scan($this->long)->hits);
    }

    public function benchScan100KilobytesOfSpacedLetters(): int
    {
        return \count($this->spacedLetters->scan($this->letters)->hits);
    }

    public function benchCompileAThousandEntries(): int
    {
        return \count(new Scanner($this->list)->list);
    }

    public function benchDecodeAThousandEntries(): int
    {
        return \count(new JsonCodec()->decode($this->encoded));
    }

    private function lettersOf(int $number): string
    {
        $letters = '';

        do {
            $letters .= \chr(97 + $number % 26);
            $number = intdiv($number, 26);
        } while ($number > 0);

        return $letters;
    }
}
