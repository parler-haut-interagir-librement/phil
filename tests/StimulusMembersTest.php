<?php

declare(strict_types=1);

namespace Phil\Tests;

use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Finder\Finder;

/**
 * No Stimulus controller takes the name of a member of `Controller` for its own. `context` is set on the instance, so a
 * method of that name is never reached; the others are getters without a setter, so writing one throws; and Stimulus and
 * the application read them all. `initialize`, `connect` and `disconnect` are there to be written; a private `#scope`
 * hides nothing.
 */
#[CoversNothing]
final class StimulusMembersTest extends TestCase
{
    private const string PACKAGES = __DIR__.'/../packages';

    private const string RESERVED = '(?:application|classes|context|data|dispatch|element|identifier|outlets|scope|targets)';

    public function testNoControllerHidesAMemberOfStimulus(): void
    {
        $controllers = 0;
        $found = [];

        foreach (new Finder()->files()->in(self::PACKAGES)->name(['*.js', '*.mjs', '*.ts'])->exclude(['node_modules', 'tests', 'var', 'vendor']) as $file) {
            $source = $file->getContents();

            if (1 !== preg_match('/\bextends\s+\w*Controller\b/', $source)) {
                continue;
            }

            ++$controllers;

            foreach ($this->hidden($source) as $member) {
                $found[] = $file->getRelativePathname().': '.$member;
            }
        }

        self::assertGreaterThan(100, $controllers);
        self::assertSame([], $found);
    }

    /**
     * @return iterable<string, array{string, list<string>}>
     */
    public static function members(): iterable
    {
        yield 'a method' => ['    context() {', ['context']];
        yield 'an asynchronous method' => ['    async data() {', ['data']];
        yield 'a getter' => ['    get element() {', ['element']];
        yield 'a field' => ['    scope = null;', ['scope']];
        yield 'an assignment' => ['        this.targets = [];', ['targets']];
        yield 'the lists Stimulus reads on the class' => ["    static targets = ['message'];", []];
        yield 'a private member' => ['    #scope() {', []];
        yield 'a longer name' => ['    audioContext() {', []];
        yield 'a comparison' => ['        return this.element === target;', []];
        yield 'a call' => ["        this.dispatch('risen');", []];
        yield 'a local variable' => ['        const context = stage.getContext();', []];
    }

    /**
     * @param list<string> $expected
     */
    #[DataProvider('members')]
    public function testAMemberIsHiddenByAMethodAFieldOrAnAssignment(string $line, array $expected): void
    {
        self::assertSame($expected, $this->hidden("export default class extends Controller {\n".$line."\n}\n"));
    }

    /**
     * The members of `Controller` a script declares or writes: Biome indents the members of a class by four spaces.
     *
     * @return list<string>
     */
    private function hidden(string $source): array
    {
        preg_match_all('/(?|^ {4}(?:(?:async|get|set) +)?\*?('.self::RESERVED.')\s*(?:\(|=|;)|\bthis\.('.self::RESERVED.')\s*(?:[-+*\/]|\?\?|\|\||&&)?=(?![=>]))/m', $source, $matches);

        return $matches[1];
    }
}
