<?php

declare(strict_types=1);

namespace Phil\EasyRead\Rule;

use Override;
use Phil\EasyRead\Contract\RuleInterface;
use Phil\EasyRead\Document;
use Phil\EasyRead\Finding;
use Phil\EasyRead\Level;

/**
 * Paragraphs longer than the limit, in sentences or lines: 6 in plain language, 5 in easy read by default. A short
 * paragraph holds one topic, and a reader finds their place again.
 */
final readonly class ParagraphLength implements RuleInterface
{
    public const string ID = 'paragraph-length';

    private Limits $limits;

    public function __construct(?Limits $limits = null)
    {
        $this->limits = $limits ?? new Limits(6, 5);
    }

    #[Override]
    public function id(): string
    {
        return self::ID;
    }

    #[Override]
    public function check(Document $document, Level $level, string $language): iterable
    {
        $limit = $this->limits->at($level);

        foreach ($document->paragraphs as $p => $sentences) {
            $count = \count($sentences);

            if ($count > $limit) {
                yield new Finding(self::ID, $p + 1, 0, $sentences[0]->text, $count, $limit);
            }
        }
    }
}
