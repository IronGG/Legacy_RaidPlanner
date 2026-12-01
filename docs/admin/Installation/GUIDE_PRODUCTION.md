# Installation en production — PHP et Apache

## Préparation

- Préparer une archive de code sans base de test, secrets, fichiers personnels ni métadonnées Git.
- Vérifier PHP 8.4, PDO SQLite, sqlite3, mbstring, cURL, Sodium, GD et FreeType en CLI et côté web.
- Configurer la racine web sur `public/`, HTTPS et les droits d’écriture du compte PHP sur les répertoires nécessaires.
- Conserver `data/`, `src/`, `bin/`, `docs/` et `config.php` hors de la racine web.

## Initialisation

Depuis la racine du projet en SSH, pour une installation neuve :

```sh
php -v
php -m
php bin/install.php TonPseudo
```

Ouvrir la page d’activation avec le pseudo et le code fourni par la commande. Ne pas réinitialiser une base existante. Vérifier les réglages de `config.php` et les catalogues.

## Mise en service

Configurer [bot Discord](../Bot/GUIDE_BOT_INSTALLATION.md), le [planificateur](../Bot/GUIDE_BOT_CRON.md) et effectuer les [contrôles de sécurité](../Securite/SECURITE.md). Tester les sauvegardes, les permissions et les fonctionnalités avant ouverture.

> [!IMPORTANT]
> Les tests de compatibilité PHP 8.4 et de production restent à effectuer. Ne pas transférer les secrets de développement.

## Migration d’une installation existante

Avant toute ouverture du site ou démarrage des tâches, suivre le [guide de migration](../Maintenance/GUIDE_MIGRATION.md), notamment la commande de désactivation Discord sur la destination. Ne pas exécuter la commande sur une installation active à conserver.
