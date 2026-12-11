<?php

declare(strict_types=1);

namespace Phil\ExpenseSplit\Format;

use Closure;
use Phil\ExpenseSplit\Dispute;
use Phil\ExpenseSplit\Exception\InvalidGroup;
use Phil\ExpenseSplit\ExchangeRate;
use Phil\ExpenseSplit\Expense;
use Phil\ExpenseSplit\Group;
use Phil\ExpenseSplit\Internal\Reader;
use Phil\ExpenseSplit\Member;
use Phil\ExpenseSplit\Settlement;
use Phil\ExpenseSplit\Split;
use Phil\ExpenseSplit\SplitMethod;
use Phil\Money\Currency;
use Phil\Money\Money;

/**
 * The stored form of a group, for a JSON column or an export its members download. Amounts are decimals in their
 * currency, days are written YYYY-MM-DD and moments in UTC to the second; an optional part that is absent is not
 * written.
 */
final class GroupJson
{
    public static function encode(Group $group): string
    {
        return Reader::write(self::toArray($group));
    }

    /**
     * @throws InvalidGroup when the text is not JSON, is too large, or does not hold a valid group
     */
    public static function decode(string $json): Group
    {
        return self::fromArray(Reader::json($json));
    }

    /**
     * @return array<string, mixed>
     */
    public static function toArray(Group $group): array
    {
        return [
            'id' => $group->id,
            'name' => $group->name,
            'currency' => $group->currency->code,
            'members' => array_map(static fn (Member $member): array => ['id' => $member->id, 'name' => $member->name], $group->members),
            'expenses' => array_map(self::writeExpense(...), $group->expenses),
            'settlements' => array_map(static fn (Settlement $settlement): array => [
                'id' => $settlement->id,
                'from' => $settlement->fromId,
                'to' => $settlement->toId,
                'amount' => $settlement->amount->toDecimal(),
                'at' => Reader::writeMoment($settlement->at),
                ...(null === $settlement->note ? [] : ['note' => $settlement->note]),
            ], $group->settlements),
        ];
    }

    /**
     * @throws InvalidGroup when the data does not hold a valid group
     */
    public static function fromArray(mixed $data): Group
    {
        $group = Reader::object($data, '', ['id', 'name', 'currency', 'members', 'expenses', 'settlements']);
        $currency = Reader::currency($group['currency'], 'currency');
        $members = [];

        foreach (Reader::list($group['members'], 'members') as $index => $member) {
            $path = 'members['.$index.']';
            $member = Reader::object($member, $path, ['id', 'name']);
            $members[] = Reader::build($path, static fn (): Member => Member::of(
                Reader::string($member['id'], $path.'.id'),
                Reader::string($member['name'], $path.'.name'),
            ));
        }

        $expenses = [];

        foreach (Reader::list($group['expenses'], 'expenses') as $index => $expense) {
            $expenses[] = self::readExpense($expense, $currency, 'expenses['.$index.']');
        }

        $settlements = [];

        foreach (Reader::list($group['settlements'], 'settlements') as $index => $settlement) {
            $path = 'settlements['.$index.']';
            $settlement = Reader::object($settlement, $path, ['id', 'from', 'to', 'amount', 'at'], ['note']);
            $note = $settlement['note'] ?? null;
            $settlements[] = Reader::build($path, static fn (): Settlement => Settlement::of(
                Reader::string($settlement['id'], $path.'.id'),
                Reader::string($settlement['from'], $path.'.from'),
                Reader::string($settlement['to'], $path.'.to'),
                Reader::money($settlement['amount'], $currency, $path.'.amount'),
                Reader::moment($settlement['at'], $path.'.at'),
                null === $note ? null : Reader::string($note, $path.'.note'),
            ));
        }

        return Reader::build('', static fn (): Group => Group::of(
            Reader::string($group['id'], 'id'),
            Reader::string($group['name'], 'name'),
            $currency,
            $members,
            $expenses,
            $settlements,
        ));
    }

    /**
     * @return array<string, mixed>
     */
    private static function writeExpense(Expense $expense): array
    {
        $split = $expense->split;

        return [
            'id' => $expense->id,
            'title' => $expense->title,
            'payer' => $expense->payerId,
            'amount' => $expense->amount->toDecimal(),
            'currency' => $expense->amount->currency->code,
            'paidOn' => Reader::writeDay($expense->paidOn),
            'split' => [
                'method' => $split->method->value,
                'members' => $split->participants,
                ...match ($split->method) {
                    SplitMethod::Equally => [],
                    SplitMethod::Shares => ['weights' => $split->weights],
                    SplitMethod::Percentages => ['weights' => $split->percentages()],
                    SplitMethod::Amounts => ['weights' => array_map(static fn (int $units): string => Money::of($units, $expense->amount->currency)->toDecimal(), $split->weights)],
                },
            ],
            ...($expense->rate instanceof ExchangeRate ? ['rate' => $expense->rate->rate] : []),
            ...(null === $expense->receipt ? [] : ['receipt' => $expense->receipt]),
            ...($expense->dispute instanceof Dispute ? ['dispute' => [
                'member' => $expense->dispute->memberId,
                'reason' => $expense->dispute->reason,
                'at' => Reader::writeMoment($expense->dispute->at),
            ]] : []),
        ];
    }

    private static function readExpense(mixed $data, Currency $groupCurrency, string $path): Expense
    {
        $expense = Reader::object($data, $path, ['id', 'title', 'payer', 'amount', 'currency', 'paidOn', 'split'], ['rate', 'receipt', 'dispute']);
        $currency = Reader::currency($expense['currency'], $path.'.currency');
        $amount = Reader::money($expense['amount'], $currency, $path.'.amount');
        $split = self::readSplit($expense['split'], $currency, $path.'.split');
        $rate = isset($expense['rate'])
            ? Reader::build($path.'.rate', static fn (): ExchangeRate => ExchangeRate::of($currency, $groupCurrency, Reader::string($expense['rate'], $path.'.rate')))
            : null;
        $receipt = isset($expense['receipt']) ? Reader::string($expense['receipt'], $path.'.receipt') : null;
        $dispute = null;

        if (isset($expense['dispute'])) {
            $disputePath = $path.'.dispute';
            $object = Reader::object($expense['dispute'], $disputePath, ['member', 'reason', 'at']);
            $dispute = Reader::build($disputePath, static fn (): Dispute => Dispute::of(
                Reader::string($object['member'], $disputePath.'.member'),
                Reader::string($object['reason'], $disputePath.'.reason'),
                Reader::moment($object['at'], $disputePath.'.at'),
            ));
        }

        return Reader::build($path, static fn (): Expense => Expense::of(
            Reader::string($expense['id'], $path.'.id'),
            Reader::string($expense['title'], $path.'.title'),
            Reader::string($expense['payer'], $path.'.payer'),
            $amount,
            $split,
            Reader::day($expense['paidOn'], $path.'.paidOn'),
            $rate,
            $receipt,
            $dispute,
        ));
    }

    private static function readSplit(mixed $data, Currency $currency, string $path): Split
    {
        $split = Reader::object($data, $path, ['method', 'members'], ['weights']);
        $methodName = Reader::string($split['method'], $path.'.method');
        $method = SplitMethod::tryFrom($methodName) ?? throw InvalidGroup::at($path.'.method', \sprintf('"%s" is not a known method', $methodName));
        $members = [];

        foreach (Reader::list($split['members'], $path.'.members') as $index => $member) {
            $members[] = Reader::string($member, $path.'.members['.$index.']');
        }

        if (SplitMethod::Equally === $method) {
            if (\array_key_exists('weights', $split)) {
                throw InvalidGroup::at($path, 'an equal split has no "weights"');
            }

            return Reader::build($path, static fn (): Split => Split::equally(...$members));
        }

        $weights = Reader::list($split['weights'] ?? throw InvalidGroup::at($path, 'no "weights"'), $path.'.weights');

        if (\count($weights) !== \count($members)) {
            throw InvalidGroup::at($path.'.weights', \sprintf('%d weights for %d members', \count($weights), \count($members)));
        }

        // The ids become keys of the weights, where a repeated one would merge silently: it is refused first.
        if (\count(array_unique($members)) !== \count($members)) {
            throw InvalidGroup::at($path.'.members', 'a member shares an expense once');
        }

        return Reader::build($path, static fn (): Split => match ($method) {
            SplitMethod::Shares => Split::byShares(self::byMember($members, $weights, $path, Reader::int(...))),
            SplitMethod::Percentages => Split::byPercentages(self::byMember($members, $weights, $path, Reader::string(...))),
            SplitMethod::Amounts => Split::byAmounts(self::byMember($members, $weights, $path, static fn (mixed $weight, string $weightPath): Money => Reader::money($weight, $currency, $weightPath))),
        });
    }

    /**
     * @template T
     *
     * @param list<string>              $members
     * @param list<mixed>               $weights as many as members
     * @param Closure(mixed, string): T $read
     *
     * @return array<T>
     */
    private static function byMember(array $members, array $weights, string $path, Closure $read): array
    {
        $byMember = [];

        foreach ($weights as $index => $weight) {
            $byMember[$members[$index]] = $read($weight, $path.'.weights['.$index.']');
        }

        return $byMember;
    }
}
