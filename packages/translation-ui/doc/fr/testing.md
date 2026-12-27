<!-- phil-dev source-sha256=ada707ee2bd318d0f7ab0f53e927efa98cb2aea87408c652df40177bf6ec53f4 -->
# Tests

Le paquet est testé avec `phil/translation-bundle` dans une application Symfony, sur SQLite, MySQL, MariaDB et
PostgreSQL, et ses pages dans un navigateur, sur 320 pixels de large et au clavier seulement.

Dans une application, testez d'abord votre `DocumentProvider` : `find()` doit rendre chaque contenu que `references()`
nomme, avec la même référence, et `null` pour la référence d'un autre fournisseur. Testez ensuite votre
`TranslationPolicy` : chaque page l'interroge.
