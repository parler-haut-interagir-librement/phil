<!-- phil-dev source-sha256=80716ffc5dca80a1029e9dd1351974d0eb9d40320c1f9249e3f90a0175380d49 -->
# Tests

Le paquet n'a pas encore de test : ses tests unitaires, d'intégration et de navigateur restent à écrire.

## Dans votre application

Nommez un `ContentPublisher` des tests qui note les éléments reçus, et figez le service `clock` avec le `MockClock` de
`symfony/clock` : `Publications::publishDue()` publie alors ce qui est dû à ce moment, sans la commande.
