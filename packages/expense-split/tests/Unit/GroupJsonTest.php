<?php

declare(strict_types=1);

namespace Phil\ExpenseSplit\Tests\Unit;

use DateTimeImmutable;
use Phil\ExpenseSplit\Dispute;
use Phil\ExpenseSplit\Exception\InvalidGroup;
use Phil\ExpenseSplit\Expense;
use Phil\ExpenseSplit\Format\GroupJson;
use Phil\ExpenseSplit\Internal\Reader;
use Phil\ExpenseSplit\Member;
use Phil\ExpenseSplit\Settlement;
use Phil\ExpenseSplit\Split;
use Phil\ExpenseSplit\Transfer;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(GroupJson::class)]
#[CoversClass(Reader::class)]
final class GroupJsonTest extends TestCase
{
    private const string WEEKEND = '{"id":"weekend","name":"Weekend of play","currency":"CAD",'
        .'"members":[{"id":"ana","name":"Ana"},{"id":"ben","name":"Ben"},{"id":"cleo","name":"Cleo"}],'
        .'"expenses":[{"id":"groceries","title":"Groceries","payer":"ana","amount":"100.00","currency":"CAD","paidOn":"2026-12-11","split":{"method":"equally","members":["ana","ben","cleo"]}},'
        .'{"id":"gas","title":"Gas","payer":"ben","amount":"50.00","currency":"USD","paidOn":"2026-12-11","split":{"method":"percentages","members":["ana","cleo"],"weights":["50","50"]},"rate":"1.3725"},'
        .'{"id":"rental","title":"Rental","payer":"cleo","amount":"30.00","currency":"CAD","paidOn":"2026-12-12","split":{"method":"amounts","members":["ana","ben"],"weights":["10.00","20.00"]},"receipt":"receipts/rental.pdf"}],'
        .'"settlements":[{"id":"s1","from":"cleo","to":"ana","amount":"5.00","at":"2026-12-13T10:00:00Z","note":"Interac"}]}';

    public function testAGroupIsWrittenWithEveryPart(): void
    {
        self::assertSame(self::WEEKEND, GroupJson::encode(Groups::weekend()));
    }

    public function testAGroupReadsBackAsItWasWritten(): void
    {
        $group = GroupJson::decode(self::WEEKEND);

        self::assertSame(self::WEEKEND, GroupJson::encode($group));
        self::assertSame(GroupJson::toArray(Groups::weekend()), GroupJson::toArray($group));
        self::assertSame(['cleo→ana 1734', 'cleo→ben 1530'], array_map(static fn (Transfer $transfer): string => $transfer->fromId.'→'.$transfer->toId.' '.$transfer->amount->minorUnits, $group->settlementPlan()));
    }

    public function testSharesADisputeAndASettlementWithoutNoteAreWritten(): void
    {
        $group = Groups::empty()
            ->withMember(Member::of('42', 'Dan'))
            ->withExpense(Expense::of('pizza', 'Pizza', 'ana', Groups::cad(2000), Split::byShares(['ana' => 2, '42' => 1]), new DateTimeImmutable('2026-12-11'), dispute: Dispute::of('42', 'Ate one slice', new DateTimeImmutable('2026-12-12T08:00:00Z'))))
            ->withSettlement(Settlement::of('s1', '42', 'ana', Groups::cad(100), new DateTimeImmutable('2026-12-13T10:00:00Z')));
        $json = GroupJson::encode($group);

        self::assertStringContainsString('"split":{"method":"shares","members":["ana","42"],"weights":[2,1]},"dispute":{"member":"42","reason":"Ate one slice","at":"2026-12-12T08:00:00Z"}}', $json);
        self::assertStringContainsString('"settlements":[{"id":"s1","from":"42","to":"ana","amount":"1.00","at":"2026-12-13T10:00:00Z"}]', $json);
        self::assertSame($json, GroupJson::encode(GroupJson::decode($json)));
        self::assertTrue(GroupJson::decode($json)->expense('pizza')->isDisputed());
    }

    public function testAnArrayIsReadAsTheJsonIs(): void
    {
        self::assertSame(self::WEEKEND, GroupJson::encode(GroupJson::fromArray(GroupJson::toArray(Groups::weekend()))));
    }

    public function testTextIsWrittenAsItIs(): void
    {
        $json = GroupJson::encode(Groups::empty()->renamed('Fin de semaine à Québec/Lévis'));

        self::assertStringContainsString('"name":"Fin de semaine à Québec/Lévis"', $json);
    }

    public function testAnEmptyGroupIsWritten(): void
    {
        $json = '{"id":"g","name":"G","currency":"JPY","members":[],"expenses":[],"settlements":[]}';

        self::assertSame($json, GroupJson::encode(GroupJson::decode($json)));
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function brokenGroups(): iterable
    {
        $expense = static fn (string $parts): string => '{"id":"g","name":"G","currency":"CAD","members":[{"id":"ana","name":"Ana"},{"id":"ben","name":"Ben"}],"expenses":[{"id":"e","title":"E","payer":"ana","amount":"1.00","currency":"CAD","paidOn":"2026-12-11",'.$parts.'}],"settlements":[]}';
        $equal = '"split":{"method":"equally","members":["ana"]}';
        $settlement = static fn (string $parts): string => '{"id":"g","name":"G","currency":"CAD","members":[{"id":"ana","name":"Ana"},{"id":"ben","name":"Ben"}],"expenses":[],"settlements":[{'.$parts.'}]}';

        yield 'not JSON' => ['{', 'The group is invalid: the stored group is not JSON: Syntax error.'];
        yield 'too deep' => ['[[[[[[1]]]]]]', 'The group is invalid: the stored group is not JSON: Maximum stack depth exceeded.'];
        yield 'a list' => ['[1]', 'The group is invalid: not an object.'];
        yield 'a scalar' => ['1', 'The group is invalid: not an object.'];
        yield 'a key missing' => ['{"id":"g"}', 'The group is invalid: no "name".'];
        yield 'an unknown key' => ['{"id":"g","name":"G","currency":"CAD","members":[],"expenses":[],"settlements":[],"x":1}', 'The group is invalid: an unknown key "x".'];
        yield 'an unknown currency' => ['{"id":"g","name":"G","currency":"XYZ","members":[],"expenses":[],"settlements":[]}', 'The group is invalid at currency: "XYZ" is not a known currency.'];
        yield 'a currency not a string' => ['{"id":"g","name":"G","currency":1,"members":[],"expenses":[],"settlements":[]}', 'The group is invalid at currency: not a string.'];
        yield 'members not a list' => ['{"id":"g","name":"G","currency":"CAD","members":{"a":1},"expenses":[],"settlements":[]}', 'The group is invalid at members: not a list.'];
        yield 'a member not an object' => ['{"id":"g","name":"G","currency":"CAD","members":[1],"expenses":[],"settlements":[]}', 'The group is invalid at members[0]: not an object.'];
        yield 'a member id not a string' => ['{"id":"g","name":"G","currency":"CAD","members":[{"id":1,"name":"A"}],"expenses":[],"settlements":[]}', 'The group is invalid at members[0].id: not a string.'];
        yield 'a member name not a string' => ['{"id":"g","name":"G","currency":"CAD","members":[{"id":"a","name":1}],"expenses":[],"settlements":[]}', 'The group is invalid at members[0].name: not a string.'];
        yield 'a member breaking a rule' => ['{"id":"g","name":"G","currency":"CAD","members":[{"id":"a","name":""}],"expenses":[],"settlements":[]}', 'The group is invalid at members[0]: the name of a member is empty.'];
        yield 'a member twice' => ['{"id":"g","name":"G","currency":"CAD","members":[{"id":"a","name":"A"},{"id":"a","name":"B"}],"expenses":[],"settlements":[]}', 'The group is invalid at members[1]: the id "a" is taken.'];
        yield 'the group id' => ['{"id":1,"name":"G","currency":"CAD","members":[],"expenses":[],"settlements":[]}', 'The group is invalid at id: not a string.'];
        yield 'the group name' => ['{"id":"g","name":1,"currency":"CAD","members":[],"expenses":[],"settlements":[]}', 'The group is invalid at name: not a string.'];
        yield 'the group breaking a rule' => ['{"id":"g g","name":"G","currency":"CAD","members":[],"expenses":[],"settlements":[]}', 'The group is invalid: the id of a group, "g g", is not 1 to 64 letters, digits, "-" or "_".'];
        yield 'expenses not a list' => ['{"id":"g","name":"G","currency":"CAD","members":[],"expenses":1,"settlements":[]}', 'The group is invalid at expenses: not a list.'];
        yield 'an expense not an object' => ['{"id":"g","name":"G","currency":"CAD","members":[],"expenses":[[1]],"settlements":[]}', 'The group is invalid at expenses[0]: not an object.'];
        yield 'an expense with an unknown key' => [$expense($equal.',"x":1'), 'The group is invalid at expenses[0]: an unknown key "x".'];
        yield 'an expense id' => [str_replace('"id":"e"', '"id":1', $expense($equal)), 'The group is invalid at expenses[0].id: not a string.'];
        yield 'an expense title' => [str_replace('"title":"E"', '"title":1', $expense($equal)), 'The group is invalid at expenses[0].title: not a string.'];
        yield 'an expense payer' => [str_replace('"payer":"ana"', '"payer":1', $expense($equal)), 'The group is invalid at expenses[0].payer: not a string.'];
        yield 'an expense amount' => [str_replace('"amount":"1.00"', '"amount":"1.001"', $expense($equal)), 'The group is invalid at expenses[0].amount: "1.001" is not an amount of CAD.'];
        yield 'an expense amount not a string' => [str_replace('"amount":"1.00"', '"amount":1', $expense($equal)), 'The group is invalid at expenses[0].amount: not a string.'];
        yield 'an expense currency' => [str_replace('"currency":"CAD","paidOn"', '"currency":"cad","paidOn"', $expense($equal)), 'The group is invalid at expenses[0].currency: "cad" is not a known currency.'];
        yield 'an expense day' => [str_replace('2026-12-11', '2026-02-30', $expense($equal)), 'The group is invalid at expenses[0].paidOn: "2026-02-30" is not a day written YYYY-MM-DD.'];
        yield 'an expense day with a time' => [str_replace('2026-12-11', '2026-12-11T00:00:00Z', $expense($equal)), 'The group is invalid at expenses[0].paidOn: "2026-12-11T00:00:00Z" is not a day written YYYY-MM-DD.'];
        yield 'an expense breaking a rule' => [str_replace('"title":"E"', '"title":""', $expense($equal)), 'The group is invalid at expenses[0]: the title of an expense is empty.'];
        yield 'an expense of a stranger' => [str_replace('"payer":"ana"', '"payer":"dan"', $expense($equal)), 'The group is invalid at expenses[0]: "dan" is not a member.'];
        yield 'a rate' => [str_replace('"currency":"CAD","paidOn"', '"currency":"USD","paidOn"', $expense($equal.',"rate":"0"')), 'The group is invalid at expenses[0].rate: the rate "0" is not a number above zero, with six digits before the point and eight after at most.'];
        yield 'a rate not a string' => [$expense($equal.',"rate":1'), 'The group is invalid at expenses[0].rate: not a string.'];
        yield 'a rate to itself' => [$expense($equal.',"rate":"1"'), 'The group is invalid at expenses[0].rate: a rate converts between two currencies, not from CAD to itself.'];
        yield 'a receipt not a string' => [$expense($equal.',"receipt":1'), 'The group is invalid at expenses[0].receipt: not a string.'];
        yield 'a dispute not an object' => [$expense($equal.',"dispute":1'), 'The group is invalid at expenses[0].dispute: not an object.'];
        yield 'a dispute member' => [$expense($equal.',"dispute":{"member":1,"reason":"R","at":"2026-12-11T00:00:00Z"}'), 'The group is invalid at expenses[0].dispute.member: not a string.'];
        yield 'a dispute reason' => [$expense($equal.',"dispute":{"member":"ana","reason":1,"at":"2026-12-11T00:00:00Z"}'), 'The group is invalid at expenses[0].dispute.reason: not a string.'];
        yield 'a dispute moment' => [$expense($equal.',"dispute":{"member":"ana","reason":"R","at":"2026-12-11"}'), 'The group is invalid at expenses[0].dispute.at: "2026-12-11" is not a moment written YYYY-MM-DDThh:mm:ssZ.'];
        yield 'a dispute breaking a rule' => [$expense($equal.',"dispute":{"member":"ana","reason":"","at":"2026-12-11T00:00:00Z"}'), 'The group is invalid at expenses[0].dispute: the reason of a dispute is empty.'];
        yield 'a dispute by a stranger' => [$expense($equal.',"dispute":{"member":"ben","reason":"R","at":"2026-12-11T00:00:00Z"}'), 'The group is invalid at expenses[0]: "ben" disputes an expense that does not involve them.'];
        yield 'a split not an object' => [$expense('"split":["ana"]'), 'The group is invalid at expenses[0].split: not an object.'];
        yield 'a split method' => [$expense('"split":{"method":"halves","members":["ana"]}'), 'The group is invalid at expenses[0].split.method: "halves" is not a known method.'];
        yield 'a split method not a string' => [$expense('"split":{"method":1,"members":["ana"]}'), 'The group is invalid at expenses[0].split.method: not a string.'];
        yield 'split members not a list' => [$expense('"split":{"method":"equally","members":"ana"}'), 'The group is invalid at expenses[0].split.members: not a list.'];
        yield 'a split member not a string' => [$expense('"split":{"method":"equally","members":["ana",2]}'), 'The group is invalid at expenses[0].split.members[1]: not a string.'];
        yield 'an equal split with weights' => [$expense('"split":{"method":"equally","members":["ana"],"weights":[1]}'), 'The group is invalid at expenses[0].split: an equal split has no "weights".'];
        yield 'an equal split breaking a rule' => [$expense('"split":{"method":"equally","members":[]}'), 'The group is invalid at expenses[0].split: an expense is shared by one member or more.'];
        yield 'shares without weights' => [$expense('"split":{"method":"shares","members":["ana"]}'), 'The group is invalid at expenses[0].split: no "weights".'];
        yield 'weights not a list' => [$expense('"split":{"method":"shares","members":["ana"],"weights":{"ana":1}}'), 'The group is invalid at expenses[0].split.weights: not a list.'];
        yield 'fewer weights than members' => [$expense('"split":{"method":"shares","members":["ana","ben"],"weights":[1]}'), 'The group is invalid at expenses[0].split.weights: 1 weights for 2 members.'];
        yield 'a member twice in a weighted split' => [$expense('"split":{"method":"shares","members":["ana","ana"],"weights":[1,2]}'), 'The group is invalid at expenses[0].split.members: a member shares an expense once.'];
        yield 'a share not an integer' => [$expense('"split":{"method":"shares","members":["ana","ben"],"weights":[1,"2"]}'), 'The group is invalid at expenses[0].split.weights[1]: not an integer.'];
        yield 'a share as a float' => [$expense('"split":{"method":"shares","members":["ana"],"weights":[1.0]}'), 'The group is invalid at expenses[0].split.weights[0]: not an integer.'];
        yield 'a share breaking a rule' => [$expense('"split":{"method":"shares","members":["ana"],"weights":[0]}'), 'The group is invalid at expenses[0].split: the shares of "ana", 0, are not 1 to 1000000.'];
        yield 'a percentage not a string' => [$expense('"split":{"method":"percentages","members":["ana"],"weights":[100]}'), 'The group is invalid at expenses[0].split.weights[0]: not a string.'];
        yield 'percentages breaking a rule' => [$expense('"split":{"method":"percentages","members":["ana"],"weights":["99"]}'), 'The group is invalid at expenses[0].split: the percentages add up to 99, not 100.'];
        yield 'an amount of a split' => [$expense('"split":{"method":"amounts","members":["ana"],"weights":["one"]}'), 'The group is invalid at expenses[0].split.weights[0]: "one" is not an amount of CAD.'];
        yield 'amounts that do not add up' => [$expense('"split":{"method":"amounts","members":["ana"],"weights":["0.99"]}'), 'The group is invalid at expenses[0]: the amounts of the split add up to 0.99, not to the expense, 1.00.'];
        yield 'an expense twice' => ['{"id":"g","name":"G","currency":"CAD","members":[{"id":"a","name":"A"}],"expenses":[{"id":"e","title":"E","payer":"a","amount":"1.00","currency":"CAD","paidOn":"2026-12-11","split":{"method":"equally","members":["a"]}},{"id":"e","title":"E","payer":"a","amount":"1.00","currency":"CAD","paidOn":"2026-12-11","split":{"method":"equally","members":["a"]}}],"settlements":[]}', 'The group is invalid at expenses[1]: the id "e" is taken.'];
        yield 'settlements not a list' => ['{"id":"g","name":"G","currency":"CAD","members":[],"expenses":[],"settlements":{"a":1}}', 'The group is invalid at settlements: not a list.'];
        yield 'a settlement without an id' => [$settlement(''), 'The group is invalid at settlements[0]: no "id".'];
        yield 'a settlement id' => [$settlement('"id":1,"from":"ana","to":"ben","amount":"1.00","at":"2026-12-11T00:00:00Z"'), 'The group is invalid at settlements[0].id: not a string.'];
        yield 'a settlement payer' => [$settlement('"id":"s","from":1,"to":"ben","amount":"1.00","at":"2026-12-11T00:00:00Z"'), 'The group is invalid at settlements[0].from: not a string.'];
        yield 'a settlement payee' => [$settlement('"id":"s","from":"ana","to":1,"amount":"1.00","at":"2026-12-11T00:00:00Z"'), 'The group is invalid at settlements[0].to: not a string.'];
        yield 'a settlement amount not an amount' => [$settlement('"id":"s","from":"ana","to":"ben","amount":"1.0.0","at":"2026-12-11T00:00:00Z"'), 'The group is invalid at settlements[0].amount: "1.0.0" is not an amount of CAD.'];
        yield 'a settlement moment' => [$settlement('"id":"s","from":"ana","to":"ben","amount":"1.00","at":"2026-12-11T00:00:00+01:00"'), 'The group is invalid at settlements[0].at: "2026-12-11T00:00:00+01:00" is not a moment written YYYY-MM-DDThh:mm:ssZ.'];
        yield 'a settlement note' => [$settlement('"id":"s","from":"ana","to":"ben","amount":"1.00","at":"2026-12-11T00:00:00Z","note":1'), 'The group is invalid at settlements[0].note: not a string.'];
        yield 'a settlement breaking a rule' => [$settlement('"id":"s","from":"ana","to":"ana","amount":"1.00","at":"2026-12-11T00:00:00Z"'), 'The group is invalid at settlements[0]: "ana" cannot reimburse themselves.'];
        yield 'a settlement of a stranger' => [$settlement('"id":"s","from":"ana","to":"dan","amount":"1.00","at":"2026-12-11T00:00:00Z"'), 'The group is invalid at settlements[0]: "dan" is not a member.'];
    }

    #[DataProvider('brokenGroups')]
    public function testABrokenGroupIsRefusedWithItsPlace(string $json, string $message): void
    {
        try {
            GroupJson::decode($json);
            self::fail('A broken group was read.');
        } catch (InvalidGroup $invalidGroup) {
            self::assertSame($message, $invalidGroup->getMessage());
        }
    }

    public function testAGroupTooLargeIsRefusedBeforeItIsRead(): void
    {
        $this->expectExceptionObject(InvalidGroup::because('the stored group is larger than 8388608 bytes'));

        GroupJson::decode(str_repeat(' ', Reader::MAX_BYTES + 1));
    }

    public function testAGroupOfExactlyTheLimitIsParsed(): void
    {
        $this->expectExceptionObject(InvalidGroup::because('not an object'));

        GroupJson::decode(str_pad('[1]', Reader::MAX_BYTES, ' '));
    }

    public function testTheDeepestGroupIsRead(): void
    {
        $json = '{"id":"g","name":"G","currency":"CAD","members":[{"id":"a","name":"A"}],"expenses":[{"id":"e","title":"E","payer":"a","amount":"1.00","currency":"CAD","paidOn":"2026-12-11","split":{"method":"equally","members":["a"]}}],"settlements":[]}';

        self::assertSame($json, GroupJson::encode(GroupJson::decode($json)));
    }
}
