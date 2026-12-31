<!-- phil-dev source-sha256=58cd1df854ffb1c6bc5138e202cf3ecf87339fddbf2e7d45e331840cf5184166 -->
# Réponses types

## Gabarits de la configuration

Une réponse type est un gabarit Twig de l'application, écrit pour la demande à laquelle il répond :

```yaml
phil_helpdesk:
    canned_replies:
        thanks:
            label: Thanks for your patience
            template: helpdesk/thanks.txt.twig
        refund:
            label: Refund on its way
            template: helpdesk/refund.txt.twig
            queues: [billing]
```

```twig
{# templates/helpdesk/thanks.txt.twig #}
Thank you for your patience: your request about {{ ticket.queue.value }} is in good hands.
```

Le gabarit reçoit la demande sous le nom `ticket` et la locale de la page de l'agent sous le nom `locale` ; son texte,
rogné, est publié dans la conversation comme le message de l'agent. Une réponse est proposée dans les files qu'elle
nomme, ou dans toutes les files quand elle n'en nomme aucune ; le bureau énumère celles proposées pour la demande
affichée. Ce que choisit un agent est un identifiant, jamais un gabarit : les gabarits sont ceux de l'application,
écrits par ses développeurs.

## Relue avant l'envoi

L'agent qui choisit une réponse type la lit d'abord, telle qu'elle est écrite pour cette demande, puis envoie ce texte.
Quand le gabarit ou la demande a changé entre-temps et donne un autre texte, rien n'est envoyé : la page le dit et
montre le nouveau texte. Dans le code, `previewReply()` donne le texte et son empreinte, que `replyWith()` compare :

```php
$preview = $helpdesk->previewReply($id, 'refund', 'fr');
$helpdesk->replyWith($id, $agent, 'refund', 'fr', $preview->fingerprint()); // CannedReplyChanged if the text differs
```

Un gabarit qui écrit l'heure, ou quoi que ce soit qui diffère à chaque fois, ne redonne jamais le texte que l'agent a
lu, et ne peut pas être envoyé depuis la page.

## Une autre source

Le port `CannedReplies` énumère les réponses proposées pour une demande et en écrit une ; `canned_reply_source` nomme un
service de l'application qui remplace les gabarits de la configuration — un adaptateur vers les gabarits de contenu que
l'application garde déjà, modifiés par son personnel :

```php
use Phil\HelpdeskBundle\Application\CannedReply;
use Phil\HelpdeskBundle\Application\Contract\CannedReplies;
use Phil\HelpdeskBundle\Domain\Exception\CannedReplyNotFound;
use Phil\HelpdeskBundle\Domain\Model\Ticket;

final readonly class TemplateLibraryReplies implements CannedReplies
{
    public function __construct(private TemplateLibrary $library) {}

    public function for(Ticket $ticket): array
    {
        return array_map(
            static fn (LibraryTemplate $template): CannedReply => new CannedReply($template->id, $template->title),
            $this->library->forTag('helpdesk.'.$ticket->queue()->value),
        );
    }

    public function render(string $id, Ticket $ticket, ?string $locale = null): string
    {
        return $this->library->render($id, ['queue' => $ticket->queue()->value], $locale)
            ?? throw CannedReplyNotFound::of($id);
    }
}
```

Une source qui produit le rendu d'un texte écrit par ses utilisateurs le produit sans l'exécuter comme un gabarit, ou
dans le bac à sable de Twig.
