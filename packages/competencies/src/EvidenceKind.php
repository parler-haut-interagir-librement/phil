<?php

declare(strict_types=1);

namespace Phil\Competencies;

/**
 * What a rating rests on: an assessment, a course completed, the judgement of a person, prior learning a reviewer
 * accepted, or a record of another system.
 */
enum EvidenceKind: string
{
    case Assessment = 'assessment';
    case Course = 'course';
    case Manual = 'manual';
    case PriorLearning = 'prior-learning';
    case External = 'external';
}
