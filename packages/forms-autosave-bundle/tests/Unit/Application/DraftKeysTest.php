<?php

declare(strict_types=1);

namespace Phil\FormsAutosaveBundle\Tests\Unit\Application;

use Phil\FormsAutosaveBundle\Application\DraftKeys;
use Phil\FormsAutosaveBundle\Domain\ValueObject\DraftKey;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(DraftKeys::class)]
final class DraftKeysTest extends TestCase
{
    public function testAKeyIsThirtyTwoUrlSafeCharactersOfAKeyedHash(): void
    {
        $keys = new DraftKeys('secret');
        $expected = substr(sodium_bin2base64(hash_hmac('sha256', '["key","App\\\\Form#post","42","ada"]', hash_hkdf('sha256', 'secret', 32, 'phil_forms_autosave.draft_key'), true), \SODIUM_BASE64_VARIANT_URLSAFE_NO_PADDING), 0, 32);

        self::assertSame($expected, $keys->key('App\Form#post', '42', 'ada')->value);
        self::assertMatchesRegularExpression('/^[A-Za-z0-9_-]{32}$/D', $keys->key('f', null, null)->value);
    }

    public function testEachPartChangesTheKey(): void
    {
        $keys = new DraftKeys('secret');
        $all = [
            $keys->key('form', '1', 'ada')->value,
            $keys->key('other', '1', 'ada')->value,
            $keys->key('form', '2', 'ada')->value,
            $keys->key('form', null, 'ada')->value,
            $keys->key('form', '', 'ada')->value,
            $keys->key('form', '1', 'bob')->value,
            $keys->key('form', '1', null)->value,
            new DraftKeys('other secret')->key('form', '1', 'ada')->value,
        ];

        self::assertSame($all, array_values(array_unique($all)));
        self::assertSame($all[0], $keys->key('form', '1', 'ada')->value);
    }

    public function testAnOwnerIsAKeyedHashOfSixtyFourHexadecimalDigits(): void
    {
        $keys = new DraftKeys('secret');

        self::assertSame(hash_hmac('sha256', '["owner","ada"]', hash_hkdf('sha256', 'secret', 32, 'phil_forms_autosave.draft_key')), $keys->owner('ada'));
        self::assertNotSame($keys->owner('ada'), $keys->owner('bob'));
        self::assertNotSame($keys->owner('ada'), new DraftKeys('other')->owner('ada'));
    }

    public function testTheNamesUnderTheReplacedSecretsAreStillGiven(): void
    {
        $keys = new DraftKeys('new', ['between', 'secret']);
        $before = new DraftKeys('secret');
        $between = new DraftKeys('between');

        self::assertSame([$between->key('form', '1', 'ada')->value, $before->key('form', '1', 'ada')->value], array_map(static fn (DraftKey $key): string => $key->value, $keys->previousKeys('form', '1', 'ada')));
        self::assertSame([$keys->owner('ada'), $between->owner('ada'), $before->owner('ada')], $keys->owners('ada'));
        self::assertSame(new DraftKeys('new')->owner('ada'), $keys->owner('ada'));
        self::assertSame([[], [$before->owner('ada')]], [$before->previousKeys('form', '1', 'ada'), $before->owners('ada')]);
        self::assertSame(3, DraftKeys::MAX_PREVIOUS);
    }
}
