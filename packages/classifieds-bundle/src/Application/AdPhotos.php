<?php

declare(strict_types=1);

namespace Phil\ClassifiedsBundle\Application;

use DateTimeImmutable;
use finfo;
use Phil\ClassifiedsBundle\Application\Contract\PhotoStore;
use Phil\ClassifiedsBundle\Domain\Exception\AdProblem;
use Phil\ClassifiedsBundle\Domain\Exception\InvalidAd;
use Phil\ClassifiedsBundle\Domain\Exception\UnknownAd;
use Phil\ClassifiedsBundle\Domain\Model\Ad;
use Phil\ClassifiedsBundle\Domain\Photo;
use Phil\Listings\Exception\ForbiddenTransition;
use Phil\Listings\KindPolicy;
use Phil\Listings\Listing;
use Phil\Listings\ListingId;
use Phil\Listings\MemberId;
use Throwable;

/**
 * The photos of an ad. Its author changes them while they may edit the ad, under the same rules as its text: on a site
 * that reads the ads before they are published, a new photo goes to the moderators.
 */
final readonly class AdPhotos
{
    /** The images a browser shows and the media library strips of their metadata. */
    public const array TYPES = ['image/jpeg', 'image/png', 'image/webp', 'image/avif'];

    /** The largest image phil/media-bundle renders by default: a larger one would be kept and never shown. */
    public const int MAX_PIXELS = 25_000_000;

    /** The longest side of a WebP image, the type the photos are served in. */
    public const int MAX_SIDE = 16_383;

    public function __construct(
        private PhotoStore $photos,
        private AdBoard $board,
        private AdChanges $changes,
        private KindPolicy $policy,
        private int $most,
        private int $maxBytes,
    ) {
    }

    /**
     * Adds a photo after the others.
     *
     * @param string $path the file received
     * @param string $alt  what the photo shows, for who does not see it
     *
     * @throws UnknownAd
     * @throws InvalidAd
     * @throws ForbiddenTransition
     */
    public function add(ListingId $id, MemberId $author, string $path, string $alt): Ad
    {
        $alt = Photo::alt($alt);

        if (\count($this->board->own($id, $author)->photos()) >= $this->most) {
            throw InvalidAd::because(AdProblem::TooManyPhotos, \sprintf('An ad has at most %d photos.', $this->most));
        }

        $this->check($path);
        $photo = Photo::of($this->photos->add($path), $alt);

        try {
            return $this->edit($id, $author, fn (Ad $ad) => $ad->addPhoto($photo, $this->most));
        } catch (Throwable $throwable) {
            $this->photos->remove($photo->id);

            throw $throwable;
        }
    }

    /**
     * @throws UnknownAd
     * @throws InvalidAd
     * @throws ForbiddenTransition
     */
    public function describe(ListingId $id, MemberId $author, string $photo, string $alt): Ad
    {
        return $this->edit($id, $author, static fn (Ad $ad) => $ad->describePhoto($photo, $alt));
    }

    /**
     * @param list<string> $photos each photo of the ad, once; the first is the one lists show
     *
     * @throws UnknownAd
     * @throws InvalidAd
     * @throws ForbiddenTransition
     */
    public function order(ListingId $id, MemberId $author, array $photos): Ad
    {
        return $this->edit($id, $author, static fn (Ad $ad) => $ad->orderPhotos($photos));
    }

    /**
     * Takes a photo off the ad, then deletes it.
     *
     * @throws UnknownAd
     * @throws InvalidAd
     * @throws ForbiddenTransition
     */
    public function remove(ListingId $id, MemberId $author, string $photo): Ad
    {
        $ad = $this->edit($id, $author, static fn (Ad $ad) => $ad->removePhoto($photo));
        $this->photos->remove($photo);

        return $ad;
    }

    /**
     * @param callable(Ad): void $change
     */
    private function edit(ListingId $id, MemberId $author, callable $change): Ad
    {
        return $this->changes->changeOwn($id, $author, function (Ad $ad, DateTimeImmutable $now) use ($change): array {
            $from = $ad->status();
            $listing = $ad->listing()->at($now);
            $edited = $this->unchanged($listing, $now);
            $change($ad);
            $ad->follow($edited, $now);

            return $this->changes->moved($from, $ad);
        });
    }

    /**
     * The listing edited with the text it has: only its status may move.
     *
     * @throws ForbiddenTransition
     */
    private function unchanged(Listing $listing, DateTimeImmutable $now): Listing
    {
        return $listing->editByAuthor($this->policy, $listing->title, $listing->criteria, $listing->location, $listing->minimumAge, $now);
    }

    /**
     * The type is read in the bytes, never from the name or what the browser says.
     *
     * @throws InvalidAd
     */
    private function check(string $path): void
    {
        $size = str_contains($path, '://') || !is_file($path) ? false : filesize($path);

        if (false === $size) {
            throw InvalidAd::because(AdProblem::InvalidPhoto, 'The photo cannot be read.');
        }

        if ($size > $this->maxBytes) {
            throw InvalidAd::because(AdProblem::PhotoTooLarge, \sprintf('A photo is at most %d bytes.', $this->maxBytes));
        }

        $dimensions = \in_array(new finfo(\FILEINFO_MIME_TYPE)->file($path), self::TYPES, true) ? @getimagesize($path) : false;

        if (false === $dimensions || $dimensions[0] < 1 || $dimensions[1] < 1) {
            throw InvalidAd::because(AdProblem::InvalidPhoto, 'A photo is a JPEG, PNG, WebP or AVIF image.');
        }

        if (max($dimensions[0], $dimensions[1]) > self::MAX_SIDE || $dimensions[0] * $dimensions[1] > self::MAX_PIXELS) {
            throw InvalidAd::because(AdProblem::PhotoTooLarge, \sprintf('A photo has at most %d pixels, and %d on a side.', self::MAX_PIXELS, self::MAX_SIDE));
        }
    }
}
