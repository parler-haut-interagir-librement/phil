# Reference

| Type | Kind | Role |
|---|---|---|
| `PhilUrlBundle` | `final class`, `AbstractBundle` | Alias `phil_url`; the form type, the validator, the Twig extension, the column type |
| `Application\AcceptedUrlTypes` | `final class` | The accepted kinds as enum sets |
| `Infrastructure\Form\TypedUrlType` | form type | One field, its kind detected |
| `Infrastructure\Form\TypedUrlTransformer` | data transformer | Between a `TypedUrl` and the field's text |
| `Infrastructure\Validator\UrlOfType`, `UrlOfTypeValidator` | constraint and validator | An address of an accepted kind |
| `Infrastructure\Doctrine\UrlColumnType` | DBAL type `phil_url` | A `Url` in a `VARCHAR(2048)` |
| `Infrastructure\Twig\UrlExtension` | Twig extension | `url_display`, `url_type()`, `url_type_label` |
| `Application\Link\Link` | `final readonly class` | A link: its kind, value, `href` and the attributes of its tag |
| `Application\Link\LinkKind` | interface, port | A kind of link `LinkType` offers, the application's included |
| `Application\Link\LinkKinds` | `final readonly class` | The kinds offered, by name; `link()` |
| `Application\Link\WebLink`, `EmailLink`, `PhoneLink` | `LinkKind` | `url`, `email`, `phone` and `sms` |
| `Application\LocaleOrigins` | `final readonly class` | The origin of each language; `canonical()`, `origin()` |
| `Infrastructure\Form\LinkType`, `LinkTransformer` | form type and data transformer | A link set by an editor |
| `Infrastructure\Twig\LinkExtension` | Twig extension | `link_tag()`, `canonical_url()`, `campaign_url` |
