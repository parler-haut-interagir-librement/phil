<?php

declare(strict_types=1);

namespace Phil\FeedImport\Html;

/**
 * What becomes of an image in the HTML of an entry. The importer never downloads one; this says whether readers'
 * browsers will.
 */
enum ImagePolicy: string
{
    /**
     * Each image becomes a link to its address, its text the image's `alt`, or the address when it has none; an image
     * already inside a link becomes its `alt`. No reader's browser calls the other site until the reader follows the
     * link: the default.
     */
    case Link = 'link';

    /**
     * Each image is kept, its address made absolute; the purifier's policy still decides which hosts an image may come
     * from. Every reader's browser then calls the other site, which learns their address.
     */
    case Keep = 'keep';

    /** Each image is removed, its `alt` kept as text. */
    case Drop = 'drop';
}
