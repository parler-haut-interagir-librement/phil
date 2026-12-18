<!-- phil-dev source-sha256=27362fd3dd05dc523c612c9ad8660c2a3144b8a2ebdd35f6dc6d4356fe154498 -->
# Référence

| Type | Nature | Rôle |
|---|---|---|
| `PhilUrlBundle` | `final class`, `AbstractBundle` | Alias `phil_url` ; le type de formulaire, le validateur, l'extension Twig, le type de colonne |
| `Application\AcceptedUrlTypes` | `final class` | Les genres acceptés en ensembles d'enums |
| `Infrastructure\Form\TypedUrlType` | type de formulaire | Un seul champ, son genre détecté |
| `Infrastructure\Form\TypedUrlTransformer` | transformateur de données | Entre un `TypedUrl` et le texte du champ |
| `Infrastructure\Validator\UrlOfType`, `UrlOfTypeValidator` | contrainte et validateur | Une adresse d'un genre accepté |
| `Infrastructure\Doctrine\UrlColumnType` | type DBAL `phil_url` | Un `Url` dans un `VARCHAR(2048)` |
| `Infrastructure\Twig\UrlExtension` | extension Twig | `url_display`, `url_type()`, `url_type_label` |
| `Application\Link\Link` | `final readonly class` | Un lien : son genre, sa valeur, son `href` et les attributs de sa balise |
| `Application\Link\LinkKind` | interface, port | Un genre de lien qu'offre `LinkType`, ceux de l'application compris |
| `Application\Link\LinkKinds` | `final readonly class` | Les genres offerts, par nom ; `link()` |
| `Application\Link\WebLink`, `EmailLink`, `PhoneLink` | `LinkKind` | `url`, `email`, `phone` et `sms` |
| `Application\LocaleOrigins` | `final readonly class` | L'origine de chaque langue ; `canonical()`, `origin()` |
| `Infrastructure\Form\LinkType`, `LinkTransformer` | type de formulaire et transformateur de données | Un lien réglé par un rédacteur |
| `Infrastructure\Twig\LinkExtension` | extension Twig | `link_tag()`, `canonical_url()`, `campaign_url` |
