<?php

declare(strict_types=1);

namespace Phil\Url\Tests\Benchmark;

use Phil\Bench\Attribute\Revs;
use Phil\Url\Campaign;
use Phil\Url\ShownAddress;
use Phil\Url\TrustedRedirects;
use Phil\Url\Url;

/**
 * What a page does with links it already read: resolve one against the page, check where a form redirects, tag one for
 * a campaign, compare two, and show one in a log.
 */
final readonly class LinksBench
{
    private Url $page;

    private Url $tracked;

    private Url $same;

    private TrustedRedirects $redirects;

    private Campaign $campaign;

    public function __construct()
    {
        $this->page = Url::fromString('https://www.example.com/programme/spring?tab=2');
        $this->tracked = Url::fromString('https://www.example.com/shop?utm_source=old&item=42&utm_medium=mail');
        $this->same = Url::fromString('https://www.example.com/programme/spring?tab=2');
        $this->redirects = new TrustedRedirects(['https://shop.example.com']);
        $this->campaign = new Campaign('newsletter', 'email', 'spring');
    }

    #[Revs(500)]
    public function benchResolve(): void
    {
        $this->page->resolve('../images/poster.jpg');
    }

    #[Revs(500)]
    public function benchTrustedTarget(): void
    {
        $this->redirects->target('/account?tab=2', $this->page);
    }

    #[Revs(500)]
    public function benchWithCampaign(): void
    {
        $this->tracked->withCampaign($this->campaign);
    }

    #[Revs(500)]
    public function benchEquals(): bool
    {
        return $this->page->equals($this->same);
    }

    #[Revs(500)]
    public function benchShownAddress(): void
    {
        ShownAddress::of('https://calendar.example.com/private/3f9a/feed.ics?token=secret');
    }
}
