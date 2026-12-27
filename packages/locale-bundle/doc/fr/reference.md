<!-- phil-dev source-sha256=49aeb41104a588cbd2323e22beafb115955e8602433c2f2fa1685ae4d36a4980 -->
# Référence

Chaque type public du paquet, avec son rôle. L'espace de noms est `Phil\LocaleBundle`.

## Application

| Type | Rôle |
|---|---|
| `PhilLocaleBundle` | Le bundle : sa configuration `phil_locale` et ses services. |
| `Application\SiteLocales` | Les langues servies par le site, et la plus proche d'une étiquette de langue. |
| `Application\ServedLocale` | L'une d'elles : ses formats, son hôte, son nom. |
| `Application\LanguageRange` | Une étiquette de langue, son écriture probable et ses parentes dans CLDR. |
| `Application\LocaleResolver` | Interroge les sources dans l'ordre. |
| `Application\ResolvedLocale` | La réponse : langue, formats, source, en-têtes lus. |
| `Application\LocaleFormats` | Choisit la langue des dates et des nombres selon la région. |
| `Application\LocaleLinks` | Les adresses d'une page dans chaque langue. |
| `Application\LocaleLink` | L'une d'elles, pour un sélecteur. |
| `Application\AccountPreference` | La langue gardée par le compte de la requête. |
| `Application\ReturnAddress` | Garde dans le site la page où revient un formulaire. |
| `Application\Contract\LocaleSource` | Le port d'une source. |
| `Application\Contract\LocalizedRouteParameters` | Le port qui traduit les paramètres d'une adresse. |
| `Application\Contract\CurrentAccount` | Le port qui nomme le compte de la requête. |

## Domain

| Type | Rôle |
|---|---|
| `Domain\Model\AccountLocale` | La langue d'un compte, dans `phil_locale_account`. |
| `Domain\Repository\AccountLocaleRepository` | Le port qui la garde. |
| `Domain\Event\LocaleChosen` | Un visiteur a choisi une langue. |

## Infrastructure

| Type | Rôle |
|---|---|
| `Infrastructure\Source\RouteSource` | La source `route`. |
| `Infrastructure\Source\HostSource` | La source `host`. |
| `Infrastructure\Source\UiLocalesSource` | La source `ui_locales`. |
| `Infrastructure\Source\ChoiceSource` | La source `choice`. |
| `Infrastructure\Source\AccountSource` | La source `account`. |
| `Infrastructure\Source\AcceptLanguageSource` | La source `accept_language`. |
| `Infrastructure\Http\LocaleListener` | Donne sa langue à chaque requête, et `Vary` à sa réponse. |
| `Infrastructure\Http\ChooseLocaleController` | La route `phil_locale_choose`. |
| `Infrastructure\Http\ChoiceCookie` | Le témoin d'un choix. |
| `Infrastructure\Http\SameOriginGuard` | Refuse un choix envoyé d'un autre site. |
| `Infrastructure\Doctrine\DoctrineAccountLocaleRepository` | Les langues des comptes avec Doctrine. |
| `Infrastructure\Doctrine\BinaryKeysListener` | Compare les identifiants octet par octet sur MySQL et MariaDB. |
| `Infrastructure\Security\TokenCurrentAccount` | Le compte de l'utilisateur Symfony connecté. |
| `Infrastructure\Privacy\LocalePrivacy` | Le module `locale` de `phil/privacy-bundle`. |
| `Infrastructure\Twig\LocaleExtension` | Les fonctions Twig ci-dessous. |
| `Infrastructure\DependencyInjection\EnabledLocalesPass` | Compare les langues à `framework.enabled_locales`. |

## Fonctions Twig

| Fonction | Donne |
|---|---|
| `phil_language_tag()` | L'étiquette de la langue de la page, `fr-CA`, pour `lang`. |
| `phil_formatting_locale()` | La langue des dates et des nombres, `fr_CA`. |
| `phil_locale_links()` | La page dans chaque langue, une liste de `LocaleLink`. |
| `phil_locale_switcher(remember = false)` | Le sélecteur ; rien quand la page n'a qu'une langue. |
