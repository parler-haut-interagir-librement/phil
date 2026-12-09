<?php

declare(strict_types=1);

namespace Phil\CommerceStoredValueBundle\Tests\Unit\Application;

use ArrayObject;
use DateTimeImmutable;
use Override;
use Phil\CommerceStoredValueBundle\Application\Contract\GiftCardCodeSender;
use Phil\CommerceStoredValueBundle\Application\GiftCardCodes;
use Phil\CommerceStoredValueBundle\Application\GiftCardIssuance;
use Phil\CommerceStoredValueBundle\Application\GiftCardRecipient;
use Phil\CommerceStoredValueBundle\Application\IssuedGiftCard;
use Phil\CommerceStoredValueBundle\Domain\Model\Instrument;
use Phil\CommerceStoredValueBundle\Domain\ValueObject\GiftCardCode;
use Phil\DddBundle\Domain\Exception\InvalidValue;
use Phil\Money\Currency;
use Phil\Money\Money;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

#[CoversClass(GiftCardCodes::class)]
#[CoversClass(GiftCardRecipient::class)]
final class GiftCardCodesTest extends TestCase
{
    /** @var ArrayObject<int, array{string, string, string}> code, email, locale of each card sent */
    private ArrayObject $sent;

    private GiftCardCodes $codes;

    protected function setUp(): void
    {
        $this->sent = new ArrayObject();
        $this->codes = new GiftCardCodes(new readonly class($this->sent) implements GiftCardCodeSender {
            /** @param ArrayObject<int, array{string, string, string}> $sent */
            public function __construct(private ArrayObject $sent)
            {
            }

            #[Override]
            public function send(IssuedGiftCard $card, GiftCardRecipient $recipient, string $locale): void
            {
                $this->sent->append([$card->code->toString(), $recipient->email, $locale]);
            }
        });
    }

    public function testEachCardIssuedNowIsSentOnItsOwn(): void
    {
        $first = $this->issued('AAAA-BBBB-CCCC-DDDD');
        $second = $this->issued('EEEE-FFFF-GGGG-HHHH');

        self::assertSame(2, $this->codes->send(new GiftCardIssuance([$first, $second], [$first->card, $second->card]), GiftCardRecipient::buyer('ada@example.com'), 'fr_CA'));
        self::assertSame(1, $this->codes->send($first, GiftCardRecipient::giftee('grace@example.com')));
        self::assertSame(0, $this->codes->send(new GiftCardIssuance([], [$first->card]), GiftCardRecipient::buyer('ada@example.com')));
        self::assertSame([
            ['AAAA-BBBB-CCCC-DDDD', 'ada@example.com', 'fr_CA'],
            ['EEEE-FFFF-GGGG-HHHH', 'ada@example.com', 'fr_CA'],
            ['AAAA-BBBB-CCCC-DDDD', 'grace@example.com', 'en'],
        ], $this->sent->getArrayCopy());
    }

    public function testTheBuyerAndTheGifteeAreToldApart(): void
    {
        $buyer = GiftCardRecipient::buyer('ada@example.com', 'Ada');
        $giftee = GiftCardRecipient::giftee('grace@example.com', 'Grace', 'Ada', "Happy birthday!\r\nSee you soon.\t:)");

        self::assertSame(['ada@example.com', 'Ada', true, null, null], [$buyer->email, $buyer->name, $buyer->isBuyer, $buyer->from, $buyer->message]);
        self::assertSame(['grace@example.com', 'Grace', false, 'Ada', "Happy birthday!\r\nSee you soon.\t:)"], [$giftee->email, $giftee->name, $giftee->isBuyer, $giftee->from, $giftee->message]);
        self::assertNull(GiftCardRecipient::giftee('grace@example.com')->name);
        self::assertSame(str_repeat('é', 255), GiftCardRecipient::buyer('a@b', str_repeat('é', 255))->name);
        self::assertSame(str_repeat('é', 1_000), GiftCardRecipient::giftee('a@b', null, null, str_repeat('é', 1_000))->message);
        self::assertSame(str_repeat('a', 252).'@b', GiftCardRecipient::buyer(str_repeat('a', 252).'@b')->email);

        // Œ and € hold bytes 0x80 to 0x9F, control characters only when read as bytes rather than as UTF-8.
        $accented = GiftCardRecipient::giftee('œuvre@exemple.ca', 'Chloé Œuvre', 'Zoë €', "Œuf €\nÀ bientôt");
        self::assertSame(['œuvre@exemple.ca', 'Chloé Œuvre', 'Zoë €', "Œuf €\nÀ bientôt"], [$accented->email, $accented->name, $accented->from, $accented->message]);
    }

    #[TestWith(['ada.example.com'])]
    #[TestWith(['ada@@example.com'])]
    #[TestWith(['ada@'])]
    #[TestWith(['@example.com'])]
    #[TestWith(['ada smith@example.com'])]
    #[TestWith(["ada@example.com\r\nBcc: eve@example.com"])]
    #[TestWith(['x ada@example.com'])]
    #[TestWith(["ada@example.com\n"])]
    public function testOnlyAnEmailAddressReceivesACode(string $email): void
    {
        $this->expectException(InvalidValue::class);
        $this->expectExceptionMessageIsOrContains('The code of a gift card is sent to an email address.');

        GiftCardRecipient::buyer($email);
    }

    public function testAnAddressLongerThanAnyIsRefused(): void
    {
        $this->expectException(InvalidValue::class);

        GiftCardRecipient::buyer(str_repeat('a', 253).'@b');
    }

    #[TestWith([''])]
    #[TestWith(['  '])]
    #[TestWith(["Ada\nBcc: eve@example.com"])]
    #[TestWith(["Ada\t"])]
    public function testANameIsOnOneLine(string $name): void
    {
        foreach ([static fn (): GiftCardRecipient => GiftCardRecipient::buyer('a@b', $name), static fn (): GiftCardRecipient => GiftCardRecipient::giftee('a@b', $name), static fn (): GiftCardRecipient => GiftCardRecipient::giftee('a@b', null, $name)] as $recipient) {
            try {
                $recipient();
                self::fail('The name was accepted.');
            } catch (InvalidValue $invalidValue) {
                self::assertSame('A name on a gift card is 1 to 255 characters, on one line.', $invalidValue->getMessage());
            }
        }
    }

    public function testANameLongerThanAnyIsRefused(): void
    {
        $this->expectException(InvalidValue::class);

        GiftCardRecipient::giftee('a@b', null, str_repeat('é', 256));
    }

    #[TestWith([''])]
    #[TestWith([" \n "])]
    #[TestWith(["Hello\0"])]
    #[TestWith(["Hello\x1B[31m"])]
    public function testAMessageIsText(string $message): void
    {
        $this->expectException(InvalidValue::class);
        $this->expectExceptionMessageIsOrContains('A message with a gift card is 1 to 1000 characters.');

        GiftCardRecipient::giftee('a@b', null, null, $message);
    }

    public function testAMessageLongerThanAnyIsRefused(): void
    {
        $this->expectException(InvalidValue::class);

        GiftCardRecipient::giftee('a@b', null, null, str_repeat('é', 1_001));
    }

    private function issued(string $code): IssuedGiftCard
    {
        $giftCardCode = GiftCardCode::fromString($code);
        [$card] = Instrument::giftCard($giftCardCode, Money::of(5_000, Currency::of('CAD')), new DateTimeImmutable('2026-12-09 10:00 UTC'));

        return new IssuedGiftCard($card, $giftCardCode);
    }
}
