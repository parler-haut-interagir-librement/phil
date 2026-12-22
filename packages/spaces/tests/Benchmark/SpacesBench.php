<?php

declare(strict_types=1);

namespace Phil\Spaces\Tests\Benchmark;

use Phil\Bench\Attribute\Groups;
use Phil\Bench\Attribute\Iterations;
use Phil\Bench\Attribute\Revs;
use Phil\Spaces\InMemorySpaceStore;
use Phil\Spaces\ModuleDefinition;
use Phil\Spaces\ModuleRegistry;
use Phil\Spaces\Permission;
use Phil\Spaces\SettingDefinition;
use Phil\Spaces\SpaceRef;
use Phil\Spaces\Spaces;
use Phil\Spaces\SpaceStateCodec;
use Phil\Spaces\Tab;

/**
 * The paths a request takes: the page of a space reads its view — tabs, a permission, a setting — on every visit, the
 * state is decoded from its column, and the registry is built when a worker starts, here with 64 modules.
 */
#[Groups('spaces')]
final readonly class SpacesBench
{
    private Spaces $spaces;

    private SpaceRef $space;

    private string $json;

    /** @var list<ModuleDefinition> */
    private array $definitions;

    public function __construct()
    {
        $definitions = [];

        foreach (range(0, 63) as $i) {
            $definitions[] = new ModuleDefinition(
                'm'.$i,
                'Module '.$i,
                [],
                0 === $i ? [] : ['m'.intdiv($i - 1, 2)],
                [new Permission('m'.$i.'.read', ['member']), new Permission('m'.$i.'.manage', ['organizer'])],
                [SettingDefinition::boolean('open', true), SettingDefinition::integer('per_page', 20, 5, 100)],
                new Tab('space_m'.$i, 'Module '.$i, after: 0 === $i ? [] : ['m'.($i - 1)]),
            );
        }

        $this->definitions = $definitions;
        $this->spaces = new Spaces(new ModuleRegistry($definitions), new InMemorySpaceStore());
        $this->space = new SpaceRef('group', '42');

        foreach (range(0, 63) as $i) {
            $this->spaces->enable($this->space, 'm'.$i, ['per_page' => 30]);
        }

        $this->json = SpaceStateCodec::encode($this->spaces->state($this->space));
    }

    #[Revs(1000)]
    #[Iterations(5)]
    public function benchPageOfASpace(): bool
    {
        $view = $this->spaces->view($this->space);

        return [] !== $view->tabs() && $view->allows(['member'], 'm63.read') && 30 === $view->setting('m63', 'per_page');
    }

    #[Revs(1000)]
    #[Iterations(5)]
    public function benchDecodeAState(): void
    {
        SpaceStateCodec::decode($this->json);
    }

    #[Revs(100)]
    #[Iterations(5)]
    public function benchBuildTheRegistry(): void
    {
        new ModuleRegistry($this->definitions);
    }
}
