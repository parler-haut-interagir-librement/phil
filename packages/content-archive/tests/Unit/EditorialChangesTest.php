<?php

declare(strict_types=1);

namespace Phil\ContentArchive\Tests\Unit;

use Phil\ContentArchive\ChangeKind;
use Phil\ContentArchive\ContentModel;
use Phil\ContentArchive\ContentModels;
use Phil\ContentArchive\EditorialChanges;
use Phil\ContentArchive\FieldChange;
use Phil\ContentArchive\Internal\Canonical;
use Phil\ContentArchive\Tests\Unit\Fixture\Samples;
use Phil\Ujo\Normalizer;
use Phil\Ujo\Ujo;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(EditorialChanges::class)]
#[CoversClass(FieldChange::class)]
#[CoversClass(Canonical::class)]
final class EditorialChangesTest extends TestCase
{
    /**
     * @param array<string, mixed> $before
     * @param array<string, mixed> $after
     */
    #[DataProvider('sameTexts')]
    public function testWhatNobodySeesChangeIsNoChange(array $before, array $after): void
    {
        $changes = $this->changes();

        self::assertSame([], $changes->between('page', $before, $after));
        self::assertSame($changes->fingerprint('page', $before), $changes->fingerprint('page', $after));
    }

    /**
     * @return iterable<string, array{array<string, mixed>, array<string, mixed>}>
     */
    public static function sameTexts(): iterable
    {
        $body = static fn (mixed $body): array => ['body' => $body];
        $note = static fn (string $id): array => ['id' => 'n'.$id, 'type' => 'note', 'data' => ['title' => 'T', 'blocks' => [Samples::paragraph('x', 'i'.$id)]]];

        yield 'nothing' => [[], []];
        yield 'a counter' => [['views' => 1], ['views' => 2]];
        yield 'a counter that appears' => [[], ['views' => 2]];
        yield 'null and absent' => [['a' => null], []];
        yield 'the order of the fields' => [['a' => 1, 'b' => 2], ['b' => 2, 'a' => 1]];
        yield 'the order of the keys' => [['a' => ['x' => 1, 'y' => ['p' => 1, 'q' => 2]]], ['a' => ['y' => ['q' => 2, 'p' => 1], 'x' => 1]]];
        yield 'a whole number' => [['a' => 1.0], ['a' => 1]];
        yield 'time, version and identifiers' => [$body(['time' => 1, 'version' => '1', 'blocks' => [Samples::paragraph('x', 'a')]]), $body(['time' => 2, 'version' => '2', 'blocks' => [Samples::paragraph('x', 'b')]])];
        yield 'the identifiers of nested blocks' => [$body(['blocks' => [$note('1')]]), $body(['blocks' => [$note('2')]])];
        yield 'a document as JSON' => [$body(Samples::document('x')), $body(json_encode(Samples::document('x'), \JSON_THROW_ON_ERROR))];
        yield 'a document without block and none' => [$body(['blocks' => []]), []];
        yield 'an empty text and none' => [$body(''), $body(null)];
        yield 'the same unreadable body' => [$body('{'), $body('{')];
    }

    /**
     * @param array<string, mixed> $before
     * @param array<string, mixed> $after
     * @param list<FieldChange>    $expected
     */
    #[DataProvider('otherTexts')]
    public function testWhatAReaderSeesChange(array $before, array $after, array $expected): void
    {
        $changes = $this->changes();

        self::assertEquals($expected, $changes->between('page', $before, $after));
        self::assertNotSame($changes->fingerprint('page', $before), $changes->fingerprint('page', $after));
    }

    /**
     * @return iterable<string, array{array<string, mixed>, array<string, mixed>, list<FieldChange>}>
     */
    public static function otherTexts(): iterable
    {
        [$one, $two] = [Samples::document('un'), Samples::document('deux')];

        yield 'a field added, one removed, one changed' => [['a' => 1, 'b' => 2, 'c' => 3], ['c' => 4, 'd' => 5, 'a' => 1], [
            new FieldChange('c', ChangeKind::Changed, 3, 4),
            new FieldChange('d', ChangeKind::Added, null, 5),
            new FieldChange('b', ChangeKind::Removed, 2, null),
        ]];
        yield 'the body' => [['body' => $one], ['body' => $two], [new FieldChange('body', ChangeKind::Changed, $one, $two, true)]];
        yield 'a number as a text' => [['a' => 1], ['a' => '1'], [new FieldChange('a', ChangeKind::Changed, 1, '1')]];
        yield 'the order of a list' => [['a' => [1, 2]], ['a' => [2, 1]], [new FieldChange('a', ChangeKind::Changed, [1, 2], [2, 1])]];
        yield 'an identifier outside a block' => [['a' => ['id' => 'x', 'type' => 'y']], ['a' => ['id' => 'z', 'type' => 'y']], [new FieldChange('a', ChangeKind::Changed, ['id' => 'x', 'type' => 'y'], ['id' => 'z', 'type' => 'y'])]];
        yield 'an unreadable body' => [['body' => '{'], ['body' => '{{'], [new FieldChange('body', ChangeKind::Changed, '{', '{{', true)]];
    }

    public function testTheIdentifierOfAFootnoteIsRead(): void
    {
        $note = static fn (string $id): array => ['body' => ['blocks' => [['id' => 'b', 'type' => 'footnote', 'data' => ['id' => $id, 'text' => 'x']]]]];

        self::assertCount(1, $this->changes()->between('page', $note('un'), $note('deux')));
    }

    public function testAFingerprintOfSomeFields(): void
    {
        $changes = $this->changes();

        self::assertSame($changes->fingerprint('page', ['a' => 1, 'b' => 2], ['a']), $changes->fingerprint('page', ['a' => 1, 'b' => 3], ['a', 'views', 'absent']));
        self::assertNotSame($changes->fingerprint('page', ['a' => 1]), $changes->fingerprint('page', ['b' => 1]));
        self::assertSame(hash('sha256', '{"a":"\"\u00e9\/\"","b":"1"}'), $changes->fingerprint('page', ['b' => 1, 'a' => 'é/']));
    }

    public function testATextThatIsNotUtf8IsCompared(): void
    {
        self::assertCount(1, $this->changes()->between('page', ['a' => "\xFF"], ['a' => 'x']));
    }

    private function changes(): EditorialChanges
    {
        return new EditorialChanges(new ContentModels(new ContentModel('page', bookkeeping: ['views'])));
    }

    public function testTheUjoOfAnApplication(): void
    {
        $changes = new EditorialChanges(new ContentModels(), new Ujo(new Normalizer(maxBlocks: 1)));
        $body = static fn (string $id): array => ['body' => ['blocks' => [Samples::paragraph('x', $id), Samples::paragraph('y', 'z')]]];

        // A document it refuses is compared as it is written, identifiers included.
        self::assertCount(1, $changes->between('page', $body('a'), $body('b')));
        self::assertSame([], $this->changes()->between('page', $body('a'), $body('b')));
    }
}
