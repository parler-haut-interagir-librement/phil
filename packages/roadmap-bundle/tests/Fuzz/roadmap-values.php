<?php

declare(strict_types=1);

/*
 * The values an editor types into the roadmap, read strictly: any input is kept or refused with InvalidRoadmapItem
 * alone, never with another error. A title or a release kept is one line of its bounds; a text kept has no control
 * character but line breaks and tabs; the address of release notes kept is an HTTPS URL of 2,048 characters at most,
 * read back the same.
 *
 * Run by `phil-dev fuzz`, which sets PHIL_DEV_AUTOLOAD and gives this file the fuzzer's `$config`.
 */
use Phil\RoadmapBundle\Domain\Exception\InvalidRoadmapItem;
use Phil\RoadmapBundle\Domain\Identifier;

$autoload = getenv('PHIL_DEV_AUTOLOAD');

if (!is_string($autoload)) {
    throw new RuntimeException('PHIL_DEV_AUTOLOAD names the autoloader: run this target through phil-dev fuzz.');
}

require $autoload;

/** @var PhpFuzzer\Config $config */
$config->setTarget(static function (string $input): void {
    $checks = [
        'title' => static function (string $value): void {
            $title = Identifier::title($value);

            if (mb_strlen($title) < Identifier::MIN_TITLE_LENGTH || mb_strlen($title) > Identifier::MAX_TITLE_LENGTH || 1 === preg_match('/\p{C}/u', $title)) {
                throw new LogicException('A title kept breaks its bounds.');
            }
        },
        'release' => static function (string $value): void {
            $release = Identifier::release($value);

            if ('' === $release || mb_strlen($release) > Identifier::MAX_RELEASE_LENGTH || 1 === preg_match('/\p{C}/u', $release)) {
                throw new LogicException('A release kept breaks its bounds.');
            }
        },
        'text' => static function (string $value): void {
            $text = Identifier::text($value, 'A text');

            if (mb_strlen($text) > Identifier::MAX_TEXT_LENGTH || 1 === preg_match('/[^\P{C}\n\t]/u', $text)) {
                throw new LogicException('A text kept holds a control character or breaks its bound.');
            }
        },
        'url' => static function (string $value): void {
            $url = Identifier::url($value);

            if (!str_starts_with($url, 'https://') || strlen($url) > Identifier::MAX_URL_LENGTH || Identifier::url($url) !== $url) {
                throw new LogicException('An address kept is not a canonical HTTPS URL within its bound.');
            }
        },
        'board' => static function (string $value): void {
            Identifier::board($value);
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
        } catch (InvalidRoadmapItem) {
        }
    }
});
$config->setMaxLen(4096);
