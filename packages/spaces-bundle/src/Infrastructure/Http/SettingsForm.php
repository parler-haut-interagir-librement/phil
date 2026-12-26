<?php

declare(strict_types=1);

namespace Phil\SpacesBundle\Infrastructure\Http;

use Phil\Spaces\Exception\InvalidSetting;
use Phil\Spaces\ModuleDefinition;
use Phil\Spaces\SettingDefinition;
use Phil\Spaces\SettingType;
use Symfony\Component\HttpFoundation\Request;

/**
 * The settings of a module as the fields of a form, and what the form sent as values.
 */
final readonly class SettingsForm
{
    /** A longer text is written in a field of several lines. */
    private const int MAX_LINE = 255;

    public function __construct(
        private ModuleLabels $labels,
    ) {
    }

    /**
     * What the form sent, by setting. A box not ticked is not sent: it reads as "0". Any other field missing is left
     * out, and its setting does not change.
     *
     * @return array<string, mixed>
     */
    public function read(ModuleDefinition $module, Request $request): array
    {
        $sent = $request->request->all('settings');
        $values = [];

        foreach ($module->settings as $name => $setting) {
            if (SettingType::Boolean === $setting->type) {
                $values[$name] = $sent[$name] ?? '0';
            } elseif (\array_key_exists($name, $sent)) {
                $values[$name] = $this->normalize($setting, $sent[$name]);
            }
        }

        return $values;
    }

    /**
     * The settings whose value is refused.
     *
     * @param array<string, mixed> $values
     *
     * @return list<string>
     */
    public function refused(ModuleDefinition $module, array $values): array
    {
        $refused = [];

        foreach ($values as $name => $value) {
            try {
                $module->setting($name)->check($value);
            } catch (InvalidSetting) {
                $refused[] = $name;
            }
        }

        return $refused;
    }

    /**
     * @param array<string, mixed> $values  the value shown of every setting
     * @param list<string>         $refused
     *
     * @return list<array<string, mixed>>
     */
    public function fields(ModuleDefinition $module, array $values, array $refused = []): array
    {
        $fields = [];

        foreach ($module->settings as $name => $setting) {
            $value = $values[$name] ?? $setting->default;
            $text = match (true) {
                \is_bool($value) => $value ? '1' : '0',
                \is_scalar($value) => (string) $value,
                default => '',
            };
            $choices = [];

            foreach ($setting->choices as $choice) {
                $choices[$choice] = $this->labels->choice($module, $name, $choice);
            }

            $fields[] = [
                'name' => $name,
                'label' => $this->labels->setting($module, $name),
                'type' => $setting->type->value,
                'value' => $text,
                'min' => $setting->min,
                'max' => $setting->max,
                'max_length' => $setting->maxLength,
                'multiline' => $setting->maxLength > self::MAX_LINE || str_contains($text, "\n"),
                'choices' => $choices,
                'refused' => \in_array($name, $refused, true),
            ];
        }

        return $fields;
    }

    /**
     * A browser ends the lines of a text by CRLF, and people leave a space around a number.
     */
    private function normalize(SettingDefinition $setting, mixed $value): mixed
    {
        if (!\is_string($value)) {
            return $value;
        }

        return match ($setting->type) {
            SettingType::Text => str_replace(["\r\n", "\r"], "\n", $value),
            SettingType::Integer => trim($value),
            default => $value,
        };
    }
}
