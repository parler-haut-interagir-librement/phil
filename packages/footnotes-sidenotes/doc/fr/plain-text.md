<!-- phil-dev source-sha256=120812b1f3cc368aae98ad44bb41b4242352ce2dfd92d09083959e46c198c2c0 -->
# Texte brut

`Text\NotesPlainText` donne un document avec ses notes sous forme de texte, pour un index de recherche ou une
vérification d'accessibilité.

```php
use Phil\FootnotesSidenotes\Text\NotesPlainText;

echo new NotesPlainText()->convert($document, $notes);
```

```text
Text with a note[1] and another[2].

[1] The first note.
[2] The second.
```

Chaque renvoi est écrit `[label]` ; un renvoi sans note est omis. Les notes figurent une seule fois, après le dernier
bloc, une par ligne, chacune sur une seule ligne. Le `PlainText` de `phil/ujo` dessine les blocs : sans cette classe, un
numéro conservé dans un renvoi se colle au mot qui le précède et chaque note se trouve à l'endroit de son bloc.

Il n'y a qu'une liste : avec une numérotation qui recommence à chaque chapitre ou à chaque marque de page, deux notes
seraient `[1]`. Pour le texte, résolvez le document avec `$resolver->withRestart(Restart::Document)`.

Un `PlainText` passé au constructeur conserve les conversions de l'appelant.
