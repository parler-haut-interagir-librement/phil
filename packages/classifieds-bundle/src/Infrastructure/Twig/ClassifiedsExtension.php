<?php

declare(strict_types=1);

namespace Phil\ClassifiedsBundle\Infrastructure\Twig;

use DateTimeImmutable;
use IntlDateFormatter;
use NumberFormatter;
use Phil\ClassifiedsBundle\Application\Contract\PhotoStore;
use Phil\ClassifiedsBundle\Application\PhotoImage;
use Phil\ClassifiedsBundle\Domain\Category\Categories;
use Phil\ClassifiedsBundle\Domain\Category\Category;
use Phil\ClassifiedsBundle\Domain\Category\Field;
use Phil\ClassifiedsBundle\Domain\EventHandover;
use Phil\ClassifiedsBundle\Domain\Hours;
use Phil\ClassifiedsBundle\Domain\Model\Ad;
use Phil\ClassifiedsBundle\Domain\Photo;
use Phil\ClassifiedsBundle\Domain\Place\MeetingPlace;
use Phil\ClassifiedsBundle\Domain\Place\MeetingPlaces;
use Phil\ClassifiedsBundle\Domain\Price;
use Phil\Money\Money;
use Symfony\Contracts\Translation\TranslatorInterface;
use Twig\Attribute\AsTwigFilter;
use Twig\Attribute\AsTwigFunction;

/**
 * What the templates of an ad show, in the language of the page. The labels of the categories, the fields and their
 * choices are messages of the application's own catalogue, or plain text.
 */
final readonly class ClassifiedsExtension
{
    public const string DOMAIN = 'phil_classifieds';

    /** The application's own catalogue, where the labels of its configuration are. */
    private const string LABELS = 'messages';

    public function __construct(
        private Categories $categories,
        private MeetingPlaces $places,
        private PhotoStore $photos,
        private TranslatorInterface $translator,
    ) {
    }

    /**
     * The category of an ad, or the one of this key; null once it left the configuration.
     */
    #[AsTwigFunction(name: 'classified_category')]
    public function category(Ad|string $ad): ?Category
    {
        return $this->categories->find($ad instanceof Ad ? $ad->details()->category : $ad);
    }

    /**
     * The language of the page, for the official list of a risk notice.
     */
    #[AsTwigFunction(name: 'classified_locale')]
    public function locale(): string
    {
        return $this->translator->getLocale();
    }

    /**
     * The fields the ad fills, in the order of its category.
     *
     * @return list<array{label: string, value: string}>
     */
    #[AsTwigFunction(name: 'classified_fields')]
    public function fields(Ad $ad): array
    {
        $values = $ad->details()->fields;
        $fields = [];

        foreach ($this->category($ad)->fields ?? [] as $key => $field) {
            if (isset($values[$key])) {
                $fields[] = ['label' => $this->label($field->label), 'value' => $this->value($field, $values[$key])];
            }
        }

        return $fields;
    }

    /**
     * The photos still in their store, the first one first.
     *
     * @return list<array{image: PhotoImage, alt: string}>
     */
    #[AsTwigFunction(name: 'classified_photos')]
    public function photos(Ad $ad, ?int $limit = null): array
    {
        $photos = \array_slice($ad->photos(), 0, $limit);
        $images = $this->photos->images(...array_map(static fn (Photo $photo): string => $photo->id, $photos));
        $shown = [];

        foreach ($photos as $photo) {
            if (isset($images[$photo->id])) {
                $shown[] = ['image' => $images[$photo->id], 'alt' => $photo->alt];
            }
        }

        return $shown;
    }

    /**
     * The first photo of each ad of a list, by the identifier of the ad, read from the store all at once; an ad without
     * one is left out.
     *
     * @param iterable<Ad> $ads
     *
     * @return array<string, array{image: PhotoImage, alt: string}>
     */
    #[AsTwigFunction(name: 'classified_covers')]
    public function covers(iterable $ads): array
    {
        $firsts = [];

        foreach ($ads as $ad) {
            $first = array_first($ad->photos());

            if ($first instanceof Photo) {
                $firsts[$ad->id] = $first;
            }
        }

        $images = $this->photos->images(...array_values(array_map(static fn (Photo $photo): string => $photo->id, $firsts)));

        return array_map(
            static fn (Photo $photo): array => ['image' => $images[$photo->id], 'alt' => $photo->alt],
            array_filter($firsts, static fn (Photo $photo): bool => isset($images[$photo->id])),
        );
    }

    /**
     * The public places the ad names and the site still proposes; all those of the site without an ad.
     *
     * @return list<MeetingPlace>
     */
    #[AsTwigFunction(name: 'classified_places')]
    public function places(?Ad $ad = null): array
    {
        return $ad instanceof Ad ? $this->places->among($ad->details()->places) : $this->places->all();
    }

    #[AsTwigFilter(name: 'classified_price')]
    public function price(Price $price): string
    {
        if (!$price->amount instanceof Money) {
            return $this->translator->trans('price.'.$price->kind->value, [], self::DOMAIN);
        }

        $formatter = new NumberFormatter($this->translator->getLocale(), NumberFormatter::CURRENCY);
        $amount = $formatter->formatCurrency((float) $price->amount->toDecimal(), $price->amount->currency->code);

        return false === $amount ? $price->amount->toDecimal().' '.$price->amount->currency->code : $amount;
    }

    /**
     * When the author is at the event, on its clock.
     *
     * @return list<array{from: string, to: string, from_iso: string, to_iso: string}>
     */
    #[AsTwigFilter(name: 'classified_hours')]
    public function hours(EventHandover $handover): array
    {
        $zone = $handover->timeZone;
        $locale = $this->translator->getLocale();
        $full = new IntlDateFormatter($locale, IntlDateFormatter::FULL, IntlDateFormatter::SHORT, $zone);
        $time = new IntlDateFormatter($locale, IntlDateFormatter::NONE, IntlDateFormatter::SHORT, $zone);

        return array_map(function (Hours $hours) use ($full, $time, $zone): array {
            $from = $hours->from->setTimezone($zone);
            $to = $hours->to->setTimezone($zone);

            return [
                'from' => $this->moment($full, $from),
                'to' => $this->moment($from->format('Y-m-d') === $to->format('Y-m-d') ? $time : $full, $to),
                'from_iso' => $from->format(\DATE_ATOM),
                'to_iso' => $to->format(\DATE_ATOM),
            ];
        }, $handover->hours);
    }

    private function moment(IntlDateFormatter $formatter, DateTimeImmutable $moment): string
    {
        $shown = $formatter->format($moment);

        return false === $shown ? $moment->format('Y-m-d H:i') : $shown;
    }

    /**
     * @param list<string>|int|bool $value
     */
    private function value(Field $field, array|int|bool $value): string
    {
        return match (true) {
            \is_bool($value) => $this->translator->trans($value ? 'field.yes' : 'field.no', [], self::DOMAIN),
            \is_int($value) => (string) $value,
            // A choice that left the configuration shows its key.
            default => implode(', ', array_map(fn (string $choice): string => $this->label($field->choices[$choice] ?? $choice), $value)),
        };
    }

    private function label(string $label): string
    {
        return $this->translator->trans($label, [], self::LABELS);
    }
}
