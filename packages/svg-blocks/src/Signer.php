<?php

declare(strict_types=1);

namespace Phil\SvgBlocks;

use Phil\SvgBlocks\Exception\InvalidConfiguration;
use Phil\Ujo\Block;
use SensitiveParameter;

/**
 * The key of a stored drawing: an HMAC-SHA256 of the block's type, its source and the markup, under a key that
 * HKDF-SHA256 derives from the application's secret with the label `KEY_USAGE`. A drawing whose key does not match
 * was not written by this server for this source — forged by a client, or left behind when the source changed — and
 * is never written in a page.
 *
 * The key is `v3.` and the 43 characters of the HMAC in URL-safe Base64; the prefix names the construction. Comparisons
 * take constant time.
 */
final readonly class Signer
{
    /**
     * The label under which the key of the drawings is derived from the secret: a key made for another use of the
     * same secret never matches.
     */
    public const string KEY_USAGE = 'phil_svg_blocks.drawing_key';

    private const string VERSION = 'v3.';

    private string $key;

    /**
     * @throws InvalidConfiguration when the secret is shorter than 32 bytes
     */
    public function __construct(
        #[SensitiveParameter]
        string $secret,
    ) {
        if (\strlen($secret) < 32) {
            throw InvalidConfiguration::of('secret of the drawing keys', 'at least 32 bytes long');
        }

        $this->key = hash_hkdf('sha256', $secret, 32, self::KEY_USAGE);
    }

    public function sign(string $type, string $source, string $markup): string
    {
        // Each part after its length: no separator a part could hold, so that no other parts give the same message.
        $message = implode('', array_map(static fn (string $part): string => pack('J', \strlen($part)).$part, [$type, $source, $markup]));
        $mac = hash_hmac('sha256', $message, $this->key, true);

        return self::VERSION.sodium_bin2base64($mac, \SODIUM_BASE64_VARIANT_URLSAFE_NO_PADDING);
    }

    /**
     * Whether the markup and its key were written by this server for the block's current source: the closure that
     * `phil/ujo`'s `HtmlRenderer::withStoredMarkup()` takes.
     */
    public function trusts(Block $block, string $markup, string $key): bool
    {
        return hash_equals($this->sign($block->type, Source::of($block), $markup), $key);
    }
}
