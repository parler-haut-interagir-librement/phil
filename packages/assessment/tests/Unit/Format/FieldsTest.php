<?php

declare(strict_types=1);

namespace Phil\Assessment\Tests\Unit\Format;

use Phil\Assessment\Exception\InvalidDocument;
use Phil\Assessment\Format\Fields;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(Fields::class)]
#[CoversClass(InvalidDocument::class)]
final class FieldsTest extends TestCase
{
    public function testAListIsRequiredUnlessSaidOptional(): void
    {
        $fields = Fields::of(['present' => ['a']], 'question');

        self::assertSame([], $fields->list('absent', true));
        self::assertSame([], $fields->strings('absent', true));
        self::assertSame(['a'], $fields->strings('present'));

        foreach ([static fn (): array => $fields->list('absent'), static fn (): array => $fields->strings('absent')] as $read) {
            try {
                $read();
                self::fail('A required list is missing.');
            } catch (InvalidDocument $invalidDocument) {
                self::assertSame('question.absent: must be a list', $invalidDocument->getMessage());
                self::assertSame(0, $invalidDocument->getCode());
            }
        }
    }
}
