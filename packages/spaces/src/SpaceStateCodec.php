<?php

declare(strict_types=1);

namespace Phil\Spaces;

use JsonException;
use Phil\Spaces\Exception\InvalidSpace;
use Phil\Spaces\Exception\InvalidSpaceState;

/**
 * A space state as one JSON document, for a store that keeps it in a single column or a cache entry: versioned,
 * read back strictly and within bounds, so that a row altered by hand never reaches the reads.
 *
 * The document reads `{"format":1,"space":{"kind":…,"id":…},"version":…,"modules":{…},"tabs":[…],"roles":{…}}`.
 * Reading needs no registry: a module the application no longer installs is kept as it was stored.
 */
final class SpaceStateCodec
{
    public const int FORMAT = 1;

    public const int MAX_BYTES = 1_048_576;

    private const int DEPTH = 5;

    private const array KEYS = ['format', 'space', 'version', 'modules', 'tabs', 'roles'];

    private function __construct()
    {
    }

    public static function encode(SpaceState $state): string
    {
        $modules = [];

        foreach ($state->modules as $name => $module) {
            $modules[$name] = ['enabled' => $module->enabled, 'settings' => (object) $module->settings];
        }

        return json_encode([
            'format' => self::FORMAT,
            'space' => ['kind' => $state->space->kind, 'id' => $state->space->id],
            'version' => $state->version,
            'modules' => (object) $modules,
            'tabs' => $state->tabOrder,
            'roles' => (object) $state->roles,
        ], \JSON_THROW_ON_ERROR | \JSON_UNESCAPED_SLASHES | \JSON_UNESCAPED_UNICODE);
    }

    /**
     * @throws InvalidSpaceState when the document is not one encode() writes, or exceeds its bounds
     */
    public static function decode(string $json): SpaceState
    {
        if (\strlen($json) > self::MAX_BYTES) {
            throw InvalidSpaceState::because(\sprintf('A space state is at most %d bytes.', self::MAX_BYTES));
        }

        try {
            $data = json_decode($json, true, self::DEPTH, \JSON_THROW_ON_ERROR);
        } catch (JsonException $jsonException) {
            throw InvalidSpaceState::because('A space state is a JSON document: '.$jsonException->getMessage());
        }

        $data = self::map($data, 'The space state');
        self::onlyKeys($data, self::KEYS, 'The space state');

        if (self::FORMAT !== ($data['format'] ?? null)) {
            throw InvalidSpaceState::because(\sprintf('The space state is not of format %d.', self::FORMAT));
        }

        $space = self::map($data['space'] ?? null, 'The space');
        self::onlyKeys($space, ['kind', 'id'], 'The space');
        $version = $data['version'] ?? null;

        if (!\is_int($version) || $version < 0) {
            throw InvalidSpaceState::because('The version of a space state is a whole number from 0.');
        }

        try {
            return new SpaceState(
                new SpaceRef(self::text($space['kind'] ?? null, 'The kind of the space'), self::text($space['id'] ?? null, 'The space identifier')),
                $version,
                self::modules($data['modules'] ?? null),
                self::tabs($data['tabs'] ?? null),
                self::roles($data['roles'] ?? null),
            );
        } catch (InvalidSpace $invalidSpace) {
            throw InvalidSpaceState::because($invalidSpace->getMessage());
        }
    }

    /**
     * @return array<string, ModuleState>
     */
    private static function modules(mixed $modules): array
    {
        $modules = self::map($modules, 'The modules');

        if (\count($modules) > ModuleRegistry::MAX_MODULES) {
            throw InvalidSpaceState::because(\sprintf('A space state keeps at most %d modules.', ModuleRegistry::MAX_MODULES));
        }

        $states = [];

        foreach ($modules as $name => $module) {
            $name = Identifier::name((string) $name, 'module');
            $module = self::map($module, \sprintf('The module "%s"', $name));
            self::onlyKeys($module, ['enabled', 'settings'], \sprintf('The module "%s"', $name));

            if (!\is_bool($module['enabled'] ?? null)) {
                throw InvalidSpaceState::because(\sprintf('The module "%s" is enabled true or false.', $name));
            }

            $states[$name] = new ModuleState($module['enabled'], self::settings($module['settings'] ?? null, $name));
        }

        return $states;
    }

    /**
     * @return array<string, bool|int|string>
     */
    private static function settings(mixed $settings, string $module): array
    {
        $settings = self::map($settings, \sprintf('The settings of "%s"', $module));

        if (\count($settings) > ModuleDefinition::MAX_SETTINGS) {
            throw InvalidSpaceState::because(\sprintf('A module keeps at most %d settings.', ModuleDefinition::MAX_SETTINGS));
        }

        $values = [];

        // json_decode() gives valid UTF-8 only: the length is the one bound left to check.
        foreach ($settings as $name => $value) {
            $name = Identifier::name((string) $name, 'setting');

            if (\is_string($value) && mb_strlen($value, 'UTF-8') > SettingDefinition::MAX_TEXT_LENGTH) {
                throw InvalidSpaceState::because(\sprintf('The setting "%s" of "%s" is a text of at most %d characters.', $name, $module, SettingDefinition::MAX_TEXT_LENGTH));
            }

            if (!\is_bool($value) && !\is_int($value) && !\is_string($value)) {
                throw InvalidSpaceState::because(\sprintf('The setting "%s" of "%s" is a yes or no, a whole number or a text.', $name, $module));
            }

            $values[$name] = $value;
        }

        return $values;
    }

    /**
     * @return list<string>
     */
    private static function tabs(mixed $tabs): array
    {
        if (!\is_array($tabs) || !array_is_list($tabs) || \count($tabs) > ModuleRegistry::MAX_MODULES) {
            throw InvalidSpaceState::because(\sprintf('The tabs of a space state are a list of at most %d modules.', ModuleRegistry::MAX_MODULES));
        }

        $names = [];

        foreach ($tabs as $tab) {
            $names[] = Identifier::name(self::text($tab, 'A tab'), 'module');
        }

        if (\count(array_unique($names)) !== \count($names)) {
            throw InvalidSpaceState::because('The tabs of a space state name each module once.');
        }

        return $names;
    }

    /**
     * @return array<string, list<string>>
     */
    private static function roles(mixed $roles): array
    {
        $roles = self::map($roles, 'The roles');

        if (\count($roles) > Spaces::MAX_ROLE_CHOICES) {
            throw InvalidSpaceState::because(\sprintf('A space state chooses the roles of at most %d permissions.', Spaces::MAX_ROLE_CHOICES));
        }

        $choices = [];

        foreach ($roles as $permission => $holders) {
            $permission = (string) $permission;
            Identifier::permission($permission);

            if (!\is_array($holders) || !array_is_list($holders) || \count($holders) > Permission::MAX_ROLES) {
                throw InvalidSpaceState::because(\sprintf('The roles of "%s" are a list of at most %d roles.', $permission, Permission::MAX_ROLES));
            }

            $names = [];

            foreach ($holders as $holder) {
                $names[] = Identifier::name(self::text($holder, 'A role'), 'role');
            }

            if (\count(array_unique($names)) !== \count($names)) {
                throw InvalidSpaceState::because(\sprintf('The roles of "%s" name each role once.', $permission));
            }

            $choices[$permission] = $names;
        }

        return $choices;
    }

    /**
     * @return array<mixed>
     */
    private static function map(mixed $value, string $what): array
    {
        if (!\is_array($value) || ([] !== $value && array_is_list($value))) {
            throw InvalidSpaceState::because(\sprintf('%s is a JSON object.', $what));
        }

        return $value;
    }

    private static function text(mixed $value, string $what): string
    {
        if (!\is_string($value)) {
            throw InvalidSpaceState::because(\sprintf('%s is a text.', $what));
        }

        return $value;
    }

    /**
     * @param array<mixed> $values
     * @param list<string> $keys
     */
    private static function onlyKeys(array $values, array $keys, string $where): void
    {
        foreach ($keys as $key) {
            if (!\array_key_exists($key, $values)) {
                throw InvalidSpaceState::because(\sprintf('%s has no "%s".', $where, $key));
            }
        }

        if (\count($values) !== \count($keys)) {
            throw InvalidSpaceState::because(\sprintf('%s takes only: %s.', $where, implode(', ', $keys)));
        }
    }
}
