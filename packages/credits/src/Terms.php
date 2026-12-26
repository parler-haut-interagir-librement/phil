<?php

declare(strict_types=1);

namespace Phil\Credits;

use Phil\CreationDisclosure\GenerativeAi;
use Phil\CreationDisclosure\Part;
use Phil\Credits\Exception\MissingTerms;
use Phil\Credits\Internal\LanguageTag;

/**
 * The words of one language that a credits page and its exports write: the roles, the headings, the rights and the use
 * of generative AI. The library holds English and French; another language is a `Terms` built with its own words.
 *
 * The French roles name the work done, « Illustration », rather than the person, so that none carries a gender.
 */
final readonly class Terms
{
    public string $language;

    /**
     * @param string                $language     the BCP 47 tag of the words, for the `lang` of a text in another language
     * @param string                $and          between the last two items of a list
     * @param bool                  $serialComma  a comma before `and` in a list of three or more
     * @param string                $colon        a colon with its spaces
     * @param array<string, string> $parts        by the value of each `Part`
     * @param array<string, string> $generativeAi by the value of each `GenerativeAi`
     * @param array<string, string> $roles        by the code of each `Relator`
     * @param array<string, string> $groups       by the value of each `StandardGroup`
     *
     * @throws MissingTerms when a part, a use of AI, a role or a group has no words
     */
    public function __construct(
        string $language,
        public string $and,
        public bool $serialComma,
        public string $colon,
        public string $allRightsReserved,
        public string $licensedUnder,
        public string $usedWithPermission,
        public string $publicDomain,
        public string $termsNotStated,
        public string $changes,
        public string $rightsHeading,
        public string $attributionsHeading,
        public string $disclosureHeading,
        private array $parts,
        private array $generativeAi,
        private array $roles,
        private array $groups,
    ) {
        $this->language = LanguageTag::normalize($language) ?? throw MissingTerms::forLocale($language);

        foreach ([[Part::cases(), $parts], [GenerativeAi::cases(), $generativeAi], [Relator::cases(), $roles], [StandardGroup::cases(), $groups]] as [$cases, $words]) {
            foreach ($cases as $case) {
                if ('' === ($words[$case->value] ?? '')) {
                    throw MissingTerms::forCase($this->language, $case);
                }
            }
        }
    }

    /**
     * English, each role as the person who holds it.
     *
     * @param string $language a regional tag, such as `en-CA`, picks the texts of that region
     */
    public static function english(string $language = 'en'): self
    {
        return new self(
            language: $language,
            and: 'and',
            serialComma: true,
            colon: ': ',
            allRightsReserved: 'All rights reserved.',
            licensedUnder: 'Licensed under',
            usedWithPermission: 'Used with permission.',
            publicDomain: 'Public domain.',
            termsNotStated: 'Reuse terms not stated.',
            changes: 'Changes',
            rightsHeading: 'Rights',
            attributionsHeading: 'Works used',
            disclosureHeading: 'Use of generative AI',
            parts: [
                Part::Text->value => 'Text',
                Part::Image->value => 'Images',
                Part::Audio->value => 'Audio',
                Part::Video->value => 'Video',
                Part::Code->value => 'Code',
            ],
            generativeAi: [
                GenerativeAi::None->value => 'made without generative AI',
                GenerativeAi::Undeclared->value => 'not declared',
                GenerativeAi::Possible->value => 'may include generated elements',
                GenerativeAi::Partial->value => 'made in part with generative AI',
                GenerativeAi::Full->value => 'made with generative AI',
            ],
            roles: [
                Relator::Actor->value => 'Actor',
                Relator::Adapter->value => 'Adapter',
                Relator::Animator->value => 'Animator',
                Relator::Annotator->value => 'Annotator',
                Relator::Arranger->value => 'Arranger',
                Relator::ArtDirector->value => 'Art director',
                Relator::Artist->value => 'Artist',
                Relator::ArtisticDirector->value => 'Artistic director',
                Relator::AudioEngineer->value => 'Audio engineer',
                Relator::AudioProducer->value => 'Audio producer',
                Relator::Author->value => 'Author',
                Relator::BlurbWriter->value => 'Blurb writer',
                Relator::BookArtist->value => 'Book artist',
                Relator::BookDesigner->value => 'Book designer',
                Relator::BookProducer->value => 'Book producer',
                Relator::Calligrapher->value => 'Calligrapher',
                Relator::Cartographer->value => 'Cartographer',
                Relator::CastingDirector->value => 'Casting director',
                Relator::Choreographer->value => 'Choreographer',
                Relator::Cinematographer->value => 'Cinematographer',
                Relator::Colorist->value => 'Colorist',
                Relator::Compiler->value => 'Compiler',
                Relator::Composer->value => 'Composer',
                Relator::Conductor->value => 'Conductor',
                Relator::Consultant->value => 'Consultant',
                Relator::Contributor->value => 'Contributor',
                Relator::CostumeDesigner->value => 'Costume designer',
                Relator::CoverDesigner->value => 'Cover designer',
                Relator::Creator->value => 'Creator',
                Relator::Curator->value => 'Curator',
                Relator::Dancer->value => 'Dancer',
                Relator::Designer->value => 'Designer',
                Relator::DialogueAuthor->value => 'Author of dialogue',
                Relator::Director->value => 'Director',
                Relator::Editor->value => 'Editor',
                Relator::EditorialDirector->value => 'Editorial director',
                Relator::Engraver->value => 'Engraver',
                Relator::Expert->value => 'Expert',
                Relator::FilmEditor->value => 'Film editor',
                Relator::Funder->value => 'Funder',
                Relator::GameDeveloper->value => 'Game developer',
                Relator::Guest->value => 'Guest',
                Relator::Host->value => 'Host',
                Relator::Illustrator->value => 'Illustrator',
                Relator::Inker->value => 'Inker',
                Relator::Instrumentalist->value => 'Instrumentalist',
                Relator::Interviewee->value => 'Interviewee',
                Relator::Interviewer->value => 'Interviewer',
                Relator::Letterer->value => 'Letterer',
                Relator::LightingDesigner->value => 'Lighting designer',
                Relator::Lyricist->value => 'Lyricist',
                Relator::MakeupArtist->value => 'Makeup artist',
                Relator::MixingEngineer->value => 'Mixing engineer',
                Relator::Moderator->value => 'Moderator',
                Relator::MusicalDirector->value => 'Musical director',
                Relator::Musician->value => 'Musician',
                Relator::Narrator->value => 'Narrator',
                Relator::Organizer->value => 'Organizer',
                Relator::Penciller->value => 'Penciller',
                Relator::Performer->value => 'Performer',
                Relator::Photographer->value => 'Photographer',
                Relator::Printer->value => 'Printer',
                Relator::Producer->value => 'Producer',
                Relator::ProductionManager->value => 'Production manager',
                Relator::Programmer->value => 'Programmer',
                Relator::ProjectDirector->value => 'Project director',
                Relator::Proofreader->value => 'Proofreader',
                Relator::Publisher->value => 'Publisher',
                Relator::RecordingEngineer->value => 'Recording engineer',
                Relator::RemixArtist->value => 'Remix artist',
                Relator::Researcher->value => 'Researcher',
                Relator::ScientificAdvisor->value => 'Scientific advisor',
                Relator::Screenwriter->value => 'Screenwriter',
                Relator::Sculptor->value => 'Sculptor',
                Relator::SetDesigner->value => 'Set designer',
                Relator::Singer->value => 'Singer',
                Relator::SoftwareDeveloper->value => 'Software developer',
                Relator::SoundDesigner->value => 'Sound designer',
                Relator::Speaker->value => 'Speaker',
                Relator::Sponsor->value => 'Sponsor',
                Relator::StageDirector->value => 'Stage director',
                Relator::StageManager->value => 'Stage manager',
                Relator::Storyteller->value => 'Storyteller',
                Relator::TechnicalAdvisor->value => 'Technical advisor',
                Relator::TechnicalDirector->value => 'Technical director',
                Relator::Transcriber->value => 'Transcriber',
                Relator::Translator->value => 'Translator',
                Relator::TypeDesigner->value => 'Type designer',
                Relator::Typographer->value => 'Typographer',
                Relator::Videographer->value => 'Videographer',
                Relator::VisualEffects->value => 'Visual effects provider',
                Relator::VoiceActor->value => 'Voice actor',
                Relator::WriterOfAddedText->value => 'Writer of added text',
                Relator::WriterOfAfterword->value => 'Writer of afterword',
                Relator::WriterOfForeword->value => 'Writer of foreword',
                Relator::WriterOfIntroduction->value => 'Writer of introduction',
                Relator::WriterOfPreface->value => 'Writer of preface',
            ],
            groups: [
                StandardGroup::Direction->value => 'Direction',
                StandardGroup::Design->value => 'Design',
                StandardGroup::Writing->value => 'Writing',
                StandardGroup::Editing->value => 'Editing',
                StandardGroup::Illustration->value => 'Illustration',
                StandardGroup::Cartography->value => 'Cartography',
                StandardGroup::Layout->value => 'Layout',
                StandardGroup::Music->value => 'Music',
                StandardGroup::Sound->value => 'Sound',
                StandardGroup::Voices->value => 'Voices',
                StandardGroup::Programming->value => 'Programming',
                StandardGroup::Accessibility->value => 'Accessibility',
                StandardGroup::Consulting->value => 'Consulting',
                StandardGroup::Translation->value => 'Translation',
                StandardGroup::Playtesting->value => 'Playtesting',
                StandardGroup::Production->value => 'Production',
                StandardGroup::Publishing->value => 'Publishing',
                StandardGroup::Support->value => 'Support',
                StandardGroup::Thanks->value => 'Thanks',
            ],
        );
    }

    /**
     * French, each role as the work done.
     *
     * @param string $language a regional tag, such as `fr-CA`, picks the texts of that region
     */
    public static function french(string $language = 'fr'): self
    {
        return new self(
            language: $language,
            and: 'et',
            serialComma: false,
            colon: "\u{00A0}: ",
            allRightsReserved: 'Tous droits réservés.',
            licensedUnder: 'Sous licence',
            usedWithPermission: 'Utilisé avec permission.',
            publicDomain: 'Domaine public.',
            termsNotStated: 'Conditions de réutilisation non précisées.',
            changes: 'Modifications',
            rightsHeading: 'Droits',
            attributionsHeading: 'Œuvres utilisées',
            disclosureHeading: 'Recours à l’IA générative',
            parts: [
                Part::Text->value => 'Texte',
                Part::Image->value => 'Images',
                Part::Audio->value => 'Audio',
                Part::Video->value => 'Vidéo',
                Part::Code->value => 'Code',
            ],
            generativeAi: [
                GenerativeAi::None->value => 'sans IA générative',
                GenerativeAi::Undeclared->value => 'non déclaré',
                GenerativeAi::Possible->value => 'peut contenir des éléments générés',
                GenerativeAi::Partial->value => 'en partie avec l’IA générative',
                GenerativeAi::Full->value => 'avec l’IA générative',
            ],
            roles: [
                Relator::Actor->value => 'Interprétation',
                Relator::Adapter->value => 'Adaptation',
                Relator::Animator->value => 'Animation',
                Relator::Annotator->value => 'Annotation',
                Relator::Arranger->value => 'Arrangement',
                Relator::ArtDirector->value => 'Direction artistique',
                Relator::Artist->value => 'Création artistique',
                Relator::ArtisticDirector->value => 'Direction de la création',
                Relator::AudioEngineer->value => 'Technique audio',
                Relator::AudioProducer->value => 'Production audio',
                Relator::Author->value => 'Écriture',
                Relator::BlurbWriter->value => 'Texte de quatrième de couverture',
                Relator::BookArtist->value => 'Livre d’artiste',
                Relator::BookDesigner->value => 'Conception graphique du livre',
                Relator::BookProducer->value => 'Fabrication du livre',
                Relator::Calligrapher->value => 'Calligraphie',
                Relator::Cartographer->value => 'Cartographie',
                Relator::CastingDirector->value => 'Distribution des rôles',
                Relator::Choreographer->value => 'Chorégraphie',
                Relator::Cinematographer->value => 'Direction de la photographie',
                Relator::Colorist->value => 'Mise en couleur',
                Relator::Compiler->value => 'Compilation',
                Relator::Composer->value => 'Composition musicale',
                Relator::Conductor->value => 'Direction d’orchestre',
                Relator::Consultant->value => 'Consultation',
                Relator::Contributor->value => 'Contribution',
                Relator::CostumeDesigner->value => 'Conception des costumes',
                Relator::CoverDesigner->value => 'Conception de la couverture',
                Relator::Creator->value => 'Création',
                Relator::Curator->value => 'Commissariat',
                Relator::Dancer->value => 'Danse',
                Relator::Designer->value => 'Conception',
                Relator::DialogueAuthor->value => 'Dialogues',
                Relator::Director->value => 'Réalisation',
                Relator::Editor->value => 'Direction éditoriale',
                Relator::EditorialDirector->value => 'Direction éditoriale générale',
                Relator::Engraver->value => 'Gravure',
                Relator::Expert->value => 'Expertise',
                Relator::FilmEditor->value => 'Montage',
                Relator::Funder->value => 'Financement',
                Relator::GameDeveloper->value => 'Développement du jeu',
                Relator::Guest->value => 'Participation spéciale',
                Relator::Host->value => 'Animation de l’émission',
                Relator::Illustrator->value => 'Illustration',
                Relator::Inker->value => 'Encrage',
                Relator::Instrumentalist->value => 'Interprétation instrumentale',
                Relator::Interviewee->value => 'Personne interviewée',
                Relator::Interviewer->value => 'Entrevue',
                Relator::Letterer->value => 'Lettrage',
                Relator::LightingDesigner->value => 'Conception des éclairages',
                Relator::Lyricist->value => 'Paroles',
                Relator::MakeupArtist->value => 'Maquillage',
                Relator::MixingEngineer->value => 'Mixage',
                Relator::Moderator->value => 'Modération',
                Relator::MusicalDirector->value => 'Direction musicale',
                Relator::Musician->value => 'Musique',
                Relator::Narrator->value => 'Narration',
                Relator::Organizer->value => 'Organisation',
                Relator::Penciller->value => 'Crayonnés',
                Relator::Performer->value => 'Prestation',
                Relator::Photographer->value => 'Photographie',
                Relator::Printer->value => 'Impression',
                Relator::Producer->value => 'Production',
                Relator::ProductionManager->value => 'Gestion de la production',
                Relator::Programmer->value => 'Programmation',
                Relator::ProjectDirector->value => 'Direction de projet',
                Relator::Proofreader->value => 'Correction d’épreuves',
                Relator::Publisher->value => 'Édition',
                Relator::RecordingEngineer->value => 'Prise de son',
                Relator::RemixArtist->value => 'Remixage',
                Relator::Researcher->value => 'Recherche',
                Relator::ScientificAdvisor->value => 'Conseil scientifique',
                Relator::Screenwriter->value => 'Scénario',
                Relator::Sculptor->value => 'Sculpture',
                Relator::SetDesigner->value => 'Conception des décors',
                Relator::Singer->value => 'Chant',
                Relator::SoftwareDeveloper->value => 'Développement logiciel',
                Relator::SoundDesigner->value => 'Conception sonore',
                Relator::Speaker->value => 'Conférence',
                Relator::Sponsor->value => 'Commandite',
                Relator::StageDirector->value => 'Mise en scène',
                Relator::StageManager->value => 'Régie',
                Relator::Storyteller->value => 'Conte',
                Relator::TechnicalAdvisor->value => 'Conseil technique',
                Relator::TechnicalDirector->value => 'Direction technique',
                Relator::Transcriber->value => 'Transcription',
                Relator::Translator->value => 'Traduction',
                Relator::TypeDesigner->value => 'Création de caractères',
                Relator::Typographer->value => 'Typographie',
                Relator::Videographer->value => 'Vidéographie',
                Relator::VisualEffects->value => 'Effets visuels',
                Relator::VoiceActor->value => 'Voix',
                Relator::WriterOfAddedText->value => 'Textes ajoutés',
                Relator::WriterOfAfterword->value => 'Postface',
                Relator::WriterOfForeword->value => 'Avant-propos',
                Relator::WriterOfIntroduction->value => 'Introduction',
                Relator::WriterOfPreface->value => 'Préface',
            ],
            groups: [
                StandardGroup::Direction->value => 'Direction',
                StandardGroup::Design->value => 'Conception',
                StandardGroup::Writing->value => 'Écriture',
                StandardGroup::Editing->value => 'Révision',
                StandardGroup::Illustration->value => 'Illustration',
                StandardGroup::Cartography->value => 'Cartographie',
                StandardGroup::Layout->value => 'Mise en page',
                StandardGroup::Music->value => 'Musique',
                StandardGroup::Sound->value => 'Son',
                StandardGroup::Voices->value => 'Voix',
                StandardGroup::Programming->value => 'Programmation',
                StandardGroup::Accessibility->value => 'Accessibilité',
                StandardGroup::Consulting->value => 'Consultation',
                StandardGroup::Translation->value => 'Traduction',
                StandardGroup::Playtesting->value => 'Tests de jeu',
                StandardGroup::Production->value => 'Production',
                StandardGroup::Publishing->value => 'Édition',
                StandardGroup::Support->value => 'Soutien',
                StandardGroup::Thanks->value => 'Remerciements',
            ],
        );
    }

    /**
     * The terms of a locale's language, `en_US` and `fr-CA` alike; the credits' own texts still follow its region.
     *
     * @throws MissingTerms a language the library holds no terms for
     */
    public static function forLocale(string $locale): self
    {
        $language = LanguageTag::normalize($locale) ?? '';

        return match (explode('-', $language)[0]) {
            'en' => self::english($language),
            'fr' => self::french($language),
            default => throw MissingTerms::forLocale($locale),
        };
    }

    public function role(Relator $relator): string
    {
        return $this->roles[$relator->value] ?? '';
    }

    public function group(StandardGroup $group): string
    {
        return $this->groups[$group->value] ?? '';
    }

    public function part(Part $part): string
    {
        return $this->parts[$part->value] ?? '';
    }

    public function generativeAi(GenerativeAi $use): string
    {
        return $this->generativeAi[$use->value] ?? '';
    }

    /**
     * The items as a list in running text: « a », « a and b », « a, b, and c ».
     *
     * @param list<string> $items
     */
    public function join(array $items): string
    {
        $last = array_pop($items);

        if (null === $last || [] === $items) {
            return $last ?? '';
        }

        return implode(', ', $items).($this->serialComma && \count($items) > 1 ? ', ' : ' ').$this->and.' '.$last;
    }
}
