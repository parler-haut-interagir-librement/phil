<?php

declare(strict_types=1);

/*
 * The values a manager or a candidate types into an election, read strictly: any input is kept or refused with
 * InvalidElection alone, never with another error. A title, a name or a question kept is one line of its bounds; a
 * text kept has no control character but line breaks and tabs; a questionnaire kept, read from the input split by
 * lines, holds at most 10 distinct questions; answers kept, read the same way, name only the questions there are.
 *
 * Run by `phil-dev fuzz`, which sets PHIL_DEV_AUTOLOAD and gives this file the fuzzer's `$config`.
 */
use Phil\ElectionsBundle\Domain\Exception\InvalidElection;
use Phil\ElectionsBundle\Domain\Identifier;
use Phil\ElectionsBundle\Domain\Model\Candidacy;

$autoload = getenv('PHIL_DEV_AUTOLOAD');

if (!is_string($autoload)) {
    throw new RuntimeException('PHIL_DEV_AUTOLOAD names the autoloader: run this target through phil-dev fuzz.');
}

require $autoload;

/** @var PhpFuzzer\Config $config */
$config->setTarget(static function (string $input): void {
    $line = static function (string $kept, int $min, int $max, string $what): void {
        if (mb_strlen($kept) < $min || mb_strlen($kept) > $max || 1 === preg_match('/\p{C}/u', $kept) || trim($kept) !== $kept) {
            throw new LogicException($what.' kept breaks its bounds.');
        }
    };
    $checks = [
        'title' => static function (string $value) use ($line): void {
            $line(Identifier::title($value), Identifier::MIN_TITLE_LENGTH, Identifier::MAX_TITLE_LENGTH, 'A title');
        },
        'name' => static function (string $value) use ($line): void {
            $line(Identifier::name($value), 1, Identifier::MAX_NAME_LENGTH, 'A name');
        },
        'text' => static function (string $value): void {
            $text = Identifier::text($value, 'A text');

            if ('' === $text || mb_strlen($text) > Identifier::MAX_TEXT_LENGTH || 1 === preg_match('/[^\P{C}\n\t]/u', $text)) {
                throw new LogicException('A text kept holds a control character or breaks its bound.');
            }
        },
        'questions' => static function (string $value) use ($line): void {
            $questions = Identifier::questions(explode("\n", $value));

            if (count($questions) > Identifier::MAX_QUESTIONS || count(array_unique($questions)) !== count($questions)) {
                throw new LogicException('A questionnaire kept holds too many questions, or one twice.');
            }

            foreach ($questions as $question) {
                $line($question, Identifier::MIN_QUESTION_LENGTH, Identifier::MAX_QUESTION_LENGTH, 'A question');
            }
        },
        'answers' => static function (string $value): void {
            $candidacy = new Candidacy('01JDRZ0000000000000000000A', '01JDRZ0000000000000000000B', 'member-1', 'Ann', null, new DateTimeImmutable('2026-12-04 10:00:00 UTC'));
            $candidacy->answer(explode("\n", $value), 3, new DateTimeImmutable('2026-12-04 10:00:00 UTC'));

            foreach ($candidacy->answers() as $position => $answer) {
                if ($position < 0 || $position > 2 || '' === $answer) {
                    throw new LogicException('An answer kept names no question, or is blank.');
                }
            }
        },
        'scope' => static function (string $value): void {
            Identifier::scope($value);
        },
        'member' => static function (string $value): void {
            if (str_contains(Identifier::member($value), '@')) {
                throw new LogicException('A member kept is an email address.');
            }
        },
    ];

    foreach ($checks as $check) {
        try {
            $check($input);
        } catch (InvalidElection) {
        }
    }
});
$config->setMaxLen(4096);
