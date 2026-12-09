<?php

declare(strict_types=1);

namespace Phil\PrivacyBundle\Application\Contract;

use Phil\PrivacyBundle\Domain\Rectification\RectificationLink;
use Phil\PrivacyBundle\Domain\Subject\DataSubject;

/**
 * One module's forms where a member corrects what it keeps about them, listed under "Correct my information" on the
 * preferences page. The bundle changes nothing itself: each module keeps its own form, its validation and its history.
 */
interface RectificationLinks
{
    /**
     * @return list<RectificationLink> none when the module keeps nothing on the person that they can correct
     */
    public function links(DataSubject $subject): array;
}
