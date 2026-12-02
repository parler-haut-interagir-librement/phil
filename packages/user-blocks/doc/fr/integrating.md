<!-- phil-dev source-sha256=70b7233e9fb433f216a5e4fac09d1964e8550e728fe4534fe0d970ba7c1783aa -->
# Intégrer une fonctionnalité

Chaque fonctionnalité interroge le même service. Les exemples emploient `$blocks`, le service `UserBlocks`.

## Avant une interaction

Demandez avant d'enregistrer une réponse, une mention, une réaction, un message direct, un abonnement ou une
invitation :

```php
use Phil\UserBlocks\Interaction;

if (!$blocks->canInteract($actor, $recipient, Interaction::Message)) {
    // Refuse in words that do not say a measure exists: "This member cannot receive your message."
}
```

Une lecture du magasin. Un blocage, par l'un ou l'autre membre, refuse toute interaction ; un ignorement par le
destinataire refuse les messages directs de l'acteur.

Quand un membre en bloque un autre, écoutez `RestrictionAdded` avec `RestrictionLevel::Block` pour défaire ce qui les
relie déjà : un abonnement, une invitation en attente, une demande de conversation.

## Avant une notification

Décrivez ce qui s'est passé comme un `Content` — son auteur est le membre qui a agi, son texte ce que la notification
montre, ses groupes et ses domaines ceux du contenu —, puis gardez les destinataires à avertir :

```php
use Phil\UserBlocks\Content;

$content = new Content($reply->authorId, $reply->text, [$thread->sectionId], $linkHosts);
$recipients = $blocks->recipientsToNotify($content, $mentionedMemberIds);
```

Un destinataire est écarté quand il met en sourdine, ignore ou bloque l'auteur, le groupe ou l'un des domaines, quand
un filtre masquant de ses notifications correspond au texte, ou quand l'auteur le bloque. L'auteur n'est jamais averti
de son propre contenu. Trois lectures du magasin, pour jusqu'à 1 000 destinataires à la fois : vérifiez un public plus
grand par lots. `notifies()` répond pour un seul destinataire.

## Afficher une page

Compilez les mesures et les filtres du spectateur une fois par requête, puis jugez chaque élément :

```php
use Phil\UserBlocks\Context;

$filter = $blocks->viewerFilter($viewerId);

foreach ($posts as $post) {
    $verdict = $filter->decide(new Content($post->authorId, $post->text, [$post->sectionId], $post->hosts), Context::Discussion);

    // $verdict->visibility: Show, Warn (with $verdict->filters, the titles) or Hide (with $verdict->because)
}
```

Le contenu du spectateur lui-même est toujours montré. Un auteur, un groupe ou un domaine ignoré masque d'abord, puis
un filtre masquant du contexte, puis les filtres d'avertissement du contexte, tous nommés. `HiddenBecause` dit au
spectateur pourquoi — « Vous ignorez ce membre », « Masqué par votre filtre Spoilers » — et lui permet de révéler
l'élément une fois ; c'est son propre choix, jamais montré à quiconque d'autre.

Un `ViewerFilter` garde les mesures actives au moment où il a été compilé. N'en gardez jamais un dans un service ou un
cache partagé entre des requêtes : il survivrait à la requête et aux mesures qu'il a lues.

## Oublier un compte

Quand le compte d'un membre est effacé, `forgetMember()` retire toutes les mesures qu'il détient, toutes celles
détenues sur lui comme membre, et ses filtres de mots-clés.

## Purger

`purgeExpired()` retire les mesures et les filtres qui ont pris fin, et dit combien. Appelez-la depuis une tâche
planifiée, chaque jour par exemple ; d'ici là, ceux qui ont pris fin ne sont plus lus.
