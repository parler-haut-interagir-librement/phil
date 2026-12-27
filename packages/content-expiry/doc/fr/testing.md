<!-- phil-dev source-sha256=41af2fa8cd599dba0fe20fda2703ce45e0df58f68578fca1062a75381ae43e0f -->
# Tests

Le paquet est testé sur SQLite, MySQL, MariaDB et PostgreSQL, avec l'horaire, la corbeille et la piste d'audit réels
dans une application Symfony, et ses gabarits dans un navigateur, à 320 pixels de large et au clavier seul.

Une application teste ses propres règles et actions sans base de données, avec `Store\InMemoryExpiryStore`, et avec ses
propres implémentations de `ContentInspector`, `ExpirySchedule` et `ExpiryAccess`.
