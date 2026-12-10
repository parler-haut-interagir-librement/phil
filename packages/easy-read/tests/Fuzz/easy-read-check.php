<?php

declare(strict_types=1);

/*
 * The checker on any text, at both levels, in French and in English, the passive voice added to the default rules: it gives a report or refuses the text with
 * InvalidVersion, whatever the bytes; a report keeps at most Report::MAX_FINDINGS findings, each from a rule of the
 * checker and placed in a paragraph and a sentence of the text.
 *
 * Run by `phil-dev fuzz`, which sets PHIL_DEV_AUTOLOAD and gives this file the fuzzer's `$config`.
 */

use Phil\EasyRead\Checker;
use Phil\EasyRead\Exception\InvalidVersion;
use Phil\EasyRead\Level;
use Phil\EasyRead\Report;
use Phil\EasyRead\Rule\Capitals;
use Phil\EasyRead\Rule\LongWords;
use Phil\EasyRead\Rule\NumbersAsWords;
use Phil\EasyRead\Rule\ParagraphLength;
use Phil\EasyRead\Rule\PassiveVoice;
use Phil\EasyRead\Rule\SentenceLength;
use Phil\EasyRead\Rule\SpecialCharacters;

$autoload = getenv('PHIL_DEV_AUTOLOAD');

if (!is_string($autoload)) {
    throw new RuntimeException('PHIL_DEV_AUTOLOAD names the autoloader: run this target through phil-dev fuzz.');
}

require $autoload;

$checker = new Checker([new SentenceLength(), new ParagraphLength(), new LongWords(), new PassiveVoice(), new Capitals(), new NumbersAsWords(), new SpecialCharacters()]);
$rules = $checker->ruleIds();

/** @var PhpFuzzer\Config $config */
$config->setTarget(static function (string $input) use ($checker, $rules): void {
    foreach ([Level::PlainLanguage, Level::EasyRead] as $level) {
        foreach (['fr', 'en'] as $locale) {
            try {
                $report = $checker->check($input, $level, $locale);
            } catch (InvalidVersion) {
                return;
            }

            if (count($report->findings) > Report::MAX_FINDINGS || $report->paragraphs > $report->sentences) {
                throw new LogicException('A report went past its bounds.');
            }

            foreach ($report->findings as $finding) {
                if (!in_array($finding->rule, $rules, true) || $finding->paragraph < 1 || $finding->paragraph > $report->paragraphs || $finding->sentence < 0 || mb_strlen($finding->excerpt) > 80) {
                    throw new LogicException('A finding is out of its place.');
                }
            }
        }
    }
});
