<?php

declare(strict_types=1);

namespace Phil\Dictionary;

/**
 * The grammatical class of a sense, named as the Universal Dependencies part-of-speech tags name them.
 */
enum PartOfSpeech: string
{
    case Noun = 'NOUN';
    case ProperNoun = 'PROPN';
    case Verb = 'VERB';
    case Adjective = 'ADJ';
    case Adverb = 'ADV';
    case Pronoun = 'PRON';
    case Determiner = 'DET';
    case Adposition = 'ADP';
    case CoordinatingConjunction = 'CCONJ';
    case SubordinatingConjunction = 'SCONJ';
    case Interjection = 'INTJ';
    case Numeral = 'NUM';
}
