<?php

declare(strict_types=1);

namespace Phil\FormsBundle\Tests\Unit\Application;

use InvalidArgumentException;
use Phil\FormsBundle\Application\HmacEmailDigester;
use Phil\FormsBundle\Application\SentKeys;
use Phil\FormsBundle\Tests\Unit\Fixtures\Forms;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(SentKeys::class)]
#[CoversClass(HmacEmailDigester::class)]
final class SentKeysTest extends TestCase
{
    public function testAPageAndItsValuesGiveOneKey(): void
    {
        $keys = new SentKeys('secret');
        $form = Forms::registration();
        $key = $keys->of($form, 'token', ['name' => 'Ada']);

        self::assertSame(hash_hmac('sha256', json_encode([$form->id, 'token', ['name' => 'Ada']], \JSON_THROW_ON_ERROR), hash_hkdf('sha256', 'secret', 32, 'phil_forms.sent_key')), $key);
        self::assertNotContains($key, [
            $keys->of(Forms::registration(), 'token', ['name' => 'Ada']),
            $keys->of($form, 'other', ['name' => 'Ada']),
            $keys->of($form, 'token', ['name' => 'Grace']),
            new SentKeys('other')->of($form, 'token', ['name' => 'Ada']),
        ]);
    }

    public function testValuesThatAreNoUtf8HaveAKey(): void
    {
        self::assertSame(64, \strlen(new SentKeys('secret')->of(Forms::registration(), 'token', ['name' => "\xFF"])));
    }

    public function testAnEmptySecretIsRefused(): void
    {
        $this->expectExceptionObject(new InvalidArgumentException('The key of the pages sent cannot be empty.'));

        new SentKeys('');
    }

    public function testThePreviousDigestsAreThoseOfTheReplacedSecretsInOrder(): void
    {
        $digester = new HmacEmailDigester('new', ['old', 'older']);

        self::assertSame(new HmacEmailDigester('new')->digest('ada@example.com'), $digester->digest('ada@example.com'));
        self::assertSame([new HmacEmailDigester('old')->digest('ada@example.com'), new HmacEmailDigester('older')->digest('ada@example.com')], $digester->previous(' Ada@Example.com '));
        self::assertSame([], new HmacEmailDigester('new')->previous('ada@example.com'));

        $this->expectExceptionObject(new InvalidArgumentException('The key of the email digests cannot be empty.'));
        new HmacEmailDigester('new', ['old', '']);
    }
}
