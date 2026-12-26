<?php

declare(strict_types=1);

namespace Phil\ThemeBuilder\Format;

use JsonException;
use Phil\ThemeBuilder\Exception\UnreadableThemeFile;
use Phil\ThemeBuilder\Theme;
use Phil\ThemeBuilder\ThemeBuilder;
use Phil\UxCss\Exception\InvalidColor;
use Phil\UxCss\Token\DesignTokens;
use Phil\UxCss\Token\TokenSheet;

/**
 * A theme as a file of the Design Tokens Community Group (2025.10), written as phil/ux-css writes its own tokens and
 * read back: `--phil-color-text-muted` is the token `text-muted` of the group `color`, and the value of the dark scheme
 * is in the extension of the token.
 */
final readonly class DtcgFormat
{
    /** The largest file read, in bytes. */
    public const int MAX_BYTES = 524288;

    /** The longest path followed or named, in bytes: every token under a long group would repeat its name. */
    private const int MAX_PATH = 256;

    private const int MAX_TOKENS = 2000;

    public function __construct(private ThemeBuilder $builder)
    {
    }

    /**
     * The overrides of the theme, or every token with them.
     *
     * @throws InvalidColor
     * @throws JsonException
     */
    public function write(Theme $theme, bool $everyToken = false): string
    {
        $tokens = DesignTokens::fromSheet($theme->sheet);

        if ($everyToken) {
            return $tokens->toJson();
        }

        $groups = [];

        foreach ($tokens->toArray() as $group => $members) {
            if (!\is_array($members)) {
                continue;
            }

            foreach ($members as $name => $token) {
                $property = \is_array($token) ? $this->extension($token)['property'] ?? null : null;

                if (\is_string($property) && isset($theme->declarations[$property])) {
                    $groups[$group][$name] = $token;
                }
            }
        }

        $document = [
            '$description' => 'The overrides of a theme on the tokens of phil-ux.',
            ...array_map(static fn (array $members): object => (object) $members, $groups),
        ];

        return json_encode((object) $document, \JSON_PRETTY_PRINT | \JSON_UNESCAPED_SLASHES | \JSON_UNESCAPED_UNICODE | \JSON_THROW_ON_ERROR)."\n";
    }

    /**
     * The theme of a file, checked. A token that says what the theme says already is not an override; one that cannot be
     * read is left out and named.
     *
     * @throws UnreadableThemeFile
     * @throws InvalidColor        when a token sheet of the builder holds a malformed OKLCH colour
     */
    public function read(string $json): ImportedTheme
    {
        if (\strlen($json) > self::MAX_BYTES) {
            throw UnreadableThemeFile::tooLarge(self::MAX_BYTES);
        }

        try {
            $document = json_decode($json, true, 64, \JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            throw UnreadableThemeFile::notDtcg();
        }

        if (!\is_array($document) || ([] !== $document && array_is_list($document))) {
            throw UnreadableThemeFile::notDtcg();
        }

        $sheet = $this->builder->sheet();
        $ours = DesignTokens::fromSheet($sheet)->toArray();
        $value = new DtcgValue($sheet);
        $declarations = [];
        $skipped = [];

        foreach ($this->tokens($document) as $path => [$type, $token]) {
            // A token named `5` at the root is an integer key.
            $path = (string) $path;
            $property = '--phil-'.str_replace('.', '-', str_ends_with($path, '.$root') ? substr($path, 0, -6) : $path);

            if (!self::declares($sheet, $property)) {
                $skipped[$path] = SkipReason::Unknown;

                continue;
            }

            $css = $this->css($value, $type, $token, $property);

            if ($css instanceof SkipReason) {
                $skipped[$path] = $css;
            } elseif (\strlen($css) > ThemeBuilder::MAX_VALUE_LENGTH) {
                $skipped[$path] = SkipReason::Unsupported;
            } elseif ($css !== $this->ownCss($value, $property, $ours)) {
                $declarations[$property] = $css;
            }
        }

        return new ImportedTheme($this->builder->theme($declarations), $skipped);
    }

    /**
     * The tokens of the document by path, their type inherited from their groups; a group whose path is too long stands
     * for all it holds, under a name no sheet declares.
     *
     * @param array<array-key, mixed> $document
     *
     * @return array<array-key, array{string|null, array<array-key, mixed>}>
     *
     * @throws UnreadableThemeFile
     */
    private function tokens(array $document): array
    {
        $tokens = [];
        $pending = [['', null, $document]];

        while ([] !== $pending) {
            [$path, $inherited, $node] = array_pop($pending);
            $type = \is_string($node['$type'] ?? null) ? $node['$type'] : $inherited;
            $isTooLong = \strlen($path) > self::MAX_PATH;

            if ($isTooLong || ('' !== $path && \array_key_exists('$value', $node))) {
                $tokens[$isTooLong ? mb_strcut($path, 0, self::MAX_PATH, 'UTF-8').'…' : $path] = [$type, $node];

                if (\count($tokens) > self::MAX_TOKENS) {
                    throw UnreadableThemeFile::tooManyTokens(self::MAX_TOKENS);
                }

                continue;
            }

            foreach (array_reverse($node, true) as $name => $child) {
                $name = (string) $name;

                if (\is_array($child) && ('$root' === $name || !str_starts_with($name, '$'))) {
                    $pending[] = ['' === $path ? $name : $path.'.'.$name, $type, $child];
                }
            }
        }

        return $tokens;
    }

    /**
     * @param array<array-key, mixed> $token
     *
     * @throws InvalidColor
     */
    private function css(DtcgValue $value, ?string $type, array $token, string $property): string|SkipReason
    {
        $light = $value->css($type, $token['$value'], $property);
        $extension = $this->extension($token);

        if ($light instanceof SkipReason || !\array_key_exists('dark', $extension)) {
            return $light;
        }

        $dark = $value->css($type, $extension['dark'], $property);

        if ($dark instanceof SkipReason) {
            return $dark;
        }

        if ($light === $dark) {
            return $light;
        }

        // `light-dark()` holds two colours, nothing else; an alias may leave the type to the token it names.
        $isColor = 'color' === $type || (null === $type && str_starts_with($property, '--phil-color-'));

        return $isColor ? \sprintf('light-dark(%s, %s)', $light, $dark) : SkipReason::Unsupported;
    }

    /**
     * What the token of the sheets for a property gives, read the same way; null when they have none.
     *
     * @param array<array-key, mixed> $sheetTokens as `DesignTokens` writes them
     *
     * @throws InvalidColor
     */
    private function ownCss(DtcgValue $value, string $property, array $sheetTokens): ?string
    {
        [$group, $name] = [...explode('-', substr($property, 7), 2), '$root'];
        $members = $sheetTokens[$group] ?? null;
        $token = \is_array($members) ? $members[$name] ?? null : null;

        if (!\is_array($token) || !\array_key_exists('$value', $token)) {
            return null;
        }

        $css = $this->css($value, \is_string($token['$type'] ?? null) ? $token['$type'] : null, $token, $property);

        return \is_string($css) ? $css : null;
    }

    /**
     * @internal a property of the sheets, or a tone or a member of the role `accent`, which `ThemeBuilder::palette()` adds
     */
    public static function declares(TokenSheet $sheet, string $property): bool
    {
        return $sheet->has($property)
            || 1 === preg_match('/^--phil-(?:accent-\d{2}|color-accent-(?:fill|border|on)-(?:quiet|loud))$/D', $property);
    }

    /**
     * @param array<array-key, mixed> $token
     *
     * @return array<array-key, mixed>
     */
    private function extension(array $token): array
    {
        $extensions = $token['$extensions'] ?? null;
        $ours = \is_array($extensions) ? $extensions[DesignTokens::EXTENSION] ?? null : null;

        return \is_array($ours) ? $ours : [];
    }
}
