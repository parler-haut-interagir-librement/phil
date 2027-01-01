<!-- phil-dev source-sha256=005446c59acfec01a41e051c63c1a87e23eea615cb45fbb7a1798b0fbfdd83ee -->
# Utiliser les idées

Chaque partie de la boîte à idées a son propre service, public dans le conteneur. Les services prennent des
identifiants de membres — des chaînes stables d'au plus 191 octets, sans espace finale, jamais une adresse courriel que
le membre peut changer — et les vérifient. Les idées, les mises à jour et les consultations sont nommées par des ULID
que le bundle tire.

| Service | Ce qu'il fait |
|---|---|
| `Ideas` | Soumet, révise et supprime les idées ; prend une idée, montre l'idée vers laquelle pointe une idée fusionnée |
| `Supports` | Appuie une idée et retire l'appui ; les idées qu'un membre appuie ; les appuis qui restent |
| `Statuses` | Change le statut d'une idée, y répond ; son historique ; les idées qui attendent une réponse |
| `Merges` | Fusionne un doublon dans l'idée qu'il répète |
| `IdeaPages` | Liste les idées d'un tableau, sa feuille de route |
| `Consultations` | Ouvre et ferme les consultations, ferme celles qui sont échues |
| `IdeasMaintenance` | Rafraîchit les clés Hot, oublie un membre effacé |

Chaque refus est une exception qui implémente `Domain\Exception\IdeasExceptionInterface`, avec un message destiné au
membre :

| Exception | Quand |
|---|---|
| `InvalidIdea` | Une valeur mal formée : un titre trop court, un texte vide, un refus sans raison, une page trop grande |
| `IdeaNotFound`, `ConsultationNotFound` | Aucune idée ou consultation de ce nom |
| `ActionNotAllowed` | La politique refuse, le membre n'est ni l'auteur ni un modérateur, l'idée a été fusionnée, ou une consultation ouverte la retient |
| `SupportRefused` | L'idée est celle du membre ou n'est plus considérée, ou le budget du membre sur le tableau est dépensé |

## Les idées

```php
$idea = $ideas->submit('member-9', 'product', 'A dark theme for the editor', 'Easier on the eyes at night.');
$ideas->revise('member-9', $idea->id(), 'A dark theme for the whole app', 'And the settings too.');
$ideas->delete('member-9', $idea->id());
```

Un titre compte de 10 à 150 caractères sur une ligne, un texte de 1 à 20 000 caractères, sauts de ligne permis, dans
le format dont l'application produit le rendu. Une idée commence ouverte, sans appui : son auteur ne l'appuie pas, si
bien que le compte reste un signal des autres. L'auteur la révise et la supprime tant qu'elle est ouverte ; un
modérateur en tout temps. Une idée dans laquelle des doublons ont été fusionnés n'est pas supprimée, ni une idée
qu'une consultation ouverte offre.

`get()` rend l'idée elle-même ; `show()` l'idée à montrer à son adresse — celle dans laquelle elle a été fusionnée, le
cas échéant.

## Les appuis et les budgets

```php
$supports->support('member-4', $idea->id());       // returns the idea with its count
$supports->withdraw('member-4', $idea->id());
$supports->supportedAmong('member-4', $ids);       // which of these ideas, in one query, 200 at most
$supports->remaining('member-4', 'product');       // null when the board sets no budget
```

Un appui n'est jamais contre, il y en a un par membre et par idée — appuyer deux fois ne change rien — et jamais pour
sa propre idée. Une idée faite, refusée ou fusionnée ne prend plus d'appuis. Le compte est relu dans le magasin après
chaque changement, un changement d'une idée à la fois. Appelez le service hors d'une transaction à vous : le compte et
le budget ont besoin de voir ce que les autres requêtes ont écrit. La clé du membre et de l'idée tient même quand deux
requêtes appuient en même temps, un double clic par exemple : le magasin ajoute l'appui une fois, et la seconde requête
ne change rien.

Un tableau avec un budget laisse un membre avoir tant d'appuis **actifs** à la fois. Un appui est actif tant que son
idée est considérée — ouverte, à l'étude, prévue ou en cours. Quand une idée est faite ou refusée, elle garde son
compte mais ses appuis cessent de compter dans les budgets, en une seule mise à jour ; si elle est reconsidérée plus
tard, ils comptent de nouveau, même quand le membre a dépensé son budget entre-temps : le budget refuse les nouveaux
appuis, il ne retire jamais les anciens.

Le budget est recompté une fois l'appui ajouté. De deux requêtes du même membre qui dépensent son dernier appui en même
temps, sur deux idées, chacune voit l'appui de l'autre et retire le sien : les deux sont refusées, le membre ne dépasse
jamais son budget, et appuie de nouveau.

## Les statuts et les réponses

```php
$statuses->change('member-1', $idea->id(), IdeaStatus::UnderReview);
$statuses->change('member-1', $idea->id(), IdeaStatus::Declined, 'Out of scope for this product.');
$statuses->respond('member-1', $idea->id(), 'We are measuring how many people would use it.');
$statuses->history($idea->id());                   // the oldest first
```

Seul un modérateur change un statut ou répond. Les statuts sont `open`, `under_review`, `planned`, `in_progress`,
`done`, `declined` et `merged` ; `merged` ne vient que d'une fusion, une idée fusionnée le garde, et le même statut deux
fois est refusé. Une idée refusée dit toujours pourquoi. La raison donnée avec un statut devient la **réponse
officielle** de l'idée, que `respond()` fixe aussi sans changer le statut ; chaque réponse remplace la précédente, et
l'historique les garde toutes, avec qui les a données.

## Le seuil de réponse

Quand un tableau a un seuil de réponse, le premier appui qui y amène une idée marque l'instant et envoie
`ResponseThresholdReached`, une fois : une idée qui descend sous le seuil et y remonte n'est pas signalée deux fois.
Jusqu'à ce qu'une réponse vienne, l'idée est listée par `Statuses::awaitingResponse('product')`, la plus tôt signalée
d'abord.

## Les fusions

```php
$merges->merge('member-1', $duplicateId, $intoId);
```

Un modérateur fusionne un doublon dans une idée du même tableau. Les appuis du doublon passent une fois par membre : un
membre qui appuyait les deux garde un appui, et l'auteur de l'idée ne gagne aucun appui pour lui-même. Les appuis
déplacés ne sont actifs que tant que cette idée est considérée. Les idées déjà fusionnées dans le doublon pointent
aussi vers l'idée, si bien qu'une idée fusionnée se trouve toujours à un pas de l'idée à montrer. Une idée déjà
fusionnée, ou offerte par une consultation ouverte, n'est pas fusionnée. `IdeaMerged` nomme les deux idées : une
application qui garde des abonnés les y déplace.

## Les listes et la feuille de route

```php
$pages->list('product', IdeaSort::Hot);                                 // 50 by default, 200 at most
$pages->list('product', IdeaSort::Top, [IdeaStatus::Open], limit: 20, offset: 20);
$pages->roadmap('product');                                             // planned and in progress, most supported first
```

| Tri | Ordre |
|---|---|
| `Hot` | La clé Hot de phil/ranking : les appuis alourdis par l'âge de l'idée |
| `Top` | Le plus d'appuis d'abord |
| `New` | Les plus récentes d'abord |
| `Active` | La dernière activité d'abord : un appui, un statut, une réponse, une fusion |

Les égalités vont aux plus récentes. Les idées fusionnées ne sont jamais listées. La clé Hot est gardée avec l'idée et
rafraîchie par la maintenance tant qu'elle décroît, si bien qu'un tableau trie en SQL sur un index.

## Les consultations

Avec `consultations.enabled`, un modérateur demande à la communauté de choisir parmi des idées :

```php
$consultation = $consultations->open('member-1', 'product', 'Which should come first?', [$a, $b, $c],
    ConsultationBallot::Ranked, closesAt: new DateTimeImmutable('+14 days'));

// …members vote through phil/poll-bundle, on the poll $consultation->pollId()

$closed = $consultations->close('member-1', $consultation->id());
$closed->result()?->winners();
```

Une consultation offre de 2 à 20 idées considérées d'un même tableau, par un bulletin unique, multiple ou classé. Avec
phil/poll-bundle, le sondage est nominatif, ses résultats sont montrés une fois qu'il est terminé, son sujet est
`phil_ideas.consultation:<id>`, et il est créé et fermé au nom du membre qui a ouvert la consultation — la politique
par défaut de phil/poll-bundle ne laisse que son créateur gérer un sondage ; le bundle des idées vérifie lui-même que
celui qui ferme modère le tableau.

Le résultat est gardé **une fois**, par une mise à jour conditionnelle que la base de données ne laisse passer qu'une
fois : de deux fermetures au même moment, l'une garde le résultat et envoie `ConsultationClosed`, l'autre lit le
résultat gardé. Une consultation qui a un instant de clôture est fermée par `closeDue()`, que la commande de
maintenance lance, sans membre nommé pour la fermer. Tant qu'une consultation est ouverte, ses idées ne sont ni
fusionnées ni supprimées.

## Les événements

Chaque changement envoie un événement PSR-14 qui ne porte que des identifiants, une fois le changement enregistré :

| Événement | Quand |
|---|---|
| `IdeaSubmitted` | Une idée a été soumise |
| `IdeaRevised` | Son titre ou son texte a changé |
| `IdeaDeleted` | Elle a été supprimée |
| `IdeaSupported`, `SupportWithdrawn` | Un membre l'a appuyée, ou a retiré son appui |
| `IdeaStatusChanged` | Son statut a changé, avec le statut d'avant et d'après |
| `IdeaResponded` | Elle a reçu une réponse officielle, seule ou avec un statut |
| `ResponseThresholdReached` | Ses appuis ont atteint le seuil du tableau, pour la première fois |
| `IdeaMerged` | Un doublon y a été fusionné |
| `ConsultationOpened`, `ConsultationClosed` | Une consultation s'est ouverte, ou son résultat a été gardé |

Sans répartiteur d'événements dans le conteneur, les services tournent de la même façon et n'envoient rien.

## L'export et l'effacement

`IdeasMaintenance::forgetMember('member-9')` retire les appuis du membre, 500 à la fois, et relit les comptes de ses
idées ; ses idées, les mises à jour et réponses qu'il a écrites et les consultations qu'il a ouvertes ou fermées vont
au remplaçant, `deleted-member` par défaut. Elle rend le nombre de valeurs qui ont changé de mains.

`IdeasMaintenance::export('member-9')` donne les idées que le membre a écrites, celles qu'il appuie, et les changements
de statut et réponses qu'il a écrits comme modérateur, chacun avec l'identifiant de son idée. Elle donne aussi les
consultations qu'il a ouvertes ou fermées, avec la question.

Avec phil/privacy-bundle installé, `IdeasPrivacy` fait les deux pour le module `ideas` d'une demande d'accès ou
d'effacement, la personne concernée étant le membre, et rapporte les appuis retirés et les auteurs donnés au remplaçant.
Une personne qui ne peut pas être un membre, une adresse courriel par exemple, n'a rien ici.
