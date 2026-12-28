<?php

declare(strict_types=1);

namespace Phil\ActivitypubBundle\Tests\Unit\Application;

use InvalidArgumentException;
use Phil\ActivitypubBundle\Application\InstancePolicy;
use Phil\ActivitypubBundle\Domain\Exception\InstanceRefused;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(InstancePolicy::class)]
#[CoversClass(InstanceRefused::class)]
final class InstancePolicyTest extends TestCase
{
    public function testEveryServerIsFederatedWithByDefault(): void
    {
        self::assertTrue(new InstancePolicy()->allows('remote.example'));
    }

    public function testABlockedDomainCoversItsSubdomainsOnly(): void
    {
        $policy = new InstancePolicy(['Spam.example', 'other.example']);

        self::assertFalse($policy->allows('spam.example'));
        self::assertFalse($policy->allows('A.SPAM.example:8443'));
        self::assertFalse($policy->allows('other.example'));
        self::assertTrue($policy->allows('notspam.example'));
        self::assertTrue($policy->allows('spam.example.org'));
    }

    public function testAllowedDomainsAreTheOnlyOnes(): void
    {
        $policy = new InstancePolicy(['bad.friend.example'], ['Friend.example', 'pal.example']);

        self::assertTrue($policy->allows('friend.example'));
        self::assertTrue($policy->allows('www.friend.example'));
        self::assertTrue($policy->allows('pal.example'));
        self::assertFalse($policy->allows('bad.friend.example'));
        self::assertFalse($policy->allows('remote.example'));
    }

    public function testARefusedServerIsNamed(): void
    {
        $policy = new InstancePolicy(['spam.example']);
        $policy->check('remote.example');

        $this->expectException(InstanceRefused::class);
        $this->expectExceptionMessageIsOrContains('The server "spam.example" is not federated with.');

        $policy->check('spam.example');
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function domains(): iterable
    {
        yield 'accents' => ['Spämmer.example', 'xn--spmmer-cua.example'];
        yield 'the dot of the root' => ['spam.example.', 'spam.example'];
        yield 'one label' => ['localhost', 'localhost'];
        yield 'dashes and digits' => ['a-1.spam_2.example', 'a-1.spam_2.example'];
    }

    #[DataProvider('domains')]
    public function testADomainIsReadAsTheAddressesWriteIt(string $domain, string $host): void
    {
        self::assertSame($host, InstancePolicy::domain($domain));
        self::assertFalse(new InstancePolicy([$domain])->allows($host));
        self::assertTrue(new InstancePolicy([], [$domain])->allows($host));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function notDomains(): iterable
    {
        foreach (['', '.', 'https://spam.example', 'spam.example/', 'spam.example:8443', '@spam.example', 'bob@spam.example', '*.spam.example', '.spam.example', 'spam..example', 'spam.example..', ' spam.example', "spam.example\n", 'spam.example?a', 'spam.example#a', 'spam%2eexample', 'spam\\example', '[::1]'] as $text) {
            yield '"'.$text.'"' => [$text];
        }
    }

    #[DataProvider('notDomains')]
    public function testWhatIsNoDomainIsRefusedRatherThanIgnored(string $text): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessageIsOrContains('"'.$text.'" is not a domain, such as "spam.example".');

        new InstancePolicy([$text]);
    }

    public function testAnAllowedValueThatIsNoDomainIsRefused(): void
    {
        $this->expectException(InvalidArgumentException::class);

        new InstancePolicy([], ['https://friend.example']);
    }
}
