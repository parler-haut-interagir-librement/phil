<?php

declare(strict_types=1);

namespace Phil\ContentAccessBundle\Tests\Benchmark;

use DateTimeImmutable;
use Phil\ContentAccess\AccessDecider;
use Phil\ContentAccess\AccessPolicy;
use Phil\ContentAccess\Entitlement\Entitlements;
use Phil\ContentAccess\Entitlement\Grant;
use Phil\ContentAccess\PreviewCut;
use Phil\ContentAccess\Viewer;
use Phil\ContentAccessBundle\Application\ContentAccess;
use Phil\ContentAccessBundle\Application\Contract\ViewerProvider;
use Phil\ContentAccessBundle\Application\RequestEntitlements;
use Phil\ContentAccessBundle\Tests\Fixtures\Article;
use Phil\ContentAccessBundle\Tests\Fixtures\Policies;
use Symfony\Component\Clock\MockClock;

/**
 * The hot path of a catalogue: a page that decides a thousand contents — a third public, a third for gold members, a
 * third opened by a fact — for one member, whose grants come from a source of fifty grants read once for the page.
 */
final readonly class ListPageBench
{
    private ContentAccess $access;

    /** @var list<Article> */
    private array $articles;

    public function __construct()
    {
        $clock = new MockClock('2026-11-28 10:00:00 UTC');
        $since = new DateTimeImmutable('2026-01-01 UTC');
        $source = new readonly class($since) implements Entitlements {
            public function __construct(private DateTimeImmutable $since)
            {
            }

            public function grantsOf(string $subject): array
            {
                return [...array_map(fn (int $n): Grant => new Grant('tier:'.$n, $this->since), range(1, 49)), new Grant('tier:gold', $this->since)];
            }
        };
        $viewers = new readonly class implements ViewerProvider {
            public function current(): Viewer
            {
                return Viewer::member('ada', ['ROLE_USER']);
            }
        };
        $this->access = new ContentAccess(new AccessDecider(new RequestEntitlements($source), $clock), $viewers, new PreviewCut(), $clock);
        $public = AccessPolicy::public();
        $gold = Policies::feature('tier:gold');
        $lesson = Policies::fact('lesson.done');
        $articles = [];

        for ($i = 0; $i < 1_000; ++$i) {
            $articles[] = new Article('article-'.$i, match ($i % 3) {
                0 => $public,
                1 => $gold,
                default => $lesson,
            });
        }

        $this->articles = $articles;
    }

    public function benchDecideAThousandContents(): int
    {
        $granted = 0;

        foreach ($this->articles as $article) {
            $granted += $this->access->decide($article, ['lesson.done' => true])->isGranted() ? 1 : 0;
        }

        return $granted;
    }
}
