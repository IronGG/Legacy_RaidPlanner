# Architecture et maintenance du bot Discord

## Points d’entrée et traitements

| Fichier | Responsabilité |
|---|---|
| `public/discord.php`, `src/bot_interactions.php` | Requêtes Discord signées, vérification des menus, contrôle des droits et réponses privées |
| `public/cron.php`, `bin/discord.php` | Cron général par HTTPS ou CLI, commande dédiée aux rosters et configuration privée |
| `src/discord_cron.php` | Budget du cron, isolation et résultats des modules |
| `src/discord.php` | Client API, limites Discord, messages War et traitement après réponse |
| `src/discord_queue.php`, `src/discord_replays.php` | Réservations de travaux, reprises, regroupement et protection contre les clics rejoués |
| `src/bot_war_publication.php` | Échéance, publication manuelle et automatique, rapprochement des annonces War incertaines |
| `src/bot_dungeons.php`, `src/bot_rosters.php`, `src/bot.php` | Salles de raid et de donjon, convocations privées, rappels, compositions et journal |
| `src/bot_compo_image.php` | Rendu PNG des compositions avec GD et FreeType |
| `public/bot_admin.php`, `src/bot_diagnostic*.php` | Réglages, opérations manuelles et diagnostic |
| `src/discord_credentials.php`, `src/discord_oauth.php` | Identifiants privés et liaison OAuth2 |

Les clics utilisent les mêmes transactions d’inscription que le site. Les droits, les places et la validité de l’annonce sont contrôlés avant l’écriture. L’inscription War, Raid ou Donjon et la demande d’actualisation de son annonce sont validées ensemble. L’appel Discord pour mettre à jour l’annonce se fait après la réponse au membre ou au passage suivant du cron.

Le mode local désactive les liens de navigation vers le site public. Les interactions dépendent des réglages du module et nécessitent un point d’entrée accessible à Discord. Voir le [guide Docker](GUIDE_BOT_DOCKER.md).

## Données et traitement

- La base applicative contient `discord_jobs` pour la file et `discord_interaction_replays` pour les clics déjà traités. Les tables existent grâce aux migrations de `src/db.php`. Conserver les migrations déjà utilisées par les installations.
- Les travaux sont réservés dans une transaction courte. Les appels HTTP s’effectuent hors de cette transaction. Une réservation identifiée permet de vérifier que le processus qui conclut un travail en est toujours responsable.
- Une actualisation regroupe les changements par message. Un changement enregistré pendant l’envoi reste à traiter. Les `429` reportent les opérations jusqu’à l’échéance fournie par Discord. Une création dont le résultat est impossible à confirmer est signalée pour vérification.
- Les réglages, références des messages, marqueurs de rappels et états de convocations restent dans `kv`. Les identifiants de liaison restent dans `members`. Les annonces War conservent leurs références dans `wars`.
- `data/discord-diagnostic.sqlite` conserve les mesures techniques. Il est séparé du journal métier `bot_log` et de la file applicative. La désactivation de la collecte laisse le bot fonctionner.
- `data/discord.php` contient les identifiants privés et la clé CRON. `data/discord.key` sert au déchiffrement des secrets. Sauvegarder ces fichiers hors de la racine publique et du dépôt.
- Sous Docker, `app` et `roster-cron` partagent le volume `guildraid-data` monté sur `/var/www/app/data`.

## Désactivation, reprise et transfert

Pour suspendre les envois, désactiver le bot dans **Configuration** et suspendre les tâches planifiées dédiées. Les inscriptions et compositions locales restent disponibles. La liste War continue de créer les prochains créneaux selon le calendrier du site.

Avant un retour arrière, arrêter le planificateur et vérifier dans Discord les envois confirmés ou incertains depuis la sauvegarde. Restaurer ensemble le code et la copie SQLite correspondante. Une restauration ramène les données du site à la date de la sauvegarde. Les messages déjà envoyés sur Discord restent présents.

Pour retirer l’intégration, sauvegarder d’abord la base et les secrets. Retirer les routes, les tâches, les actions d’administration et les appels dans les opérations War, salles et rosters. Conserver les données de ces fonctionnalités et la génération des créneaux depuis le site. Ne pas supprimer le volume Docker ni la table `kv` pour retirer le bot. Révoquer les identifiants lorsqu’ils ne sont plus utilisés.

Pour un changement d’hébergeur, suivre le [guide de migration](../Maintenance/GUIDE_MIGRATION.md). La désactivation par `bin/discord-migration.php` vise la destination restaurée et ne fait pas partie d’une mise à jour ordinaire.
