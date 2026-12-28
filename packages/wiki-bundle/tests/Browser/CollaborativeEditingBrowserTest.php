<?php

declare(strict_types=1);

namespace Phil\WikiBundle\Tests\Browser;

use Composer\Autoload\ClassLoader;
use Facebook\WebDriver\WebDriverBy;
use Facebook\WebDriver\WebDriverKeys;
use Override;
use Phil\Ujo\Block;
use Phil\Ujo\Document;
use Phil\Ujo\Ujo;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\Panther\Client;
use Symfony\Component\Panther\ProcessManager\WebServerManager;

/**
 * Two writers in two real Chromes on one wiki page: the block editor of phil/block-editor-bundle, the leases and the
 * controller of phil/edit-lock-bundle, and the pages of this bundle behind them. Whatever Ann does, Bob's page and the
 * draft must hold the same blocks as hers. The updates go through a file, or through a real Mercure hub when
 * `MERCURE_URL` names one. Run apart, like Infection: `composer test:browser`.
 *
 * @see App\Hub to start a hub
 */
#[CoversNothing]
final class CollaborativeEditingBrowserTest extends TestCase
{
    private const string HOST = '127.0.0.1';

    private const int PORT = 9201;

    private const int SECONDS = 60;

    private static ?string $directory = null;

    private static ?WebServerManager $server = null;

    /** @var array<string, Client> */
    private static array $writers = [];

    private string $page = '';

    #[Override]
    public static function setUpBeforeClass(): void
    {
        $packages = \dirname(__DIR__, 3);

        if (!is_file(__DIR__.'/node_modules/@hotwired/stimulus/dist/stimulus.js')) {
            self::markTestSkipped('Stimulus is missing: run `npm ci --ignore-scripts` in '.__DIR__.'.');
        }

        if (!is_dir($packages.'/block-editor-bundle/assets') || !is_dir($packages.'/edit-lock-bundle/assets')) {
            self::markTestSkipped('The block editor and the edit leases are beside this package in the monorepo only.');
        }

        self::$directory = sys_get_temp_dir().'/phil-wiki-browser-'.bin2hex(random_bytes(6));
        new Filesystem()->mkdir(self::$directory);

        self::$server = new WebServerManager(__DIR__, self::HOST, self::PORT, __DIR__.'/router.php', env: [
            'PHP_CLI_SERVER_WORKERS' => '12',
            'PHIL_WIKI_BROWSER_DIR' => self::$directory,
            'PHIL_WIKI_BROWSER_AUTOLOAD' => \dirname((string) new ReflectionClass(ClassLoader::class)->getFileName(), 2).'/autoload.php',
            ...getenv(),
        ]);
        self::$server->start();

        foreach (['ann' => 9636, 'bob' => 9637] as $writer => $port) {
            self::$writers[$writer] = Client::createChromeClient(null, null, ['port' => $port], self::address(''));
        }
    }

    #[Override]
    public static function tearDownAfterClass(): void
    {
        foreach (self::$writers as $browser) {
            $browser->quit();
        }

        self::$writers = [];
        self::$server?->quit();
        self::$server = null;

        if (null !== self::$directory) {
            new Filesystem()->remove(self::$directory);
            self::$directory = null;
        }
    }

    public function testAParagraphSplitInTheMiddleShowsItsEndOnce(): void
    {
        $this->open([$this->paragraph('a', 'one two')]);
        $this->caret('a', 4);
        $this->press(WebDriverKeys::ENTER);

        $this->assertEveryoneReads(['one ', 'two']);
    }

    public function testABlockMergedIntoTheOneBeforeItLeavesTheOtherPages(): void
    {
        $this->open([$this->paragraph('a', 'one '), $this->paragraph('b', 'two'), $this->paragraph('c', 'three')]);
        $this->caret('b', 0);
        $this->press(WebDriverKeys::BACKSPACE);
        $this->assertEveryoneReads(['one two', 'three']);

        $this->caret('a', 7);
        $this->press(WebDriverKeys::DELETE);
        $this->assertEveryoneReads(['one twothree']);
    }

    public function testABlockDeletedLeavesTheOtherPages(): void
    {
        $this->open([$this->paragraph('a', 'one'), $this->paragraph('b', 'two'), $this->paragraph('c', 'three')]);
        $this->caret('b', 0);
        $this->press(WebDriverKeys::ESCAPE);
        $this->press(WebDriverKeys::BACKSPACE);

        $this->assertEveryoneReads(['one', 'three']);
    }

    public function testTheLastLettersBeforeAnotherBlockIsEnteredAreSent(): void
    {
        $this->open([$this->paragraph('a', 'one'), $this->paragraph('b', 'two')]);
        $this->caret('a', 3);
        $this->press('!');
        $this->caret('b', 3);

        $this->assertEveryoneReads(['one!', 'two']);
    }

    public function testASplitUndoneIsWholeAgain(): void
    {
        $this->open([$this->paragraph('a', 'one two')]);
        $this->caret('a', 4);
        $this->press(WebDriverKeys::ENTER);
        $this->assertEveryoneReads(['one ', 'two']);
        $this->press([\PHP_OS_FAMILY === 'Darwin' ? WebDriverKeys::META : WebDriverKeys::CONTROL, 'z']);

        $this->assertEveryoneReads(['one two']);
    }

    public function testTwentyParagraphsPasted(): void
    {
        $this->open([$this->paragraph('a', 'first')]);
        $this->caret('a', 5);
        $this->press(WebDriverKeys::ENTER);
        $lines = array_map(static fn (int $line): string => 'line '.$line, range(1, 20));
        $this->script('ann', 'const data = new DataTransfer(); data.setData("text/html", arguments[0]); document.activeElement.dispatchEvent(new ClipboardEvent("paste", { clipboardData: data, bubbles: true, cancelable: true }))', ['<p>'.implode('</p><p>', $lines).'</p>']);

        $this->assertEveryoneReads(['first', ...$lines], 3 * self::SECONDS);
    }

    public function testAParagraphStartedAtTheEndOfTheTitleOfAToggle(): void
    {
        $this->open([['id' => 't', 'type' => 'toggle', 'data' => ['text' => 'Title', 'open' => true, 'blocks' => [$this->paragraph('n', 'inside')]]]]);
        $this->caret('t', 5);
        $this->press(WebDriverKeys::ENTER);
        $this->press('new');

        $this->assertEveryoneReads(['Title', 'new', 'inside']);
        self::assertSame(['new', 'inside'], array_map($this->text(...), $this->draft()->find('t')?->children() ?? []));
    }

    public function testBothWritersEditAtOnce(): void
    {
        $this->open([$this->paragraph('a', 'one two'), $this->paragraph('b', 'three')]);
        $this->caret('b', 5, 'bob');
        $this->press(' four', 'bob');
        $this->caret('a', 4);
        $this->press(WebDriverKeys::ENTER);
        $this->press('and ');

        $this->assertEveryoneReads(['one ', 'and two', 'three four']);
    }

    public function testNothingIsMergedIntoABlockAnotherWriterHolds(): void
    {
        $this->open([$this->paragraph('a', 'one'), $this->paragraph('b', 'two')]);
        $this->caret('a', 3, 'bob');
        $this->waitUntil('ann', 'null !== document.querySelector(".pbe-locked[data-id=a]")');
        $this->caret('b', 0);
        $this->press(WebDriverKeys::BACKSPACE);

        $this->assertEveryoneReads(['one', 'two']);
    }

    public function testAMergeRefusedGoesBackWithItsTextToCopy(): void
    {
        $this->open([$this->paragraph('a', 'one'), $this->paragraph('b', 'two')]);
        $this->caret('a', 3, 'bob');
        $this->waitUntil('ann', 'null !== document.querySelector(".pbe-locked[data-id=a]")');
        // As if Bob had entered the block an instant ago, before Ann's page was told.
        $this->script('ann', 'document.querySelector(".phil-block-editor").dispatchEvent(new CustomEvent("phil-block-editor:lock", { detail: { blocks: {} } }))');
        $this->caret('b', 0);
        $this->press(WebDriverKeys::BACKSPACE);

        $this->waitUntil('ann', 'null !== document.querySelector(".phil-edit-lock-lost")');
        self::assertSame('onetwo', $this->script('ann', 'return document.querySelector(".phil-edit-lock-lost__text").value'));
        self::assertTrue($this->script('ann', 'return document.querySelector("#status").textContent.includes("Bob is editing this block.")'));
        $this->assertEveryoneReads(['one', 'two']);
        self::$writers['ann']->findElement(WebDriverBy::xpath('//button[text()="Close"]'))->click();
        self::assertTrue($this->script('ann', 'return null === document.querySelector(".phil-edit-lock-lost")'));
    }

    /**
     * @return array{id: string, type: string, data: array{text: string}}
     */
    private function paragraph(string $id, string $text): array
    {
        return ['id' => $id, 'type' => 'paragraph', 'data' => ['text' => $text]];
    }

    private static function address(string $path): string
    {
        return 'http://'.self::HOST.':'.self::PORT.$path;
    }

    /**
     * Creates a page of these blocks, and opens it in both browsers.
     *
     * @param list<array<string, mixed>> $blocks
     */
    private function open(array $blocks): void
    {
        $context = stream_context_create(['http' => ['method' => 'POST', 'header' => 'Content-Type: application/json', 'content' => json_encode(['blocks' => $blocks], \JSON_THROW_ON_ERROR)]]);
        $this->page = (string) file_get_contents(self::address('/new'), false, $context);

        foreach (self::$writers as $writer => $browser) {
            $browser->request('GET', self::address('/?page='.$this->page.'&writer='.$writer));
            $this->waitUntil($writer, 'null !== document.querySelector(".pbe-block") && 1 === (window.application?.controllers.find((c) => c.source)?.source.readyState)', 3 * self::SECONDS);
        }
    }

    private function draft(): Document
    {
        return new Ujo()->decode((string) file_get_contents(self::address('/draft?page='.$this->page)));
    }

    private function text(Block $block): string
    {
        $text = $block->data['text'] ?? null;

        return \is_string($text) ? str_replace(['&nbsp;', "\u{a0}"], ' ', $text) : '';
    }

    /** Puts the caret in the text of a block, where a click would. */
    private function caret(string $id, int $offset, string $writer = 'ann'): void
    {
        $this->script($writer, <<<'JS'
            const field = document.querySelector(`.pbe-block[data-id="${arguments[0]}"] .pbe-rich`);
            field.focus();
            document.getSelection().collapse(field.firstChild ?? field, arguments[1]);
            JS, [$id, $offset]);
    }

    /**
     * @param string|list<string> $keys
     */
    private function press(string|array $keys, string $writer = 'ann'): void
    {
        self::$writers[$writer]->getWebDriver()->switchTo()->activeElement()->sendKeys($keys);
    }

    /**
     * @param list<string> $texts the texts of the blocks and of those they hold, in reading order
     */
    private function assertEveryoneReads(array $texts, int $seconds = self::SECONDS): void
    {
        $read = 'JSON.stringify([...document.querySelectorAll(".pbe-block .pbe-rich")].map((field) => field.textContent.replaceAll("\u00a0", " ")).filter((text) => "" !== text))';
        $expected = json_encode($texts, \JSON_THROW_ON_ERROR);
        $end = microtime(true) + $seconds;

        do {
            usleep(100_000);
            $seen = [$this->script('ann', 'return '.$read), $this->script('bob', 'return '.$read), json_encode(array_map($this->text(...), iterator_to_array($this->draft()->walk(), false)), \JSON_THROW_ON_ERROR)];
        } while ($seen !== [$expected, $expected, $expected] && microtime(true) < $end);

        self::assertSame(['ann' => $expected, 'bob' => $expected, 'draft' => $expected], array_combine(['ann', 'bob', 'draft'], $seen));
    }

    private function waitUntil(string $writer, string $condition, int $seconds = self::SECONDS): void
    {
        $end = microtime(true) + $seconds;

        while (true !== $this->script($writer, 'return Boolean('.$condition.')')) {
            self::assertLessThan($end, microtime(true), $writer.' waited too long for '.$condition);
            usleep(50_000);
        }
    }

    /**
     * @param list<mixed> $arguments
     */
    private function script(string $writer, string $script, array $arguments = []): mixed
    {
        return self::$writers[$writer]->executeScript($script, $arguments);
    }
}
