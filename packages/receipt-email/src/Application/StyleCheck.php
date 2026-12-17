<?php

declare(strict_types=1);

namespace Phil\ReceiptEmail\Application;

use Phil\ReceiptEmail\Domain\Exception\InvalidReceipt;
use Phil\ReceiptEmail\Domain\Exception\NotTransactional;

/**
 * Checks the CSS of a receipt — a `style` element or attribute — read as a browser tokenizes it (CSS Syntax Level 3):
 * comments dropped and escapes decoded, so that `u\72l(` is a `url()` and `@\69mport` an import.
 *
 * - Every `url()` shows a `cid:` source; a `url()` the browser would not read (a space, a quote or a parenthesis
 *   inside) is refused as well, its source undetermined.
 * - Only the functions of {@see self::FUNCTIONS}, and those the application adds, are called: `image-set()`, `src()`,
 *   `image()` or `expression()` load from a string or run, and an unknown function might. The functions of
 *   {@see self::LOADING} are never added.
 * - Only the at-rules of {@see self::AT_RULES} are held: no `@import`, no `@namespace`.
 *
 * @internal
 */
final readonly class StyleCheck
{
    /** The functions that load nothing, `url()` aside: values, colours, transforms, gradients, selectors, fonts. */
    private const array FUNCTIONS = [
        'rgb', 'rgba', 'hsl', 'hsla', 'hwb', 'lab', 'lch', 'oklab', 'oklch', 'color', 'color-mix', 'light-dark',
        'calc', 'min', 'max', 'clamp', 'round', 'mod', 'rem', 'abs', 'sign', 'var', 'env',
        'linear-gradient', 'radial-gradient', 'conic-gradient', 'repeating-linear-gradient', 'repeating-radial-gradient',
        'repeating-conic-gradient', '-webkit-linear-gradient', '-webkit-radial-gradient',
        'matrix', 'matrix3d', 'translate', 'translatex', 'translatey', 'translatez', 'translate3d', 'scale', 'scalex',
        'scaley', 'scalez', 'scale3d', 'rotate', 'rotatex', 'rotatey', 'rotatez', 'rotate3d', 'skew', 'skewx', 'skewy',
        'perspective', 'blur', 'brightness', 'contrast', 'drop-shadow', 'grayscale', 'hue-rotate', 'invert', 'opacity',
        'saturate', 'sepia', 'cubic-bezier', 'steps', 'linear', 'repeat', 'minmax', 'fit-content', 'counter', 'counters',
        'local', 'format', 'not', 'is', 'where', 'has', 'nth-child', 'nth-last-child', 'nth-of-type', 'nth-last-of-type',
        'lang', 'dir', 'selector',
    ];

    /** The functions that load from a string, an element or a worklet, or run: an application cannot allow them. */
    private const array LOADING = [
        'url', 'src', 'image', 'image-set', '-webkit-image-set', 'cross-fade', '-webkit-cross-fade', 'element',
        '-moz-element', 'paint', 'expression',
    ];

    /** The at-rules that load nothing but through a `url()`, which is checked. */
    private const array AT_RULES = ['media', 'supports', 'charset', 'font-face', 'keyframes', '-webkit-keyframes', 'page', 'layer', 'container'];

    private const string WHITESPACE = " \t\n\r\f";

    /** @var list<string> */
    private array $functions;

    /**
     * @param list<string> $extraFunctions the functions the application allows besides {@see self::FUNCTIONS}, by name,
     *                                     case ignored
     *
     * @throws InvalidReceipt when a name is no CSS name, or names a function that loads
     */
    public function __construct(array $extraFunctions = [])
    {
        $functions = self::FUNCTIONS;

        foreach ($extraFunctions as $function) {
            $name = strtolower($function);

            if (1 !== preg_match('/^-{0,2}[a-z_][a-z0-9_-]*$/D', $name)) {
                throw InvalidReceipt::because(\sprintf('"%s" is not the name of a CSS function.', $function));
            }

            if (\in_array($name, self::LOADING, true)) {
                throw InvalidReceipt::because(\sprintf('A receipt never calls "%s()", which loads or runs.', $name));
            }

            $functions[] = $name;
        }

        $this->functions = $functions;
    }

    /**
     * @throws NotTransactional
     */
    public function check(string $css): void
    {
        $length = \strlen($css);
        $at = 0;
        // The functions open at this point, innermost last: a string inside a url() is its source.
        $open = [];

        while ($at < $length) {
            $char = $css[$at];

            if ('/' === $char && '*' === ($css[$at + 1] ?? '')) {
                $end = strpos($css, '*/', $at + 2);
                $at = false === $end ? $length : $end + 2;
            } elseif ('"' === $char || "'" === $char) {
                $source = $this->string($css, $at);

                if ('url' === end($open)) {
                    $this->embedded($source);
                }
            } elseif ('@' === $char && $this->startsName($css, $at + 1)) {
                ++$at;
                $this->atRule(strtolower($this->name($css, $at)));
            } elseif ($this->startsName($css, $at)) {
                $this->word($css, $at, $open);
            } else {
                if ('(' === $char) {
                    $open[] = '';
                } elseif (')' === $char) {
                    array_pop($open);
                }

                ++$at;
            }
        }
    }

    /**
     * Reads a name, and opens the function it calls when "(" follows it.
     *
     * @param list<string> $open
     *
     * @throws NotTransactional
     */
    private function word(string $css, int &$at, array &$open): void
    {
        $name = strtolower($this->name($css, $at));

        if ('(' !== ($css[$at] ?? '')) {
            return;
        }

        ++$at;
        $function = $this->function($name, $css, $at, end($open));

        if (null !== $function) {
            $open[] = $function;
        }
    }

    /**
     * @return string|null the function now open, or null once a url() written without quotes is read whole, ")"
     *                     included
     *
     * @throws NotTransactional
     */
    private function function(string $name, string $css, int &$at, string|false $outer): ?string
    {
        if ('url' === $outer) {
            throw NotTransactional::because(\sprintf('A style of a receipt takes the source of a url() from a string or as written: no "%s()" inside.', $name));
        }

        if ('url' === $name) {
            $at += strspn($css, self::WHITESPACE, $at);

            if ('"' === ($css[$at] ?? '') || "'" === ($css[$at] ?? '')) {
                return 'url';
            }

            $this->embedded($this->url($css, $at));

            return null;
        }

        if (!\in_array($name, $this->functions, true)) {
            throw NotTransactional::because(\sprintf('A style of a receipt calls only CSS functions that load nothing: no "%s()".', $name));
        }

        return $name;
    }

    /**
     * @throws NotTransactional
     */
    private function atRule(string $name): void
    {
        if ('import' === $name) {
            throw NotTransactional::because('A receipt loads no style sheet: no "@import".');
        }

        if (!\in_array($name, self::AT_RULES, true)) {
            throw NotTransactional::because(\sprintf('A style of a receipt holds only at-rules that load nothing: no "@%s".', $name));
        }
    }

    /**
     * @throws NotTransactional
     */
    private function embedded(string $source): void
    {
        if (!str_starts_with(strtolower(trim($source)), 'cid:')) {
            throw NotTransactional::because('A style\'s image of a receipt is embedded and shown as "cid:", never loaded from an address: no tracking pixel.');
        }
    }

    /**
     * Whether a name starts here: a letter, "_", a character past ASCII or an escape, after one "-" or two.
     */
    private function startsName(string $css, int $at): bool
    {
        if ('-' === ($css[$at] ?? '')) {
            ++$at;

            if ('-' === ($css[$at] ?? '')) {
                return true;
            }
        }

        $char = $css[$at] ?? '';

        return 1 === preg_match('/^[a-zA-Z_\x80-\xff]$/', $char) || $this->escapes($css, $at);
    }

    /**
     * Whether a "\" here escapes what follows: a line break, or the end, is never escaped.
     */
    private function escapes(string $css, int $at): bool
    {
        return '\\' === ($css[$at] ?? '') && !\in_array($css[$at + 1] ?? "\n", ["\n", "\r", "\f"], true);
    }

    private function name(string $css, int &$at): string
    {
        $name = '';

        while (true) {
            preg_match('/\G[a-zA-Z0-9_\x80-\xff-]*/', $css, $run, 0, $at);
            $part = $run[0] ?? '';
            $name .= $part;
            $at += \strlen($part);

            if (!$this->escapes($css, $at)) {
                return $name;
            }

            ++$at;
            $name .= $this->escape($css, $at);
        }
    }

    /**
     * A quoted string, its escapes decoded; one cut by a line break or the end stops there, as a browser stops it.
     */
    private function string(string $css, int &$at): string
    {
        $quote = $css[$at++];
        $value = '';
        $length = \strlen($css);

        while ($at < $length) {
            $char = $css[$at];

            if ($quote === $char) {
                ++$at;

                break;
            }

            if ("\n" === $char || "\r" === $char || "\f" === $char) {
                break;
            }

            ++$at;

            if ('\\' !== $char) {
                $value .= $char;
            } elseif (\in_array($css[$at] ?? '', ["\n", "\r", "\f"], true)) {
                // A "\" before a line break carries the string on to the next line.
                $at += "\r\n" === substr($css, $at, 2) ? 2 : 1;
            } elseif ($at < $length) {
                $value .= $this->escape($css, $at);
            }
        }

        return $value;
    }

    /**
     * The source of a url() written without quotes, from its first character up to ")".
     *
     * @throws NotTransactional when a browser would not read it: its source is undetermined
     */
    private function url(string $css, int &$at): string
    {
        $value = '';
        $length = \strlen($css);

        while ($at < $length) {
            $char = $css[$at];

            if (')' === $char) {
                ++$at;

                return $value;
            }

            if (str_contains(self::WHITESPACE, $char)) {
                $at += strspn($css, self::WHITESPACE, $at);

                if ($at < $length && ')' !== $css[$at]) {
                    $this->embedded('');
                }

                continue;
            }

            if ('"' === $char || "'" === $char || '(' === $char || 1 === preg_match('/^[\x00-\x08\x0b\x0e-\x1f\x7f]$/', $char)) {
                $this->embedded('');
            }

            if ('\\' === $char) {
                if (!$this->escapes($css, $at)) {
                    $this->embedded('');
                }

                ++$at;
                $value .= $this->escape($css, $at);

                continue;
            }

            $value .= $char;
            ++$at;
        }

        return $value;
    }

    /**
     * The character an escape stands for, from just after its "\": up to six hexadecimal digits and one space, or the
     * next character as itself. A character past ASCII is kept as "\u{FFFD}": no name nor scheme checked holds one.
     */
    private function escape(string $css, int &$at): string
    {
        $hex = strspn($css, '0123456789abcdefABCDEF', $at, 6);

        if (0 === $hex) {
            return $css[$at++] ?? "\u{FFFD}";
        }

        $code = (int) hexdec(substr($css, $at, $hex));
        $at += $hex;

        if ("\r\n" === substr($css, $at, 2)) {
            $at += 2;
        } elseif (str_contains(self::WHITESPACE, $css[$at] ?? 'x')) {
            ++$at;
        }

        return $code > 0 && $code < 0x80 ? \chr($code) : "\u{FFFD}";
    }
}
