<?php

declare(strict_types=1);

namespace Phil\Spaces;

use Phil\Spaces\Exception\InvalidModule;

/**
 * The tab a module adds to the page of a space: the route it opens, its label, and where it goes among the other tabs,
 * before or after other modules — never a number.
 *
 * A module named in before or after that the application has not installed is ignored, so a module may place itself
 * against an optional one.
 */
final readonly class Tab
{
    public const int MAX_NEIGHBOURS = 16;

    public string $route;

    public string $label;

    /** @var list<string> */
    public array $before;

    /** @var list<string> */
    public array $after;

    /**
     * @param list<string> $before modules whose tabs come after this one
     * @param list<string> $after  modules whose tabs come before this one
     */
    public function __construct(string $route, string $label, array $before = [], array $after = [])
    {
        $this->route = Identifier::route($route);
        $this->label = Identifier::label($label);
        $this->before = $this->neighbours($before);
        $this->after = $this->neighbours($after);

        if ([] !== array_intersect($this->before, $this->after)) {
            throw InvalidModule::because(\sprintf('The tab of the route "%s" is both before and after the same module.', $route));
        }
    }

    /**
     * @param list<string> $modules
     *
     * @return list<string>
     */
    private function neighbours(array $modules): array
    {
        if (\count($modules) > self::MAX_NEIGHBOURS) {
            throw InvalidModule::because(\sprintf('A tab is placed against at most %d modules on each side.', self::MAX_NEIGHBOURS));
        }

        $names = [];

        foreach ($modules as $module) {
            $names[Identifier::definitionName($module, 'module')] = true;
        }

        return array_keys($names);
    }
}
