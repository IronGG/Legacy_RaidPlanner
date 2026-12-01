# Validation et maintenance de la version

## Référence
Sources du 29 novembre 2026, migration SQLite 40, complétées par les patchs Rosters — Filtres et ergonomie et Correctif Rosters Charte. Le module Rosters et sa sécurité ont été déclarés validés par le responsable du projet. Ce guide ne constitue pas un nouvel audit indépendant.

## Avant une mise à jour
- Sauvegarder la base et les fichiers privés associés ; voir [Sauvegarde et restauration](SAUVEGARDE_RESTAURATION.md).
- Tester sur une instance Docker isolée avec des comptes de test de différents rangs.
- Ne pas supprimer le volume de données ni remplacer les secrets de production.
- Vérifier la navigation, les profils, les salles, les rosters, les Wars et les interactions Discord.
- Vérifier les refus d’accès et la confidentialité des salles privées.

## Performances
Le diagnostic du profil est conservé en surveillance. La collecte instrumente toutes les requêtes de profil et de réglages de compte lorsque la collecte est active ; les autres pages sélectionnées sont échantillonnées à 5 %, avec conservation des requêtes lentes (500 ms ou plus) et des erreurs.

Dans Performances, distinguer GET (consultation) et POST (actions), puis lire les mesures détaillées bootstrap, SQL, AION et rendu. Ces durées peuvent se recouvrir : ne pas les additionner. Les mesures PHP excluent le chargement des images par le navigateur. Une latence externe AION 2 est plausible mais doit être confirmée par les mesures.

Les statistiques résident dans `data/performance.sqlite` avec une rétention approximative de 30 jours par purge probabiliste. Le retour à un échantillonnage normal du profil est une évolution éventuelle, non réalisée dans ce patch documentaire.

## Avant la production
Vérifier HTTPS, racine web public/, permissions de stockage, configuration Discord, planificateur et restauration de sauvegarde. Tester les liens depuis un autre appareil. Le tableau tactique interactif reste un projet en attente, non disponible dans cette livraison.

## Revue du 29 novembre — archive 15h31

Contrôle statique PHP et actualisation des guides ; ne pas assimiler ce contrôle à un audit de sécurité complet. Vérifier en Docker : les sept onglets, les interrupteurs, le diagnostic masqué, le journal (50 entrées, 10 par page, filtres et nettoyage), la synchronisation automatique, les annulations et rappels. Tester la commande de migration sur une copie de la base, avec les tâches arrêtées. Vérifier la roadmap après deux chargements et les images du centre d’aide. La mise en production reste à valider.
