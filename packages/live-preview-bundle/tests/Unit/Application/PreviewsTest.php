<?php

declare(strict_types=1);

namespace Phil\LivePreviewBundle\Tests\Unit\Application;

use Phil\LivePreviewBundle\Application\CheckResult;
use Phil\LivePreviewBundle\Application\Contract\PreviewCheck;
use Phil\LivePreviewBundle\Application\Exception\PreviewNotFound;
use Phil\LivePreviewBundle\Application\Exception\PreviewTooLarge;
use Phil\LivePreviewBundle\Application\PageChecks;
use Phil\LivePreviewBundle\Application\PreviewMarkers;
use Phil\LivePreviewBundle\Application\PreviewPage;
use Phil\LivePreviewBundle\Application\PreviewRequest;
use Phil\LivePreviewBundle\Application\PreviewResult;
use Phil\LivePreviewBundle\Application\Previews;
use Phil\LivePreviewBundle\Application\PreviewTargets;
use Phil\LivePreviewBundle\Tests\Unit\Fixture\Access;
use Phil\LivePreviewBundle\Tests\Unit\Fixture\ListedCheck;
use Phil\LivePreviewBundle\Tests\Unit\Fixture\NoteTarget;
use Phil\LivePreviewBundle\Tests\Unit\Fixture\Words;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Log\AbstractLogger;
use RuntimeException;
use Stringable;

#[CoversClass(CheckResult::class)]
#[CoversClass(PageChecks::class)]
#[CoversClass(PreviewNotFound::class)]
#[CoversClass(PreviewPage::class)]
#[CoversClass(PreviewRequest::class)]
#[CoversClass(PreviewResult::class)]
#[CoversClass(PreviewTooLarge::class)]
#[CoversClass(Previews::class)]
final class PreviewsTest extends TestCase
{
    public function testTheTargetReceivesTheInputWithoutAnyChange(): void
    {
        $target = new NoteTarget();
        $result = $this->previews($target)->render('note', 'page', '1', ['text' => '<p>Hi</p>', 'note' => ['a' => 'b'], 'title' => 'c'], 'fr');

        self::assertSame('<p>Hi</p>', $result->page->html);
        self::assertCount(1, $target->rendered);
        $request = $target->rendered[0];
        self::assertSame(['page', '1', 'fr'], [$request->mode->name, $request->id, $request->locale]);
        self::assertSame(['a' => 'b'], $request->form('note'));
        self::assertSame([], $request->form('title'));
        self::assertSame([], $request->form('absent'));
    }

    /**
     * What is missing and what is refused cannot be told apart, and nothing is rendered before the access is known.
     */
    #[DataProvider('unavailable')]
    public function testAnUnavailablePreviewSaysNothingMore(string $name, string $mode, ?string $id, bool $granted): void
    {
        $target = new NoteTarget();

        try {
            $this->previews($target, granted: $granted)->render($name, $mode, $id, [], 'en');
            self::fail('The preview was rendered.');
        } catch (PreviewNotFound $previewNotFound) {
            self::assertSame(PreviewNotFound::create()->getMessage(), $previewNotFound->getMessage());
        }

        self::assertSame([], $target->rendered);
    }

    /**
     * @return iterable<string, array{string, string, ?string, bool}>
     */
    public static function unavailable(): iterable
    {
        yield 'no such target' => ['poem', 'page', '1', true];
        yield 'no such mode' => ['note', 'poster', '1', true];
        yield 'no such content' => ['note', 'page', '2', true];
        yield 'an identifier with a NUL byte' => ['note', 'page', "1\0", true];
        yield 'refused' => ['note', 'page', '1', false];
        yield 'a new one refused' => ['note', 'page', null, false];
    }

    public function testTheLongestPageIsShownAndOneByteMoreIsNot(): void
    {
        self::assertSame(4 * 1024 * 1024, Previews::MAX_PAGE_BYTES);
        $longest = str_repeat('a', Previews::MAX_PAGE_BYTES);
        self::assertSame($longest, $this->previews()->render('note', 'email', '1', ['text' => $longest], 'en')->page->html);

        $this->expectExceptionObject(PreviewTooLarge::page(Previews::MAX_PAGE_BYTES));
        $this->previews()->render('note', 'email', '1', ['text' => $longest.'a'], 'en');
    }

    public function testTheChecksRunOnTheModesThatAskForThem(): void
    {
        self::assertNull($this->previews(checks: [new ListedCheck(2)])->render('note', 'email', '1', [], 'en')->checks);
        self::assertNull($this->previews()->render('note', 'page', '1', [], 'en')->checks);
        self::assertSame([], $this->previews(checks: [new ListedCheck()])->render('note', 'page', '1', [], 'en')->checks);
        self::assertSame(['Result 1', 'Result 1', 'Result 2'], $this->messages([new ListedCheck(1), new ListedCheck(2)]));
    }

    public function testTheListOfResultsIsBounded(): void
    {
        $first = new ListedCheck(150);
        $second = new ListedCheck(1000);
        $third = new ListedCheck(1);

        self::assertCount(200, $this->messages([$first, $second, $third]));
        self::assertSame([150, 50, 0], [$first->given, $second->given, $third->given]);
    }

    public function testACheckThatFailsIsLoggedAndLosesNeitherThePreviewNorTheOthers(): void
    {
        $logger = new class extends AbstractLogger {
            /** @var list<array{mixed, string|Stringable, array<array-key, mixed>}> */
            public array $lines = [];

            public function log($level, string|Stringable $message, array $context = []): void
            {
                $this->lines[] = [$level, $message, $context];
            }
        };

        self::assertSame(
            ['Result 1', Words::of('fr')['phil_live_preview.check.failed'], 'Result 1'],
            $this->messages([new ListedCheck(1, fails: true), new ListedCheck(1)], $logger, 'fr'),
        );
        self::assertCount(1, $logger->lines);
        [$level, $message, $context] = $logger->lines[0];
        self::assertSame(['error', 'The check {check} of a live preview failed.', ListedCheck::class], [$level, $message, $context['check'] ?? null]);
        self::assertInstanceOf(RuntimeException::class, $context['exception'] ?? null);

        self::assertCount(1, $this->messages([new ListedCheck(fails: true)]));
    }

    /**
     * @param list<PreviewCheck> $checks
     *
     * @return list<string>
     */
    private function messages(array $checks, ?AbstractLogger $logger = null, string $locale = 'en'): array
    {
        $results = $this->previews(checks: $checks, logger: $logger)->render('note', 'page', '1', [], $locale)->checks;
        self::assertNotNull($results);

        return array_map(static fn (CheckResult $result): string => $result->message, $results);
    }

    /**
     * @param list<PreviewCheck> $checks
     */
    private function previews(NoteTarget $target = new NoteTarget(), array $checks = [], bool $granted = true, ?AbstractLogger $logger = null): Previews
    {
        return new Previews(new PreviewTargets([$target]), new Access($granted), new PreviewMarkers(), new PageChecks($checks, Words::translator(), $logger));
    }
}
