<?php

declare(strict_types=1);

/*
 * The reading of a source page, on pages nobody wrote: whether it links to the target and what its h-entry says, never
 * another exception than UnreadablePage for a page too costly to read, an excerpt of 500 characters at most and an author's name of 100, both valid UTF-8 without control
 * characters, a parent that is neither the target nor the page, and a mention read back as it was written. The first
 * line of the input picks the media type, the rest is the body.
 *
 * Run by `phil-dev fuzz`, which sets PHIL_DEV_AUTOLOAD and gives this file the fuzzer's `$config`.
 */

use Phil\Url\Url;
use Phil\WebmentionBundle\Application\Source\Addresses;
use Phil\WebmentionBundle\Application\Source\SourcePage;
use Phil\WebmentionBundle\Domain\Exception\UnreadablePage;
use Phil\WebmentionBundle\Domain\Mention;
use Phil\WebmentionBundle\Domain\MentionKind;
use Phil\WebmentionBundle\Domain\ValueObject\Author;

$autoload = getenv('PHIL_DEV_AUTOLOAD');

if (!is_string($autoload)) {
    throw new RuntimeException('PHIL_DEV_AUTOLOAD names the autoloader: run this target through phil-dev fuzz.');
}

require $autoload;

$page = Url::fromString('https://source.example/notes/1');
$target = Url::fromString('https://example.com/post');
$received = Mention::received(str_repeat('a', 32), $page, $target, new DateTimeImmutable('2026-12-05T10:00:00Z'));

/** @var PhpFuzzer\Config $config */
$config->setTarget(static function (string $input) use ($page, $target, $received): void {
    [$type, $body] = explode("\n", $input, 2) + ['', ''];

    try {
        $source = SourcePage::of(['h' => 'text/html', 'x' => 'application/xhtml+xml', 't' => 'text/plain'][$type] ?? null, $body, $page);
    } catch (UnreadablePage) {
        return;
    }

    $source->linksTo($target);

    $facts = $source->facts($target);
    $mention = $received->verified($facts->kind, $facts->author, $facts->content, $facts->published, false, new DateTimeImmutable('2026-12-05T11:00:00Z'), $facts->replyTo);

    if ($facts->replyTo instanceof Url && in_array(Addresses::withoutFragment($facts->replyTo), [Addresses::withoutFragment($page), Addresses::withoutFragment($target)], true)) {
        throw new LogicException(sprintf('The parent "%s" is the page or the target.', $facts->replyTo->toString()));
    }

    if (Mention::fromArray($mention->toArray())->toArray() !== $mention->toArray()) {
        throw new LogicException('The mention is not read back as it was written.');
    }

    foreach ([[$mention->content, Mention::MAX_CONTENT], [(string) $facts->author?->name, Author::MAX_NAME]] as [$text, $max]) {
        if (mb_strlen($text, 'UTF-8') > $max || !mb_check_encoding($text, 'UTF-8') || 1 === preg_match('/[\p{Cc}\p{Cf}]/u', $text)) {
            throw new LogicException(sprintf('The text "%s" is not safe to keep.', $text));
        }
    }

    if (!$facts->kind instanceof MentionKind) {
        throw new LogicException('No kind.');
    }
});
