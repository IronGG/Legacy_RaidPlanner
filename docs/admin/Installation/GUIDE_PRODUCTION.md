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
php bin/privacy.php "Nom affiché" adresse@exemple.ch
```

Ouvrir la page d’activation avec le pseudo et le code fourni par la commande. Ne pas réinitialiser une base existante. Vérifier les réglages de `config.php` et les catalogues.

La dernière commande renseigne le responsable et l’adresse de contact affichés sur la page « Protection des données » (`confidentialite.php`). Ils sont enregistrés dans `data/privacy.php`, hors de git et hors du zip de déploiement : ils ne sont jamais publiés avec le code. Sans argument, `php bin/privacy.php` affiche les valeurs actuelles. Tant qu’ils manquent, la page l’indique aux admins.

Sauvegarder à part, hors du serveur, la clé de poivre `data/pepper.php` créée par `bin/install.php` : sans elle, aucun mot de passe ne fonctionne. Voir [Sauvegarde et restauration](../Maintenance/SAUVEGARDE_RESTAURATION.md).

## Mise en service

Configurer [bot Discord](../Bot/GUIDE_BOT_INSTALLATION.md), le [planificateur](../Bot/GUIDE_BOT_CRON.md) et effectuer les [contrôles de sécurité](../Securite/SECURITE.md). Tester les sauvegardes, les permissions et les fonctionnalités avant ouverture.

> [!IMPORTANT]
> Les tests de compatibilité PHP 8.4 et de production restent à effectuer. Ne pas transférer les secrets de développement.

## Mise à jour d’une installation existante

Principe : remplacer le dossier du code en entier, reprendre `data/` par copie et laisser la base se migrer toute seule. L’ancien dossier reste intact jusqu’à la fin : le retour arrière se fait en une commande. Aucune donnée n’est convertie à la main ; le poivre et les mots de passe restent valables.

Sur le PC, vérifier que le commit à diffuser contient tous les fichiers locaux nécessaires. Le script crée le ZIP à partir de HEAD. Après validation du commit, lancer `package.bat`, puis transférer `guildraid-app-infomaniak.zip` dans le dossier personnel du serveur (SFTP ou `scp`).

En SSH, adapter `SITE` au dossier du site :

```sh
SITE=~/sites/dossier-du-site
```

**1. Sauvegarde complète, site en ligne.** Noter la version de la base et le nombre de membres.

```sh
cd "$SITE"
php -r '$d=new PDO("sqlite:data/guildraid.sqlite"); echo "version ", $d->query("PRAGMA user_version")->fetchColumn(), ", ", $d->query("SELECT COUNT(*) FROM members")->fetchColumn(), " membres\n";'
php bin/backup.php
tar czf ~/site-avant-maj.tar.gz -C "$(dirname "$SITE")" "$(basename "$SITE")"
```

**2. Test de la migration sur une copie, site en ligne.** La commande doit afficher « Base prête » avec le même nombre de membres. En cas d’erreur, s’arrêter : le site n’a pas été touché.

```sh
mkdir ~/maj-test && cd ~/maj-test
unzip -q ~/guildraid-app-infomaniak.zip
cp -a "$SITE"/data/. guildraid-app/data/
cd guildraid-app && php bin/install.php
```

**3. Bascule, quelques secondes de coupure.** Suspendre le WebCron Discord avant la copie finale de `data/` et attendre la fin d’un passage éventuellement en cours. Garder la base, les identifiants privés et la file ensemble.

```sh
mv "$SITE" "$SITE.old"
mkdir ~/maj && unzip -q ~/guildraid-app-infomaniak.zip -d ~/maj
mv ~/maj/guildraid-app "$SITE"
cp -a "$SITE.old"/data/. "$SITE"/data/
for d in public/assets/classes/custom public/assets/raids public/assets/dungeons; do if [ -d "$SITE.old/$d" ]; then mkdir -p "$SITE/$d" && cp -an "$SITE.old/$d/." "$SITE/$d/"; fi; done
cd "$SITE" && php bin/install.php
php bin/privacy.php
```

La boucle reprend les images envoyées depuis le site (icônes de classe, images de raids et de donjons), qui ne sont pas dans le zip ; un avertissement de `cp` sur l’option `-n` est sans conséquence. `php bin/privacy.php` doit afficher le responsable et le contact ; s’ils manquent (première mise en place), lancer `php bin/privacy.php "Nom affiché" adresse@exemple.ch`.

**4. Fichiers oubliés.** La commande liste ce que l’ancien dossier avait et que le nouveau n’a pas. Les anciens fichiers de code retirés par la nouvelle version sont normaux. Ne pas recopier `seed/membres.json` : il ne sert qu’à la toute première installation et contient le recensement de la légion. Recopier depuis `$SITE.old` tout le reste (fichier propre à l’hébergeur comme `.user.ini`, autre fichier ajouté à la main).

```sh
comm -23 <(cd "$SITE.old" && find . -type f ! -path './data/*' | sort) <(cd "$SITE" && find . -type f ! -path './data/*' | sort)
```

**5. Contrôles.** Se connecter (si la connexion marche, le poivre est bon), vérifier les membres, les salles, la page « Protection des données » et le cookie de session `Secure` en HTTPS. Si le bot est utilisé, vérifier sa page d’administration, puis réactiver le WebCron. Après son premier passage, contrôler le résultat par module et les travaux en échec ou à vérifier dans **Bot Discord → Diagnostic**.

**Retour arrière**, si quelque chose ne va pas. Suspendre d’abord le WebCron et vérifier les annonces ou rappels éventuellement envoyés depuis la sauvegarde. Restaurer ensemble l’ancien code et ses données. Les actions enregistrées après la copie sont perdues et les messages déjà envoyés restent sur Discord.

```sh
mv "$SITE" "$SITE.echec" && mv "$SITE.old" "$SITE"
```

**Nettoyage**, après quelques jours sans problème : supprimer `~/maj`, `~/maj-test`, `$SITE.old`, le zip et `~/site-avant-maj.tar.gz` (le télécharger d’abord pour le garder). Effacer aussi la sauvegarde `manuel-…` de `data/backups/` : la page « Protection des données » annonce que les sauvegardes manuelles sont supprimées quand elles ne servent plus.

La commande `bin/discord-migration.php` ne sert pas pour une mise à jour ordinaire : elle est réservée au changement d’hébergeur ci-dessous.

## Migration d’une installation existante

Avant toute ouverture du site ou démarrage des tâches, suivre le [guide de migration](../Maintenance/GUIDE_MIGRATION.md), notamment la commande de désactivation Discord sur la destination. Ne pas exécuter la commande sur une installation active à conserver.
