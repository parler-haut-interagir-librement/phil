<?php

declare(strict_types=1);

namespace Phil\WikiBundle\Tests\Unit\Application;

use Override;
use Phil\WikiBundle\Application\Contract\WikiPolicyInterface;
use Phil\WikiBundle\Application\WikiAccess;
use Phil\WikiBundle\Domain\Enum\WikiAction;
use Phil\WikiBundle\Domain\Exception\ActionNotAllowed;
use Phil\WikiBundle\Domain\Model\Page;
use Phil\WikiBundle\Infrastructure\Memory\InMemoryWikiRepository;
use Phil\WikiBundle\Tests\Unit\Fixture\AssertsThrown;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(WikiAccess::class)]
final class WikiAccessTest extends TestCase
{
    use AssertsThrown;

    private static function access(bool $allowed): WikiAccess
    {
        return new WikiAccess(new InMemoryWikiRepository(), new readonly class($allowed) implements WikiPolicyInterface {
            public function __construct(private bool $allowed)
            {
            }

            #[Override]
            public function allows(WikiAction $action, ?string $member, string $wiki, ?Page $page = null): bool
            {
                return $this->allowed;
            }
        });
    }

    public function testAnonymousReadingIsLeftToThePolicy(): void
    {
        self::access(true)->allow(WikiAction::Read, null, 'w');
        self::assertThrown(ActionNotAllowed::class, 'The policy refuses "read" on the wiki "w".', static fn () => self::access(false)->allow(WikiAction::Read, null, 'w'));
    }

    public function testNothingButReadingIsAllowedToAnonymous(): void
    {
        foreach ([WikiAction::Create, WikiAction::Edit, WikiAction::Move, WikiAction::Delete, WikiAction::Protect] as $action) {
            self::assertThrown(ActionNotAllowed::class, \sprintf('"%s"', $action->value), static fn () => self::access(true)->allow($action, null, 'w'));
        }
    }

    public function testAMemberIsLeftToThePolicy(): void
    {
        self::access(true)->allow(WikiAction::Edit, 'alice', 'w');
        self::assertThrown(ActionNotAllowed::class, 'The policy refuses "edit" on the wiki "w".', static fn () => self::access(false)->allow(WikiAction::Edit, 'alice', 'w'));
        self::assertThrown(ActionNotAllowed::class, '"read"', static fn () => self::access(false)->allow(WikiAction::Read, 'alice', 'w'));
    }
}
