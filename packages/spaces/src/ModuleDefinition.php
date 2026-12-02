<?php

declare(strict_types=1);

namespace Phil\Spaces;

use Phil\Spaces\Exception\InvalidModule;
use Phil\Spaces\Exception\InvalidSetting;

/**
 * What a module brings to a space, declared once by the bundle that provides it: its name and label, the kinds of space
 * it applies to, the modules it needs, its permissions with their default roles, its settings and its tab.
 *
 * Built in code or read from configuration by fromArray().
 */
final readonly class ModuleDefinition
{
    public const int MAX_KINDS = 16;

    public const int MAX_REQUIRES = 16;

    public const int MAX_PERMISSIONS = 64;

    public const int MAX_SETTINGS = 64;

    private const array KEYS = ['name', 'label', 'kinds', 'requires', 'permissions', 'settings', 'tab'];

    public string $name;

    public string $label;

    /** @var list<string> */
    public array $kinds;

    /** @var list<string> */
    public array $requires;

    /** @var array<string, Permission> by name */
    public array $permissions;

    /** @var array<string, SettingDefinition> by name */
    public array $settings;

    /**
     * @param list<string>            $kinds       the kinds of space it applies to; none means every kind
     * @param list<string>            $requires    the modules a space enables before this one
     * @param list<Permission>        $permissions each named after this module
     * @param list<SettingDefinition> $settings
     */
    public function __construct(
        string $name,
        string $label,
        array $kinds = [],
        array $requires = [],
        array $permissions = [],
        array $settings = [],
        public ?Tab $tab = null,
    ) {
        $this->name = Identifier::definitionName($name, 'module');
        $this->label = Identifier::label($label);
        $this->kinds = $this->names($kinds, self::MAX_KINDS, 'kind of space', $this->name);
        $this->requires = $this->names($requires, self::MAX_REQUIRES, 'module', $this->name);

        if (\in_array($this->name, $this->requires, true)) {
            throw InvalidModule::because(\sprintf('The module "%s" requires itself.', $this->name));
        }

        if (\count($permissions) > self::MAX_PERMISSIONS) {
            throw InvalidModule::because(\sprintf('The module "%s" declares more than %d permissions.', $this->name, self::MAX_PERMISSIONS));
        }

        $byName = [];

        foreach ($permissions as $permission) {
            if ($permission->module !== $this->name) {
                throw InvalidModule::because(\sprintf('The permission "%s" does not start with the name of its module, "%s.".', $permission->name, $this->name));
            }

            if (isset($byName[$permission->name])) {
                throw InvalidModule::because(\sprintf('The module "%s" declares the permission "%s" twice.', $this->name, $permission->name));
            }

            $byName[$permission->name] = $permission;
        }

        $this->permissions = $byName;

        if (\count($settings) > self::MAX_SETTINGS) {
            throw InvalidModule::because(\sprintf('The module "%s" declares more than %d settings.', $this->name, self::MAX_SETTINGS));
        }

        $settingsByName = [];

        foreach ($settings as $setting) {
            if (isset($settingsByName[$setting->name])) {
                throw InvalidModule::because(\sprintf('The module "%s" declares the setting "%s" twice.', $this->name, $setting->name));
            }

            $settingsByName[$setting->name] = $setting;
        }

        $this->settings = $settingsByName;

        if ($this->tab instanceof Tab && \in_array($this->name, [...$this->tab->before, ...$this->tab->after], true)) {
            throw InvalidModule::because(\sprintf('The tab of the module "%s" is placed against itself.', $this->name));
        }
    }

    /**
     * Reads a definition from a decoded YAML or JSON configuration, strictly: an unknown key, a wrong type or a value
     * beyond its bounds is refused with InvalidModule.
     *
     * @param array<mixed> $definition
     */
    public static function fromArray(array $definition): self
    {
        self::onlyKeys($definition, self::KEYS, 'A module definition');
        $name = self::string($definition, 'name', 'A module definition');
        $where = \sprintf('The module "%s"', Identifier::excerpt($name));

        return new self(
            $name,
            self::string($definition, 'label', $where),
            self::stringList($definition['kinds'] ?? [], $where.' "kinds"'),
            self::stringList($definition['requires'] ?? [], $where.' "requires"'),
            self::permissionsFrom($definition['permissions'] ?? [], $where),
            self::settingsFrom($definition['settings'] ?? [], $where),
            self::tabFrom($definition['tab'] ?? null, $where),
        );
    }

    public function appliesTo(string $kind): bool
    {
        return [] === $this->kinds || \in_array($kind, $this->kinds, true);
    }

    public function setting(string $name): SettingDefinition
    {
        return $this->settings[$name] ?? throw InvalidSetting::because(\sprintf('The module "%s" has no setting "%s".', $this->name, Identifier::excerpt($name)));
    }

    /**
     * @param list<string> $names
     *
     * @return list<string>
     */
    private function names(array $names, int $max, string $what, string $module): array
    {
        if (\count($names) > $max) {
            throw InvalidModule::because(\sprintf('The module "%s" names more than %d of %s.', $module, $max, $what));
        }

        $unique = [];

        foreach ($names as $name) {
            $unique[Identifier::definitionName($name, $what)] = true;
        }

        return array_keys($unique);
    }

    /**
     * @return list<Permission>
     */
    private static function permissionsFrom(mixed $permissions, string $where): array
    {
        if (!\is_array($permissions) || \count($permissions) > self::MAX_PERMISSIONS) {
            throw InvalidModule::because(\sprintf('%s "permissions" maps at most %d permissions to their default roles.', $where, self::MAX_PERMISSIONS));
        }

        $list = [];

        foreach ($permissions as $name => $roles) {
            if (!\is_string($name)) {
                throw InvalidModule::because(\sprintf('%s "permissions" maps permission names to lists of roles.', $where));
            }

            $list[] = new Permission($name, self::stringList($roles, \sprintf('%s permission "%s"', $where, Identifier::excerpt($name))));
        }

        return $list;
    }

    /**
     * @return list<SettingDefinition>
     */
    private static function settingsFrom(mixed $settings, string $where): array
    {
        if (!\is_array($settings) || \count($settings) > self::MAX_SETTINGS) {
            throw InvalidModule::because(\sprintf('%s "settings" maps at most %d setting names to their definitions.', $where, self::MAX_SETTINGS));
        }

        $list = [];

        foreach ($settings as $name => $setting) {
            if (!\is_string($name) || !\is_array($setting)) {
                throw InvalidModule::because(\sprintf('%s "settings" maps setting names to definitions.', $where));
            }

            $list[] = self::settingFrom($name, $setting, \sprintf('%s setting "%s"', $where, Identifier::excerpt($name)));
        }

        return $list;
    }

    /**
     * @param array<mixed> $setting
     */
    private static function settingFrom(string $name, array $setting, string $where): SettingDefinition
    {
        $type = SettingType::tryFrom(self::string($setting, 'type', $where))
            ?? throw InvalidModule::because(\sprintf('%s has a type of: boolean, integer, text or choice.', $where));
        $default = $setting['default'] ?? null;

        switch ($type) {
            case SettingType::Boolean:
                self::onlyKeys($setting, ['type', 'default'], $where);

                if (!\is_bool($default)) {
                    throw InvalidModule::because(\sprintf('%s has a default of true or false.', $where));
                }

                return SettingDefinition::boolean($name, $default);

            case SettingType::Integer:
                self::onlyKeys($setting, ['type', 'default', 'min', 'max'], $where);

                return SettingDefinition::integer($name, self::integer($setting, 'default', $where), self::integer($setting, 'min', $where), self::integer($setting, 'max', $where));

            case SettingType::Text:
                self::onlyKeys($setting, ['type', 'default', 'max_length'], $where);

                return SettingDefinition::text($name, self::string($setting, 'default', $where, true), self::integer($setting, 'max_length', $where));

            case SettingType::Choice:
                self::onlyKeys($setting, ['type', 'default', 'choices'], $where);

                return SettingDefinition::choice($name, self::string($setting, 'default', $where), self::stringList($setting['choices'] ?? null, $where.' "choices"'));
        }
    }

    private static function tabFrom(mixed $tab, string $where): ?Tab
    {
        if (null === $tab) {
            return null;
        }

        if (!\is_array($tab)) {
            throw InvalidModule::because(\sprintf('%s "tab" is a map of route, label, before and after.', $where));
        }

        self::onlyKeys($tab, ['route', 'label', 'before', 'after'], $where.' "tab"');

        return new Tab(
            self::string($tab, 'route', $where.' "tab"'),
            self::string($tab, 'label', $where.' "tab"'),
            self::stringList($tab['before'] ?? [], $where.' "tab" "before"'),
            self::stringList($tab['after'] ?? [], $where.' "tab" "after"'),
        );
    }

    /**
     * @param array<mixed> $values
     * @param list<string> $keys
     */
    private static function onlyKeys(array $values, array $keys, string $where): void
    {
        foreach (array_keys($values) as $key) {
            if (!\in_array($key, $keys, true)) {
                throw InvalidModule::because(\sprintf('%s has an unknown key "%s"; it takes: %s.', $where, Identifier::excerpt((string) $key), implode(', ', $keys)));
            }
        }
    }

    /**
     * @param array<mixed> $values
     */
    private static function string(array $values, string $key, string $where, bool $mayBeEmpty = false): string
    {
        $value = $values[$key] ?? null;

        if (!\is_string($value) || (!$mayBeEmpty && '' === $value)) {
            throw InvalidModule::because(\sprintf('%s has a "%s" that is a text.', $where, $key));
        }

        return $value;
    }

    /**
     * @param array<mixed> $values
     */
    private static function integer(array $values, string $key, string $where): int
    {
        $value = $values[$key] ?? null;

        if (!\is_int($value)) {
            throw InvalidModule::because(\sprintf('%s has a "%s" that is a whole number.', $where, $key));
        }

        return $value;
    }

    /**
     * @return list<string>
     */
    private static function stringList(mixed $values, string $where): array
    {
        if (!\is_array($values) || !array_is_list($values) || \count($values) > SettingDefinition::MAX_CHOICES) {
            throw InvalidModule::because(\sprintf('%s is a list of at most %d names.', $where, SettingDefinition::MAX_CHOICES));
        }

        foreach ($values as $value) {
            if (!\is_string($value)) {
                throw InvalidModule::because(\sprintf('%s is a list of names.', $where));
            }
        }

        /** @var list<string> $values */
        return $values;
    }
}
