# Installation en production — PHP et Apache

## Préparation

- Préparer une archive de code sans base de test, secrets, fichiers personnels ni métadonnées Git.
- Vérifier PHP 8.4, PDO SQLite, sqlite3, mbstring, cURL, Sodium, GD/FreeType, ZIP et fileinfo en CLI et côté web. Vérifier également allow_url_fopen pour les flux AION 2.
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
> La validation sur le serveur de production reste à effectuer. Ne pas transférer les secrets de développement.

## Mise à jour d’une installation existante

Principe : remplacer le dossier du code en entier, reprendre `data/` et les médias importés par copie, puis laisser la base se migrer toute seule. L’ancien dossier reste intact jusqu’à la fin : le retour arrière se fait en une commande. Aucune donnée n’est convertie à la main ; le poivre et les mots de passe restent valables.

Sur le PC : commiter les changements, lancer `package.bat`, puis transférer `guildraid-app-infomaniak.zip` dans le dossier personnel du serveur (SFTP ou `scp`).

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

**2. Test de la migration sur une copie, site en ligne.** Utiliser une sauvegarde cohérente SQLite pour la base de test, même si le site reçoit des modifications. La commande doit afficher « Base prête » avec le même nombre de membres. En cas d’erreur, s’arrêter avant la bascule.

```sh
cd "$SITE"
php bin/backup.php "$HOME/legacy-maj-test.sqlite"
mkdir ~/maj-test && cd ~/maj-test
unzip -q ~/guildraid-app-infomaniak.zip
cp -a "$SITE"/data/. guildraid-app/data/
cp "$HOME/legacy-maj-test.sqlite" guildraid-app/data/guildraid.sqlite
rm -f guildraid-app/data/guildraid.sqlite-wal guildraid-app/data/guildraid.sqlite-shm
for d in public/assets/raids public/assets/dungeons public/assets/Background public/assets/classes public/assets/docs public/assets/portal public/assets/journal; do
    if [ -d "$SITE/$d" ]; then mkdir -p "guildraid-app/$d" && cp -an "$SITE/$d/." "guildraid-app/$d/"; fi
done
cd guildraid-app && php bin/install.php
```

**3. Bascule en maintenance.** Suspendre les tâches du planificateur et les écritures des utilisateurs et de Discord avant de copier la base et les médias. Réactiver les tâches après les contrôles.

```sh
mv "$SITE" "$SITE.old"
mkdir ~/maj && unzip -q ~/guildraid-app-infomaniak.zip -d ~/maj
mv ~/maj/guildraid-app "$SITE"
cp -a "$SITE.old"/data/. "$SITE"/data/
for d in public/assets/raids public/assets/dungeons public/assets/Background public/assets/classes public/assets/docs public/assets/portal public/assets/journal; do
    if [ -d "$SITE.old/$d" ]; then mkdir -p "$SITE/$d" && cp -an "$SITE.old/$d/." "$SITE/$d/"; fi
done
cd "$SITE" && php bin/install.php
php bin/privacy.php
```

La boucle reprend les fichiers ajoutés sur le site, notamment les médias du portail, les icônes, les illustrations et les tutoriels personnalisés ; un avertissement de `cp` sur l’option `-n` est sans conséquence. `php bin/privacy.php` doit afficher le responsable et le contact ; s’ils manquent (première mise en place), lancer `php bin/privacy.php "Nom affiché" adresse@exemple.ch`.

**4. Fichiers oubliés.** La commande liste ce que l’ancien dossier avait et que le nouveau n’a pas. Les anciens fichiers de code retirés par la nouvelle version sont normaux. Ne pas recopier `seed/membres.json` : il ne sert qu’à la toute première installation et contient le recensement de la légion. Recopier uniquement les fichiers personnalisés manquants identifiés, par exemple la configuration propre à l’hébergeur (`.user.ini`) ou des médias importés.

```sh
comm -23 <(cd "$SITE.old" && find . -type f ! -path './data/*' | sort) <(cd "$SITE" && find . -type f ! -path './data/*' | sort)
```

**5. Contrôles.** Se connecter (si la connexion marche, le poivre est bon), vérifier les membres, les salles, la page « Protection des données » et le cookie de session `Secure` en HTTPS. Si le bot est utilisé, vérifier sa page d’administration.

**Retour arrière**, si quelque chose ne va pas (les actions faites sur la nouvelle version entre-temps sont perdues) :

```sh
mv "$SITE" "$SITE.echec" && mv "$SITE.old" "$SITE"
```

**Nettoyage**, après quelques jours sans problème : supprimer `~/maj`, `~/maj-test`, `~/legacy-maj-test.sqlite`, `$SITE.old`, le zip et `~/site-avant-maj.tar.gz` (le télécharger d’abord pour le garder). Effacer aussi la sauvegarde `manuel-…` de `data/backups/` : la page « Protection des données » annonce que les sauvegardes manuelles sont supprimées quand elles ne servent plus.

La commande `bin/discord-migration.php` ne sert pas pour une mise à jour ordinaire : elle est réservée au changement d’hébergeur ci-dessous.

## Migration d’une installation existante

Avant toute ouverture du site ou démarrage des tâches, suivre le [guide de migration](../Maintenance/GUIDE_MIGRATION.md), notamment la commande de désactivation Discord sur la destination. Ne pas exécuter la commande sur une installation active à conserver.

### Médias du portail

Sauvegarder et conserver au déploiement les imports de `public/assets/portal/`, dont les bannières, emblèmes et hymnes, ainsi que `data/` pour SQLite, les avatars et la corbeille. Donner à PHP les droits d’écriture dans ces répertoires. Le fichier `public/assets/portal/.htaccess` bloque l’accès direct sous Apache. Avant toute mise en service, vérifier qu’une URL directe de média répond en HTTP 403 et que `portal_media.php` sert le média aux utilisateurs autorisés. Garder les anciennes sources jusqu’à vérification de leur déplacement et des références en base.

### Transfert ZIP

Activer l’extension PHP ZIP et prévoir une limite d’envoi de 26 Mio, avec une limite POST d’au moins 28 Mio. Le transfert limite les médias à 24 Mio par archive et à 8 Mio par fichier. Les illustrations associées aux raids et donjons restent limitées à 5 Mio chacune.

### Actualités AION 2

Sans Docker, le planificateur HTTPS général de Legacy collecte les flux AION 2 au maximum une fois par heure, puis les publications sont traitées par les passages suivants. Aucun second planificateur ou service permanent n’est nécessaire. Vérifier le résultat dans Administration → API AION 2, ainsi que l’accès HTTPS aux flux depuis le PHP web.

### Commandes Discord

La mise à jour conserve les sélections et références des commandes existantes. Les nouvelles commandes /raid et /donjon sont désactivées par défaut. Quand tu souhaites les ouvrir, configure les salons dans **Bot Discord → Activités**, puis active et synchronise les commandes dans l’onglet dédié. Le cron HTTPS général reste suffisant.

### Vérifier la protection des vidéos du Journal

Les vidéos sont lues par `journal_aide.php?video=IDENTIFIANT`. La réponse dépend des droits de la session sur la fiche. Conserver le fichier caché `public/assets/journal/.htaccess` et interdire l’accès HTTP direct à **tout** le répertoire `/assets/journal/`. Sous Apache, vérifier que l’hôte applique `Require all denied` dans ce répertoire ou dans sa configuration. Avec un autre serveur ou un CDN, appliquer le refus équivalent à la source et au cache. Purger les anciennes copies publiques en cache.

Reconstruire l’image Docker pour charger la règle Apache. Avant ouverture, une requête directe vers un fichier vidéo existant doit renvoyer **403 ou 404**, y compris avec un en-tête Range. Contrôler ensuite les deux guides publics et un tutoriel privé en tant que visiteur puis en tant que membre autorisé. Le lecteur doit permettre d’avancer dans la vidéo.
