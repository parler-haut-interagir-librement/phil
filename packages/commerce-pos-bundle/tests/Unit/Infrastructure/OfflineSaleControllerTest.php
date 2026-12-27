<?php

declare(strict_types=1);

namespace Phil\CommercePosBundle\Tests\Unit\Infrastructure;

use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;
use Monolog\Handler\TestHandler;
use Monolog\Logger;
use Override;
use Phil\CommercePosBundle\Application\Contract\OfflineSaleGate;
use Phil\CommercePosBundle\Application\OfflineSale;
use Phil\CommercePosBundle\Domain\Model\CashSession;
use Phil\CommercePosBundle\Domain\Register\RegisterRole;
use Phil\CommercePosBundle\Infrastructure\Http\OfflineSaleController;
use Phil\CommercePosBundle\Tests\Unit\Support\StockRoom;
use Phil\CommercePosBundle\Tests\Unit\Support\Till;
use Phil\Money\Currency;
use Phil\Money\Money;
use Phil\SafeHttp\Limits;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

#[CoversClass(OfflineSaleController::class)]
final class OfflineSaleControllerTest extends TestCase
{
    private const string INVALID = 'The sale cannot be read, is out of bounds, or holds a payment or an item the server does not take.';

    private TestHandler $log;

    #[Override]
    protected function setUp(): void
    {
        $this->log = new TestHandler();
    }

    public function testASaleIsImportedThenRecognised(): void
    {
        [$controller, $session] = $this->controller(2);
        $body = $this->body($session);

        $created = $controller($this->post($body));
        $again = $controller($this->post($body));

        self::assertSame([201, '{"id":"sale-1","discrepancy":0,"short":[]}'], [$created->getStatusCode(), $created->getContent()]);
        self::assertSame([200, '{"id":"sale-1","discrepancy":0,"short":[]}'], [$again->getStatusCode(), $again->getContent()]);
    }

    public function testASaleTheStockNoLongerCoversIsImportedAndNamesWhatIsShort(): void
    {
        $till = new Till(stocks: [new StockRoom(['TEA' => 0])]);
        $session = $till->sessions->open('front', 'ada', Money::of(0, Currency::of('CAD')), new DateTimeImmutable('2026-11-03 08:00:00'));
        $controller = new OfflineSaleController($till->offline, self::createStub(EntityManagerInterface::class), new MockClock('2026-11-03 12:00:00'));

        $response = $controller($this->post($this->body($session->id)));

        self::assertSame([201, '{"id":"sale-1","discrepancy":0,"short":["product:TEA"]}'], [$response->getStatusCode(), $response->getContent()]);
    }

    /**
     * Replayed from another session, a sale is a conflict worded as for an order started elsewhere: nothing tells
     * that it was imported, nor what its discrepancy was.
     */
    public function testAReplayFromAnotherSessionIsTheConflictOfATakenNumber(): void
    {
        $till = new Till();
        $at = new DateTimeImmutable('2026-11-03 08:00:00');
        $till->registers->create('back', 'Back counter', Currency::of('CAD'), 5, 'store-2', role: RegisterRole::Main);
        $session = $till->sessions->open('front', 'ada', Money::of(0, Currency::of('CAD')), $at);
        $other = $till->sessions->open('back', 'bob', Money::of(0, Currency::of('CAD')), $at);
        $controller = new OfflineSaleController($till->offline, self::createStub(EntityManagerInterface::class), new MockClock('2026-11-03 12:00:00'));
        $till->cart(['MUG' => 1], 'sale-2');

        self::assertSame(201, $controller($this->post(str_replace('"total":998', '"total":1400', $this->body($session->id))))->getStatusCode());
        $replayed = $controller($this->post($this->body($other->id)));
        $taken = $controller($this->post(str_replace('"sale-1"', '"sale-2"', $this->body($other->id))));

        self::assertSame(409, $replayed->getStatusCode());
        self::assertSame([409, str_replace('sale-2', 'sale-1', (string) $taken->getContent())], [$taken->getStatusCode(), $replayed->getContent()]);
    }

    public function testAClosedOrUnknownSessionIsAConflict(): void
    {
        [$controller] = $this->controller(0);

        $response = $controller($this->post($this->body('nope')));

        $this->assertProblem(409, 'conflict', 'The session of the sale takes no sale, or the number of the sale is taken.', $response);
        self::assertSame(['The session nope is closed.'], $this->reasons());
    }

    public function testAnUnreadableSaleIsUnprocessable(): void
    {
        [$controller, $session] = $this->controller(0);

        foreach (['{not json', '[]', '"sale"', str_replace('"TEA"', '"GONE"', $this->body($session))] as $body) {
            $response = $controller($this->post($body));
            $this->assertProblem(422, 'invalid', self::INVALID, $response);
        }
    }

    public function testABodyNotSentAsJsonIsRefusedUnread(): void
    {
        [$controller, $session] = $this->controller(1);

        foreach ([null, 'text/plain', 'application/x-www-form-urlencoded'] as $type) {
            $request = Request::create('/', 'POST', server: null === $type ? [] : ['CONTENT_TYPE' => $type], content: $this->body($session));
            $response = $controller($request);
            $this->assertProblem(415, 'unsupported-type', 'An offline sale is sent as application/json.', $response);
        }

        self::assertSame(201, $controller($this->post($this->body($session), 'application/json; charset=utf-8'))->getStatusCode());
    }

    public function testTheCeilingIsTheDefaultOfSafeHttp(): void
    {
        self::assertSame(new Limits()->maxBytes, OfflineSaleController::MAX_BODY);
    }

    public function testABodyPastTheCeilingIsTooLargeAndChangesNothing(): void
    {
        [$controller, $session] = $this->controller(0);
        $padded = $this->body($session).str_repeat(' ', OfflineSaleController::MAX_BODY - \strlen($this->body($session)));

        $tooLarge = $controller($this->post($padded.' '));

        $this->assertProblem(413, 'too-large', 'An offline sale is 1048576 bytes at most.', $tooLarge);
        self::assertSame([], $this->reasons());
    }

    public function testABodyAtTheCeilingIsRead(): void
    {
        [$controller, $session] = $this->controller(1);
        $padded = $this->body($session).str_repeat(' ', OfflineSaleController::MAX_BODY - \strlen($this->body($session)));

        self::assertSame(201, $controller($this->post($padded))->getStatusCode());
    }

    public function testABodyWithoutLengthIsReadToOneBytePastTheCeilingAndNoFurther(): void
    {
        [$controller] = $this->controller(0);
        $stream = fopen('php://temp', 'r+');
        self::assertIsResource($stream);
        fwrite($stream, str_repeat(' ', OfflineSaleController::MAX_BODY + 4096));
        rewind($stream);
        $request = Request::create('/', 'POST', server: ['CONTENT_TYPE' => 'application/json'], content: $stream);
        $request->headers->remove('Content-Length');

        self::assertSame(413, $controller($request)->getStatusCode());
        self::assertSame(OfflineSaleController::MAX_BODY + 1, ftell($stream));
    }

    public function testALengthDeclaredPastTheCeilingIsRefusedUnread(): void
    {
        [$controller] = $this->controller(0);
        $stream = fopen('php://temp', 'r+');
        self::assertIsResource($stream);
        fwrite($stream, '{}');
        rewind($stream);
        $request = Request::create('/', 'POST', server: ['CONTENT_TYPE' => 'application/json'], content: $stream);
        $request->headers->set('Content-Length', (string) (OfflineSaleController::MAX_BODY + 1));

        self::assertSame(413, $controller($request)->getStatusCode());
        self::assertSame(0, ftell($stream));
    }

    /**
     * A sale whose amounts overflow once re-priced, or paid by a method the register does not take, is the sale's
     * fault: 422, which the queue sets aside, never a 500 that would block it.
     */
    public function testASaleThatCannotBeImportedIsUnprocessableNotAnError(): void
    {
        [$controller, $session] = $this->controller(0);
        $overflowing = str_replace('"quantity":2', '"quantity":100000', str_replace('"TEA"', '"GOLD"', $this->body($session)));
        $giftCard = str_replace('"method":"cash"', '"method":"gift_card"', $this->body($session));

        foreach ([$overflowing, $giftCard] as $body) {
            $response = $controller($this->post($body));
            $this->assertProblem(422, 'invalid', self::INVALID, $response);
        }

        self::assertCount(2, array_unique($this->reasons()), 'The log tells the refusal of the money package from that of the register.');
    }

    public function testASaleTheGateRefusesIsForbidden(): void
    {
        $till = new Till([], new class implements OfflineSaleGate {
            #[Override]
            public function allows(OfflineSale $sale, CashSession $session): bool
            {
                return false;
            }
        });
        $session = $till->sessions->open('front', 'ada', Money::of(0, Currency::of('CAD')), new DateTimeImmutable('2026-11-03 08:00:00'));
        $controller = new OfflineSaleController($till->offline, self::createStub(EntityManagerInterface::class), new MockClock('2026-11-03 12:00:00'));

        $response = $controller($this->post($this->body($session->id)));

        $this->assertProblem(403, 'forbidden', 'This sale may not be imported by whoever sent it.', $response);
        self::assertSame([], $till->pos->imported);
    }

    private function assertProblem(int $status, string $type, string $detail, Response $response): void
    {
        $problem = json_decode((string) $response->getContent(), true, flags: \JSON_THROW_ON_ERROR);
        self::assertIsArray($problem);

        self::assertSame([$status, 'application/problem+json'], [$response->getStatusCode(), $response->headers->get('Content-Type')]);
        self::assertIsString($problem['title']);
        self::assertSame(['type' => 'urn:phil:problem:offline-sale:'.$type, 'status' => $status, 'title' => $problem['title'], 'detail' => $detail], $problem);
    }

    /**
     * @return list<string> what the log says of the refusals
     */
    private function reasons(): array
    {
        $reasons = [];

        foreach ($this->log->getRecords() as $record) {
            self::assertIsString($record->context['reason']);
            self::assertGreaterThanOrEqual(400, $record->context['status']);
            $reasons[] = $record->context['reason'];
        }

        return $reasons;
    }

    private function post(string $body, string $type = 'application/json'): Request
    {
        return Request::create('/', 'POST', server: ['CONTENT_TYPE' => $type], content: $body);
    }

    /**
     * @return array{OfflineSaleController, string}
     */
    private function controller(int $flushes): array
    {
        $till = new Till();
        $session = $till->sessions->open('front', 'ada', Money::of(0, Currency::of('CAD')), new DateTimeImmutable('2026-11-03 08:00:00'));
        $entityManager = $this->createMock(EntityManagerInterface::class);
        $entityManager->expects(self::exactly($flushes))->method('flush');

        return [new OfflineSaleController($till->offline, $entityManager, new MockClock('2026-11-03 12:00:00'), new Logger('pos', [$this->log])), $session->id];
    }

    private function body(string $session): string
    {
        return json_encode([
            'id' => 'sale-1', 'session' => $session, 'by' => 'ada', 'rung_at' => '2026-11-03T09:30:00-05:00', 'total' => 998,
            'lines' => [['type' => 'product', 'id' => 'TEA', 'quantity' => 2]],
            'payments' => [['method' => 'cash', 'amount' => 998]],
        ], \JSON_THROW_ON_ERROR);
    }
}
