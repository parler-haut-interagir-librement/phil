<?php

declare(strict_types=1);

namespace Phil\Credits;

/**
 * A role of the MARC relator vocabulary of the Library of Congress, by its three-letter code: what EPUB writes in the
 * `role` of a creator. The cases are the roles of books, games, comics, music, sound, images and stage; discontinued
 * codes are left out. A role without a case is a named `Role`.
 *
 * @see https://id.loc.gov/vocabulary/relators.html
 */
enum Relator: string
{
    /** The address each code is appended to. */
    public const string URI = 'http://id.loc.gov/vocabulary/relators/';

    case Actor = 'act';
    case Adapter = 'adp';
    case Animator = 'anm';
    case Annotator = 'ann';
    case Arranger = 'arr';
    case ArtDirector = 'adi';
    case Artist = 'art';
    case ArtisticDirector = 'ard';
    case AudioEngineer = 'aue';
    case AudioProducer = 'aup';
    case Author = 'aut';
    case BlurbWriter = 'blw';
    case BookArtist = 'bka';
    case BookDesigner = 'bkd';
    case BookProducer = 'bkp';
    case Calligrapher = 'cll';
    case Cartographer = 'ctg';
    case CastingDirector = 'cad';
    case Choreographer = 'chr';
    case Cinematographer = 'cng';
    case Colorist = 'clr';
    case Compiler = 'com';
    case Composer = 'cmp';
    case Conductor = 'cnd';
    case Consultant = 'csl';
    case Contributor = 'ctb';
    case CostumeDesigner = 'cst';
    case CoverDesigner = 'cov';
    case Creator = 'cre';
    case Curator = 'cur';
    case Dancer = 'dnc';
    case Designer = 'dsr';
    case DialogueAuthor = 'aud';
    case Director = 'drt';
    case Editor = 'edt';
    case EditorialDirector = 'edd';
    case Engraver = 'egr';
    case Expert = 'exp';
    case FilmEditor = 'flm';
    case Funder = 'fnd';
    case GameDeveloper = 'gdv';
    case Guest = 'gst';
    case Host = 'hst';
    case Illustrator = 'ill';
    case Inker = 'ink';
    case Instrumentalist = 'itr';
    case Interviewee = 'ive';
    case Interviewer = 'ivr';
    case Letterer = 'ltr';
    case LightingDesigner = 'lgd';
    case Lyricist = 'lyr';
    case MakeupArtist = 'mka';
    case MixingEngineer = 'mxe';
    case Moderator = 'mod';
    case MusicalDirector = 'msd';
    case Musician = 'mus';
    case Narrator = 'nrt';
    case Organizer = 'orm';
    case Penciller = 'pnc';
    case Performer = 'prf';
    case Photographer = 'pht';
    case Printer = 'prt';
    case Producer = 'pro';
    case ProductionManager = 'pmn';
    case Programmer = 'prg';
    case ProjectDirector = 'pdr';
    case Proofreader = 'pfr';
    case Publisher = 'pbl';
    case RecordingEngineer = 'rce';
    case RemixArtist = 'rxa';
    case Researcher = 'res';
    case ScientificAdvisor = 'sad';
    case Screenwriter = 'aus';
    case Sculptor = 'scl';
    case SetDesigner = 'std';
    case Singer = 'sng';
    case SoftwareDeveloper = 'swd';
    case SoundDesigner = 'sds';
    case Speaker = 'spk';
    case Sponsor = 'spn';
    case StageDirector = 'sgd';
    case StageManager = 'stm';
    case Storyteller = 'stl';
    case TechnicalAdvisor = 'tad';
    case TechnicalDirector = 'tcd';
    case Transcriber = 'trc';
    case Translator = 'trl';
    case TypeDesigner = 'tyd';
    case Typographer = 'tyg';
    case Videographer = 'vdg';
    case VisualEffects = 'vfx';
    case VoiceActor = 'vac';
    case WriterOfAddedText = 'wat';
    case WriterOfAfterword = 'waw';
    case WriterOfForeword = 'wfw';
    case WriterOfIntroduction = 'win';
    case WriterOfPreface = 'wpr';

    public function uri(): string
    {
        return self::URI.$this->value;
    }
}
