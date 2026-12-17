<!-- phil-dev source-sha256=920d826df97457337e31d9419e71e0f604f0d7273f52112e2f81884bcc64828d -->
# Journal des modifications

[English](CHANGELOG.md)

Tous les changements notables de `phil/content-templates-bundle` sont consignés dans ce fichier.

Les mises à jour devraient suivre les principes de [Keep a CHANGELOG](https://keepachangelog.com/).

## 0.1.0-alpha - 2026-12-18

### Ajouté

- `PhilContentTemplatesBundle` et sa configuration `phil_content_templates` : `TemplateLibrary` et `TemplateRenderer`
  comme services sur l'horloge de l'application, le magasin `doctrine` ou `memory`, la connexion.
- `DbalTemplateStore` : les gabarits et les gabarits par défaut dans deux tables de Doctrine DBAL, chaque ligne vérifiée
  de nouveau par `Template::of()` à la lecture ; `ContentTemplateTables` et `ContentTemplatesSchemaListener`, qui les
  ajoute au schéma de leur connexion, `utf8mb4_bin` sur MySQL.
- `ChooseController` : la page qui liste les gabarits proposés pour un usage dans un conteneur, côte à côte avec
  l'aperçu de celui choisi — celui par défaut d'abord —, ses champs avec leur consigne et ses questions guides, derrière
  `PHIL_CONTENT_TEMPLATES_CHOOSE` du voteur, avec un lien vers la `use_route` de l'application ; anglais et français.
- La documentation dans `doc/`, un fichier par sujet, indexée par le README.
- `CONTRIBUTING.md`, `SECURITY.md` et `CODE_OF_CONDUCT.md`, chacun avec son jumeau français à côté.
