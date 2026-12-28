<?php

declare(strict_types=1);

namespace Phil\ContentBundle\Tests\Functional\App;

use Override;
use Phil\Markup\Level;
use Phil\Markup\Reader\Contract\ReaderProvider;
use Phil\Markup\Reader\MarkupReader;
use Phil\Markup\Reader\Text\TextReader;
use Phil\Ujo\Normalizer;

/**
 * The format an add-on brings to phil/markup-bundle.
 */
final class PlainReaders implements ReaderProvider
{
    #[Override]
    public function reader(Level $level, Normalizer $normalizer): MarkupReader
    {
        return new TextReader($normalizer);
    }
}
