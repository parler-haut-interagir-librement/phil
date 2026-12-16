<?php

declare(strict_types=1);

namespace Phil\NaturalDates;

/**
 * A language the reader understands: its words, and how it says a reading back to the person.
 */
interface Language
{
    /**
     * The primary subtag of BCP 47 the language reads: "fr" reads "fr-CA" and "fr-FR".
     */
    public function code(): string;

    /**
     * Each word or phrase of the language, in lowercase, with what it means; accents are optional, as in the text read.
     *
     * @return array<string, Word>
     */
    public function words(): array;

    /**
     * The reading in words: "samedi 14 novembre, 19 h 00".
     */
    public function describe(Reading $reading): string;

    /**
     * The question shown before the reading is saved: "Samedi 14 novembre, 19 h 00 ?".
     */
    public function question(Reading $reading): string;
}
