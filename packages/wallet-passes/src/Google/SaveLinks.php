<?php

declare(strict_types=1);

namespace Phil\WalletPasses\Google;

use Phil\WalletPasses\Exception\PassRefused;
use Phil\WalletPasses\Exception\SigningFailed;
use Phil\WalletPasses\Internal\Text;
use Psr\Clock\ClockInterface;

/**
 * The link of the "Add to Google Wallet" button, signed by the service account.
 *
 * It holds the identifiers of the object and of its class, nothing else: neither the name of a person nor the message of
 * a barcode is in an address. Create both with `WalletApi` before giving the link. Whoever has the link can save the
 * pass: give it to its holder only.
 */
final readonly class SaveLinks
{
    /** Google advises against longer links: some browsers cut them. */
    public const int MAX_CHARACTERS = 1800;

    private const string ENDPOINT = 'https://pay.google.com/gp/v/save/';

    /** @var non-empty-list<string> */
    private array $origins;

    /**
     * @param non-empty-list<string> $origins the HTTPS origins of the pages that show the button
     *
     * @throws PassRefused when an origin is refused
     */
    public function __construct(
        private ServiceAccount $account,
        array $origins,
        private ClockInterface $clock,
    ) {
        $this->origins = array_map(static fn (string $origin): string => rtrim(Text::https($origin, 'The origin of a page'), '/'), $origins);

        if (array_any($this->origins, static fn (string $origin): bool => 2 !== substr_count($origin, '/'))) {
            throw PassRefused::because('An origin is a scheme and a host, such as "https://example.org", without a path.');
        }
    }

    /**
     * @throws PassRefused   when the origins make the link too long
     * @throws SigningFailed when the key does not sign
     */
    public function linkTo(EventTicketObject|GenericObject $object): string
    {
        $link = self::ENDPOINT.$this->account->sign([
            'iss' => $this->account->clientEmail,
            'aud' => 'google',
            'typ' => 'savetowallet',
            'iat' => $this->clock->now()->getTimestamp(),
            'origins' => $this->origins,
            'payload' => [$object::COLLECTION.'s' => [['id' => $object->id, 'classId' => $object->classId]]],
        ]);

        return \strlen($link) <= self::MAX_CHARACTERS ? $link : throw PassRefused::because('The link to save the pass is too long: give fewer origins.');
    }
}
