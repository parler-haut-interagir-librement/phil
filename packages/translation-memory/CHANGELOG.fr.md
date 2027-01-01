<!-- phil-dev source-sha256=8364032739d06a83dade20cddbb2132250236317d78e0bb4ab6b71ccfa1d37f9 -->
# Journal des modifications

[English](CHANGELOG.md)

Tous les changements notables de `phil/translation-memory` sont consignés dans ce fichier.

Les mises à jour suivent les principes de [Keep a CHANGELOG](https://keepachangelog.com/).

## Non publié

La prochaine version est la 0.4.0-alpha.

### Ajouté

- Le contrôle `amounts`, parmi ceux par défaut : un prix, sa devise ou un pourcentage qui diffère entre la source et la
  cible est signalé à la personne qui révise. La façon d'écrire les nombres de chaque langue n'est pas une différence.
  L'option `ignore-amounts` l'écarte, pour une conversion faite exprès.

## 0.3.0-alpha - 2026-12-29

### Ajouté

- `MemoryUnit::$context` nomme l'endroit pour lequel une traduction a été écrite. Donné à `TranslationMemory::lookup()`
  et à `learn()` en dernier argument, il place d'abord les correspondances exactes de cet endroit, que
  `MemoryMatch::$sameContext` signale. `TmxWriter` et `TmxReader` le gardent dans la propriété `x-context`.
- `MemoryUnit::$reliability` distingue une traduction révisée d'une traduction non révisée ou importée, et `Penalties`,
  le sixième argument de `TranslationMemory`, dit ce que chacune perd. `MemoryMatch::$penalty` contient ce qu'une
  correspondance a perdu.

### Modifié

- Une correspondance exacte peut obtenir moins de 1 : une traduction que `learn()` a gardée sans révision perd 0,05, et
  une traduction lue d'un fichier TMX 0,1. `Penalties::none()` les note toutes de la même façon, comme avant.
- `InMemoryStore` garde une unité pour chaque contexte d'une source, là où la plus récente remplaçait toutes les autres.
- `TmxReader::read()` donne à ses unités la fiabilité `imported`, ou celle de son deuxième argument.

### Corrigé

- Une proposition que personne n'avait acceptée devenait `translated`, donc publiable, quand sa source changeait puis
  revenait à son premier texte. Elle redevient `suggested`. `Segment::$proposed`, le dernier argument du constructeur,
  garde le fait qu'une cible périmée était seulement proposée. Le [guide de mise à niveau](UPGRADE.fr.md) dit ce qu'en
  fait une application qui enregistre ses segments.

## 0.2.0-alpha - 2026-12-26

Le [guide de mise à niveau](UPGRADE.fr.md) dit ce qu'une application en fait.

### Ajouté

- `XliffWriter` écrit l'empreinte de la cible avec laquelle chaque segment part, dans l'attribut `phil:target-sha256` de
  son unité, et `XliffReader` la relit : `XliffUnit::$targetFingerprint`, faite par `Fingerprint::exact()`.
- `MergeResult::$conflicts` liste les unités qu'une fusion laisse au choix d'une personne : un `Conflict` contient le
  segment gardé, la cible et l'état du fichier, et donne par `unit()` l'unité qui prend malgré tout la version du
  fichier.
- L'argument `held` de `XliffMerge::merge()` nomme les unités dont personne n'a décidé, jamais appliquées.

### Modifié

- Une clé répétée dans un fichier est un conflit quand sa seconde unité apporte un autre texte ; la dernière était
  appliquée.
- Une cible qui ne diffère de celle du segment que par l'écriture de ses caractères (`'` et `&apos;`) est le même
  texte : rapportée dans le même état, elle est ignorée comme `unchanged`.
- Accepte `phil/ujo` 0.4, la version mineure qu'ouvre sa branche principale, ainsi que 0.3.
- Les dépendances de développement nomment `phil/bench`, qui exécute les bancs d'essai.

### Corrigé

- Fusionner un ancien fichier XLIFF remettait sa cible par-dessus une correction faite depuis l'exportation, même
  révisée, et disait seulement qu'un segment était mis à jour. Le segment garde maintenant sa cible, et l'unité est un
  conflit. Un fichier sans empreintes (une exportation plus ancienne, du XLIFF 1.2) est un conflit partout où le segment
  a un autre texte.

### Sécurité

- Les données d'un code en ligne, écrites une seule fois dans un fichier XLIFF 2, étaient copiées par chaque code qui y
  renvoie : 300 Ko demandaient des centaines de mégaoctets. Les textes et les données qu'une lecture assemble font
  maintenant 32 Mio au plus (`XliffReader::MAX_TEXT_BYTES`), comptés avant d'être assemblés ; au-delà, `InvalidXliff`
  est lancée (audit P-56).
- Un `<tu>` de milliers de `<tuv>` relisait sa source pour chacun d'eux, et donnait plus d'unités que
  `TmxReader::MAX_UNITS`. Un `<tu>` contient au plus 500 `<tuv>` (`TmxReader::MAX_VARIANTS`), `MAX_UNITS` borne aussi les
  unités qu'un fichier donne, et la source est lue une seule fois (audit P-57).
- Les entrées d'un fichier TBX et les unités d'un fichier TMX étaient comptées une fois son arbre entier construit. Elles
  le sont maintenant avant, avec les nœuds XML du fichier : `XliffReader`, `TmxReader` et `TbxReader` gagnent `maxNodes`,
  4 000 000 par défaut. Exige `ext-xmlreader` (audit P-89).

## 0.1.4-alpha - 2026-12-22

### Modifié

- Exige `phil/ujo` 0.3, la version mineure publiée le 2026-12-18, et aucune plus ancienne.

## 0.1.3-alpha - 2026-12-16

### Modifié

- Exige `phil/text-diff` 0.3 et `phil/ujo` 0.2, les versions mineures publiées le 2026-12-15, et aucune plus ancienne.

## 0.1.2-alpha - 2026-12-08

### Modifié

- `RegularPlurals` forme ses pluriels avec les infléchisseurs anglais et français de `symfony/string`, désormais exigé,
  à la place de ses propres règles. Les termes anglais reçoivent les pluriels irréguliers que connaît l'infléchisseur —
  `mice`, `children`, `people` — et chaque pluriel qu'il donne pour un mot : `dwarf` donne `dwarfs` et `dwarves`,
  `person` donne `persons` et `people`. Les termes français reçoivent `travaux`, `vitraux` et les autres noms en `-ail`
  qui prennent `-aux`, `landaus` et `messieurs`. `quiz` donne `quizzes`, un mot en capitales dont le pluriel ne le
  termine pas, comme `CITY`, est mis au pluriel en capitales, `CITIES`, et le s long `ſ` n'est plus lu comme un `s`. Le
  pluriel en `-ves` que l'infléchisseur offre pour chaque mot en `-f` n'est gardé que pour les noms qui le prennent —
  `beliefs` et non `believes` —, et les pluriels qu'il donne mal sont écrits dans la classe : `humans`, `shamans`,
  `talismans` et d'autres mots en `-man`, `viruses`, `bonuses` et d'autres mots en `-us`, `mongooses`, `régals` ; un
  mot qu'il ne connaît pas et qui se termine par `s`, `x`, `z`, `ch` ou `sh` prend `-es`.
- Exige `phil/text-diff` 0.2.0-alpha, publiée en même temps que cette version ; les versions antérieures ne sont plus
  acceptées.

## 0.1.1-alpha - 2026-12-02

### Ajouté

- `Plurals::accepted()` : les catégories de pluriel qu'une langue accepte pour les nombres entiers, celles dont elle a
  besoin et celles que seuls les grands nombres prennent, comme `many` pour un million en français.

### Modifié

- Exige `ext-intl`, dont les règles de pluriel donnent les catégories de `Plurals`.

### Corrigé

- `Plurals` sonde les règles de pluriel d'ICU avec des nombres entiers, pour l'étiquette de langue complète, au lieu
  d'une table de langues : le letton, le roumain, le slovène, le maltais et toute autre langue que connaît ICU reçoivent
  les catégories dont ils ont besoin au lieu du seul `other`, et `many` pour un million en français, en espagnol, en
  italien, en portugais et en catalan est accepté sans être exigé.

## 0.1.0-alpha - 2026-11-12

### Ajouté

- `LanguageTag` : les étiquettes BCP 47 lues et écrites dans leur casse canonique, lues à partir d'une langue comme
  `fr_CA`, et leur parent, sans la dernière sous-étiquette.
- `Text` : les mots du HTML en ligne — balises omises, références de caractères décodées, espaces normalisées.
- `Fingerprint` : le SHA-256 d'une source dont les espaces sont normalisées, relu depuis le stockage.
- `Segment` et `SegmentState` : une clé, une source, son empreinte, un état de `untranslated` à `reviewed`, une cible et
  la source pour laquelle elle a été écrite ; `translate()`, `suggest()`, `review()`, `confirm()`, `clear()`,
  `withKey()`, et `withSource()`, qui rend une cible périmée quand sa source change et de nouveau traduite quand la
  source revient.
- `SourceChange` : ce qui a changé dans la source d'un segment périmé, en HTML échappé de `phil/text-diff`.
- `SentenceSplitter` : les phrases coupées à `.`, `!`, `?`, `…` et aux fins CJC, avec les guillemets, les crochets et
  les balises fermants, les abréviations et les initiales connues, les balises jamais coupées, le texte rendu en entier.
- `UjoSegmenter`, `Granularity` et `TranslatableFields` : les documents UJO coupés par champ de texte ou par phrase,
  blocs imbriqués compris, sous des clés faites de l'identifiant du bloc et du chemin du champ ; les segments traduits
  remis en place, les espaces autour de chaque phrase conservées, seulement sur la source même à partir de laquelle ils
  ont été faits.
- `SegmentSync` et `SyncResult` : les segments stockés mis à jour selon un nouveau découpage de leur source — gardés,
  déplacés avec leur traduction, périmés, ajoutés, retirés.
- `Variants` : les variantes régionales qui héritent de leur langue parente, `fr-CA` et `en-CA` par défaut, leur chaîne,
  et les segments d'une variante avec les cibles utilisables de son parent là où elle n'en a aucune.
- `Memory\TranslationMemory`, `MemoryStore`, `InMemoryStore`, `MemoryUnit`, `MemoryMatch` et `MatchKind` : les
  correspondances exactes par empreinte, les correspondances approximatives dans une fenêtre de longueurs, triées par
  trigrammes et notées selon leur distance de Levenshtein, une par cible, la meilleure d'abord, les unités du parent
  d'une variante après les siennes ; les segments appris quand ils sont traduits ou révisés.
- `Memory\Similarity` : la distance de Levenshtein entre points de code, bornée, comptée par le `levenshtein()` de PHP
  sur un octet par caractère quand les deux textes contiennent au plus 256 caractères différents et dans une bande du
  tableau sinon, son score de 0 à 1, les trigrammes de caractères et leur coefficient de Dice.
- `Glossary\Glossary`, `Term`, `TermHit`, `TermIssue` et `TermIssueKind` : les termes trouvés comme mots entiers, le plus
  long de deux termes qui se chevauchent l'emportant, leurs formes fléchies comprises ; les cibles vérifiées pour le
  nombre de traductions permises ou conservées et leurs formes, et pour les traductions refusées hors d'une traduction
  permise.
- `Glossary\Contract\Inflector` et `RegularPlurals` : les formes que donne un infléchisseur ajoutées à chaque terme d'un
  glossaire ; les pluriels réguliers de l'anglais et du français.
- `Check\Contract\Check`, `Checker`, `Checked`, `CheckIssue` et `Flags` : des contrôles de qualité des segments traduits
  exécutés tour à tour, chacun écarté sur un segment par son drapeau `ignore-<check>` ; `Punctuation`, `Spaces`,
  `Tags`, `Plurals` — les pluriels ICU et les catégories CLDR des nombres entiers — et `SameAsSource`.
- `Check\Contract\TextWidth`, `AdvanceWidths`, `MaxSize` et `Glyphs` : la largeur rendue de chaque ligne d'une cible en
  pixels d'après les avances d'une police, vérifiée contre le drapeau `max-size` du segment ou une limite ; les
  caractères que la table de caractères d'une police `phil/fonts` ne couvre pas.
- `Xliff\XliffWriter` : XLIFF 2.1, une unité par segment nommée d'après sa clé, les balises comme codes `<ph>` avec leur
  HTML dans `<originalData>`, les états et les sous-états `phil:`, la source antérieure d'un segment périmé dans une
  note.
- `Xliff\XliffReader` : XLIFF 2.0, 2.1, 2.2 et 1.2 lus dans `XliffFile` et `XliffUnit`, les codes en ligne retransformés
  en leur HTML, les états associés, les déclarations de type de document refusées.
- `Xliff\XliffMerge`, `MergeResult`, `Skipped` et `SkipReason` : un fichier importé fusionné dans les segments, ses
  langues vérifiées, les unités d'une source modifiée ou sans cible sautées, les balises que la source ne contient pas
  omises.
- `Tmx\TmxWriter` et `TmxReader` : les unités de traduction écrites en TMX 1.4b, les balises comme `<bpt>`, `<ept>` et
  `<ph>`, et relues depuis le TMX, les déclarations de type de document refusées, 100 000 unités au plus.
- `Tbx\TbxWriter` et `TbxReader` : un glossaire écrit en TBX-Basic de l'ISO 30042:2019, et les termes d'une paire de
  langues lus depuis du TBX de 2019 ou de 2008, les statuts associés, une variante lue dans la section de son parent,
  les déclarations de type de document refusées, 100 000 entrées au plus.
- `TranslationMemoryException`, implémentée par `InvalidLanguage`, `InvalidSegment`, `InvalidTerm`, `InvalidXliff`,
  `InvalidTmx`, `InvalidTbx` et `InvalidConfiguration`.
- La documentation dans `doc/`, un fichier par sujet, indexée par le README.
- `CONTRIBUTING.md`, `SECURITY.md` et `CODE_OF_CONDUCT.md`.
