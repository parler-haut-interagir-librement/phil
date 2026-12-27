<?php

declare(strict_types=1);

namespace Phil\ContentExpiry\Tests\Unit\Internal;

use Phil\ContentExpiry\Exception\InvalidExpiry;
use Phil\ContentExpiry\Internal\Text;
use Phil\ContentExpiry\Tests\Unit\Fixture\World;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

#[CoversClass(Text::class)]
final class TextTest extends TestCase
{
    #[TestWith(['7'])]
    #[TestWith(['0192f3c4-aaaa_b.c:d'])]
    public function testAPersonIsAStableIdentifier(string $actor): void
    {
        self::assertSame($actor, Text::actor($actor));
    }

    public function testAnIdentifierIsAtMost128Characters(): void
    {
        self::assertSame(str_repeat('a', 128), Text::actor(str_repeat('a', 128)));
        self::assertFalse(Text::isActor(str_repeat('a', 129)));
    }

    #[TestWith([''])]
    #[TestWith(['ada@example.org'])]
    #[TestWith(["ada\n"])]
    #[TestWith(["ada\0"])]
    #[TestWith(['ada '])]
    #[TestWith([' ada'])]
    #[TestWith(['-ada'])]
    #[TestWith(['adà'])]
    public function testAnEmailAddressIsNoPerson(string $actor): void
    {
        self::assertFalse(Text::isActor($actor));
        $this->expectExceptionObject(InvalidExpiry::because('A person is a stable identifier of 1 to 128 letters, digits, ".", "_", ":" or "-", never an email address.'));

        Text::actor($actor);
    }

    public function testAnActionIsAName(): void
    {
        self::assertSame('a'.str_repeat('_', 63), Text::action('a'.str_repeat('_', 63)));

        foreach (['', '1a', 'a-b', "a\n", 'xA', '.a', 'a'.str_repeat('_', 64)] as $action) {
            try {
                Text::action($action);
                self::fail('Accepted: '.$action);
            } catch (InvalidExpiry $invalidExpiry) {
                self::assertSame('An action is 1 to 64 lower-case letters, digits or "_", starting with a letter.', $invalidExpiry->getMessage());
            }
        }
    }

    public function testATargetIsPrintableText(): void
    {
        $longest = str_repeat('é', 95).'a';
        self::assertNull(Text::target(null));
        self::assertSame('Années 80', Text::target('Années 80'));
        self::assertSame($longest, Text::target($longest));

        foreach (['', $longest.'a', "a\xFF", "a\nb", "a\n", "\0"] as $target) {
            try {
                Text::target($target);
                self::fail('Accepted: '.$target);
            } catch (InvalidExpiry $invalidExpiry) {
                self::assertSame('A target is 1 to 191 bytes of printable UTF-8.', $invalidExpiry->getMessage());
            }
        }
    }

    /**
     * PostgreSQL refuses a null byte and bytes that are not UTF-8: the reason of a failure would fail in turn.
     */
    public function testAReasonFitsItsColumn(): void
    {
        self::assertSame('Refused: ? !', Text::reason("Ref\0used: \xFF !"));
        self::assertSame(str_repeat('a', 500), Text::reason(str_repeat('a', 501)));
        self::assertSame('a'.str_repeat('é', 249), Text::reason('a'.str_repeat('é', 250)));
    }

    public function testAPublicationIsNamedByItsLanguage(): void
    {
        self::assertSame('page:1@fr_CA', Text::name(World::page('fr_CA')));
    }
}
