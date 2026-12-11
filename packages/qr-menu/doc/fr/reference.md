<!-- phil-dev source-sha256=4d91303bce1ac8b7025d074dd38b306b0b11e189cff37e80690204513b27140f -->
# Référence

Chaque type public du paquet, avec son rôle.

| Type | Rôle |
|---|---|
| `Menu` | Un menu valide dans une langue et une devise ; trouver les articles, changer leur disponibilité, et le menu que lisent les clients. |
| `MenuSection` | Un titre du menu, sa description et ses articles. |
| `MenuItem` | Un article : nom, prix, description, allergènes, régimes, disponibilité et variantes ; s'il est affiché ou épuisé. |
| `Variant` | Une façon de commander un article, à son propre prix et sa propre disponibilité. |
| `Allergen` | Les quatorze allergènes qu'un menu déclare, dans l'ordre du règlement (UE) 1169/2011. |
| `Diet` | Un régime qui convient à un article, avec son `RestrictedDiet` de schema.org. |
| `Availability` | Disponible, épuisé ou masqué. |
| `Wording` | Les mots écrits autour des textes du menu, en anglais, en français ou ceux de l'application. |
| `Spot` | Une table ou un comptoir sous un jeton aléatoire ; l'adresse de son menu. |
| `MenuQr` | Le code d'une adresse en SVG, et la carte imprimée d'un emplacement. |
| `Format\MenuJson` | La forme rangée d'un menu, en JSON ou en tableau. |
| `Html\MenuHtml` | Écrit le menu en page accessible. |
| `JsonLd\MenuJsonLd` | Écrit le menu en `Menu` schema.org, en tableau ou en JSON pour un élément de script. |
| `Exception\QrMenuException` | Chaque exception que lance la bibliothèque. |
| `Exception\InvalidMenu` | Un menu, un emplacement ou un menu rangé qui enfreint une règle, avec la place et la raison. |
| `Exception\UnknownItem` | Un changement qui nomme un article ou une variante absente du menu, avec son identifiant. |
