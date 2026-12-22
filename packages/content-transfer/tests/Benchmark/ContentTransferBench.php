<?php

declare(strict_types=1);

namespace Phil\ContentTransfer\Tests\Benchmark;

use DateTimeImmutable;
use Phil\Bench\Attribute\Groups;
use Phil\ContentTransfer\Contract\TargetSiteInterface;
use Phil\ContentTransfer\Importer;
use Phil\ContentTransfer\Incoming;
use Phil\ContentTransfer\InMemoryIdentityMap;
use Phil\ContentTransfer\Item;
use Phil\ContentTransfer\ItemRef;
use Phil\ContentTransfer\LinkRewriter;
use Phil\ContentTransfer\Origin;
use Phil\ContentTransfer\PackageJson;
use Phil\ContentTransfer\Planner;
use Phil\ContentTransfer\TransferPackage;

/**
 * A section of a site moved at once: a thousand pages, each linking the next five in a body of some 4 KiB. Measured:
 * reading the package, previewing and carrying out the import on a target that keeps nothing, and the links of one
 * body rewritten.
 */
#[Groups('content-transfer')]
final readonly class ContentTransferBench
{
    private string $json;

    private TransferPackage $package;

    private LinkRewriter $rewriter;

    /**
     * @var array<string, string>
     */
    private array $targets;

    public function __construct()
    {
        $origin = new Origin('site.example', ['https://site.example']);
        $items = [];
        $references = [];
        $targets = [];

        for ($i = 1; $i <= 1000; ++$i) {
            $body = str_repeat('Un paragraphe de texte ordinaire, sans lien. ', 80);
            $refs = [];

            for ($j = 1; $j <= 5; ++$j) {
                $next = ($i + $j - 1) % 1000 + 1;
                $body .= '<a href="https://site.example/p/'.$next.'">page '.$next.'</a> ';
                $refs[] = new ItemRef('page', (string) $next);
            }

            $items[] = new Item(new ItemRef('page', (string) $i), ['title' => 'Page '.$i, 'body' => $body], $refs, 'https://site.example/p/'.$i);
            $references[] = new ItemRef('page', (string) $i);
            $targets['https://site.example/p/'.$i] = 'https://target.example/page/'.$i;
        }

        $this->package = new TransferPackage($origin, new DateTimeImmutable('2026-12-05T10:00:00+00:00'), [$references[0]], $items);
        $this->json = PackageJson::encode($this->package);
        $this->rewriter = new LinkRewriter($origin);
        $this->targets = $targets;
    }

    public function benchDecode(): void
    {
        PackageJson::decode($this->json);
    }

    public function benchPlanAndImport(): void
    {
        $target = new class implements TargetSiteInterface {
            private int $next = 0;

            public function exists(string $kind, string $targetId): bool
            {
                return false;
            }

            public function find(Item $item): ?string
            {
                return null;
            }

            public function create(Incoming $incoming): string
            {
                return (string) ++$this->next;
            }

            public function update(string $targetId, Incoming $incoming): void
            {
            }

            public function addressOf(string $kind, string $targetId): string
            {
                return 'https://target.example/'.$kind.'/'.$targetId;
            }
        };
        $identities = new InMemoryIdentityMap();
        $plan = new Planner($target, $identities)->plan($this->package);
        new Importer($target, $identities)->apply($plan);
    }

    public function benchRewriteOneBody(): void
    {
        $this->rewriter->rewriteFields($this->package->items()[0]->fields, $this->targets);
    }
}
