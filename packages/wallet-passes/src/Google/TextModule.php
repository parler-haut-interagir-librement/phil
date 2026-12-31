<?php

declare(strict_types=1);

namespace Phil\WalletPasses\Google;

use Phil\WalletPasses\Exception\PassRefused;
use Phil\WalletPasses\Internal\GoogleValues;
use Phil\WalletPasses\LocalizedText;

/**
 * A label and its text on a generic pass.
 */
final readonly class TextModule
{
    public function __construct(
        public string $id,
        public LocalizedText $header,
        public LocalizedText $body,
    ) {
        if (1 !== preg_match('/^[A-Za-z0-9_-]{1,64}$/D', $id)) {
            throw PassRefused::because('The identifier of a text has 1 to 64 letters, digits, hyphens or underscores.');
        }
    }

    /**
     * @internal
     *
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return ['id' => $this->id, 'localizedHeader' => GoogleValues::text($this->header), 'localizedBody' => GoogleValues::text($this->body)];
    }
}
