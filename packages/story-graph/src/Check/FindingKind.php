<?php

declare(strict_types=1);

namespace Phil\StoryGraph\Check;

/**
 * What the graph checker found; the value is a stable code an application translates.
 */
enum FindingKind: string
{
    /** A passage without any choice: the reader cannot leave it, and it is not an ending. */
    case DeadEnd = 'dead-end';

    /** A condition reads `var.<name>` of a variable the story does not declare. */
    case UnknownVariable = 'unknown-variable';

    /** A condition reads `visits.<node>` of a node the story does not hold. */
    case UnknownNode = 'unknown-node';

    /** A node no choice leads to from the start, whatever the conditions. */
    case Unreachable = 'unreachable';

    /** A reachable node from which no ending can be reached, whatever the conditions. */
    case Trap = 'trap';

    /** A passage whose every choice holds a condition or may be taken once: the reader may find none open. */
    case MayStall = 'may-stall';

    /** The story holds no ending. */
    case NoEnding = 'no-ending';

    /** Nodes that lead back to one another: a loop, allowed and reported. */
    case Cycle = 'cycle';

    public function severity(): Severity
    {
        return match ($this) {
            self::DeadEnd, self::UnknownVariable, self::UnknownNode => Severity::Error,
            self::Unreachable, self::Trap, self::MayStall, self::NoEnding => Severity::Warning,
            self::Cycle => Severity::Notice,
        };
    }
}
