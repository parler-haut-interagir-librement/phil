<?php

declare(strict_types=1);

namespace Phil\TradeInBundle\Infrastructure\Storage;

use DateTimeImmutable;
use DateTimeZone;
use JsonException;
use Phil\Money\Currency;
use Phil\Money\Exception\MoneyException;
use Phil\Money\Money;
use Phil\TradeInBundle\Domain\Condition;
use Phil\TradeInBundle\Domain\Exception\InvalidTradeIn;
use Phil\TradeInBundle\Domain\Model\TradeIn;
use Phil\TradeInBundle\Domain\PayoutMethod;
use Phil\TradeInBundle\Domain\TradeInStatus;
use Phil\TradeInBundle\Domain\ValueObject\SellerIdentity;
use Phil\TradeInBundle\Domain\ValueObject\TradeInLine;

/**
 * A trade-in as one JSON document, the way the stores keep it: amounts in minor units, moments in UTC to the
 * microsecond, never a float.
 *
 * A document is read strictly: a key missing, a value of the wrong type or a trade-in its own rules refuse throws
 * InvalidTradeIn, and nothing else.
 */
final class TradeInDocument
{
    /** UTC to the microsecond: sorts as it reads, in the document and in the columns. */
    public const string MOMENT = 'Y-m-d H:i:s.u';

    private function __construct()
    {
    }

    public static function moment(DateTimeImmutable $at): string
    {
        return $at->setTimezone(new DateTimeZone('UTC'))->format(self::MOMENT);
    }

    public static function encode(TradeIn $tradeIn): string
    {
        $seller = $tradeIn->seller();

        return json_encode([
            'holder' => $tradeIn->holder,
            'currency' => $tradeIn->currency->code,
            'status' => $tradeIn->status()->value,
            'lines' => array_map(static fn (TradeInLine $line): array => [
                'sku' => $line->sku,
                'description' => $line->description,
                'declared' => $line->declaredCondition->value,
                'quantity' => $line->quantity,
                'quoted_unit' => $line->quotedUnitCash->minorUnits,
                'inspected' => $line->inspectedCondition?->value,
                'accepted' => $line->accepted,
                'unit' => $line->unitCash?->minorUnits,
            ], $tradeIn->lines()),
            'quoted_at' => self::moment($tradeIn->quotedAt),
            'valid_until' => self::moment($tradeIn->validUntil),
            'inspected_at' => self::optionalMoment($tradeIn->inspectedAt()),
            'payout' => $tradeIn->payout()?->value,
            'paid' => $tradeIn->paid()?->minorUnits,
            'seller' => $seller instanceof SellerIdentity ? [
                'name' => $seller->name,
                'document_kind' => $seller->documentKind,
                'document_number' => $seller->documentNumber,
                'checked_by' => $seller->checkedBy,
                'checked_at' => self::moment($seller->checkedAt),
            ] : null,
            'decline_reason' => $tradeIn->declineReason(),
            'closed_at' => self::optionalMoment($tradeIn->closedAt()),
        ], \JSON_THROW_ON_ERROR | \JSON_UNESCAPED_SLASHES | \JSON_UNESCAPED_UNICODE);
    }

    public static function decode(string $id, string $document): TradeIn
    {
        try {
            // A trade-in nests four levels deep, a line's fields inside its list: no deeper input is read.
            $data = json_decode($document, true, 4, \JSON_THROW_ON_ERROR);
        } catch (JsonException $jsonException) {
            throw InvalidTradeIn::because('A stored trade-in is not JSON: '.$jsonException->getMessage());
        }

        try {
            return self::tradeIn($id, new Fields($data, 'trade-in'));
        } catch (MoneyException $moneyException) {
            throw InvalidTradeIn::because($moneyException->getMessage());
        }
    }

    private static function tradeIn(string $id, Fields $data): TradeIn
    {
        $currency = Currency::of($data->string('currency'));
        $paid = $data->optionalInt('paid');
        $payout = $data->optionalString('payout');
        $seller = $data->optionalFields('seller');

        return TradeIn::restore(
            $id,
            $data->string('holder'),
            $currency,
            TradeInStatus::tryFrom($data->string('status')) ?? throw InvalidTradeIn::because('A stored trade-in has an unknown status.'),
            array_map(static fn (Fields $line): TradeInLine => self::line($line, $currency), $data->list('lines')),
            self::at($data->string('quoted_at')),
            self::at($data->string('valid_until')),
            self::optionalAt($data->optionalString('inspected_at')),
            null === $payout ? null : PayoutMethod::tryFrom($payout) ?? throw InvalidTradeIn::because('A stored trade-in has an unknown payout.'),
            null === $paid ? null : Money::of($paid, $currency),
            $seller instanceof Fields ? SellerIdentity::of(
                $seller->string('name'),
                $seller->string('document_kind'),
                $seller->string('document_number'),
                $seller->string('checked_by'),
                self::at($seller->string('checked_at')),
            ) : null,
            $data->optionalString('decline_reason'),
            self::optionalAt($data->optionalString('closed_at')),
        );
    }

    private static function line(Fields $line, Currency $currency): TradeInLine
    {
        $inspected = $line->optionalString('inspected');
        $unit = $line->optionalInt('unit');

        return TradeInLine::restore(
            $line->string('sku'),
            $line->string('description'),
            self::condition($line->string('declared')),
            $line->int('quantity'),
            Money::of($line->int('quoted_unit'), $currency),
            null === $inspected ? null : self::condition($inspected),
            $line->optionalInt('accepted'),
            null === $unit ? null : Money::of($unit, $currency),
        );
    }

    private static function condition(string $condition): Condition
    {
        return Condition::tryFrom($condition) ?? throw InvalidTradeIn::because(\sprintf('"%s" is not a condition.', $condition));
    }

    private static function optionalMoment(?DateTimeImmutable $at): ?string
    {
        return $at instanceof DateTimeImmutable ? self::moment($at) : null;
    }

    private static function optionalAt(?string $moment): ?DateTimeImmutable
    {
        return null === $moment ? null : self::at($moment);
    }

    private static function at(string $moment): DateTimeImmutable
    {
        $at = DateTimeImmutable::createFromFormat(self::MOMENT, $moment, new DateTimeZone('UTC'));

        if (false === $at || $at->format(self::MOMENT) !== $moment) {
            throw InvalidTradeIn::because(\sprintf('"%s" is not a moment.', $moment));
        }

        return $at;
    }
}
