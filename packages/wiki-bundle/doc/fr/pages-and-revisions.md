<!-- phil-dev source-sha256=4820d846feb726c0b48c63d00222049b34796b53f55bca5e3a063c6f07fb7c6e -->
# Pages et révisions

Un wiki est un nom que l'application donne — `course-12`, `group:7`, `handbook` — de 1 à 191 lettres, chiffres, `.`,
`_`, `:`, `/` ou `-`. Une page appartient à un wiki. Son titre fait de 1 à 191 caractères sur une ligne, sans aucun de
`[]{}|#<>`, et son slug est ce titre translittéré en mots ASCII minuscules : `Économie du savoir` donne
`economie-du-savoir`. Deux titres qui partagent un slug ne peuvent pas être tous deux des pages d'un wiki, si bien
qu'un lien trouve sa page de quelque façon qu'il soit tapé.

Le contenu d'une page est un document UJO (Universal JSON Output), vérifié par `phil/ujo` et gardé en JSON, d'au plus
1 Mio. L'heure à laquelle l'éditeur l'a enregistré n'est pas gardée, si bien que deux enregistrements des mêmes blocs
se lisent pareil.

## Créer et modifier

```php
$page = $pages->create('course-12', 'member-42', 'Linear algebra', $document, parentId: null, summary: 'First draft', categories: ['Algebra']);
$revision = $pages->edit($page->id(), 'member-7', $document, baseRevision: 1, baseFingerprint: $fingerprint, summary: 'Added an example');
```

Chaque enregistrement ajoute une révision qui porte la page entière, numérotée à partir de 1, avec son auteur, le titre
qu'avait la page et ce que l'auteur en a dit. Une modification nomme la révision sur laquelle elle a été faite ; quand
la page en a une plus récente, `PageConflict` est levée et rien n'est enregistré : l'éditeur montre la révision plus
récente, ou sa comparaison, et le membre modifie de nouveau. Une modification qui ne change rien rend la dernière
révision telle quelle.

Un enregistrement automatique peut modifier la dernière révision sans changer son numéro. L'éditeur garde donc deux
valeurs de la révision qu'il ouvre, dans des champs cachés du formulaire : `Revision::number()` et
`Revision::fingerprint()`. Quand le contenu a été modifié depuis, `PageConflict` est levée aussi. Ne
calculez ni l'une ni l'autre à l'envoi du formulaire : l'empreinte lue à ce moment est celle du texte plus récent, et la
modification s'enregistrerait par-dessus.

La page est verrouillée et relue avant d'être écrite, si bien que de deux enregistrements simultanés aucun n'est perdu :
une modification ou une restauration arrivée en second lève `PageConflict`.

## Enregistrements automatiques

`autosave()` applique un changement au dernier contenu sans nommer de révision, comme le fait un éditeur collaboratif
à chaque bloc. Quand la dernière révision est celle de l'auteur, n'a pas été restaurée et a été enregistrée depuis
moins de `coalesce_seconds`, elle est modifiée sur place ; sinon une révision est ajoutée. Un historique garde ainsi
une révision par séance d'écriture plutôt qu'une par frappe. Quand un autre enregistrement passe avant, le changement est
appliqué de nouveau au contenu plus récent : c'est une fonction du contenu reçu, sans autre effet.

```php
$pages->autosave($pageId, 'member-42', fn (Document $content): Document => $content->withBlocks([...$content->blocks, $block]));
```

## Historique, comparaison et restauration

```php
$revisions->history($pageId, reader: 'member-42', limit: 50);
$diff = $revisions->compare($pageId, from: 3, to: 5);      // a DocumentDiff of phil/text-diff
$html = $revisions->compareHtml($pageId, from: 3, to: 5);  // <ins> and <del> in the rendered blocks
$pages->restore($pageId, 'member-42', number: 3, summary: 'Back to the version before the edit war');
```

Une révision restaurée est une nouvelle révision qui nomme celle d'où elle vient.

## Renommer et rediriger

`rename()` change le titre ; quand le slug change, l'ancien slug devient une redirection vers la page, si bien que son
ancienne adresse et les liens écrits vers son ancien titre la trouvent encore. Une page créée plus tard sous ce slug le
reprend, et une page renommée vers lui aussi. Un renommage qui change le slug demande à la politique `Move` sur la page
et `Create` sur le nouveau titre, si bien qu'un titre gardé de la création ne s'atteint pas non plus par un renommage.

## L'arbre et ses niveaux

Une page a un parent ou aucun. `create()` la met en dernier parmi les enfants de son parent ; `move()` la met sous un
autre parent, ou en haut, avant ou après l'un de ses nouveaux frères, et emporte son sous-arbre :

```php
$pages->move($pageId, 'moderator', parentId: $bookId, before: $chapterTwoId);
```

Une page ne va jamais sous elle-même ni sous l'un de ses descendants, ni plus profond que `levels.max_depth`. Les noms
de `levels.names` donnent un niveau aux premières profondeurs — `WikiPages::levelOf()` et `PageView::$level` le
rendent. Une page porte au plus 1 000 enfants, et se déplace avec au plus 1 000 descendants.

## Protection, catégories et suppression

Une page protégée n'est modifiée que par ceux que la politique laisse modifier les pages protégées. Pour des
protections par niveau, avec un motif, une fin et un journal, voir [Protection des pages](page-protection.md). `categorize()`
classe une page sous au plus 30 catégories, à la place de celles qu'elle avait ; les catégories se trouvent quelle que
soit la casse où elles sont tapées. `delete()` retire une page avec ses révisions, ses liens, ses catégories et ses
redirections ; ses enfants prennent sa place sous son parent, dans leur ordre.

## Lire

```php
$view = $wiki->open('course-12', 'linear-algebra', reader: 'member-42'); // a slug, a title or a former slug
$view->page; $view->revision; $view->level; $view->redirectedFrom;
$wiki->ancestors($pageId); $wiki->children('course-12', $pageId); $wiki->recent('course-12');
$wiki->category('course-12', 'Algebra'); $wiki->categoriesOf($pageId);
```

Chaque liste ne porte que les pages que la politique laisse lire au lecteur ; le magasin est lu par lots, au plus
1 000 pages pour une liste, jusqu'à ce que les pages lisibles la remplissent. Une liste rend de 1 à 200 lignes.

## Effacer une révision

Une révision qui contient ce qui doit partir — un numéro de téléphone, un nom — s'efface seule, pour répondre à une
demande sous la Loi 25 du Québec (article 28) ou le RGPD (article 17) :

```php
$pages->eraseRevision($pageId, 'moderator-1', number: 4, request: $erasureRequest->id);
```

- Le contenu, le titre et le résumé de la révision sont vidés dans sa ligne ; son numéro, son auteur et ses dates
  restent, si bien que l'historique garde son ordre. `Revision::isErased()` et `erasedAt()` le disent.
- `Revisions::revision()`, `compare()`, `compareHtml()` et `Pages::restore()` lèvent `RevisionErased` pour elle : elle
  n'est ni lue, ni comparée, ni restaurée. Le gabarit de l'historique n'en montre que l'auteur et les dates, et ne la
  relie à aucune comparaison.
- La dernière révision est la page elle-même et elle est refusée : révisez la page sans ce qui doit partir, puis
  effacez l'ancienne révision. Ce qu'une révision plus récente répète de la révision effacée reste dans celle-là.
- L'action `erase_revision` de la politique décide qui efface : les modérateurs, avec la politique ouverte.
- `request` nomme la demande à laquelle l'effacement répond, comme une demande d'effacement de `phil/privacy-bundle` :
  lettres, chiffres, `.`, `_`, `:` ou `-`, 128 au plus.
- L'événement `PageRevisionErased` est émis dans la transaction de l'effacement. Avec `audit.enabled`,
  `AuditRevisionErasures` l'inscrit à la piste de `phil/audit-bundle` — l'action `wiki.revision.erased`, la page pour
  sujet, le membre pour acteur, la révision et la demande dans la charge, jamais ce qui a été effacé —, et une piste
  qui refuse la ligne laisse la révision comme elle était. Le membre qui efface est alors un identifiant que la piste
  accepte : lettres, chiffres, `.`, `_`, `:` ou `-`.
- Une révision déjà effacée est rendue telle quelle, et annoncée une seule fois.

## Comptes effacés

`WikiMaintenance::forgetMember()` donne chaque révision d'un membre au membre de remplacement, si bien que
l'historique garde son contenu sans nommer la personne. Avec `privacy.enabled`, `WikiPrivacy` l'exécute comme module
`wiki` des demandes d'effacement de `phil/privacy-bundle`, et déclare `phil_wiki_revision.author` pseudonymisé.

## Événements

Chaque changement est émis comme un événement PSR-14 qui ne porte que des identifiants : `PageCreated`, `PageRevised`
(avec la révision d'où elle a été restaurée, quand elle l'a été), `PageMoved` (avec l'ancien slug d'un renommage),
`PageProtected`, `PageDeleted` et `PageRevisionErased`.
