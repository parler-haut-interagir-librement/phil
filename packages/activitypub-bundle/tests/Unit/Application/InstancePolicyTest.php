<?php

declare(strict_types=1);

namespace Phil\ActivitypubBundle\Tests\Unit\Application;

use Phil\ActivitypubBundle\Application\InstancePolicy;
use Phil\ActivitypubBundle\Domain\Exception\InstanceRefused;
use PHPUnit\Framework\Attributes\CoversClass;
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
}
