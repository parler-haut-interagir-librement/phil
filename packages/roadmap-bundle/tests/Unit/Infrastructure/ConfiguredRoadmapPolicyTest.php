<?php

declare(strict_types=1);

namespace Phil\RoadmapBundle\Tests\Unit\Infrastructure;

use Phil\RoadmapBundle\Infrastructure\Policy\ConfiguredRoadmapPolicy;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(ConfiguredRoadmapPolicy::class)]
final class ConfiguredRoadmapPolicyTest extends TestCase
{
    public function testTheEditorsOfEveryBoardAndOfOne(): void
    {
        $policy = new ConfiguredRoadmapPolicy(['ed'], ['product' => ['pm'], 'docs' => ['writer']]);

        self::assertTrue($policy->edits('ed', 'anything'));
        self::assertTrue($policy->edits('pm', 'product'));
        self::assertFalse($policy->edits('pm', 'docs'));
        self::assertFalse($policy->edits('pm', 'other'));
        self::assertFalse($policy->edits('ana', 'product'));
        self::assertFalse(new ConfiguredRoadmapPolicy()->edits('ed', 'product'));
    }
}
