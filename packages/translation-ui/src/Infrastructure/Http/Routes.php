<?php

declare(strict_types=1);

namespace Phil\TranslationUi\Infrastructure\Http;

/**
 * The names of the routes, and the shapes of their parameters.
 */
final class Routes
{
    public const string OVERVIEW = 'phil_translation_ui_overview';

    public const string DOCUMENT = 'phil_translation_ui_document';

    public const string SEGMENT = 'phil_translation_ui_segment';

    public const string SEGMENT_SAVE = 'phil_translation_ui_segment_save';

    public const string PREVIEW = 'phil_translation_ui_preview';

    public const string QUEUE = 'phil_translation_ui_queue';

    public const string PUBLICATION = 'phil_translation_ui_publication';

    public const string PAGE_MODE = 'phil_translation_ui_page_mode';

    public const string DOCUMENT_REFERENCE = '[A-Za-z0-9_.:-]{1,255}';

    public const string LANGUAGE = '[A-Za-z0-9-]{2,35}';

    private function __construct()
    {
    }
}
