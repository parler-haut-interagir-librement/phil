<!-- phil-dev source-sha256=4ff27a46ade13d05223f12a6c89be6908018afafc7524f77d43c0f19bea72ed9 -->
# Journal des modifications

[English](CHANGELOG.md)

Tous les changements notables de `phil/mime-reader` sont consignés dans ce fichier.

Les mises à jour suivent les principes de [Keep a CHANGELOG](https://keepachangelog.com/).

## Non publié

La prochaine version est la 0.2.0-alpha.

### Sécurité

- Une pièce jointe pouvait échapper à l'analyse : un message écrit pour que le logiciel de son destinataire montre un
  fichier, alors que le lecteur n'en trouvait aucun et n'en disait rien. Un commentaire à côté de `boundary`, d'un type,
  d'une disposition ou d'un encodage de transfert, des guillemets autour de l'un d'eux et une espace avant les
  deux-points d'un champ sont maintenant lus comme le veut la RFC 5322, et `boundary` n'est plus décodé comme des mots
  encodés.
- Une partie est maintenant marquée `incomplete` aussi quand elle peut se lire de plusieurs façons : un champ qui dit
  comment la lire, ou un paramètre, donné deux fois avec des valeurs différentes ; une section de paramètre manquante ;
  un commentaire jamais fermé ; des champs au-delà de `maxHeaders` ou des paramètres au-delà de `maxParameters`, écartés
  jusqu'ici sans rien dire ; un retour chariot seul dans les lignes d'en-tête ; une multipartie dont le type est
  illisible, sans frontière utilisable ou dont le texte ne contient aucune partie ; une partie ouverte après la ligne de
  fin ; un encodage de transfert inconnu ; un `message/partial`. Une application qui retient ou refuse les messages
  incomplets n'a rien à changer ; celle qui ignore `incomplete` devrait le vérifier avant de se fier à `attachments()`.
- Une ligne qui répétait la frontière de sa multipartie sans commencer par elle était relue jusqu'à sa fin à chaque
  répétition : 200 Ko prenaient près d'une demi-seconde, un temps qui croissait comme le carré de la longueur. Le lecteur
  ne cherche maintenant les délimiteurs qu'au début des lignes (audit P-39).
- Les lignes d'en-tête d'une partie étaient toutes découpées avant que `maxHeaders` s'applique : un en-tête de 5 Mo
  prenait plus de 70 Mo de mémoire. Les champs sont lus un à la fois jusqu'à cette limite, et `Limits` gagne
  `maxHeaderBytes`, 1 MiB par défaut : au-delà, les lignes d'en-tête ne sont pas lues, le champ coupé à cet endroit est
  écarté et la partie est marquée incomplète (audit P-76).
- `Part::fieldGroups()` découpait tout le corps avant que `$groups` s'applique : elle lit maintenant un groupe à la fois
  et s'arrête au dernier demandé.

### Ajouté

- `HeaderValue::$incomplete` et `Headers::$incomplete`, qui disent la même chose d'un champ et des lignes d'en-tête.

### Modifié

- `HeaderValue::$value` ne contient plus les guillemets qui l'entourent ni ses commentaires. Les valeurs de `filename` et
  de `name` gardent leurs parenthèses, puisque des logiciels écrivent `filename=report (1).pdf` sans guillemets.
- Les dépendances de développement nomment `phil/bench`, qui exécute les bancs d'essai.

## 0.1.0-alpha - 2026-11-20

### Ajouté

- `MimeReader`, qui lit un message Internet (RFC 5322) et sa structure MIME (RFC 2045, 2046) à partir d'une chaîne ou
  d'un flux : les multiparties de chaque sous-type découpées à leurs frontières, `message/rfc822` et `message/global`
  lus comme le message qu'ils contiennent, les parties de `multipart/digest` lues comme messages par défaut, les
  conteneurs encodés décodés d'abord. Il ne lance jamais d'exception sur un message.
- `Limits` : les octets, la profondeur, les parties, les champs d'en-tête et les paramètres lus dans un message ; une
  partie qu'une limite coupe est marquée incomplète. Chaque recherche reste dans sa partie.
- `Part` : les champs d'en-tête, le type de média et ses paramètres, l'encodage de transfert, les parties enfants et le
  message contenu ; `content()`, `text()`, `writeTo()` et `stream()`, qui décodent le base64 et le quoted-printable sur
  demande et par morceaux et convertissent les jeux de caractères en UTF-8, par mbstring ou, pour les jeux qu'il ne
  connaît pas, par iconv ; `disposition()`, `filename()` sans aucun dossier, `isAttachment()`, `textBody()`,
  `htmlBody()`, `attachments()`, `walk()`, `find()`, `fieldGroups()` pour les champs d'état de livraison, d'avis de
  disposition et de rapport de rétroaction, et `create()` pour les parties construites à partir de valeurs.
- `Headers` : les champs dépliés dans leur ordre, les noms comparés sans tenir compte de la casse, `decoded()` pour les
  mots encodés (RFC 2047), `parameterized()` et `mailboxes()`.
- `HeaderValue` : une valeur et ses paramètres, les sections et les jeux de caractères (RFC 2231) joints et décodés.
- `Mailbox` : une adresse telle qu'écrite, son nom d'affichage décodé et son domaine.
- `MimeReaderException`, `InvalidLimits` et `InvalidStream`.
- La documentation dans `doc/`, un fichier par sujet, indexée par le README.
- La cible de fuzzing du lecteur et les bancs d'essai de messages de forme ordinaire et hostile.
- `CONTRIBUTING.md`, `SECURITY.md` et `CODE_OF_CONDUCT.md`.
