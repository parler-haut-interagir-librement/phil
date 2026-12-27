<!-- phil-dev source-sha256=03dc5ade43e9eb06292193da50235347114e04167864f367f539d25137e733bf -->
# Tests

Le code est écrit ; ses tests ne le sont pas. D'ici là, le paquet ne sort pas.

Une application teste ses propres règles et actions sans base de données, avec `Store\InMemoryExpiryStore`, et avec ses propres
implémentations de `ContentInspector`, `ExpirySchedule` et `ExpiryAccess`.
