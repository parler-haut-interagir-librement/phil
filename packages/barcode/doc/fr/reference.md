<!-- phil-dev source-sha256=14862bf121aad028393c06eed32fa309512b64433af1b725205918a8787d1d04 -->
# Référence

Chaque type public du paquet, avec son rôle.

| Type | Rôle |
|---|---|
| `Barcode` | Un code prêt à dessiner, construit par `of()` pour une symbologie et ses données : modules, barres de garde, légende placée en modules ; `text()` et `description()`. |
| `Symbology` | Les symbologies — EAN-13, EAN-8, UPC-A, UPC-E, ISBN-10, ISBN-13, Code 128, GS1-128 — avec leurs zones de silence, leur largeur de module minimale et leur hauteur de barre minimale. |
| `TextSpan` | Un morceau de légende : son texte, son centre en modules, au-dessus ou au-dessous des barres. |
| `CheckDigit` | Le chiffre de contrôle GS1 d'une clé, et le caractère de contrôle d'un ISBN-10. |
| `Gtin` | Un GTIN de 8, 12, 13 ou 14 chiffres, normalisé à quatorze, le texte lu conservé ; ses autres formes ; circulation restreinte. |
| `UpcE` | Un UPC-E développé en son UPC-A, un UPC-A comprimé en son UPC-E, le chiffre de contrôle de sept chiffres. |
| `Isbn` | Un ISBN-10 ou ISBN-13 tel que saisi, son ISBN-13 et son ISBN-10, son GTIN, et si le caractère de contrôle a changé. |
| `Gs1\ApplicationIdentifier` | Un identifiant d'application et le format de sa valeur : longueur, caractères, chiffre de contrôle, date, décimales. |
| `Gs1\ApplicationIdentifiers` | La table des identifiants connus : `find()`, `at()`, `all()`. |
| `Gs1\ValueFormat` | Ce que contient une valeur : des chiffres, des caractères GS1, une date, une date et une heure. |
| `Gs1\Element` | Un identifiant et sa valeur vérifiée ; sa légende, sa valeur décimale, sa devise. |
| `Gs1\ElementString` | Les éléments d'un code, lus depuis une légende ou des données avec FNC1 et écrits vers elles ; `legendMatches()` ; `suspectedLostSeparators()`. |
| `Gs1\DigitalLink` | Un lien numérique GS1 lu depuis une adresse Web : son URL, ses éléments, son GTIN. |
| `VariableMeasure\Layout` | L'endroit où un magasin écrit une valeur dans ses propres codes : préfixes, masque, genre, décimales. |
| `VariableMeasure\MeasureKind` | Prix, poids, quantité ou rabais. |
| `VariableMeasure\VariableMeasure` | Ce que dit un code de magasin : l'article, le code pour le retrouver, la valeur en entiers. |
| `VariableMeasure\VariableMeasureReader` | Lit les codes de magasin selon leurs dispositions, et les écrit pour les étiquettes. |
| `VariableMeasure\PriceCheckDigit` | Le chiffre de contrôle GS1 d'un prix ou d'un poids de quatre ou cinq chiffres. |
| `Render\RenderOptions` | Largeur du module, hauteur des barres, zones de silence, légende et couleurs, en millimètres ; les tailles qu'elles donnent à un code. |
| `Render\SvgRenderer` | Un code en SVG dimensionné en millimètres, accessible et échappé. |
| `Render\PngRenderer` | Un code en PNG par GD, à une résolution en points par pouce. |
| `Render\LabelFit` | La vérification d'un code contre une étiquette avant l'impression, et la taille qu'il occupe. |
| `Render\FitProblem` | Pourquoi un code risque de ne pas se lire une fois imprimé. |
| `Scanner\ScannerInput` | Lit ce qu'un lecteur à main a tapé : préfixe, suffixe, substitut du séparateur de groupe, symbologie. |
| `Scanner\Scan` | Ce qu'un lecteur a lu : texte, code, symbologie, identifiant AIM, GTIN, ISBN, éléments GS1. |
| `Exception\BarcodeException` | L'interface de toutes les exceptions du paquet. |
| `Exception\InvalidBarcode` | Un code qui ne peut être lu ni dessiné ; son message cite l'entrée, coupée et échappée. |
| `Exception\InvalidOption` | Une option hors de sa plage. |
