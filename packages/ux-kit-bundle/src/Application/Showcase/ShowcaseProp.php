<?php

declare(strict_types=1);

namespace Phil\UxKitBundle\Application\Showcase;

/**
 * A prop of the component of a recipe, as its `component.json` declares it.
 */
final readonly class ShowcaseProp
{
    /**
     * @param list<string|int> $values            the closed list of what it takes; empty for a boolean or an open type
     * @param bool             $isClosed          whether it opens or plays the example as the page loads: it never varies
     * @param string           $descriptionLocale the language of its description
     */
    public function __construct(
        public string $name,
        public string $type,
        public string $description,
        public mixed $default = null,
        public bool $isRequired = false,
        public array $values = [],
        public bool $isClosed = false,
        public string $descriptionLocale = 'en',
    ) {
    }

    public function isBoolean(): bool
    {
        return 'bool' === $this->type;
    }

    /**
     * What a reader may choose: nothing for a prop without a closed list, null first where it is the default.
     *
     * @return list<string|int|bool|null>
     */
    public function choices(): array
    {
        if ($this->isClosed) {
            return [];
        }

        if ($this->isBoolean()) {
            return [false, true];
        }

        // An empty text of the list is a choice of its own: null would be sent as the same value.
        if (null === $this->default && !$this->isRequired && [] !== $this->values && !\in_array('', $this->values, true)) {
            return [null, ...$this->values];
        }

        return $this->values;
    }

    /**
     * The control set on the choice a form sends as this text, or null when the text is none of them.
     */
    public function control(string $text): ?ShowcaseControl
    {
        $choices = $this->choices();

        foreach (\count($choices) > 1 ? $choices : [] as $choice) {
            $control = new ShowcaseControl($this, $choice);

            if ($text === $control->text()) {
                return $control;
            }
        }

        return null;
    }

    /**
     * The default value as a template writes it.
     */
    public function defaultLabel(): string
    {
        return \is_string($this->default)
            ? "'".$this->default."'"
            : json_encode($this->default, \JSON_THROW_ON_ERROR | \JSON_UNESCAPED_SLASHES | \JSON_UNESCAPED_UNICODE);
    }
}
