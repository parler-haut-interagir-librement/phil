<?php

declare(strict_types=1);

namespace Phil\SitemapBundle\Contract;

/**
 * Says whether an image, by its canonical address, may still be listed in the public sitemap. Every image a provider or
 * a listener adds is asked of each service implementing it, and leaves the page's images at the first that refuses.
 *
 * The answer weighs the image's whole path, not its own status alone: an image still published in a gallery, or a
 * folder, that has become private is no longer public, and its address must leave the sitemap with the gallery.
 */
interface ImageVisibility
{
    public function isPublic(string $location): bool;
}
