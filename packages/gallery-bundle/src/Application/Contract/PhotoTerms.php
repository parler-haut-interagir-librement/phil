<?php

declare(strict_types=1);

namespace Phil\GalleryBundle\Application\Contract;

/**
 * The photos a smart album's terms name, from the taxonomy that tags them.
 */
interface PhotoTerms
{
    /**
     * The identifiers of the photos given every one of the tags and in one of the categories, or their descendants;
     * a list left empty does not filter.
     *
     * @param list<string> $tags
     * @param list<string> $categories
     *
     * @return list<string>
     */
    public function photosWith(array $tags, array $categories): array;
}
