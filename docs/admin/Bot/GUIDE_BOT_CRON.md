# Planificateur et automatismes du bot Discord

Le point d’entrée `public/cron.php` accepte GET ou POST et vérifie la clé privée. Préférer l’en-tête `X-Cron-Key` lorsque disponible. Sinon utiliser une URL de la forme :

```text
https://VOTRE-DOMAINE/cron.php?key=VOTRE_CLE_CRON
```

En SSH, `php bin/discord.php setup` affiche l’URL du cron après enregistrement. Si le token est déjà configuré, laisser sa saisie vide pour le conserver. Exécuter cette commande uniquement dans un terminal privé. Ne pas copier la clé dans un ticket ou une capture.

## Infomaniak mutualisé

Créer une tâche URL HTTPS toutes les 15 minutes dans le planificateur. Le crontab SSH n’est pas disponible selon les informations de l’hébergeur transmises par l’équipe. Vérifier la réponse et les journaux sans exposer la clé.

> [!WARNING]
> Les rappels à 15 minutes peuvent arriver tard. La cadence, le rattrapage, les doublons, les exécutions concurrentes et les rappels après départ doivent être testés avant activation. Ce guide ne modifie pas le moteur cron.

## Test local

```powershell
docker compose exec -u www-data app php /var/www/app/bin/discord.php cron
```

Cette commande peut publier de vrais messages : utiliser exclusivement le bot et les salons de test.

## Convocations des rosters — Docker

Depuis le correctif du 29 novembre 2026, `roster-cron` partage le volume `guildraid-data` avec `app`, fonctionne sous `www-data` et exécute `php bin/discord.php roster-cron`, puis attend 60 secondes. Ce service ne remplace pas le cron général des autres modules.

```powershell
docker compose up -d --build
docker compose ps
docker compose logs --tail 50 roster-cron
```

Ne pas supprimer les volumes. Les créations et modifications de salles de roster déclenchent également le traitement après la réponse HTTP. Chaque cycle traite au maximum cinq envois ou mises à jour. Les erreurs sont retentées après cinq minutes (une heure pour HTTP 403). Le rappel facultatif concerne les membres sans réponse dans les 24 heures précédant la sortie.

En production sans Docker, conserver le cron général HTTPS décrit ci-dessus : il inclut le traitement des convocations. Adapter la cadence aux possibilités de l’hébergement ; ne pas exposer la clé. Le bouton manuel reste un outil de diagnostic, pas une étape normale.

Validation locale rapportée le 29 novembre : envoi automatique et synchronisation des présences et modifications. Annulation, rappels et comportement en production restent à confirmer.

## Diagnostic après la refonte

Activer temporairement Mode diagnostic dans Convocations des rosters, puis Appliquer. Consulter le dernier traitement et les états. Le journal est limité à 50 événements ; les succès techniques détaillés sont masqués par défaut. Le dernier traitement indique un passage du service, pas nécessairement un envoi réussi. Désactiver le diagnostic après contrôle.
