<!-- phil-dev source-sha256=25a569b3e1873f40c7291f7acd84cac077f34747ba27a185c47674a10897cf04 -->
# Référence

## Domaine

| Classe | Rôle |
|---|---|
| `Domain\Setting\SettingDefinition` | Un réglage : clé, type, valeur par défaut, règles, portée, section, libellés, ordre ; vérifie, encode et décode une valeur |
| `Domain\Setting\SectionDefinition` | Une section : clé, libellés, ordre |
| `Domain\Setting\SettingType` | `boolean`, `integer`, `text`, `choice`, `choices` |
| `Domain\Setting\Scope` | `user`, `site` |
| `Domain\Setting\Keys` | Les formes des clés, des choix et des attributs |
| `Domain\Setting\Ordering` | L'ordre des déclarations, `before` et `after` |
| `Domain\ValueObject\Subject` | Un utilisateur, par identifiant, ou le site |
| `Domain\Contract\SettingRepository` | L'endroit où les valeurs sont conservées |
| `Domain\Contract\SettingMigration`, `SettingMigrationStore` | Une migration des valeurs conservées, et ce qu'elle lit et écrit |
| `Domain\Migration\Step`, `StepKind`, `StoredValue` | Les étapes d'une migration — renommer, convertir, valeur par défaut changée, retirer — et une valeur conservée telle qu'elle la lit et l'écrit |
| `Domain\Attribute\AsSetting`, `AsSettingSection`, `AsSettingMigration` | Les déclarations par attribut |
| `Domain\Exception\SettingsException`, `InvalidSetting`, `InvalidSettingValue`, `UnknownSetting` | Les exceptions du bundle |

## Application

| Classe | Rôle |
|---|---|
| `Settings` | Lecture typée avec la valeur par défaut, provenance d'une valeur, aperçu, écriture, restauration, oubli ; réinitialisé entre les requêtes |
| `SettingPreview` | Un réglage avant un enregistrement : sa valeur actuelle, la valeur proposée, si elles diffèrent, et d'où vient chacune |
| `ValueSource` | D'où vient une valeur : conservée, témoin d'un visiteur, ou valeur par défaut |
| `Migration\SettingMigrator`, `Migration\MigrationReport` | Les migrations appliquées une fois, dans leur ordre, ou essayées à blanc, et ce que chacune a changé |
| `SettingCatalog` | Les déclarations, dans leur ordre |
| `DocumentAttributes` | Les attributs de l'élément racine de la page |
| `BuiltInSettings` | Les sections du bundle, les préférences d'affichage et les préférences de notification |
| `Visitor\PreferenceCookieFormat` | Le témoin des préférences d'un visiteur, lu et écrit |
| `Event\SettingsChanged` | Un changement, par identifiants |
| `Contract\CurrentUser`, `Contract\VisitorPreferences` | Les ports : voir [Points d'extension](extension-points.md) |

## Infrastructure

| Classe | Rôle |
|---|---|
| `Doctrine\DbalSettingRepository`, `SettingTables`, `SettingSchemaListener` | Le stockage DBAL |
| `Memory\InMemorySettingRepository` | Le stockage en mémoire, pour les tests |
| `Security\SecurityCurrentUser` | L'utilisateur courant tiré de Symfony Security |
| `Http\SettingsController`, `Http\PreferenceCookie`, `Http\Routes` | Les pages et le témoin ; les réglages du site greffés sur les tableaux de bord d'EasyAdmin par `#[AdminRoute]` |
| `EasyAdmin\SettingsAdmin` | Les réglages du site dans une interface d'administration EasyAdmin : `menuItem()`, le tableau de bord d'une requête, la route de la page, `LAYOUT` |
| `Form\SettingsForm` | Le formulaire d'une section |
| `Twig\SettingsExtension` | `phil_setting()` et `phil_document_attributes()` |
| `Notifications\SettingsNotificationPreferences` | Les préférences du bundle des notifications |
| `Privacy\SettingsPrivacy` | L'exportation et l'effacement du bundle de la vie privée |
| `Console\MigrateSettingsCommand` | `phil:settings:migrate`, avec `--dry-run` |
| `DependencyInjection\SettingsServices`, `DeclaredSettingsPass`, `SettingMigrationsPass` | Les services, les déclarations par attribut, et les migrations par version et par ordre |

## Fichiers

| Fichier | Rôle |
|---|---|
| `config/routes.php`, `config/routes/site.php` | Les préférences et les réglages du site |
| `templates/settings.html.twig`, `templates/_settings.html.twig` | La page et sa partie |
| `templates/easyadmin/layout.html.twig` | La page dans un tableau de bord EasyAdmin |
| `translations/phil_settings.en.php`, `phil_settings.fr.php` | Les textes, en anglais et en français |
| `assets/src/document_controller.js` | Le contrôleur Stimulus des préférences d'affichage |
