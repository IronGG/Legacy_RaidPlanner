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

## Convocations, inscriptions et MP d’accueil sous Docker

Le service **roster-cron** partage le volume SQLite du site. Il exécute successivement les convocations, les notifications d’inscription et l’accueil privé avec des commandes séparées. La pause de 60 secondes commence à la fin de chaque cycle. La tâche horaire du portail collecte les articles. Leur publication sur Discord et la reprise des annonces de War relèvent du CRON général.

Avant d’activer ce dernier, contrôle les tâches déjà planifiées et **Système → Diagnostic**. Les tâches spécialisées de Docker ne suffisent pas à vider toutes les files. Vérifie les articles anciens en attente pour éviter une publication groupée et compare chaque livraison incertaine avec le salon avant une éventuelle reprise. Un passage du CRON général peut envoyer de vrais messages.

L’accueil privé nécessite l’activation du Journal et de Bunny, un rôle déclencheur dédié, l’option d’accueil automatique et l’accès à la liste des membres Discord. Le premier relevé complet sert de référence. Attribue le rôle après ce relevé à un volontaire qui accepte les MP. Vérifie le salon privé et les inscriptions en attente avant de recréer le planificateur.

```powershell
docker compose up -d --build
docker compose ps
docker compose logs --tail 50 roster-cron
```

Ne pas supprimer les volumes. Les créations et modifications de salles de roster déclenchent également le traitement après la réponse HTTP. Chaque cycle traite au maximum cinq envois ou mises à jour. Les erreurs sont retentées après cinq minutes (une heure pour HTTP 403). Le rappel facultatif concerne les membres sans réponse dans les 24 heures précédant la sortie.

En production sans Docker, conserver le cron général HTTPS décrit ci-dessus : il inclut le traitement des convocations. Adapter la cadence aux possibilités de l’hébergement ; ne pas exposer la clé. Le bouton manuel reste un outil de diagnostic, pas une étape normale.

Validation locale rapportée le 29 novembre : envoi automatique et synchronisation des présences et modifications. Annulation, rappels et comportement en production restent à confirmer.

## Diagnostic du planificateur

Dans **Bot Discord → Diagnostic**, active la collecte pour voir la file par module. Déplie **Mesures et événements détaillés** pour consulter les derniers passages du planificateur. Un passage enregistré indique que le module a été exécuté. Consulte son résultat et l’état de la file pour vérifier les envois.

Pour ouvrir une nouvelle période de mesure, désactive la collecte puis clique sur **Activer et repartir de zéro**. Les tâches en file, les messages Discord et le journal d’activité restent disponibles. Le planificateur nettoie aussi les tâches terminées et regroupables de plus de sept jours, en conservant les traces des opérations uniques utilisées pour éviter les doublons.

## Annonces du portail

Dans **Configurer le site → Bot Discord**, les onglets **Actualités AION 2** et **Annonces de la légion** ont chacun un salon, un interrupteur et un bouton de test qui publie un message dans le salon saisi. Ils sont désactivés tant qu’ils ne sont pas configurés.

Pour AION 2, le planificateur HTTPS collecte chaque flux au maximum une fois par heure lorsque le portail ou le relais Discord est actif. Sous Docker, `bin/portal-news.php` utilise le même verrou et les mêmes délais. Les publications peuvent partir au passage suivant du planificateur. Sa première collecte après activation mémorise les articles qu’elle voit. Les nouvelles entrées sont ensuite mises en file sans mention Discord. Le portail continue à n’afficher que les trois dernières entrées de chaque catégorie.

Pour la légion, publier depuis **Activités → Annonces de la légion**. La mention choisie dans le module s’applique à la première publication. Une correction actualise le message Discord associé sans nouvelle mention et un retrait le supprime. Si les annonces du portail sont réservées aux membres, le message Discord contient une invitation à se connecter et un lien lorsque l’adresse publique du site est configurée.

Le CRON Discord vide les deux files indépendamment. Les HTTP 429 reportent l’envoi selon le délai fourni par Discord. Dans **Diagnostic**, un envoi à vérifier doit être rapproché du salon avant toute nouvelle publication.

## Salles créées depuis Discord

/raid et /donjon créent la salle dans SQLite, puis utilisent la file persistante des annonces existantes. L’envoi peut commencer après la réponse privée et le planificateur général reprend les tâches en attente ou reportées. Aucune tâche Infomaniak supplémentaire n’est nécessaire. En cas d’annonce absente, ouvrir **Bot Discord → Système → Diagnostic**, vérifier la file, puis les passages des modules Raids et Donjons.
