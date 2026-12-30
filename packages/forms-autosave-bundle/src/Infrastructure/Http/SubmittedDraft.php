<?php

declare(strict_types=1);

namespace Phil\FormsAutosaveBundle\Infrastructure\Http;

use Phil\FormsAutosaveBundle\Domain\ValueObject\DraftKey;
use Symfony\Component\Form\FormInterface;

/**
 * A form submitted in the request, kept in its attributes until the response: if it is still valid then — once the
 * application has added its own errors, if any — and the response is no error, its draft is forgotten in the browser
 * and, for a signed-in user of the server store, the revision sent with it deleted on the server.
 */
final readonly class SubmittedDraft
{
    /**
     * @param FormInterface<mixed> $form
     * @param ?string              $user         the user whose server copy to delete, null when there is none to delete
     * @param list<DraftKey>       $previousKeys the keys the form had under the replaced secrets, a draft of which a page may still
     *                                           hold
     */
    public function __construct(
        public FormInterface $form,
        public DraftKey $key,
        public ?string $user,
        public array $previousKeys = [],
    ) {
    }
}
