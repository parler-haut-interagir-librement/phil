<?php

declare(strict_types=1);

namespace Phil\UxKitBundle\Application\Showcase;

/**
 * The code of an example, read and rewritten at the opening tag of the component it shows.
 */
final readonly class ExampleCode
{
    /** A quoted text is skipped whole: a word inside it is not an attribute. */
    private const string QUOTED = '"[^"]*"|\'[^\']*\'';

    public function __construct(
        public string $code,
        private string $component,
    ) {
    }

    /**
     * The control of a prop, set on what the example gives it, its default otherwise; null when the example does not
     * call the component, or gives the prop an expression no form can send.
     */
    public function control(ShowcaseProp $prop): ?ShowcaseControl
    {
        if (1 !== preg_match($this->tag(), $this->code, $tag)) {
            return null;
        }

        preg_match_all($this->attribute($prop->name), $tag[1], $attributes, \PREG_SET_ORDER | \PREG_UNMATCHED_AS_NULL);

        foreach ($attributes as $attribute) {
            if (null !== $attribute['name']) {
                $text = $this->text($prop, ':' === $attribute['bound'], $attribute['value']);

                return null === $text ? null : $prop->control($text);
            }
        }

        if ($prop->isRequired || null !== $prop->default && !\is_scalar($prop->default)) {
            return null;
        }

        return $prop->control(false === $prop->default ? '0' : (string) $prop->default);
    }

    /**
     * Whether the example gives the component this attribute.
     */
    public function writes(string $attribute): bool
    {
        return $this->with([$attribute => ''])->code !== $this->code;
    }

    /**
     * The code with these attributes in place of its own, each by the name of its prop; an empty one is left out.
     *
     * @param array<string, string> $attributes
     * @param bool                  $isEverywhere whether every tag of the component is rewritten, not the first alone
     */
    public function with(array $attributes, bool $isEverywhere = false): self
    {
        $write = function (array $tag) use ($attributes): string {
            $written = $tag[1];

            foreach ($attributes as $name => $attribute) {
                $written = preg_replace_callback(
                    $this->attribute($name),
                    static fn (array $found): string => '' === ($found['name'] ?? '') ? $found[0] : '',
                    $written,
                ).('' === $attribute ? '' : ' '.$attribute);
            }

            return '<twig:'.$this->component.$written.$tag[2];
        };
        $code = $isEverywhere ? preg_replace_callback($this->tag(), $write, $this->code) : preg_replace_callback($this->tag(), $write, $this->code, 1);

        return new self((string) $code, $this->component);
    }

    private function tag(): string
    {
        return '#<twig:'.preg_quote($this->component, '#').'(?=[\s/>])((?:[^>"\']|'.self::QUOTED.')*?)(\s*/?>)#';
    }

    private function attribute(string $name): string
    {
        return '#'.self::QUOTED.'|\s+(?<bound>:?)(?<name>'.preg_quote($name, '#').')(?:=(?|"(?<value>[^"]*)"|\'(?<value>[^\']*)\'))?(?=[\s/]|$)#';
    }

    /**
     * What a form would send for a value written in the code, or null for an expression.
     */
    private function text(ShowcaseProp $prop, bool $isBound, ?string $value): ?string
    {
        if ($prop->isBoolean()) {
            return match (true) {
                null === $value, $isBound && 'true' === $value => '1',
                $isBound && 'false' === $value => '0',
                default => null,
            };
        }

        if (!$isBound) {
            return $value;
        }

        if ('null' === $value) {
            return '';
        }

        return 1 === preg_match("/^(?:'([^']*)'|(\d+))$/", (string) $value, $literal) ? $literal[2] ?? $literal[1] : null;
    }
}
