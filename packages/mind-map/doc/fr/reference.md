<!-- phil-dev source-sha256=acec17253a1a145cb659857a1d62d35edebbf07d76c13ce04c5233956e402d4e -->
# Référence

Chaque type public du paquet, avec son rôle.

| Type | Rôle |
|---|---|
| `MindMap` | Un arbre valide de sujets sous une racine ; trouver les sujets, leurs parents et leurs profondeurs, les identifiants sous un sujet, un identifiant neuf, et les changements par identifiant. |
| `Topic` | Une ligne de texte brut avec son identifiant, ses enfants et s'il est replié ; les règles des identifiants et des textes. |
| `Format\MindMapJson` | La forme rangée d'une carte, en JSON ou en tableau. |
| `Format\Opml` | Lit et écrit les plans OPML 2.0, les replis dans l'`expansionState`. |
| `Format\MarkdownOutline` | Lit et écrit les plans Markdown comme Markmap, les replis dans un commentaire ; échappe un texte pour Markdown. |
| `Format\Freeplane` | Lit et écrit les fichiers `.mm` de Freeplane et de FreeMind, avec leurs identifiants et leurs replis. |
| `Format\UjoOutline` | Fait d'une carte un document UJO d'un bloc de liste, et en relit un. |
| `Format\CanvasExport` | Met une carte en page comme un JSON Canvas. |
| `Html\OutlineHtml` | Écrit une carte en liste imbriquée accessible qui se replie dans des `<details>`. |
| `Exception\MindMapException` | Toute exception que lance la bibliothèque. |
| `Exception\InvalidMindMap` | Une carte ou un fichier qui enfreint une règle, avec l'endroit et la raison. |
| `Exception\UnknownTopic` | Un changement qui nomme un sujet absent de la carte, avec son identifiant. |
