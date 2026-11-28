<?php

declare(strict_types=1);

namespace Phil\Competencies\Tests\Unit;

use Phil\Competencies\Competency;
use Phil\Competencies\Framework;
use Phil\Competencies\OpenBadgesAlignment;
use Phil\Competencies\Origin;
use Phil\Competencies\Scale;
use Phil\Url\Url;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(OpenBadgesAlignment::class)]
final class OpenBadgesAlignmentTest extends TestCase
{
    private function framework(Origin $origin = Origin::Local): Framework
    {
        return new Framework('fw', 'Digital skills', Scale::binary(), [
            new Competency('full', 'Search the web', null, '1.2', 'Finds information with a search engine.', Url::fromString('https://frameworks.example/c/full')),
            new Competency('bare', 'Browse', null, '', '', Url::fromString('https://frameworks.example/c/bare')),
            new Competency('nourl', 'Email'),
        ], origin: $origin);
    }

    public function testAnAlignmentNamesTheCompetencyAndItsFramework(): void
    {
        self::assertSame([
            'type' => ['Alignment'],
            'targetName' => 'Search the web',
            'targetUrl' => 'https://frameworks.example/c/full',
            'targetDescription' => 'Finds information with a search engine.',
            'targetFramework' => 'Digital skills',
            'targetCode' => '1.2',
            'targetType' => 'ceasn:Competency',
        ], OpenBadgesAlignment::of($this->framework(), 'full'));
    }

    public function testEmptyFieldsAreLeftOut(): void
    {
        self::assertSame([
            'type' => ['Alignment'],
            'targetName' => 'Browse',
            'targetUrl' => 'https://frameworks.example/c/bare',
            'targetFramework' => 'Digital skills',
            'targetType' => 'CFItem',
        ], OpenBadgesAlignment::of($this->framework(Origin::Case), 'bare'));
    }

    public function testACompetencyWithoutAUrlHasNoAlignment(): void
    {
        $this->expectExceptionMessageIsOrContains('the competency "nourl" has no URL, which an Open Badges alignment requires');

        OpenBadgesAlignment::of($this->framework(), 'nourl');
    }

    public function testSeveralAlignmentsKeepTheirOrderEachOnce(): void
    {
        $alignments = OpenBadgesAlignment::ofAll($this->framework(), ['bare', 'bare', 'full']);

        self::assertSame([0, 1], array_keys($alignments));
        self::assertSame(['Browse', 'Search the web'], array_column($alignments, 'targetName'));
        self::assertSame([], OpenBadgesAlignment::ofAll($this->framework(), []));
    }
}
