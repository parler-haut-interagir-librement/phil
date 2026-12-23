<?php

declare(strict_types=1);

namespace Phil\FormsBundle\Infrastructure\AccessLinks;

use DateTimeImmutable;
use Override;
use Phil\AccessLinks\AccessLinks;
use Phil\AccessLinks\Contract\InvitationStore;
use Phil\AccessLinks\Exception\AccessLinksException;
use Phil\AccessLinks\InvitationAccess;
use Phil\AccessLinks\LinkFormat;
use Phil\AccessLinks\TokenHasher;
use Phil\FormsBundle\Application\Contract\PersonalLinks;
use Phil\FormsBundle\Application\LinkAccess;
use Phil\FormsBundle\Domain\Model\Entry;
use Phil\FormsBundle\Domain\Model\Form;
use Phil\FormsBundle\Infrastructure\Http\FormController;
use Phil\Url\Url;
use Psr\Clock\ClockInterface;
use Psr\Log\LoggerInterface;
use SensitiveParameter;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

/**
 * The personal links of `phil/access-links`: a form is a campaign, its answer the identifier of the entry.
 */
final readonly class AccessLinksPersonalLinks implements PersonalLinks
{
    /** What the name of a form's campaign starts with, before its key. */
    public const string CAMPAIGN_PREFIX = 'phil_forms:';

    /** The route of the page of a form, in `config/routes.php`. */
    public const string ROUTE = 'phil_forms_form';

    public function __construct(
        private InvitationStore $store,
        private TokenHasher $hasher,
        private UrlGeneratorInterface $urls,
        private ClockInterface $clock,
        private ?LoggerInterface $logger = null,
    ) {
    }

    /**
     * The library on the links of one form, to revoke, issue again, remind or count.
     */
    public function of(Form $form): AccessLinks
    {
        $page = Url::fromString($this->urls->generate(self::ROUTE, ['key' => $form->key], UrlGeneratorInterface::ABSOLUTE_URL), allowLocalhost: true);

        return new AccessLinks($this->store, $this->hasher, new LinkFormat($page, FormController::TOKEN), $this->clock);
    }

    public static function campaign(Form $form): string
    {
        return self::CAMPAIGN_PREFIX.$form->key;
    }

    /**
     * @throws AccessLinksException when the person is already invited to the form, or a value is out of bounds
     */
    #[Override]
    public function invite(Form $form, string $recipient, DateTimeImmutable $closesAt): string
    {
        return $this->of($form)->invite(self::campaign($form), $recipient, $closesAt)->url->toString();
    }

    #[Override]
    public function open(Form $form, #[SensitiveParameter] string $token): ?LinkAccess
    {
        $access = $this->of($form)->open($token);

        if (!$access instanceof InvitationAccess || self::campaign($form) !== $access->invitation->campaign) {
            return null;
        }

        if (!$access->editable && !$access->invitation->hasResponded()) {
            return null;
        }

        return new LinkAccess($access->invitation->recipient, $access->invitation->hasResponded());
    }

    #[Override]
    public function answered(Form $form, #[SensitiveParameter] string $token, Entry $entry): void
    {
        try {
            $this->of($form)->respond($token, $entry->id);
        } catch (AccessLinksException $accessLinksException) {
            $this->logger?->warning('Entry {entry} of form "{form}" was kept, but its link not marked as answered: {reason}', ['entry' => $entry->id, 'form' => $form->key, 'reason' => $accessLinksException->getMessage()]);
        }
    }
}
