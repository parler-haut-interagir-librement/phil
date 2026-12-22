<!-- phil-dev source-sha256=0a50d556803c17d1bb4e83a3bb06a641ee850ee177134b1b20bd2d5e6333283b -->
# Journal des modifications

[English](CHANGELOG.md)

Tous les changements notables de `phil/money-bundle` sont consignés dans ce fichier.

Les mises à jour suivent les principes de [Keep a CHANGELOG](https://keepachangelog.com/).

## Non publié

La prochaine version est la 0.2.3-alpha.

### Sécurité

- Refuse `twig/twig` avant la 3.32.1 quand il est installé : la version de sécurité de Twig du 2026-12-21 corrige les
  avis sur les versions antérieures, qui ne sont plus acceptées. Les avis corrigés : `CVE-2026-156287` (élevé),
  `CVE-2026-156288`, `CVE-2026-156285` et `CVE-2026-156286`.

## 0.2.2-alpha - 2026-12-16

### Modifié

- Exige `phil/money` 0.2, la version mineure publiée le 2026-12-15, et aucune plus ancienne.

### Sécurité

- Exige `symfony/form` et `symfony/validator` en 8.2.2 : les versions de sécurité de Symfony du 2026-12-16 corrigent les
  avis sur les versions antérieures, qui ne sont plus acceptées. Les avis corrigés : `symfony/form` `CVE-2026-151734` et
  `CVE-2026-149616` ; `symfony/validator` `CVE-2026-151738` (élevé).

## 0.2.1-alpha - 2026-12-02

### Modifié

- `symfony/translation` est exigé, et non plus suggéré : son `LocaleSwitcher`, dont `format_money` suit la locale quand
  on ne lui en donne aucune, est toujours là pour rendre sa locale à la page après une sous-requête. La locale par
  défaut de PHP ne sert plus qu'à une application qui désactive le traducteur.

### Corrigé

- `format_money` sans locale met en forme dans la locale courante du `LocaleSwitcher` de Symfony, et dans la locale par
  défaut de PHP seulement sans lui : une sous-requête dans une autre langue, qui laisse derrière elle la locale par
  défaut de PHP, ne change plus la langue du reste de la page. `symfony/translation-contracts` est exigé.

## 0.2.0-alpha - 2026-12-01

### Ajouté

- Une propriété de type `Currency` est associée à `phil_currency`, de sorte que son `#[ORM\Column]` ne nomme aucun type :
  le bundle ajoute sa classe au mappeur de champs typés partagé `phil.doctrine.typed_field_mapper`, chaîné après celui
  de l'application, une fois le type enregistré. Une colonne qui nomme son `type` le garde. Le `Money` intégré garde ses
  deux colonnes, dont l'association nomme les types.

## 0.1.3-alpha - 2026-11-27

### Modifié

- L'association ORM de `Money` est écrite en attributs Doctrine, sur `Infrastructure\Doctrine\MoneyEmbeddable`, au lieu
  de `config/doctrine/Money.orm.xml`, qui est retiré : `Infrastructure\Doctrine\MoneyMappingDriver` les lit pour
  `Money`, et une passe de compilation du bundle l'ajoute au gestionnaire d'entités par défaut quand l'ORM est configuré
  et que `doctrine_mapping` est activé (`PhilMoneyBundle::DOCTRINE_MAPPING`). Les colonnes ne changent pas. Plus rien
  n'est ajouté en tête de `doctrine.orm.mappings` ; une application qui déclarait l'association `PhilMoney` sur un autre
  gestionnaire d'entités y ajoute plutôt le pilote avec `DoctrineOrmMappingsPass`.
- Les prérequis de développement demandent la dernière mineure de chaque dépendance (`doctrine/orm` 3.8, `doctrine/dbal`
  4.6, `doctrine/doctrine-bundle` 3.4, `twig/twig` 3.31, …).
- Les prérequis de développement prennent `twig/twig` 3.31.1 ou plus récent, qui corrige les avis sur son bac à sable
  publiés le 2026-11-24.

## 0.1.2-alpha - 2026-11-20

Les montants suisses sont lus quelle que soit l'apostrophe qui les groupe.

### Corrigé

- `LocalizedDecimal::parse()` lit l'apostrophe typographique `’` comme l'apostrophe droite `'`, dans l'entrée et dans le
  séparateur de groupes de la locale : `1'234'567.5` et `1’234’567.5` sont tous deux lus en `de_CH`, que l'ICU du
  serveur groupe cette locale par l'une ou par l'autre.

## 0.1.1-alpha - 2026-11-17

Documentation seulement.

### Modifié

- `CONTRIBUTING.md` dit ce que fait le paquet et comment y travailler, sans la formulation de ses premières ébauches.

## 0.1.0-alpha - 2026-11-11

### Ajouté

- La configuration `phil_money` — `currencies`, `default_currency`, `doctrine_mapping` — vérifiée d'après les données
  des devises, et `AcceptedCurrencies`. Une liste `currencies` ouverte n'offre, par `AcceptedCurrencies::all()` et
  `MoneyType`, que les devises en usage (ayant cours légal dans au moins un pays aujourd'hui), calculées une fois, et
  accepte chaque devise connue.
- Le type de colonne Doctrine `phil_currency` et l'association de `Phil\Money\Money` comme objet intégrable de l'ORM.
- `MoneyType` : un montant lu et écrit dans la locale de la requête sans nombre à virgule flottante, et un choix de
  devise quand plus d'une est offerte ; un `MoneyType` fixé à une devise enregistre le montant soumis dans cette devise,
  même quand le formulaire a été rempli à partir d'un montant dans une autre. Son transformateur de modèle
  `MoneyTransformer` et `LocalizedDecimal`, dont `parse()` n'accepte les groupes que de la taille de ceux de la locale
  avant la virgule décimale : `12,50` en `en`, `12.50` en `de` et `1,2,3` sont refusés.
- Les contraintes `AcceptedCurrency` et `MoneyRange`, avec des messages en anglais et en français, et le message
  français d'un montant illisible. `MoneyRange` refuse une borne qui n'est pas un décimal à sa construction, et arrondit
  vers l'intérieur de la plage une borne plus fine que la devise du montant, pour qu'aucun montant soumis ne le fasse
  lancer d'exception.
- Le filtre Twig `format_money`, qui avec `LocalizedDecimal` construit un formateur ICU par locale et garde ceux de 64
  locales au plus, et les fonctions Twig `money_schema` et `price_schema` : le `MonetaryAmount` et le prix d'une `Offer`
  de schema.org pour le JSON-LD.
- La documentation dans `doc/`, un fichier par sujet, indexée par le README.
- `CONTRIBUTING.md`, `SECURITY.md` et `CODE_OF_CONDUCT.md`.
