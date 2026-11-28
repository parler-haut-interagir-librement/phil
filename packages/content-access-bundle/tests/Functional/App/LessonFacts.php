<?php

declare(strict_types=1);

namespace Phil\ContentAccessBundle\Tests\Functional\App;

use Phil\ContentAccess\Viewer;
use Phil\ContentAccessBundle\Application\Contract\ContentFacts;
use Phil\ContentAccessBundle\Application\Contract\ProtectedContent;
use Phil\ContentAccessBundle\Tests\Fixtures\Article;

/**
 * The facts of the application, tagged by autoconfiguration: `ada` completed the lesson.
 */
final readonly class LessonFacts implements ContentFacts
{
    public function supports(ProtectedContent $content): bool
    {
        return $content instanceof Article && 'lesson' === $content->id;
    }

    public function factsFor(ProtectedContent $content, Viewer $viewer): array
    {
        return ['lesson.done' => 'ada' === $viewer->id ? true : null];
    }
}
