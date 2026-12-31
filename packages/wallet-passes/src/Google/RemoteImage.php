<?php

declare(strict_types=1);

namespace Phil\WalletPasses\Google;

use Phil\WalletPasses\Internal\GoogleValues;
use Phil\WalletPasses\Internal\Text;
use Phil\WalletPasses\LocalizedText;

/**
 * An image Google fetches from the application, with the text TalkBack says for it.
 */
final readonly class RemoteImage
{
    public string $url;

    public function __construct(
        string $url,
        public LocalizedText $description,
    ) {
        $this->url = Text::https($url, 'The address of an image');
    }

    /**
     * @internal
     *
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return ['sourceUri' => ['uri' => $this->url], 'contentDescription' => GoogleValues::text($this->description)];
    }
}
