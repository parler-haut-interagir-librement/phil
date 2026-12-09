<!-- phil-dev source-sha256=04a52928881d71f9d5e66df4fb0d34ebb1b74de478daac50d3125298d67902a6 -->
# Référence

Chaque type public du paquet, avec son rôle.

| Type | Rôle |
|---|---|
| `Watermarker` | Appose une marque sur chaque page d'un PDF par une mise à jour incrémentale ; sa taille, sa marge et son gris se règlent à la construction. `check()` refuse ce que `stamp()` refuserait, pour un PDF vérifié à son téléversement. |
| `Mark` | Le texte apposé, vérifié : `of()` et `forBuyer()`, `latin()` pour la page et `utf16()` pour les informations du document. |
| `Edge` | `Bottom` ou `Top` : le bord de la page que suit la ligne. |
| `Exception\UnreadablePdf` | Les octets ne sont pas un PDF, sont abîmés ou chiffrés — par la remorque de l'une de leurs mises à jour —, ou n'ont pas de page ; une `RuntimeException`. |
| `Exception\InvalidMark` | Une marque vide, trop longue, pas en UTF-8 ou avec un caractère de contrôle ; une `InvalidArgumentException`. |

Une taille, une marge ou un gris hors de ses bornes lève l'`InvalidArgumentException` standard depuis le constructeur de
`Watermarker`.

L'espace de noms `Phil\PdfWatermark\Pdf` est interne : `Parser`, `Filters`, `Document` et `Writer` lisent et écrivent le
PDF, et `Name`, `Reference`, `Dictionary`, `Stream` et `Page` sont ses valeurs.
