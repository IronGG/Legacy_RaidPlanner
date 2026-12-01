# Sauvegarde et restauration

## Sauvegarde

Les principales données relationnelles sont dans : `data/guildraid.sqlite` (membres, comptes avec les mots de passe hachés, salles,
listes, journal). Les réglages restent dans `config.php`, les icônes envoyées dans `public/assets/classes/custom/`.
Le site ne propose volontairement aucun téléchargement de la base : on la récupère par SSH/SFTP.

- **Automatique** : toutes les 12 h, une copie dans `data/backups/auto-AAAA-MM-JJ-HHMMSS.sqlite`. Les 14 dernières
  sont gardées (7 jours), les plus anciennes effacées. Réglages `backup_every_hours` et `backup_keep` dans `config.php`.
  Pas de tâche planifiée : la sauvegarde se fait après l'affichage d'une page quand 12 h se sont écoulées
  (sans visite, rien ne change dans la base, donc rien à sauvegarder). L'espace Officiers affiche la dernière.
- **Manuelle**, en SSH : `php bin/backup.php` crée `data/backups/manuel-….sqlite`, jamais effacée automatiquement.
- Ces copies sont sur le même serveur : télécharge-en une de temps en temps (SFTP) pour en avoir une ailleurs.
- Restaurer : arrêter les écritures, conserver une copie de la base actuelle et de ses éventuels fichiers WAL/SHM, puis remplace `data/guildraid.sqlite` sur le serveur (SFTP) par une sauvegarde. Il faut aussi le même
  `data/pepper.php` qu'au moment de la sauvegarde.
- **Fabriquer le zip de déploiement** : commite tes changements, puis double-clique sur `package.bat`. Il crée
  `../guildraid-app-infomaniak.zip` avec `git archive` : seuls les fichiers suivis par git y entrent (jamais `data/`,
  la clé, `seed/membres.json` ni les icônes envoyées). `.gitattributes` écarte en plus `start.bat` et Docker.
- **La clé de poivre `data/pepper.php`** est créée par `php bin/install.php` (ou au premier compte). Elle n'est
  volontairement dans aucune sauvegarde : récupère-la une fois par SFTP et garde-la à part (gestionnaire de mots de
  passe). Sans elle, plus aucun mot de passe ni code d'activation ne marche : il faudrait repartir d'une base vide.
  Ne la modifie jamais à la main. Ne l'envoie pas d'un PC vers le serveur : chaque installation a la sienne.
  `php bin/pepper.php` affiche son état ; `php bin/pepper.php rotate` la change (tout le monde doit alors
  réactiver son profil avec un nouveau code).
- Mettre à jour l'app : remplace tous les fichiers **sauf** `data/` et `public/assets/classes/custom/`. Les évolutions
  de la base se font toutes seules au premier chargement.


Conserver séparément les configurations privées et les fichiers importés nécessaires. Tester la restauration sur une instance isolée.

## Secrets Discord

Conserver `data/discord.php` et `data/discord.key` de manière sécurisée et séparée des archives distribuées. La restauration du token chiffré exige la clé correspondante. Arrêter aussi le cron et les interactions pendant une restauration.

## Fichiers complémentaires
Sauvegarder également `data/avatars/` pour les avatars personnels, les images importées et les configurations privées. Les portraits AION 2 sont des URL enregistrées dans la base ; ils ne sont pas des fichiers locaux. La base `data/performance.sqlite` est distincte et peut être conservée si l’historique de diagnostic est utile. Ne jamais inclure les secrets ni les données personnelles dans un ZIP de code distribué.
