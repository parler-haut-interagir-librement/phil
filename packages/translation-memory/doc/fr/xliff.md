<!-- phil-dev source-sha256=216c9b183b0655bd52ca687dfc7e3784a1170758759d8ed07cc3e5a9f38f497b -->
# XLIFF

Les segments partent vers un outil de traduction dans un fichier XLIFF et en reviennent.

## Exportation : XLIFF 2.1

```php
$file = XliffFile::fromSegments('page:42', LanguageTag::of('en'), LanguageTag::of('fr'), $segments);
$xml = new XliffWriter()->write($file);
```

```xml
<xliff xmlns="urn:oasis:names:tc:xliff:document:2.0" xmlns:phil="https://ph-il.ca/ns/translation-memory" version="2.1" srcLang="en" trgLang="fr">
  <file id="f1" original="page:42">
    <unit id="u1" name="b1/text" phil:target-sha256="fa72d1f5e2ba18e1527a9405f76310b31a244285204951d3f7c4d139ab96c0f4">
      <originalData><data id="d1">&lt;b&gt;</data><data id="d2">&lt;/b&gt;</data></originalData>
      <segment state="translated">
        <source>A <ph id="1" dataRef="d1"/>bold<ph id="2" dataRef="d2"/> word</source>
        <target>Un mot <ph id="1" dataRef="d1"/>gras<ph id="2" dataRef="d2"/></target>
      </segment>
    </unit>
  </file>
</xliff>
```

(Le rédacteur ne met aucune espace entre les éléments ; elles sont ajoutées ici pour la lecture.)

- Une unité par segment, identifiée `u1`, `u2`… (les identifiants XLIFF sont des jetons, les clés n'en sont pas) et
  nommée d'après la clé.
- Les balises deviennent des codes `<ph>` dont le HTML se trouve dans le `<originalData>` de l'unité : un outil de
  traduction les affiche comme des codes à placer. Une balise de la cible que la source contient prend le même code.
- Le texte est écrit comme du texte : `&amp;` dans la source est `&` dans le fichier, échappé par le XML.
- `phil:target-sha256` est l'empreinte de la cible qu'avait le segment, `Fingerprint::exact()` ; celle du texte vide
  quand il n'en avait pas. Un traducteur ne la voit pas, et la fusion la lit pour savoir si le segment
  [a changé depuis](#conflits).

| Segment | `state` | `subState` |
|---|---|---|
| non traduit | `initial` | — |
| proposé | `initial` | `phil:suggested` |
| traduit | `translated` | — |
| révisé | `reviewed` | — |
| périmé | `initial` | `phil:stale`, et la source antérieure dans `<note category="phil:previous-source">` |

## Importation : XLIFF 2.x et 1.2

```php
$file = new XliffReader()->read($xml);
$result = XliffMerge::merge($segments, $file, LanguageTag::of('en'), LanguageTag::of('fr'));
```

`XliffReader` lit le XLIFF 2.0, 2.1 et 2.2 (espace de noms `urn:oasis:names:tc:xliff:document:2.0`) et le XLIFF 1.2
(espace de noms `urn:oasis:names:tc:xliff:document:1.2`). Un fichier qui déclare un type de document est refusé avant
d'être analysé ; rien n'est récupéré sur le réseau. Deux bornes tiennent quel que soit le fichier :

- ses nœuds XML (éléments, attributs et textes, les blancs compris) sont comptés avant que son arbre soit construit,
  4 000 000 au plus par défaut : `new XliffReader(maxNodes: 1_000_000)` tient un téléversement à moins ;
- ses textes et les données de leurs codes en ligne font 32 Mio au plus (`XliffReader::MAX_TEXT_BYTES`), ces données
  comptées chaque fois qu'un code y renvoie par `dataRef` : écrites une fois, des milliers de codes peuvent les demander.

Au-delà de l'une ou l'autre, `InvalidXliff` est lancée.

| | XLIFF 2.x | XLIFF 1.2 |
|---|---|---|
| Clé | `name`, sinon `id` de l'unité | `resname`, sinon `id` du `trans-unit` |
| Langues | `srcLang`, `trgLang` de la racine | `source-language`, `target-language` du premier `<file>` |
| Codes reconvertis en HTML | `<ph>`, `<sc>`, `<ec>` par `dataRef` ; `<pc>` par `dataRefStart` et `dataRefEnd` ; `<cp>` comme son caractère | Le code natif à l'intérieur de `<ph>`, `<bpt>`, `<ept>`, `<it>` |
| Codes réduits à leurs mots | `<mrk>`, `<pc>` sans données | `<g>`, `<mrk>` |
| Plusieurs segments | Joints, avec les `<ignorable>` entre eux ; l'état le moins avancé | — |

| État dans le fichier | Segment |
|---|---|
| pas de cible, ou une cible sans mots | non traduit |
| 2.x `initial` ; 1.2 `new`, `needs-*` ou un état personnalisé | proposé |
| 2.x `translated` ; 1.2 `translated` ou aucun état | traduit |
| 2.x `reviewed` ou `final` ; 1.2 `final`, `signed-off` ou `approved="yes"` | révisé |

## Fusionner

`XliffMerge::merge()` compare les langues données à celles du fichier, puis applique chaque unité au segment de sa
clé :

| Ignorée comme | Quand |
|---|---|
| `unknown-key` | Aucun segment n'a la clé |
| `source-changed` | La source du segment n'a plus les mots à partir desquels le fichier a été fait |
| `no-target` | L'unité n'a pas de cible avec des mots |
| `unchanged` | La cible et l'état sont ceux du segment, ou la même cible seulement proposée |

Une unité dont le segment a changé depuis l'exportation est un [conflit](#conflits). Les autres unités sont appliquées comme proposées, traduites ou révisées, selon ce que dit le fichier. Les balises que
la source ne contient pas sont retirées de la cible, leurs mots conservés : un fichier ne peut pas apporter un
balisage que le document n'a jamais eu. Le `MergeResult` contient chaque segment dans son ordre, les clés
appliquées, les unités ignorées et les conflits.

### Conflits

Pendant qu'un fichier est chez un traducteur, quelqu'un peut corriger une cible sur le site. Le segment garde alors
cette cible, et l'unité est un `Conflict` : ni appliquée ni ignorée, elle attend le choix d'une personne.

| Empreinte dans le fichier | Cible du segment | Résultat |
|---|---|---|
| celle de la cible du segment | quelconque | appliquée |
| une autre | le même texte que le fichier | appliquée : seul l'état change |
| une autre | un autre texte, ou plus aucun | conflit |
| aucune | aucune | appliquée |
| aucune | le même texte que le fichier | appliquée : seul l'état change |
| aucune | un autre texte, quel que soit son état | conflit |

Un fichier n'a pas d'empreinte quand il est en XLIFF 1.2, vient d'une exportation d'avant la 0.2, ou est passé par un
outil qui retire les attributs qu'il ne connaît pas. Une empreinte abîmée compte comme absente.

Les textes sont comparés au caractère près, une fois leurs références décodées : `l&rsquo;eau` et `l’eau` sont le même,
une espace insécable et une espace ne le sont pas. Une cible que la mémoire a proposée après l'exportation compte comme
un changement, la bibliothèque ne sachant pas qui l'a écrite. Une clé répétée dans le fichier est un conflit avec sa
première unité quand les textes diffèrent.

```php
foreach ($result->conflicts as $conflict) {
    $conflict->segment->target;   // the version kept
    $conflict->target;            // the version of the file, its state in $conflict->state
}

// A person takes the version of the file: applied, unless the segment changed once more since it was shown.
$result = XliffMerge::merge($segments, new XliffFile($english, $french, 'page:42', [$conflict->unit()]));
```

`held` liste les positions, dans le fichier, des unités dont personne n'a décidé : `merge()` les ignore pour les raisons
habituelles, et les rend sinon comme conflits, jamais appliquées.
