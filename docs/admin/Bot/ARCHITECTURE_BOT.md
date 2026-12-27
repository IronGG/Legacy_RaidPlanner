# Bot Discord — Architecture et désinstallation

Inventaire établi par comparaison des archives `Legacy_RaidPlanner_sans bot.zip` et `Legacy_RaidPlanner_bot-ciel.zip`. Les chemins sont relatifs à la racine du site. À maintenir lors de chaque évolution du bot Discord.

## Fichiers propres au bot Discord

| Fichier | Responsabilité |
|---|---|
| `bin/bot-test.php` | Tests CLI |
| `public/bot_admin.php` | Administration, réglages, actions manuelles |
| `public/assets/CSS/bot.css` | Styles de l'administration |
| `src/discord_credentials.php` | Lecture, chiffrement et écriture des identifiants privés |
| `src/bot.php` | Verrouillage, journal, rappels, compositions et suppression |
| `src/bot_interactions.php` | Interactions entrantes et dispatch des modules |
| `src/bot_commands.php`, `src/bot_commands_admin.php`, `src/bot_commands_admin_view.php` | Catalogue, activation, aide et synchronisation des commandes |
| `src/bot_room_commands.php` | Création des raids et donjons, suggestions du catalogue, accès et anti-spam |
| `src/discord_queue.php`, `src/discord_replays.php`, `src/discord_cron.php` | File persistante, protection des interactions répétées et isolation des modules du planificateur |
| `src/bot_dungeons.php` | Annonces et synchronisation Donjons |
| `src/bot_compo_image.php` | Images PNG des troupes |
| `docs/admin/Bot/GUIDE_BOT_DOCKER.md` | Guide Docker |
| `docs/admin/Bot/ARCHITECTURE_BOT.md` | Présent inventaire |

## Fichiers existants modifiés

| Fichier | Modification à isoler |
|---|---|
| `Dockerfile` | Ajout de libfreetype6-dev, fonts-dejavu-core et --with-freetype pour GD ; conserver si utilisé ailleurs |
| `bin/discord.php` | Libellé du planificateur et retrait de wars_ensure_upcoming() avant discord_cron() |
| `public/cron.php` | Même retrait de wars_ensure_upcoming() et commentaire du planificateur |
| `public/discord.php` | Point d’entrée HTTP des interactions signées Discord ; délégation au moteur d’interactions |
| `src/discord.php` | Réglages SQLite, activation globale, API multipart, Components V2, mentions, publication, synchronisation, capture des compositions, cron et inclusion de bot.php |
| `src/view.php` | Chargement conditionnel de bot.css, onglet bot Discord et inclusion dans les onglets techniques |

## Liaisons antérieures au bot Discord (non modifiées entre les archives)

- `src/bootstrap.php` : inclusion de `src/discord.php`.
- `public/api.php` : appel `discord_sync_soon()` lors de la consultation War.
- `public/war.php` : action `discord_post`, appel `discord_sync_soon()` et `discord_announce_compo_soon()` après publication officielle.
- `src/war_view.php` : bloc conditionnel `discord_enabled()`, lien `discord_message_link()`, bouton de publication et erreur Discord.
- `config.php` : section `discord` (réglages non secrets).
- `src/db.php` : migration historique Discord ; ne pas effacer une migration déjà appliquée.
- `README.md` : documentation Discord à adapter si retrait complet.
- `public/assets/Background/war-army.webp` : bannière partagée avec les Wars, à conserver.

## Données persistantes et temporaires

Docker monte le volume logique `guildraid-data` sur `/var/www/app/data` (nom physique potentiellement préfixé par Compose). Ne jamais supprimer ce volume pour retirer le bot Discord : il contient aussi la base du site.

- `data/discord.php` : jeton chiffré, identifiants et clé cron ; ne jamais publier ni copier dans un dépôt.
- `data/bot.lock` : verrou de concurrence.
- Table SQLite `kv` : `bot_settings`, `bot_war_ping_<id>`, `bot_suppressed_<id>`, `bot_reminder_<id>_<minutes>`, `bot_compo_snapshot_<id>`, `bot_compo_pending_<id>`, `bot_compo_messages_<id>`.
- Table `bot_log` : journal créé à la demande.
- Table `members` : colonnes historiques `discord_id`, `discord_name`, index `members_discord`.
- Table `wars` : colonnes historiques `discord_channel_id`, `discord_message_id`, `discord_dirty`, `discord_synced_at`, `discord_error`, `discord_reminded_at`.
- Images temporaires : répertoire système temporaire, préfixe `bot-compo-`.
- Messages Discord : externes au site ; retirer le code ne les efface pas.

## Désactivation et désinstallation

### Désactivation réversible

1. Désactiver le bot Discord dans Configuration et enregistrer ; désactiver également le module Wars.
2. Suspendre les tâches planifiées dédiées aux envois Discord. Vérifier si elles assurent aussi la création des Wars ; conserver cette fonction indépendamment.
3. Vérifier que les inscriptions, compositions et création des Wars fonctionnent sans envoi Discord.

### Retrait du bot Discord en conservant l'ancien moteur Discord

1. Sauvegarder le code et la base SQLite, conserver les secrets séparément.
2. Supprimer les messages Discord voulus avant de couper les accès du bot.
3. Revenir sélectivement sur les fichiers existants modifiés, à partir de la base sans bot, en préservant toutes les modifications sans rapport avec bot Discord et les évolutions ultérieures. Attention : restaurer l'ancien moteur peut réactiver ses interactions et automatismes ; contrôler sa configuration.
4. Supprimer les fichiers propres au bot Discord devenus inutilisés et retirer l'onglet et les liens de documentation.
5. Nettoyer éventuellement les seules données Discord après sauvegarde ; ne pas supprimer la table kv entière.

### Retrait complet de toute intégration Discord

En plus des étapes précédentes, retirer les appels et inclusions historiques recensés ci-dessus avant de supprimer le moteur Discord, les scripts et routes dédiés. Préserver la création automatique des Wars et les autres tâches du site. Retirer les secrets et révoquer les accès du bot si inutilisés. Laisser les anciennes colonnes SQLite en place par défaut ; une suppression éventuelle nécessite une migration dédiée, testée sur copie. Ne pas modifier rétroactivement les migrations historiques.

## Validation après retrait

- Connexion et administration, navigation et absence d'erreurs PHP.
- Création des Wars, inscriptions, changement de personnage, glisser-déposer et publication officielle locale.
- Vérification des tâches planifiées restantes et absence d'envois Discord.
- Contrôle de la conservation des données et de la charte graphique.

Cette procédure est un plan de retrait, non une désinstallation exécutée ou validée sous Docker. Les archives comparées contiennent déjà un moteur Discord historique dans la version « sans bot » : restaurer cette version ne signifie pas supprimer toute intégration Discord.

## Maintenance

À chaque changement du bot Discord, mettre à jour les chemins ajoutés, les modifications des fichiers communs, les appels, les dépendances, les clés de données et les étapes de retrait. Ne jamais inscrire de token ou de clé cron dans ce document.

## Extensions Donjons et environnement commun

- `src/discord.php` : `bot_local_mode()` lit le réglage `local_mode` (vrai par défaut) ; `bot_public_site_url()` centralise la validation des URL ; `bot_site_button()` produit un lien ou un bouton désactivé. `bot_public_war_url()` délègue à cette validation commune. Le cron Discord appelle également le cron Donjons.
- `public/bot_admin.php` : enregistrement de `local_mode` dans `kv.bot_settings` et demande de synchronisation ; réglages Donjons `dungeon_enabled`, `dungeon_channel_id`, `dungeon_mention`, `dungeon_mention_role`, `dungeon_interactions` dans le même objet JSON. Les commandes de création se configurent dans Commandes Discord.
- `src/bot.php` : rappels et compositions utilisent la validation commune des liens.
- `src/bot_dungeons.php` : lecture du catalogue et des places natives, illustration jointe depuis `public/assets/dungeons`, Components V2, suivi par clé `bot_dungeon_message_<slug>` dans `kv` (salon, message, version, état interactif et URL de navigation). Synchronisation sous verrou Discord ; suppression du message si la salle disparaît. Les rôles sont dynamiques, les pastilles de couleur sont prédéfinies.
- `src/rooms.php` : intégration de la synchronisation Donjons dans les mutations des salles ; préserver les fonctions natives lors d’un retrait du bot Discord.
- `src/bot_interactions.php` : traitement des inscriptions et désinscriptions Donjons en complément des Wars. Gestion des salles et dispatch des commandes de création vers le formulaire et les fonctions natives.

Le mode local est une politique de navigation, non une frontière réseau ni une désactivation des interactions. La validation HTTPS ne réalise pas de contrôle DNS ou de disponibilité. Aucune nouvelle migration SQLite n’est requise par le correctif de mode local.

Pour un retrait, supprimer également les appels Donjons dans les fichiers communs avant de retirer `src/bot_dungeons.php` et le moteur d’interactions ; conserver les salles, catalogues et inscriptions. Nettoyer uniquement les clés Donjons identifiées après sauvegarde. Vérifier la non-régression des salles et des Wars. La désinstallation n’a pas été testée.

## Stockage sécurisé des identifiants

Le jeton est chiffré avec Sodium XChaCha20-Poly1305 dans `data/discord.php`, qui conserve également la clé cron et les identifiants enregistrés. La clé de chiffrement propre à l’installation se trouve dans `data/discord.key`. Sauvegarder les deux fichiers de façon sécurisée, idéalement séparément ; ne jamais les distribuer dans un ZIP de correctif. La perte de la clé empêche le déchiffrement. Les anciennes sauvegardes peuvent contenir le jeton en clair. Le chiffrement ne protège pas contre une compromission complète du serveur. Les deux fichiers doivent rester hors de la racine publique.

- `src/discord_credentials.php` : chiffrement authentifié, nonce aléatoire, écriture temporaire puis renommage, permissions 0600 et verrou `data/discord.lock`.
- `src/discord.php` : lecture des identifiants privés et compatibilité avec les anciens réglages.
- `public/bot_admin.php` : formulaire de configuration avec confirmation du mot de passe et protection CSRF.
- `bin/discord.php` : configuration CLI utilisant le stockage chiffré.
- Aucune migration SQLite pour cette évolution. En cas de retrait, conserver les secrets tant qu’un moteur Discord les utilise ; un ancien moteur peut ne pas savoir lire le nouveau format. Ne pas supprimer la clé avant d’avoir prévu la restauration ou la rotation du jeton.

Validation réelle sous Docker encore à effectuer.

## Liaison OAuth2

- `public/discord_oauth.php` : démarrage, retour OAuth2 et dissociation du compte connecté ; état de session à usage unique, expiration de dix minutes et contrôle des doublons.
- `src/discord_oauth.php` : configuration, validation de l’URL, chiffrement du Client Secret et appels API OAuth2.
- `public/profile.php` : formulaires de liaison et dissociation.
- `public/bot_admin.php` : réglages OAuth2 et diagnostic de message privé.
- `kv` : `discord_oauth_enabled`, `discord_oauth_uri` ; `data/discord.php` : `oauth_secret_encrypted` ; `members` : réutilisation de `discord_id` et `discord_name`.

Pour un retrait complet, retirer aussi les formulaires et appels OAuth2 ; conserver les données de liaison par défaut. Aucune nouvelle migration nécessaire pour cette liaison. Liaison, dissociation et réassociation validées sous Docker le 29 novembre 2026.

## Convocations privées des rosters

- `src/bot_rosters.php` : file persistante, construction des MP, traitement sous verrou, contrôle du compte lié, mises à jour et rappels ; clés `bot_roster_dm_<room>_<member>` et `bot_roster_last_run` dans `kv`.
- `public/room_new.php`, `public/room_edit.php`, `public/room.php` : déclenchement via `bot_roster_schedule()` après réponse HTTP.
- `bin/discord.php` : commande `roster-cron` dédiée ; `src/discord.php` : intégration au cron général.
- `docker-compose.yml` : service `roster-cron`, même volume SQLite que `app`, cycle suivi de 60 secondes d’attente.
- `public/bot_admin.php` : activation, options, MP de test et traitement manuel.

Pour retirer cette extension, désactiver le module, arrêter le service dédié et retirer sélectivement les appels associés ; conserver les rosters, leurs présences et le volume partagé. Ne pas supprimer les clés de suivi sans sauvegarde. Aucun changement de schéma SQLite dans le correctif automatique.

## Administration et journal limité

`bot_roster_diagnostic_visible` et `bot_log_verbose` sont des préférences globales dans `kv`, inactives par défaut. La première masque les outils de dépannage sans arrêter le traitement. La seconde contrôle les succès techniques explicitement marqués détaillés. `bot_log_meta` est créée à la demande et associe module et statut à `bot_log`. La limite `BOT_LOG_LIMIT = 50` dans `src/bot.php` s’applique aux écritures journalisées et à l’ouverture du journal. Les métadonnées orphelines sont supprimées. Les identifiants techniques historiques des boutons Discord sont conservés pour ne pas invalider les messages existants.

## Transfert d’hébergement

La commande `php bin/discord-migration.php --confirm` désactive explicitement les modules et OAuth2 sur la destination restaurée. Elle ne s’exécute pas lors d’une mise à jour ordinaire. Voir le guide Migration. Ne jamais démarrer le planificateur de destination avant cette étape.

## Commandes de création et synchronisation

Les définitions des commandes sont regroupées dans `bot_commands_catalog()`. Les sélections existantes Daeva et Intégration restent dans leurs réglages. Les créations /raid et /donjon sont enregistrées dans la clé SQLite `bot_room_commands`, vide par défaut. La référence `bot_commands_owned_<application>_<serveur>` reprend les anciennes références de commandes ; la synchronisation compare leurs définitions et intervient uniquement sur les commandes gérées par Legacy.

`bot_room_commands.php` lit le catalogue et vérifie le compte lié, la permission `can_create_room()`, le salon, le serveur, le rôle et l’activation. Les données passent par `room_form_read()` et `room_create()`. Le garde transactionnel réserve l’interaction et le délai de quinze secondes dans SQLite avant l’insertion. Le journal de salle déclenche le mécanisme de publication persistant existant ; la réponse privée peut être envoyée avant le traitement Discord.

Aucun nouveau processus, tunnel, service ni migration de schéma n’est nécessaire. Le module utilise le même point d’entrée signé et le même planificateur que les autres modules. Les diagnostics enregistrent les créations sous Raid et Donjon et les motifs fixes des refus.
