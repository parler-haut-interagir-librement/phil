<?php

declare(strict_types=1);

namespace Phil\StructuredData\Validation;

/**
 * The rules the validator applies unless it is given others: for each common schema.org type, what a search engine
 * needs to read a node as that type, and what it shows when the node has it.
 */
final class Rules
{
    /**
     * Types that need nothing of their own beyond their parent's.
     *
     * @var array<string, string>
     */
    private const array SUBTYPES = [
        'Corporation' => 'Organization',
        'EducationalOrganization' => 'Organization',
        'NGO' => 'Organization',
        'PerformingGroup' => 'Organization',
        'Store' => 'LocalBusiness',
        'Restaurant' => 'LocalBusiness',
        'CafeOrCoffeeShop' => 'LocalBusiness',
        'BarOrPub' => 'LocalBusiness',
        'EntertainmentBusiness' => 'LocalBusiness',
        'BusinessEvent' => 'Event',
        'EducationEvent' => 'Event',
        'ExhibitionEvent' => 'Event',
        'Festival' => 'Event',
        'MusicEvent' => 'Event',
        'SocialEvent' => 'Event',
        'SportsEvent' => 'Event',
        'TheaterEvent' => 'Event',
        'NewsArticle' => 'Article',
        'BlogPosting' => 'Article',
        'TechArticle' => 'Article',
        'AboutPage' => 'WebPage',
        'CollectionPage' => 'WebPage',
        'ContactPage' => 'WebPage',
        'ItemPage' => 'WebPage',
        'ProfilePage' => 'WebPage',
        'WebApplication' => 'SoftwareApplication',
        'MobileApplication' => 'SoftwareApplication',
        'VideoGame' => 'SoftwareApplication',
    ];

    /**
     * Google's pages on the rich results of the types it shows as such.
     */
    private const string GOOGLE = 'https://developers.google.com/search/docs/appearance/structured-data/';

    /**
     * Each type with a rich result needs what Google requires for it and should have what Google recommends, so that a
     * page without an error is eligible; the other types need what schema.org makes of them.
     *
     * @return list<TypeRules>
     */
    public static function schemaOrg(): array
    {
        $rules = [
            new TypeRules('CreativeWork', recommended: ['name', 'author']),
            new TypeRules('WebSite', ['name', 'url'], ['inLanguage', 'publisher'], documentation: self::GOOGLE.'site-names'),
            new TypeRules('WebPage', ['url'], ['name', 'inLanguage', 'isPartOf']),
            new TypeRules('FAQPage', ['mainEntity'], parent: 'WebPage', documentation: self::GOOGLE.'faqpage'),
            new TypeRules('Question', ['name', 'acceptedAnswer'], documentation: self::GOOGLE.'faqpage'),
            new TypeRules('Answer', ['text'], documentation: self::GOOGLE.'faqpage'),
            new TypeRules('BreadcrumbList', ['itemListElement'], documentation: self::GOOGLE.'breadcrumb'),
            // The last item of a trail may leave out its address: the page it names is the one being read.
            new TypeRules('ListItem', ['position', 'name'], ['item'], documentation: self::GOOGLE.'breadcrumb'),
            new TypeRules('Organization', ['name'], ['url', 'logo'], documentation: self::GOOGLE.'organization'),
            new TypeRules('LocalBusiness', ['address'], ['telephone', 'url', 'image', 'openingHoursSpecification', 'geo', 'priceRange'], 'Organization', self::GOOGLE.'local-business'),
            new TypeRules('Person', ['name'], ['url', 'sameAs']),
            new TypeRules('Event', ['name', 'startDate', 'location'], ['endDate', 'eventStatus', 'eventAttendanceMode', 'description', 'image', 'offers', 'organizer', 'performer'], documentation: self::GOOGLE.'event'),
            new TypeRules('Place', [['name', 'address']], ['address']),
            new TypeRules('PostalAddress', recommended: ['streetAddress', 'addressLocality', 'addressRegion', 'postalCode', 'addressCountry']),
            new TypeRules('Product', ['name', ['offers', 'review', 'aggregateRating']], ['image', 'description', 'sku', 'brand', 'gtin'], documentation: self::GOOGLE.'product-snippet'),
            new TypeRules('Offer', [['price', 'priceSpecification'], 'priceCurrency'], ['availability', 'url'], documentation: self::GOOGLE.'merchant-listing'),
            new TypeRules('ShippingService', ['shippingConditions'], ['name', 'fulfillmentType', 'handlingTime'], documentation: self::GOOGLE.'shipping-policy'),
            new TypeRules('ShippingConditions', recommended: ['shippingDestination', ['shippingRate', 'doesNotShip'], 'orderValue', 'transitTime'], documentation: self::GOOGLE.'shipping-policy'),
            new TypeRules('MonetaryAmount', ['currency', ['value', 'minValue', 'maxValue']], documentation: self::GOOGLE.'shipping-policy'),
            new TypeRules('Book', ['name', 'author'], ['isbn', 'url', 'inLanguage', 'bookFormat'], 'CreativeWork', self::GOOGLE.'book'),
            // Google requires nothing of an article: a headline is what it shows first, so a warning, not an error.
            new TypeRules('Article', recommended: ['headline', 'author', 'datePublished', 'dateModified', 'image', 'publisher'], parent: 'CreativeWork', documentation: self::GOOGLE.'article'),
            new TypeRules('SoftwareSourceCode', ['name', 'codeRepository'], ['programmingLanguage', 'license', 'description', 'version'], 'CreativeWork'),
            new TypeRules('SoftwareApplication', ['name', 'offers', ['aggregateRating', 'review']], ['applicationCategory', 'operatingSystem', 'softwareVersion'], documentation: self::GOOGLE.'software-app'),
            new TypeRules('ImageObject', [['contentUrl', 'url']], ['license', 'acquireLicensePage', 'creator', 'creditText', 'copyrightNotice', 'caption', 'width', 'height'], documentation: self::GOOGLE.'image-license-metadata'),
        ];

        foreach (self::SUBTYPES as $type => $parent) {
            $rules[] = new TypeRules($type, parent: $parent);
        }

        return $rules;
    }
}
