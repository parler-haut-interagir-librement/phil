<?php

declare(strict_types=1);

namespace Phil\Credits\Tests\Unit;

use Phil\CreationDisclosure\CreationDisclosure;
use Phil\CreationDisclosure\DigitalSourceType;
use Phil\CreationDisclosure\Part;
use Phil\Credits\Attribution;
use Phil\Credits\Contributor;
use Phil\Credits\CreativeCommons;
use Phil\Credits\Credit;
use Phil\Credits\CreditGroup;
use Phil\Credits\Credits;
use Phil\Credits\License;
use Phil\Credits\LocalizedText;
use Phil\Credits\Relator;
use Phil\Credits\Rights;
use Phil\Credits\Role;
use Phil\Credits\StandardGroup;

/**
 * Credits that use every part of the model.
 */
final class Works
{
    public static function full(): Credits
    {
        $ann = Contributor::person('Ann Writer', 'Writer, Ann', 'https://ann.example/');
        $playtester = Role::named(LocalizedText::of(['en' => 'Playtester', 'fr' => 'Tests de jeu']));
        $lead = Role::named(LocalizedText::of(['en' => 'Lead writer']), Relator::Author);

        return Credits::of(
            Rights::reserved('Ann Writer', 2027, LocalizedText::of(['en' => 'Ask before copying', 'fr' => 'Demandez avant de copier'])),
            [
                CreditGroup::standard(StandardGroup::Writing, [
                    Credit::of($ann, [$lead, Relator::Cartographer]),
                    Credit::of(Contributor::person('Léo Trait'), [Relator::Editor], LocalizedText::of(['en' => 'chapters 1 to 3', 'fr' => 'chapitres 1 à 3'])),
                ]),
                CreditGroup::standard(StandardGroup::Playtesting, [Credit::of(Contributor::person('Sam Essai'), [$playtester])], false),
                CreditGroup::of('guild', LocalizedText::of(['en' => 'The guild', 'fr' => 'La guilde']), [
                    Credit::of(Contributor::person('Kim Merci')),
                    Credit::of(Contributor::organization('Studio Boréal'), [Relator::Publisher]),
                ]),
            ],
            [
                Attribution::of('cover', 'Photo: Zoé / Nord'),
                Attribution::of(
                    'map',
                    'Map by Zoé Carte.',
                    Rights::licensed(License::creativeCommons(CreativeCommons::BySa), 'Zoé Carte', 2024),
                    'The Northern Coast',
                    'https://maps.example/north',
                    LocalizedText::of(['en' => 'cropped', 'fr' => 'recadrée']),
                ),
                Attribution::of('font', 'Old font', Rights::publicDomain(License::cc0(), LocalizedText::of(['en' => 'No warranty.']))),
                Attribution::of('poem', 'A poem', Rights::permission('Poet', 1999)),
            ],
            CreationDisclosure::of(Part::Text, Part::Image)->declare(Part::Text, DigitalSourceType::HumanEdits),
        );
    }

    public static function by(Contributor|string $who, Relator|Role ...$roles): Credit
    {
        return Credit::of(\is_string($who) ? Contributor::person($who) : $who, array_values($roles));
    }

    public static function with(Credit ...$credits): Credits
    {
        return Credits::of(null, [CreditGroup::standard(StandardGroup::Writing, array_values($credits))]);
    }
}
