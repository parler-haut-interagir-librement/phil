<?php

declare(strict_types=1);

namespace Phil\Assessment\Import;

use Phil\Assessment\Question\PartialCredit;
use Phil\Assessment\Question\QuestionType;
use Phil\ImportWizard\Profile\Column;
use Phil\ImportWizard\Profile\ColumnType;
use Phil\ImportWizard\Profile\ImportProfile;
use Phil\ImportWizard\Source\SourceLimits;

/**
 * The CSV file of questions for phil/import-wizard: one row per question, by its identifier, with the headers of its
 * template and the usual English and French ones, and the bounds of the file read.
 */
final class QuestionImportProfile
{
    public const string TYPE = 'assessment-question';

    /**
     * The bounds of a file: 1 MiB, 500 rows after the header and 32 cells a row. A bank of questions rarely grows past
     * them in one file, and the memory a file takes while it is read stays bounded.
     */
    public const int MAX_BYTES = 1024 * 1024;

    public const int MAX_ROWS = 500;

    public const int MAX_CELLS = 32;

    private function __construct()
    {
    }

    public static function profile(): ImportProfile
    {
        return new ImportProfile(self::TYPE, [
            new Column('question_id', required: true, aliases: ['id', 'identifier', 'question id', 'identifiant', 'code'], maxLength: 64),
            new Column('type', required: true, aliases: ['question type', 'kind', 'type de question'], choices: array_map(static fn (QuestionType $type): string => $type->value, QuestionType::cases())),
            new Column('stem', required: true, aliases: ['question', 'question text', 'text', 'énoncé', 'texte'], maxLength: 10_000),
            new Column('choices', aliases: ['options', 'answers', 'choix', 'réponses', 'pairs', 'items'], maxLength: 20_000),
            new Column('correct', aliases: ['correct answer', 'answer', 'right answer', 'bonne réponse', 'réponse', 'solution'], maxLength: 10_000),
            new Column('tolerance', ColumnType::Decimal, aliases: ['margin', 'marge', 'tolérance']),
            new Column('unit', aliases: ['unité', 'units'], maxLength: 3),
            new Column('equivalent_units', ColumnType::Boolean, aliases: ['equivalent units', 'unités équivalentes']),
            new Column('draw', ColumnType::Integer, aliases: ['drawn', 'tirage', 'choix tirés']),
            new Column('partial_credit', aliases: ['partial', 'partial credit', 'note partielle', 'crédit partiel'], choices: array_map(static fn (PartialCredit $credit): string => $credit->value, PartialCredit::cases())),
            new Column('case_sensitive', ColumnType::Boolean, aliases: ['case', 'casse', 'sensible à la casse']),
            new Column('feedback', aliases: ['rétroaction', 'commentaire', 'explanation', 'explication'], maxLength: 10_000),
            new Column('stimulus', aliases: ['passage', 'shared text', 'texte commun'], maxLength: 64),
            new Column('tags', aliases: ['tag', 'étiquettes', 'étiquette', 'category', 'catégorie'], maxLength: 1500),
        ], ['question_id'], [new QuestionRowRule()]);
    }

    /**
     * The bounds of a file of questions, tighter than the library's defaults.
     */
    public static function limits(): SourceLimits
    {
        return new SourceLimits(self::MAX_BYTES, self::MAX_ROWS, self::MAX_CELLS);
    }
}
