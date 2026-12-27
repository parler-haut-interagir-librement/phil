<!-- phil-dev source-sha256=4e15d16db3cc8db960349424db207678f34e581c27f211793b8abd67dc264de6 -->
# Utilisation

## Comment une langue est trouvée

Les sources sont interrogées dans l'ordre de la configuration. Chacune donne les langues qui lui ont été demandées, la
préférée en premier, et la première à laquelle le site peut répondre l'emporte. Quand aucune source n'en a, la page est
dans la langue par défaut.

| Demandé | Servi | Répondu |
|---|---|---|
| `fr-BE` | `fr`, `en` | `fr` : la parente de `fr-BE` |
| `pt-AO` | `pt_PT`, `en` | `pt_PT` : CLDR en fait la parente du portugais d'Angola |
| `pt-BR` | `pt_PT`, `en` | rien, donc la langue demandée ensuite |
| `pt-BR` | `pt_PT` avec `accepts: [pt]` | `pt_PT` |
| `fr` | `fr_CA`, `en` | `fr_CA` : aucune région n'est demandée |
| `fr-FR` | `fr_CA`, `en` | rien : ajoutez `accepts: [fr]` à `fr_CA` |
| `zh-TW` | `zh` | rien : l'écriture diffère |

Symfony suit la réponse : `app.request.locale`, le traducteur et le `_locale` des adresses que génère le routeur. En PHP,
la requête garde le reste :

```php
use Phil\LocaleBundle\Infrastructure\Http\LocaleListener;

$resolved = LocaleListener::resolved($request);
$resolved->locale->value;       // 'fr', the language of the texts
$resolved->formatting->value;   // 'fr_CA', the locale of the dates and numbers
$resolved->source;              // 'choice', or 'default' when no source answered
```

Le compte n'est connu qu'une fois le pare-feu passé. D'ici là, une page a la langue que donnent les autres sources, qui
est aussi celle d'une erreur levée avant le pare-feu.

## Dates et nombres

`formats` énumère les langues dans lesquelles une langue peut écrire ses dates, ses nombres et ses prix. Le bundle prend
la première dont le visiteur a demandé la région, dans n'importe quelle langue : un navigateur réglé sur `en-CA` lit une
page en français avec les formats de `fr_CA`. Le navigateur n'est interrogé que si `accept_language` est parmi les
sources et qu'il y a plus d'un format.

Avec `set_php_locale`, cette langue devient celle par défaut de PHP, que lisent les filtres de twig/intl-extra et les
champs de nombres et de dates des formulaires de Symfony. Un code qui change de langue un moment, comme un courriel
envoyé dans une autre langue, remet celle des textes : donnez la langue vous-même là où cela compte.

```twig
{{ event.startsAt|format_datetime(locale: phil_formatting_locale()) }}
```

## Le sélecteur

```twig
<html lang="{{ phil_language_tag() }}">
```

`{{ phil_locale_switcher() }}` écrit une navigation avec toutes les langues, chacune écrite dans elle-même et marquée par
`lang`. Celle en cours n'est pas un lien. Une langue qui a sa propre adresse est un lien vers la même page, avec sa
requête. Quand toutes les langues partagent une adresse, c'est un bouton qui envoie le choix et revient à la page. Une
langue dans laquelle la page n'existe pas, parce que sa route en nomme une autre et n'a pas d'adresse dans celle-ci, est
omise.

Un lien n'enregistre rien : l'adresse dit la langue. `{{ phil_locale_switcher(remember: true) }}` envoie chaque choix,
pour qu'il soit gardé pour les pages dont l'adresse ne la dit pas.

Pour écrire le balisage vous-même, lisez `phil_locale_links()` : chaque lien a `locale`, `name`, `tag`, `url`, qui vaut
`null` quand la langue n'a pas d'adresse, et `isCurrent`.

Le nom de la navigation, lu par les lecteurs d'écran, est traduit en anglais et en français. Pour une autre langue,
ajoutez la clé `switcher.label` au domaine `phil_locale` de vos traductions.

## Caches

`Vary` nomme les en-têtes lus pour trouver la langue : `Cookie` pour un choix, `Cookie` et `Authorization` pour un compte,
`Accept-Language` pour le navigateur. Une page dont la route ou l'hôte dit la langue ne varie sur aucun, à moins que sa
langue ait plusieurs `formats` et que `accept_language` soit parmi les sources.

Quand aucune source avant `account` ne répond, le compte est interrogé : un pare-feu paresseux authentifie alors le
visiteur, et Symfony rend la page privée quand cela lit une session. Un visiteur sans session n'en ouvre pas.

## Ce qui est gardé d'un visiteur

Rien, tant qu'il n'emploie pas le sélecteur. Un choix envoyé écrit le témoin `phil_locale`, qui ne contient que la langue,
et, pour un compte, une ligne de `phil_locale_account` : l'identifiant du compte et la langue. Avec `phil/privacy-bundle`,
une demande d'accès donne cette langue et un effacement la supprime. La ligne est trouvée quand l'identifiant de la
demande est celui sous lequel le compte est gardé, celui de l'utilisateur Symfony par défaut : implémentez
`CurrentAccount` quand ils diffèrent, par exemple quand on se connecte avec une adresse courriel, qui resterait aussi dans
la table après un changement.

Le formulaire n'est accepté que du site lui-même, d'après les en-têtes `Sec-Fetch-Site` ou `Origin` qu'écrit le
navigateur, sans jeton CSRF, qui ouvrirait une session à chaque visiteur. La page où il revient est une page du site, ou
l'accueil.
