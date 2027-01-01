<?php

declare(strict_types=1);

namespace Phil\DirectoryBundle\Tests\Unit;

use DateTimeImmutable;
use Phil\Contact\ContactCard;
use Phil\Contact\ContactCardArray;
use Phil\Contact\Email;
use Phil\ContentBundle\Domain\Dimension\DimensionKey;
use Phil\ContentBundle\Domain\Dimension\Stage;
use Phil\DirectoryBundle\Domain\Exception\ListingRefused;
use Phil\DirectoryBundle\Domain\Model\Listing;
use Phil\DirectoryBundle\Domain\Model\ListingDimension;
use Phil\DirectoryBundle\Domain\ValueObject\ListingContact;
use Phil\DirectoryBundle\Domain\ValueObject\Words;
use Phil\LocaleDimensions\Version;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(ListingContact::class)]
#[CoversClass(ListingDimension::class)]
final class ListingContactTest extends TestCase
{
    public function testACardIsReservedUnlessSaidOtherwise(): void
    {
        $card = ContactCard::of('Ada', title: 'Presse');
        [$reserved, $public] = ListingContact::list([3 => ['card' => ContactCardArray::from($card)], 7 => ['card' => ContactCardArray::from($card), 'public' => true, 'account' => 'ada']]);

        self::assertEquals(ListingContact::of($card), $reserved);
        self::assertSame(['card' => ContactCardArray::from($card), 'public' => false, 'account' => null], $reserved->toArray());
        self::assertSame(['card' => ContactCardArray::from($card), 'public' => true, 'account' => 'ada'], $public->toArray());
    }

    public function testOnlyThePublicCardsAreShownWithoutTheAccounts(): void
    {
        self::assertSame(
            [['account' => null, 'public' => true, 'card' => ['name' => 'Ada']], ['account' => null, 'public' => true]],
            ListingContact::shown([['public' => true, 'card' => ['name' => 'Ada'], 'account' => 'ada'], ['public' => false], ['account' => 'x'], ['public' => 1], 'x', ['public' => true]]),
        );
    }

    public function testACardIsThatOfAUserByTheirAccountOrTheirAddress(): void
    {
        $contact = ListingContact::of(ContactCard::of(emails: [Email::of('info@example.org'), Email::of('Ada@example.org')]), account: 'ada')->toArray();

        self::assertTrue(ListingContact::isOf($contact, 'ada'));
        self::assertTrue(ListingContact::isOf($contact, 'aDa@example.org'));
        $accented = ['card' => ['emails' => ['ÉMILIE@example.org']]];
        self::assertTrue(ListingContact::isOf($accented, 'émilie@example.org'));
        self::assertTrue(ListingContact::isOf(['card' => ['emails' => ['émilie@example.org']]], 'ÉMILIE@example.org'));
        self::assertFalse(ListingContact::isOf($contact, 'Ada'));
        self::assertFalse(ListingContact::isOf($contact, 'grace@example.org'));

        foreach ([[], ['card' => 'x'], ['card' => ['emails' => 'ada']], ['card' => ['emails' => [3]]]] as $unreadable) {
            self::assertFalse(ListingContact::isOf($unreadable, 'ada'));
        }
    }

    /**
     * @param array<array-key, mixed> $contacts
     */
    #[DataProvider('refused')]
    public function testACardIsRefused(string $message, array $contacts): void
    {
        $this->expectException(ListingRefused::class);
        $this->expectExceptionMessageIsOrContains($message);
        ListingContact::list($contacts);
    }

    /**
     * @return iterable<string, array{string, array<array-key, mixed>}>
     */
    public static function refused(): iterable
    {
        $shape = 'A contact is a card, whether it is public, and maybe an account.';

        yield 'not an array' => [$shape, ['ada']];
        yield 'public as a text' => [$shape, [['card' => ['name' => 'Ada'], 'public' => '1']]];
        yield 'an account that is no text' => [$shape, [['card' => ['name' => 'Ada'], 'account' => 3]]];
        yield 'an empty card' => ['A contact card names a person or a role, or says how to reach them.', [['card' => []]]];
        yield 'no card' => ['The stored contact card cannot be read: it is not an array.', [['public' => true]]];
        yield 'an empty account' => ['A user is named by an identifier of 1 to 255 bytes.', [['card' => ['name' => 'Ada'], 'account' => ' ']]];
        yield 'too many' => ['A listing has 50 contact cards at most.', array_fill(0, 51, ['card' => ['name' => 'Ada']])];
    }

    public function testAListingHasUpToFiftyCards(): void
    {
        self::assertCount(50, ListingContact::list(array_fill(0, 50, ['card' => ['name' => 'Ada']])));
    }

    public function testAVersionForgetsAUser(): void
    {
        $version = new ListingDimension(new Listing(), DimensionKey::unlocalized(Stage::Draft, Version::first()));
        $ada = ['card' => ['name' => 'Ada'], 'account' => 'ada'];
        $grace = ['card' => ['name' => 'Grace'], 'account' => 'grace'];
        $version->setContacts([$ada, $grace]);
        $version->setEditedBy('grace');
        $version->refuse(Words::of('Grace, à revoir.'), new DateTimeImmutable('2027-01-01'));

        self::assertFalse($version->forget('nobody'));
        self::assertTrue($version->forget('ada'));
        self::assertSame([[$grace], 'grace', 'Grace, à revoir.'], [$version->getContacts(), $version->getEditedBy(), $version->refusalReason()]);
        self::assertTrue($version->forget('grace'));
        self::assertSame([[], null, null], [$version->getContacts(), $version->getEditedBy(), $version->refusalReason()]);

        $version->refuse(Words::of('À revoir.'), new DateTimeImmutable('2027-01-01'));
        $version->forgetRefusal();
        self::assertNull($version->refusalReason());

        $version->setEditedBy('ada');
        self::assertTrue($version->forget('ada'));
        self::assertNull($version->getEditedBy());
    }
}
