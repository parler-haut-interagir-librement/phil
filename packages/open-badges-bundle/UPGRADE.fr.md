<!-- phil-dev source-sha256=5e1ef4d2e94c55b8582fb8ba5e003c06d67e266c4b6aab6ce75c9e2c47c964f5 -->
# Mise à niveau

[English](UPGRADE.md)

Ce qu'une application fait quand elle passe d'une version mineure de `phil/open-badges-bundle` à la suivante. Le
[journal des modifications](CHANGELOG.fr.md) liste chaque changement.

## De la 0.1 à la 0.2

Les services, les options et les gabarits sont les mêmes, et un badge émis par le bundle se vérifie comme avant. Un
document sécurisé par une preuve Data Integrity est refusé quand un contexte y est écrit, ou quand il écrit une
propriété ou un type connu sous son IRI complet. Une application qui signe ou accepte ses propres termes nomme leur
contexte par URL, et donne son document par l'option `contexts` :

```yaml
phil_open_badges:
    contexts:
        'https://example.org/contexts/v1': '%kernel.project_dir%/config/jsonld/example-v1.json'
```
