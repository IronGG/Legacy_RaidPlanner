# Planificateur et automatismes du bot Discord

Le point d’entrée `public/cron.php` accepte GET ou POST. Envoyer la clé dans l’en-tête `X-Cron-Key` si le planificateur le permet. Sinon, utiliser `https://VOTRE-DOMAINE/cron.php?key=VOTRE_CLE_CRON`. La commande `php bin/discord.php setup` affiche l’URL. Garder la clé dans la configuration privée et la masquer dans les captures et journaux partagés.

## Infomaniak mutualisé

Dans le Manager, ouvrir **Hébergements & sites → site Legacy → Outils avancés → Planificateur de tâches**. Activer un appel HTTPS toutes les 15 minutes. Pour contrôler un passage déjà effectué, ouvrir le journal d’exécution depuis le menu de la tâche. Un `403` sur ce point d’entrée signale un refus avant le traitement des modules. Un `200` doit être recoupé avec le résultat des modules dans Legacy.

Le cron général traite **Donjons, Raids, Rosters et Wars**. Chaque module a son propre résultat et partage le budget du passage. Une exception dans un module laisse les autres se poursuivre. Le budget est vérifié entre les opérations et un appel réseau déjà engagé conserve son délai.

## Automatisation des Wars

Quand le module est actif, le cron prépare les créneaux à partir du calendrier configuré. Il planifie une annonce à **J−2 à l’heure configurée**, dans le fuseau du site. Une War annulée, commencée, déjà annoncée ou dont l’annonce a été volontairement supprimée ne repart pas automatiquement. Le bouton de publication manuelle permet une publication anticipée.

Les rappels dépendent de la cadence du planificateur. Une échéance rend le travail admissible au prochain traitement. Elle ne garantit pas une exécution à la seconde. Un rappel devenu caduc est ignoré.

## File et diagnostic

Ouvrir **Administration → Bot Discord → Diagnostic** pour lire le dernier passage, le résultat de chaque module, l’âge des travaux et leur prochaine échéance. Un résultat **Fin non enregistrée** indique qu’un début a été observé sans fin correspondante. Le **Journal d’activité** confirme les actions métier comme la publication automatique ou l’envoi d’un rappel.

- **HTTP 429** : le travail est reporté selon le délai fourni par Discord. Sur WebCron seul, le prochain essai peut attendre le prochain quart d’heure.
- **En échec** : corriger la cause indiquée dans le diagnostic, puis utiliser **Remettre en file** pour un échec certain.
- **Envoi à vérifier** : une création a pu aboutir sans confirmation locale. Vérifier la destination avant toute action manuelle. Pour une annonce War, le bouton d’administration cherche d’abord un message correspondant dans le salon d’origine.
- **Refus applicatif** : Legacy a répondu au clic. Le diagnostic affiche le motif lorsqu’il est disponible et le membre reçoit l’explication en privé.

## Docker et essais

`roster-cron` utilise le même volume que `app`, sous `www-data`. Il traite les convocations et attend ensuite 60 secondes. Les opérations sur les salles peuvent aussi déclencher un passage après la réponse web. Ce service n’exécute que le module Roster. Un diagnostic général **Non observé** est donc normal si le cron général n’a jamais été lancé dans ce Docker.

Pour un essai du cron général, utiliser une base et un bot de test avec des destinations isolées. La commande peut publier de vrais messages.

```powershell
docker compose exec -u www-data app php /var/www/app/bin/discord.php cron
```

Le guide [Tests Docker](GUIDE_BOT_DOCKER.md) explique comment ouvrir puis fermer le point d’entrée nécessaire aux clics Discord.
