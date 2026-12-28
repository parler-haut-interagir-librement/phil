<?php

declare(strict_types=1);

namespace Phil\ContentExpiry\Action;

use Phil\ContentExpiry\Contract\ExpiryAction;
use Phil\ContentExpiry\Exception\InvalidExpiry;
use Phil\ContentExpiry\Internal\Text;

/**
 * The actions the application offers, by name; `mark` is always one of them.
 */
final readonly class ExpiryActions
{
    /** @var array<string, ExpiryAction> */
    private array $actions;

    /**
     * @param iterable<ExpiryAction> $actions
     *
     * @throws InvalidExpiry when two actions have one name
     */
    public function __construct(iterable $actions = [])
    {
        $byName = [MarkExpired::NAME => new MarkExpired()];

        foreach ($actions as $action) {
            $name = Text::action($action->name());

            if (isset($byName[$name]) && !$action instanceof MarkExpired) {
                throw InvalidExpiry::because(\sprintf('Two actions are named "%s".', $name));
            }

            $byName[$name] = $action;
        }

        $this->actions = $byName;
    }

    /**
     * @throws InvalidExpiry when the application offers no such action
     */
    public function get(string $name): ExpiryAction
    {
        return $this->actions[$name] ?? throw InvalidExpiry::because('The application offers no such action at an expiry date.');
    }

    /**
     * Whether an action hides the content once it has expired; one the application no longer offers does, rather than
     * show what someone meant to take away.
     */
    public function hides(string $name): bool
    {
        return !isset($this->actions[$name]) || $this->actions[$name]->hides();
    }

    /**
     * @return list<string>
     */
    public function names(): array
    {
        return array_keys($this->actions);
    }
}
