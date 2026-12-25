<?php

declare(strict_types=1);

namespace Phil\ClassifiedsBundle\Domain\Exception;

/**
 * What is wrong with an ad, for the form that asked: the catalogue of the bundle holds a sentence for each, under
 * `problem.<value>`.
 */
enum AdProblem: string
{
    /** The site has no such category. */
    case UnknownCategory = 'unknown_category';

    /** The category has no such field. */
    case UnknownField = 'unknown_field';

    /** The category requires the field. */
    case MissingField = 'missing_field';

    /** The value is not one the field takes. */
    case InvalidField = 'invalid_field';

    /** The description is too short, too long, or not plain text. */
    case InvalidDescription = 'invalid_description';

    /** The price is not above zero, or too high. */
    case InvalidPrice = 'invalid_price';

    /** The site does not take prices in the currency. */
    case CurrencyRefused = 'currency_refused';

    /** The event does not exist, or has none of its hours left. */
    case UnknownEvent = 'unknown_event';

    /** The hours of the author at the event are missing, too many, overlapping or outside it. */
    case InvalidHours = 'invalid_hours';

    /** The site does not propose the meeting place, or the ad names too many. */
    case InvalidMeetingPlace = 'invalid_meeting_place';

    /** The ad has as many photos as the site takes. */
    case TooManyPhotos = 'too_many_photos';

    /** The ad has no such photo, or the new order does not name each one once. */
    case UnknownPhoto = 'unknown_photo';

    /** The file is not an image the site takes. */
    case InvalidPhoto = 'invalid_photo';

    /** The photo is too heavy, or has too many pixels. */
    case PhotoTooLarge = 'photo_too_large';

    /** The text that describes the photo is missing or too long. */
    case InvalidAltText = 'invalid_alt_text';
}
