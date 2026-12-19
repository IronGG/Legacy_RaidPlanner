# Validation et maintenance de la version

## Référence
Les vérifications locales couvrent les migrations, les écrans, les ressources et les modules du site. Les tests de production restent à effectuer sur l’hébergeur.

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

## Validation locale avant déploiement

Les environnements PHP 8.3 et 8.4 ont chargé les écrans principaux et les onglets du Bot Discord, avec une base de démonstration. La simulation a désactivé les fonctions PHP bloquées sur l’hébergement mutualisé, dont set_time_limit. Le planificateur reste opérationnel et la collecte AION 2 conserve son cache lorsque le réseau est indisponible.

La migration du dernier commit enregistré vers les sources actuelles a conservé le compte, son mot de passe, les réglages Discord existants et les données de suivi. Les extensions SQLite, GD/FreeType, ZIP, Sodium, cURL, mbstring et fileinfo ont été vérifiées. La création et la relecture d’une sauvegarde SQLite ont également été testées.

Sur Infomaniak, vérifier en dernier lieu les mêmes extensions côté web et CLI, les droits d’écriture, la racine public/, les limites d’envoi de fichiers, l’exécution du cron HTTPS et les échanges réels avec Discord et AION 2. La production n’a pas été utilisée pour ces tests.

## Contrôle des commandes et de la navigation

Sous Docker avec PHP 8.3, les vérifications couvrent les 164 fichiers PHP, les 29 fichiers JavaScript et les ressources documentaires. Les écrans principaux ainsi que les treize modules de l’administration Discord ont été chargés sur une base de démonstration. La création /raid et /donjon a été testée dans un conteneur sans réseau : catalogue actif, difficulté, date, CP, capacité, permissions, salon, compte lié, doublons, délai de création et réservation dans la file persistante. La synchronisation a été simulée, y compris les commandes inchangées et les désactivations. Les tests de commandes et publications sur un véritable serveur Discord, ainsi que l’exécution sur Infomaniak, restent à effectuer.
