# Administration du bot Discord

Administration > Espace admin > Bot Discord. Configurer le site et les salons dans les onglets Configuration et Wars. Tester la connexion, enregistrer les réglages, choisir les mentions et rappels. Publier ou actualiser une annonce pour une War future. Consulter le journal en cas d’erreur. Les inscriptions Wars disposent d’un réglage indépendant dans l’onglet Wars. Les comptes doivent être liés manuellement ou via OAuth2 si activé. Les tests de refus et de désactivation restent à confirmer individuellement. Voir le guide Docker pour les commandes et l’architecture de l’intégration Discord pour les dépendances.

## Mode local / développement

Dans Administration > Espace admin > Bot Discord > Configuration, cocher « Activer le mode local / développement » puis enregistrer. Ce mode est actif par défaut si aucun réglage n’existe. Il désactive les boutons de navigation vers le site dans les annonces Wars, Raids et Donjons ainsi que dans les nouveaux rappels et compositions concernés. Les inscriptions, les permissions et la vérification des signatures restent indépendantes. Ce réglage ne démarre ni n’arrête Cloudflared ou Nginx.

Pour la production, renseigner le domaine HTTPS officiel, décocher le mode local et enregistrer. Les liens localhost, les adresses IP littérales et les domaines temporaires trycloudflare.com restent refusés. La validation du format ne prouve pas que le domaine est accessible : vérifier le lien depuis un autre appareil. L’enregistrement demande la synchronisation des annonces actives lorsque le bot Discord est activé ; contrôler le résultat sur Discord. Les anciens rappels et compositions ne sont pas automatiquement réédités.

## Raids et Donjons
Configurer séparément les salons, mentions, annonces et inscriptions de chaque module. Tester le salon puis enregistrer. Les annonces actives sont actualisées sans répéter la mention. Les comptes doivent être liés et les règles natives du site s’appliquent.

Le bouton Gérer la salle permet aux responsables autorisés d’accéder à la composition, aux déplacements et à la réserve, à la fermeture ou prolongation des inscriptions et à la finalisation. Les raids peuvent enregistrer un clear pour les participants sélectionnés ; les donjons ne le peuvent pas. La création de salles depuis Discord n’est pas documentée comme disponible.

## Contrôles
Tester les inscriptions, désinscriptions, menus privés, refus de permissions, salles fermées et mises à jour des annonces. Contrôler le journal en cas d’erreur. Les menus de gestion expirent ; rouvrir le menu si nécessaire. Pour les grandes compositions, finaliser le clear depuis le site si le bot le demande.

Pour installer le bot, consulter la documentation technique, catégorie Bot Discord.

## Liaison personnelle et diagnostic

Dans Configuration, activer la liaison Discord OAuth2 après avoir configuré l’URL de redirection et le Client Secret selon le guide technique d’installation. Tous les grades peuvent alors associer leur compte depuis leur profil. Désactiver les nouvelles associations ne supprime pas les liaisons existantes. Dans Convocations des rosters, utiliser le message privé de test avec son propre compte lié, indépendamment du CRON. Garder les convocations automatiques désactivées pendant la validation. La liaison et le MP de test ont été validés sous Docker.

## Convocations automatiques

Activer le module uniquement après le MP de test. Les membres concernés et liés reçoivent une convocation privée ; leurs réponses sont synchronisées avec Legacy. Les options permettent de gérer les modifications, annulations et rappels. Le diagnostic indique les convocations en attente, les comptes non liés et le dernier traitement. Le bouton de traitement manuel sert au dépannage (cinq envois maximum par cycle). En cas de retard, vérifier le service `roster-cron` sous Docker ou le planificateur de production. Les envois automatiques et modifications sont validés en local ; annulations et rappels restent à tester.

## Navigation et réglages

![Navigation réelle du Bot Discord, avant la refonte des cartes](assets/docs/bot-navigation.png)

Les sept onglets séparent les modules, le journal et la configuration. Les cartes de la vue d’ensemble reflètent les réglages enregistrés ; elles ne prouvent pas la connexion réelle à Discord. Utiliser le test de connexion dans Configuration.

![Exemple réel d’interrupteur désactivé dans Legacy, utilisé comme référence graphique](assets/docs/interrupteur-legacy.png)

Les interrupteurs d’activation sont verts lorsqu’ils sont actifs, gris sinon. Enregistrer ou cliquer sur Appliquer selon le formulaire. Les cases de confirmation restent des cases à cocher.

## Maintenance des convocations

Dans Convocations des rosters, activer Mode diagnostic puis Appliquer pour afficher les compteurs, le dernier traitement, le test MP et le traitement manuel. Ce réglage est désactivé par défaut et ne change pas les automatismes. Les compteurs décrivent les entrées suivies, pas uniquement les messages en attente.

![Bouton réel de traitement manuel et avertissement](assets/docs/traitement-manuel.png)

Le bouton peut envoyer des messages réels (cinq traitements maximum). Le désactiver visuellement en coupant le mode diagnostic après dépannage.

## Journal d’activité

La journalisation détaillée est désactivée par défaut. Activer puis Appliquer uniquement pour rechercher un problème. Les succès techniques marqués détaillés sont alors enregistrés ; les autres événements journalisés et les erreurs restent enregistrés même sans ce mode. Le journal ne constitue pas un historique exhaustif de toutes les actions Discord.

Les 50 entrées les plus récentes sont conservées, avec 10 entrées par page. Filtrer par module et statut ; les anciennes entrées sans classification sont indiquées comme non classées. Vider le journal nécessite une confirmation et supprime l’historique, pas les convocations. Les erreurs sont résumées sans réponse brute de Discord.

Les captures ci-dessus proviennent de l’installation de test avant la dernière refonte ; elles illustrent les commandes existantes, pas le rendu final complet.
