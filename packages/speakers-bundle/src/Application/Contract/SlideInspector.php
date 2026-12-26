<?php

declare(strict_types=1);

namespace Phil\SpeakersBundle\Application\Contract;

/**
 * Looks at a file of slides before it is kept: an antivirus, a rule of the application.
 */
interface SlideInspector
{
    public function accepts(string $path): bool;
}
