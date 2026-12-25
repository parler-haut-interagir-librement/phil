<?php

declare(strict_types=1);

namespace Phil\DigitalDownloads;

use DateInterval;
use Phil\DigitalDownloads\Contract\Catalog;
use Phil\DigitalDownloads\Contract\EntitlementStore;
use Phil\DigitalDownloads\Exception\DownloadRefused;
use Phil\DigitalDownloads\Exception\InvalidDownload;
use Phil\PdfWatermark\Exception\InvalidMark;
use Phil\PdfWatermark\Mark;
use Psr\Clock\ClockInterface;
use SensitiveParameter;
use Symfony\Component\HttpFoundation\Exception\ExpiredSignedUriException;
use Symfony\Component\HttpFoundation\Exception\SignedUriException;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\UriSigner;

/**
 * Grants the files of a product when an order is paid, revokes them when it is refunded, and delivers them: each buyer
 * has one download page, at a secret address sent to their email, which needs no account and lists every purchase
 * made with that address; from it, the buyer gets download links signed for a few minutes, as often as they like. No
 * download is counted and nothing locks the files.
 */
final readonly class Downloads
{
    public const int MIN_LIFETIME = 60;

    public const int MAX_LIFETIME = 86_400;

    /**
     * @param UriSigner $signer   signs and checks the download links, with the application's secret
     * @param int       $lifetime how long a download link works, in seconds, from 60 to 86 400
     */
    public function __construct(
        private EntitlementStore $store,
        private Catalog $catalog,
        private UriSigner $signer,
        private ClockInterface $clock,
        private int $lifetime = 900,
    ) {
        if ($lifetime < self::MIN_LIFETIME || $lifetime > self::MAX_LIFETIME) {
            throw InvalidDownload::because(\sprintf('A download link works for %d to %d seconds.', self::MIN_LIFETIME, self::MAX_LIFETIME));
        }
    }

    /**
     * Grants the product's files on sale now to the address, for the order: called once the order is paid. The same
     * order and product grant once, however often this is called.
     *
     * @param string|null $buyer the name stamped on the product's PDF; the address when `null`
     *
     * @throws InvalidDownload when the catalogue has no such product, or a value is malformed: a name `stampedName()`
     *                         refuses is one
     */
    public function grant(string $order, string $email, string $product, ?string $buyer = null): Entitlement
    {
        Identifier::check($order, 'an order');
        $email = Email::normalize($email);
        $sold = $this->catalog->product(Identifier::check($product, 'a product'));

        if (!$sold instanceof Product) {
            throw InvalidDownload::because(\sprintf('The catalogue has no product %s.', $product));
        }

        if (null !== $buyer) {
            $buyer = self::stampedName($buyer, $order);
        }

        return $this->store->add(new Entitlement(sodium_bin2hex(random_bytes(16)), $email, $order, $product, $sold->onSale(), $buyer, $this->clock->now()));
    }

    /**
     * The name of the buyer as the PDF of the order shows it, its spaces made one: with the order beside it, the
     * line holds 200 characters.
     *
     * @throws InvalidDownload when the name is empty, too long for that line, or holds a control character
     */
    public static function stampedName(string $buyer, string $order): string
    {
        try {
            $name = Mark::of($buyer)->text;
            Mark::forBuyer($name, $order);
        } catch (InvalidMark $invalidMark) {
            throw InvalidDownload::because('The name of the buyer cannot be stamped: '.$invalidMark->getMessage());
        }

        return $name;
    }

    /**
     * Revokes every right the order granted: called once it is refunded or cancelled after payment. Its links stop
     * working at once.
     *
     * @return list<Entitlement> the rights revoked now
     */
    public function revokeOrder(string $order): array
    {
        $now = $this->clock->now();
        $revoked = [];

        foreach ($this->store->forOrder($order) as $entitlement) {
            if (!$entitlement->isRevoked()) {
                $this->store->revoke($entitlement->id, $now);
                $revoked[] = $entitlement->id;
            }
        }

        return $this->rightsOf($order, $revoked);
    }

    /**
     * Gives back every right of the order that was revoked: called when the refund that revoked them did not go
     * through, or when the order is paid again.
     *
     * @return list<Entitlement> the rights given back now
     */
    public function restoreOrder(string $order): array
    {
        $restored = [];

        foreach ($this->store->forOrder($order) as $entitlement) {
            if ($entitlement->isRevoked()) {
                $this->store->restore($entitlement->id);
                $restored[] = $entitlement->id;
            }
        }

        return $this->rightsOf($order, $restored);
    }

    /**
     * Gives the address a new download page, and returns its secret: 256 bits, which the application puts in the
     * address of the page it sends by email. Only its SHA-256 is kept, and the previous secret stops working at once:
     * an application that sends the new one by email draws it, sends it, then opens the page, so that an email refused
     * leaves the previous address working.
     */
    public function issuePage(string $email): string
    {
        $secret = self::drawSecret();
        $this->openPage($email, $secret);

        return $secret;
    }

    /**
     * The secret of a page not opened yet: 256 bits, in 43 characters of base64url.
     */
    public static function drawSecret(): string
    {
        return sodium_bin2base64(random_bytes(32), \SODIUM_BASE64_VARIANT_URLSAFE_NO_PADDING);
    }

    /**
     * Opens the download page of the address at a secret of `drawSecret()`; the previous one stops working.
     */
    public function openPage(string $email, #[SensitiveParameter] string $secret): void
    {
        $this->store->savePage(Email::normalize($email), hash('sha256', $secret), $this->clock->now());
    }

    /**
     * What the download page of this secret shows; `null` for a secret no page has.
     */
    public function shelf(string $secret): ?Shelf
    {
        $email = $this->store->pageOwner(hash('sha256', $secret));

        if (null === $email) {
            return null;
        }

        $holdings = [];

        foreach ($this->store->forEmail($email) as $entitlement) {
            $product = $entitlement->isRevoked() ? null : $this->catalog->product($entitlement->product);

            if ($product instanceof Product) {
                $holdings[] = new Holding($entitlement, $product, $entitlement->filesOf($product));
            }
        }

        return new Shelf($email, $holdings);
    }

    /**
     * Signs a link to one format of one file of a purchase on the page of this secret: the address of the
     * application's download route, with the purchase, the file and the format added to its query, valid for the
     * lifetime given at construction.
     *
     * @throws DownloadRefused when the page, the purchase, the file or the format is not there
     */
    public function link(string $secret, string $entitlement, string $file, string $format, string $url): string
    {
        $email = $this->store->pageOwner(hash('sha256', $secret));
        $right = $this->store->find($entitlement);

        if (null === $email || !$right instanceof Entitlement || $right->email !== $email) {
            throw DownloadRefused::because('The download page holds no such purchase.');
        }

        $this->resolve($right, $file, $format);
        $query = http_build_query(['entitlement' => $entitlement, 'file' => $file, 'format' => $format]);

        return $this->signer->sign($url.(str_contains($url, '?') ? '&' : '?').$query, $this->clock->now()->add(new DateInterval('PT'.$this->lifetime.'S')));
    }

    /**
     * What the download request delivers, once its signature, its expiry and the purchase are checked: a purchase
     * revoked since the link was signed delivers nothing.
     *
     * @throws DownloadRefused when the link is expired, altered, or names what is no longer there
     */
    public function deliver(Request $request): Delivery
    {
        try {
            $this->signer->verify($request);
        } catch (ExpiredSignedUriException) {
            throw DownloadRefused::because('The download link has expired.');
        } catch (SignedUriException) {
            throw DownloadRefused::because('The download link is not signed by this application.');
        }

        $right = $this->store->find($request->query->getString('entitlement'));

        if (!$right instanceof Entitlement) {
            throw DownloadRefused::because('The download link names no purchase.');
        }

        [$file, $format, $product] = $this->resolve($right, $request->query->getString('file'), $request->query->getString('format'));
        $mark = $product->watermark && $format->isPdf() ? $this->markOf($right) : null;

        return new Delivery($right, $file, $format, $mark);
    }

    /**
     * The addresses that hold the product, to tell them of a new version.
     *
     * @return list<string>
     */
    public function owners(string $product): array
    {
        return $this->store->owners($product);
    }

    /**
     * The rights of the order among those identifiers, as the store keeps them now.
     *
     * @param list<string> $ids
     *
     * @return list<Entitlement>
     */
    private function rightsOf(string $order, array $ids): array
    {
        return array_values(array_filter($this->store->forOrder($order), static fn (Entitlement $entitlement): bool => \in_array($entitlement->id, $ids, true)));
    }

    /**
     * The buyer's name, or their address, and the order; the order alone when that line does not hold them, as with a
     * long address: a purchase paid for is delivered.
     */
    private function markOf(Entitlement $right): Mark
    {
        try {
            return Mark::forBuyer($right->buyer ?? $right->email, $right->order);
        } catch (InvalidMark) {
            return Mark::of($right->order);
        }
    }

    /**
     * @return array{File, Format, Product}
     */
    private function resolve(Entitlement $right, string $file, string $format): array
    {
        if ($right->isRevoked()) {
            throw DownloadRefused::because('The purchase was revoked.');
        }

        $product = $this->catalog->product($right->product);
        $granted = $product?->file($file);
        $offered = $granted?->format($format);

        if (!$product instanceof Product || !$granted instanceof File || !$right->covers($granted) || !$offered instanceof Format) {
            throw DownloadRefused::because('The purchase holds no such file in this format.');
        }

        return [$granted, $offered, $product];
    }
}
