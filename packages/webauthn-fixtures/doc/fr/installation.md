<!-- phil-dev source-sha256=1e0a574f4e3c5e64e2d151c2a79a16aa5a278df9bd9d8ac8ff8b89b55af20be4 -->
# Installation

```sh
composer require --dev phil/webauthn-fixtures
```

Le paquet exige PHP 8.5 ou une version plus récente, avec les extensions `openssl` et `sodium`. Sa place est dans
`require-dev` : ses clés sont faites pour les tests, et rien n'y protège un secret.
