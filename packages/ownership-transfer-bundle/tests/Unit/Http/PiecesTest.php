<?php

declare(strict_types=1);

namespace Phil\OwnershipTransferBundle\Tests\Unit\Http;

use Phil\OwnershipTransfer\Exception\InvalidTransfer;
use Phil\OwnershipTransfer\Exception\NotAllowed;
use Phil\OwnershipTransfer\Exception\NotOwner;
use Phil\OwnershipTransfer\Exception\OfferLimitReached;
use Phil\OwnershipTransfer\Exception\OwnershipTransferExceptionInterface;
use Phil\OwnershipTransfer\Exception\RecipientRefused;
use Phil\OwnershipTransfer\Exception\RoleRefused;
use Phil\OwnershipTransfer\Exception\TransferNotFound;
use Phil\OwnershipTransfer\Exception\TransferNotPending;
use Phil\OwnershipTransfer\Exception\TransferPending;
use Phil\OwnershipTransferBundle\Infrastructure\Http\Access;
use Phil\OwnershipTransferBundle\Infrastructure\Http\Refusal;
use Phil\OwnershipTransferBundle\Infrastructure\Security\TokenMemberDirectory;
use Phil\OwnershipTransferBundle\Tests\Unit\Fixture\RecentSignIn;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Security\Core\Authentication\Token\NullToken;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorage;
use Symfony\Component\Security\Core\Authentication\Token\UsernamePasswordToken;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;
use Symfony\Component\Security\Core\User\InMemoryUser;

#[CoversClass(Refusal::class)]
#[CoversClass(Access::class)]
#[CoversClass(TokenMemberDirectory::class)]
final class PiecesTest extends TestCase
{
    /**
     * @return iterable<string, array{OwnershipTransferExceptionInterface, string, int}>
     */
    public static function exceptions(): iterable
    {
        yield 'pending' => [TransferPending::for('page:p1'), 'refused.pending', 409];
        yield 'offer limit' => [OfferLimitReached::for('bob', 50), 'refused.offer_limit', 409];
        yield 'not pending' => [TransferNotPending::for('01JD5Z0000000000000000000A'), 'refused.not_pending', 409];
        yield 'recipient refused' => [RecipientRefused::for('bob', 'page:p1'), 'refused.recipient', 422];
        yield 'role refused' => [RoleRefused::for('editor', 'page:p1'), 'refused.role', 422];
        yield 'not owner' => [NotOwner::of('bob', 'page:p1'), 'refused.not_allowed', 403];
        yield 'not allowed' => [NotAllowed::for('bob'), 'refused.not_allowed', 403];
        yield 'invalid' => [InvalidTransfer::because('No.'), 'refused.invalid', 422];
        yield 'not found' => [TransferNotFound::for('01JD5Z0000000000000000000A'), 'refused.invalid', 422];
    }

    #[DataProvider('exceptions')]
    public function testEachRefusalOfTheLibraryHasItsMessageAndStatus(OwnershipTransferExceptionInterface $exception, string $message, int $status): void
    {
        $refusal = Refusal::of($exception);

        self::assertSame([$message, $status], [$refusal->message, $refusal->status]);
    }

    public function testTheRefusalsOfThePages(): void
    {
        self::assertSame(['refused.untrusted', 403], [Refusal::untrusted()->message, Refusal::untrusted()->status]);
        self::assertSame(['refused.unknown_recipient', 422], [Refusal::unknownRecipient()->message, Refusal::unknownRecipient()->status]);
        self::assertSame(['refused.to_self', 422], [Refusal::toSelf()->message, Refusal::toSelf()->status]);
        self::assertSame('phil_ownership_transfer', Refusal::DOMAIN);
    }

    public function testTheSudoModeAsksTheAttributeConfigured(): void
    {
        $security = new RecentSignIn(['IS_AUTHENTICATED_VERY_RECENTLY']);
        $access = new Access($security, new TokenMemberDirectory(new TokenStorage()), 'IS_AUTHENTICATED_VERY_RECENTLY');

        $access->confirmIdentity();

        self::assertSame(['IS_AUTHENTICATED_VERY_RECENTLY'], $security->asked);
        self::assertSame(['IS_AUTHENTICATED_RECENTLY', 'IS_AUTHENTICATED_VERY_RECENTLY'], Access::REAUTHENTICATION);

        $security->granted = ['IS_AUTHENTICATED_RECENTLY'];

        try {
            $access->confirmIdentity();
            self::fail('A sign-in recent but not very recent got through.');
        } catch (AccessDeniedException $accessDeniedException) {
            self::assertSame(['IS_AUTHENTICATED_VERY_RECENTLY'], $accessDeniedException->getAttributes());
            self::assertFalse($accessDeniedException->getAccessDecision()?->isGranted);
        }
    }

    public function testTheDefaultSudoModeIsRecently(): void
    {
        $security = new RecentSignIn(['IS_AUTHENTICATED_RECENTLY']);
        new Access($security, new TokenMemberDirectory(new TokenStorage()))->confirmIdentity();

        self::assertSame(['IS_AUTHENTICATED_RECENTLY'], $security->asked);
    }

    public function testTheMemberIsTheIdentifierOfTheSymfonyUser(): void
    {
        $tokens = new TokenStorage();
        $directory = new TokenMemberDirectory($tokens);
        $access = new Access(new RecentSignIn(), $directory);

        self::assertNull($directory->current());

        $tokens->setToken(new NullToken());
        self::assertNull($directory->current());

        $tokens->setToken(new UsernamePasswordToken(new InMemoryUser('ada', null), 'main'));
        self::assertSame('ada', $directory->current());
        self::assertSame('ada', $access->member());
    }

    public function testTheRecipientIsWhatTheOwnerTyped(): void
    {
        $directory = new TokenMemberDirectory(new TokenStorage());

        self::assertSame('bob', $directory->find("  bob\t"));
        self::assertNull($directory->find(' '));
        self::assertNull($directory->find(''));
    }
}
