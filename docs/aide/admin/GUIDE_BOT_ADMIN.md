# Administration du bot Discord

Administration > Espace admin > Bot Discord. Configurer le site et les salons dans les onglets Configuration et Wars. Tester la connexion, enregistrer les réglages, choisir les mentions et rappels. Publier ou actualiser une annonce pour une War future. Consulter le journal en cas d’erreur. Les inscriptions Wars disposent d’un réglage indépendant dans l’onglet Wars. Les comptes doivent être liés manuellement ou via OAuth2 si activé. Les tests de refus et de désactivation restent à confirmer individuellement. Voir le guide Docker pour les commandes et l’architecture de l’intégration Discord pour les dépendances.

L’interrupteur général du bot est aussi disponible dans **Configurer le site → Fonctionnalités**. Sur une installation neuve, le bot démarre désactivé. À la première mise à jour qui introduit les interrupteurs, Legacy reprend l’ancien réglage général du bot. Si ce réglage était implicite, Legacy reprend l’activation d’après les modules déjà activés. Les mises à jour suivantes conservent le choix enregistré.

## Choisir les salons Discord

Dans **Configuration → Serveur Discord**, clique sur **Charger les salons et les rôles**. Dans chaque onglet, ouvre le menu du salon et saisis quelques lettres pour filtrer la liste. **Wars**, **Raids**, **Donjons**, **Actualités AION 2** et **Annonces de la légion** permettent de choisir un seul salon par destination. Dans **Équipement Daeva**, tu peux cocher plusieurs salons autorisés. La liste est triée par nom et la recherche conserve les sélections, même si elle les masque.

Si la liste est vide, tu peux saisir l’identifiant du salon. Pour une première installation, enregistre les identifiants du bot et le salon des Wars, puis charge la liste. Recharge-la après la création ou le renommage d’un salon. Les convocations de roster passent en message privé.

## Mode local / développement

Dans Administration > Espace admin > Bot Discord > Configuration, déplier **Configuration générale**, cocher « Activer le mode local / développement » puis enregistrer. Ce mode est actif par défaut si aucun réglage n’existe. Il désactive les boutons de navigation vers le site dans les annonces Wars, Raids et Donjons ainsi que dans les nouveaux rappels et compositions concernés. Les inscriptions, les permissions et la vérification des signatures restent indépendantes. Ce réglage ne démarre ni n’arrête Cloudflared ou Nginx.

Pour la production, renseigner le domaine HTTPS officiel, décocher le mode local et enregistrer. Les liens localhost, les adresses IP littérales et les domaines temporaires trycloudflare.com restent refusés. La validation du format ne prouve pas que le domaine est accessible : vérifier le lien depuis un autre appareil. L’enregistrement demande la synchronisation des annonces actives lorsque le bot Discord est activé ; contrôler le résultat sur Discord. Les anciens rappels et compositions ne sont pas automatiquement réédités.

## Raids et Donjons
Configurer séparément les salons, mentions, annonces et inscriptions de chaque module. Tester le salon puis enregistrer. Les annonces actives sont actualisées sans répéter la mention. Les comptes doivent être liés. Le site vérifie notamment le CP du personnage choisi si la salle fixe un minimum.

Le bouton Gérer la salle permet aux responsables autorisés d’accéder à la composition, aux déplacements et à la réserve, à la fermeture ou prolongation des inscriptions et à la finalisation. Les raids peuvent enregistrer un clear pour les participants sélectionnés ; les donjons ne le peuvent pas. La création depuis Discord est disponible avec /raid et /donjon après activation des commandes.

## Annonces du portail

Dans **Configurer le site → Bot Discord**, ouvre **Publications**, puis **Actualités AION 2** ou **Annonces de la légion**, sélectionne le salon textuel du module, puis enregistre. **Tester le salon Discord** envoie un vrai message de test sans mention. Chaque module a son propre interrupteur et son propre salon.

- **Actualités AION 2** relaie les nouveautés des flux officiels activés pour le portail. La première collecte prend les articles déjà présents comme référence.
- **Annonces de la légion** relaie les nouvelles annonces publiées dans **Activités → Annonces de la légion**. Tu peux choisir **Aucune**, **@everyone**, **@here** ou **Rôle personnalisé**. La mention s’applique uniquement à la première publication. Les corrections actualisent le même message et les retraits le suppriment.
- Le planificateur traite les envois. En cas de retard ou d’erreur, consulte **Diagnostic**.

![Réglages de mention des annonces de la légion avec l’option Rôle personnalisé.](assets/docs/bot-annonces-mentions.png)

## Diagnostic Discord

Quand la collecte est active, **File Discord** résume, par module, les envois **En attente**, **Échecs** et **À vérifier**. Ouvre **Consulter les envois à traiter** pour voir les erreurs et remettre un échec certain en file. Pour un envoi à vérifier, contrôle d’abord le salon Discord. **Mesures et événements détaillés** contient les durées, les appels API et les derniers passages du planificateur.

![File Discord dans le diagnostic avec les compteurs par module et le lien vers les envois à traiter.](assets/docs/bot-diagnostic-file.png)

Les mesures sont conservées au maximum sept jours ou 10 000 événements. Pour repartir de zéro, clique sur **Désactiver**, puis sur **Activer et repartir de zéro**. La réactivation réinitialise uniquement l’historique des mesures. Les envois en attente, en échec ou à vérifier restent dans la file. Quand la collecte est désactivée, le détail des envois en échec ou à vérifier reste accessible.

## Contrôles
Tester les inscriptions, désinscriptions, menus privés, refus de permissions, salles fermées et mises à jour des annonces. Contrôler le journal en cas d’erreur. Les menus de gestion expirent ; rouvrir le menu si nécessaire. Pour les grandes compositions, finaliser le clear depuis le site si le bot le demande.

## Commandes Discord

L’onglet **Bot Discord → Commandes Discord** rassemble les commandes par module. Active ou désactive individuellement /help, les six commandes Équipement Daeva, /integration, /raid et /donjon. Les liens **Configurer les accès** ouvrent les réglages de chaque module.

1. Active les modules voulus et règle leurs accès.
2. Choisis les commandes et clique sur **Enregistrer les commandes**.
3. Coche la confirmation, puis clique sur **Synchroniser les commandes Legacy** pour appliquer le choix sur le serveur Discord configuré. Répète cette opération après un changement de commandes ou d’activation de module.

Les choix existants sont repris. Les nouvelles commandes /raid et /donjon démarrent désactivées. La synchronisation ne supprime que les commandes précédemment enregistrées par Legacy, signale les conflits de noms et évite les appels de modification quand leur définition est déjà à jour. /help affiche en privé les commandes accessibles dans le salon, selon les permissions des modules, y compris les informations d’intégration pour un nouveau membre.

![Onglet Commandes Discord avec les interrupteurs et la synchronisation centralisée.](assets/docs/bot-commandes.png)

## Création de salles depuis Discord

1. Dans **Bot Discord → Activités → Raids** et **Donjons**, configure les salons et active les modules concernés. Enregistre.
2. Ouvre **Commandes Discord**, active /raid ou /donjon, enregistre puis synchronise.
3. Depuis le salon configuré, un membre lié et autorisé à créer une salle sur Legacy choisit l’activité et la difficulté dans les suggestions. Il peut préciser le titre, le départ, le CP minimum, la réserve et les notes. Pour un raid, il peut aussi choisir la durée des inscriptions, l’étape, l’objectif et l’acceptation des personnages déjà clear.
4. Le bot confirme la création en privé. La salle apparaît dans Legacy et son annonce rejoint la file d’attente Discord. Le créateur peut rejoindre ensuite avec le personnage de son choix.

Un délai de quinze secondes par compte s’applique aux deux commandes. Chaque interaction ne peut créer qu’une seule salle. La capacité et les restrictions viennent du catalogue et du formulaire commun. Les commandes concernent les activités du catalogue ; les donjons libres et les raids privés de roster se créent depuis le site.

![Configuration du module Raid dans la nouvelle rubrique Activités.](assets/docs/bot-raid-commandes.png)

## Équipement Daeva

Dans **Bot Discord → Communauté → Équipement Daeva**, choisis les salons autorisés et le rang Legacy requis. Pour limiter l’accès à certains rôles Discord, active le filtre et sélectionne un ou plusieurs rôles. Le membre doit en posséder au moins un. Quand le filtre est désactivé, Discord gère l’accès aux salons autorisés et les rôles sélectionnés restent enregistrés. Un compte Discord associé à un compte Legacy actif reste obligatoire. La réponse est éphémère par défaut et le délai entre deux commandes du même compte est de 5 secondes.

1. Dans **Bot Discord → Configuration**, ouvre **Serveur Discord** et clique sur **Charger les salons et les rôles**. Tu peux aussi saisir leurs identifiants dans l’onglet **Équipement Daeva**.
2. Active le module, sélectionne au moins un salon, puis enregistre.
3. Dans **Commandes Discord**, sélectionne les commandes Daeva souhaitées, enregistre et synchronise.
4. Choisis l’un de tes personnages et clique sur **Préparer les aperçus** pour voir les cartes sans les publier. Les fiches proviennent de **Mon stuff** et les images sont réutilisées tant que les données du personnage restent identiques.

![Réglages des accès et de la fréquence des commandes Équipement Daeva.](assets/docs/bot-daeva-commandes-acces.png)

L’option **membre** permet aux raid leads, officiers et admins de consulter la fiche d’un autre joueur en le choisissant par son pseudo Discord. Le bot vérifie que le compte Legacy du joueur est actif et lié à Discord. La fiche reste privée, même si les réponses de tes propres commandes sont publiques. Les boutons vérifient à nouveau les permissions à chaque clic.

L’onglet **Diagnostic** affiche les interactions, refus et résultats de rendu du module. La fiche de la commande est visible immédiatement, puis l’image peut la compléter sur le même message. Un HTTP 429 est consigné et le délai demandé par Discord est respecté.

Pour installer le bot, consulter la documentation technique, catégorie Bot Discord.

## Liaison personnelle et diagnostic

Dans Configuration, activer la liaison Discord OAuth2 après avoir configuré l’URL de redirection et le Client Secret selon le guide technique d’installation. Tous les grades peuvent alors associer leur compte depuis leur profil. Désactiver les nouvelles associations ne supprime pas les liaisons existantes. Dans **Messages privés → Convocations des rosters**, utiliser le message privé de test avec son propre compte lié, indépendamment du CRON. Garder les convocations automatiques désactivées pendant la validation. La liaison et le MP de test ont été validés sous Docker.

## Notifications privées des invitations individuelles

Dans **Bot Discord → Activités → Messages privés**, active les notifications par MP et choisis les types de salle concernés. Les MP sont facultatifs. Legacy enregistre immédiatement chaque invitation sur le site, même sans bot ni liaison Discord. Les réservations, invitations et réponses sur le site sont indépendantes de ces interrupteurs.

Le destinataire lié peut répondre depuis le MP si le bot et les notifications de cette activité sont actifs. La première réponse enregistrée sur Legacy ou sur Discord fait foi. Les réponses et annulations du site invalident immédiatement le lien avec la place. L’actualisation visuelle du MP dépend de la disponibilité de Discord. Le rappel à 24 h suit le réglage des convocations.

En cas d’échec de livraison, le responsable voit l’état sur la place et dans le journal. Préviens le membre de consulter **Salles** sur Legacy. Annule l’invitation uniquement si tu souhaites libérer la place.

## Notifications de changement de statut

Dans **Administration → Bot Discord → Activités → Messages privés**, active les MP de changement de statut, coche les activités voulues et enregistre le délai en heures (entier de 1 à 8 760). Au premier démarrage, le module est arrêté, les raids sont cochés, les donjons et les Abysses décochés, avec un délai de 24 h. Ces paramètres sont indépendants des invitations et des convocations.

Le changement doit être enregistré pendant la période choisie, borne de début incluse, strictement avant le départ d’une salle active et datée. Les inscriptions initiales, les départs et les échanges entre deux titulaires sont silencieux. Le réglage s’applique aux nouvelles transitions. Une désactivation annule les envois en attente pour les activités concernées.

Le planificateur Discord existant traite les MP. Pour les salles proches du départ, choisis une fréquence courte compatible avec ton hébergement. Si la salle est déjà commencée au prochain passage, Legacy écarte le message. Consulte le journal du bot et le diagnostic de la file en cas d’erreur. Une réponse réseau ambiguë après création du MP nécessite une vérification avant toute relance.

## Convocations automatiques

Activer le module uniquement après le MP de test. Les membres concernés et liés reçoivent une convocation privée ; leurs réponses sont synchronisées avec Legacy. Les options permettent de gérer les modifications, annulations et rappels. Le diagnostic indique les convocations en attente, les comptes non liés et le dernier traitement. Le bouton de traitement manuel sert au dépannage (cinq envois maximum par cycle). En cas de retard, vérifier le service `roster-cron` sous Docker ou le planificateur de production. Les envois automatiques et modifications sont validés en local ; annulations et rappels restent à tester.

## Navigation et réglages

Dans **Administration → Espace admin → Bot Discord**, la direction peut ouvrir chaque module depuis sa carte ou ses onglets.

- **Vue d’ensemble** affiche les états enregistrés. Pour tester la connexion, ouvre **Système → Configuration**.
- **Communauté** réunit l’intégration des membres, les comptes Legacy et l’équipement Daeva.
- **Activités** regroupe Wars, Raids, Donjons et Messages privés. Les convocations, invitations et changements de statut gardent leurs propres interrupteurs.
- **Publications** sépare les actualités AION 2 et les annonces de la légion.
- **Système** regroupe configuration, commandes Discord, diagnostic et journal d’activité.

Dans les grands formulaires, les raccourcis ouvrent la section choisie. Enregistre chaque réglage dans son formulaire avant de tester ou publier.

![Exemple réel d’interrupteur désactivé dans Legacy, utilisé comme référence graphique](assets/docs/interrupteur-legacy.png)

Les interrupteurs d’activation sont verts lorsqu’ils sont actifs, gris sinon. Enregistrer ou cliquer sur Appliquer selon le formulaire. Les cases de confirmation restent des cases à cocher.

## Maintenance des convocations

Dans Convocations des rosters, activer Mode diagnostic puis Appliquer pour afficher les compteurs, le dernier traitement, le test MP et le traitement manuel. Ce réglage est désactivé par défaut et ne change pas les automatismes. Les compteurs décrivent les entrées suivies, pas uniquement les messages en attente.

![Bouton réel de traitement manuel et avertissement](assets/docs/traitement-manuel.png)

Le bouton peut envoyer des messages réels (cinq traitements maximum). Le désactiver visuellement en coupant le mode diagnostic après dépannage.

## Intégration des membres

Dans **Configurer le site → Fonctionnalités**, active le Journal du Daeva. Ouvre ensuite **Bot Discord → Communauté → Intégration des membres**. Le module démarre désactivé ; les réglages enregistrés restent en vigueur après les mises à jour.

### Bienvenue en message privé

1. En production, renseigne l’adresse HTTPS publique. Configure l’application, son jeton et le serveur dans **Configuration**. Charge les salons et les rôles. Dans le [portail Discord](https://discord.com/developers/applications), sélectionne l’application de Bunny puis **Bot → Privileged Gateway Intents → Server Members Intent**. Active cette option et enregistre. La liste paginée des membres demande cet accès privilégié. Un bot vérifié peut devoir obtenir une autorisation supplémentaire.
2. Choisis un rôle dédié, par exemple Membre, attribué aux personnes qui ont accepté de recevoir cet accueil en MP. L’accord doit être explicite. L’activation de l’automatisation est facultative et initialement désactivée.
3. Enregistre le titre et le texte, vérifie l’aperçu puis utilise **Tester en MP** avec ton compte Discord associé. Le module, le Journal et le bot doivent être actifs. Les MP contiennent la bannière, le titre cliquable vers le Journal, les trois liens d’aide et le bouton de progression privée.
4. Le premier relevé complet du CRON sert de référence. Attends que l’état indique la surveillance active avant d’attribuer le rôle à un volontaire. Un retrait suivi d’une réattribution ne produit pas de deuxième accueil. Un changement de rôle déclencheur ou une réactivation relance le relevé de référence.
5. Pour répondre à un membre qui le demande, sélectionne son compte lié ou colle son identifiant Discord. Vérifie le destinataire avant l’envoi. En cas de tentative antérieure, vérifie le journal puis autorise explicitement le renvoi. Un test personnel ne valide aucune attribution.

![Accueil privé, rôle, aperçu, envoi manuel et publication facultative](assets/docs/bot-integration.png)

**Diagnostic.** En cas de refus 403 pendant le relevé, vérifie le serveur, la présence de Bunny et [l’accès à la liste des membres](https://docs.discord.com/developers/resources/guild#list-guild-members). Un refus en MP avec le code 50007 indique que Discord ne permet pas la livraison au destinataire. Vérifie le journal avant tout renvoi.

**Suivi.** Le planificateur existant interroge le serveur par pages de 1 000 membres et traite au plus cinq accueils par passage. Le délai dépend de sa fréquence et du nombre de pages. Un changement entièrement compris entre deux relevés peut échapper au suivi. La file et l’historique sont locaux. Les bots et les adhésions en attente sont exclus. Un refus de MP reste privé. Une limite HTTP 429 reporte le traitement, une livraison incertaine exige une vérification avant toute nouvelle tentative. Consulte **Système → Journal d’activité → Intégration des membres** et le diagnostic du CRON.

**Progression privée.** Le bouton de progression et `/integration` appliquent les droits du Journal au compte lié. Avant vérification, Bunny affiche les missions accessibles, les validations acquises et la prochaine étape. Les missions verrouillées ne livrent aucun détail privé. Sans liaison identifiable, Bunny propose l’inscription, l’aide Discord et les tutoriels. Une fois la vérification accordée, la prochaine consultation reprend la progression existante.

**Salon facultatif.** Choisis un salon uniquement pour le message permanent et la commande /integration. Les cases de sélection des boutons filtrent la publication en salon. Confirme le test dans le salon, puis publie ou actualise le message sur place. Vérifie ensuite le contenu sur Discord. Si tu changes de salon, retire d’abord l’ancien message. Pour activer /integration, enregistre la commande puis synchronise-la dans **Commandes Discord**. La progression y est privée.

Une ancienne publication peut contenir un texte antérieur à la mise à jour. Un rappel apparaît si la migration a corrigé le message enregistré et qu’une référence existe. Après avoir vérifié le lien et le texte, choisis **Actualiser le message permanent**. Les messages privés déjà reçus restent dans l’historique du destinataire.

[Liste des membres Discord](https://docs.discord.com/developers/resources/guild#list-guild-members) · [Règles Discord sur les messages privés](https://support-dev.discord.com/hc/en-us/articles/8563934450327-Discord-Developer-Policy)

En cas d’envoi incertain, vérifie le salon avant de rattacher le message retrouvé ou de libérer la réservation. Les actions manuelles apparaissent dans le journal d’activité, et les interactions dans le diagnostic.

## Comptes Legacy

Dans **Bot Discord → Communauté → Comptes Legacy**, la direction peut activer les alertes pour les officiers. Les deux alertes sont indépendantes et désactivées par défaut. Elles fonctionnent indépendamment du Journal du Daeva, des MP d’accueil et de la liaison Discord du nouvel inscrit.

1. Active Bunny. En production, renseigne l’adresse HTTPS publique pour le bouton de vérification. En mode local, les tests et les alertes restent possibles avec les liens vers Legacy désactivés. Enregistre puis charge les salons et les rôles depuis **Configuration**.
2. Sur Discord, réserve le salon aux officiers. Refuse **Voir le salon** à `@everyone` et contrôle les accès hérités, les droits administrateur et les [dérogations Discord](https://docs.discord.com/developers/topics/permissions#permission-overwrites) par rôle et par membre. Bunny doit pouvoir voir le salon, envoyer des messages et intégrer des liens.
3. Sélectionne le salon et, si nécessaire, un rôle que Bunny peut mentionner. Confirme les accès, active les notifications et enregistre. Bunny contrôle le serveur et le refus explicite à `@everyone` à l’enregistrement actif et avant chaque envoi.
4. Vérifie l’aperçu puis confirme **Envoyer un test**. Le test utilise le salon enregistré et un exemple fictif sans mention. Attends 30 secondes entre deux tests.

**Suppressions.** Coche « Notifier les suppressions de comptes » pour utiliser le même salon sans mention de rôle. Après une suppression confirmée sur le site, Bunny indique les pseudos du compte et de l’auteur connecté ainsi que la date et l’heure. L’envoi se fait une fois après validation en base. Une erreur laisse le compte supprimé et une trace dans le journal. Vérifie le salon avant toute intervention. L’aperçu de suppression utilise des pseudos fictifs.

**Inscriptions.** Seules les nouvelles inscriptions réussies via le formulaire du site entrent dans la file. Le planificateur traite jusqu’à cinq alertes par passage. Le message indique le pseudo, la date et l’heure de création, le personnage principal si disponible, la liaison Discord et la vérification au moment de l’envoi. **Comptes à vérifier** ouvre la page réservée aux officiers après connexion.

Consulte **Système → Journal d’activité → Comptes Legacy** en cas d’échec. En cas de 403, vérifie les droits de Bunny sur le salon et sur le rôle mentionné. Pour les inscriptions, Bunny reporte les limitations Discord et évite de renvoyer automatiquement un message quand sa réception est incertaine. Vérifie alors le salon avant toute intervention. Désactiver les inscriptions ou changer de destination annule les alertes en attente.

**Suivi des inscriptions.** Une création réussie ajoute une entrée `signup_queued` au journal de Bunny. La carte des comptes indique le nombre d’alertes en attente ou en cours. Un test manuel envoie uniquement un exemple fictif. Il laisse les inscriptions en file.

Sous Docker Compose, le service `roster-cron` exécute aussi `php bin/discord.php registrations-cron` à chaque cycle, avec une pause de 60 secondes entre les cycles. Lors d’une mise à jour, la nouvelle commande nécessite la recréation de ce service. Vérifie la file avant de le relancer, car les alertes déjà en attente seront envoyées. Sur hébergement mutualisé, le planificateur général existant inclut déjà cette tâche. Les deux chemins partagent la réservation des travaux SQLite. Dans le journal, `signup_sent` confirme l’envoi et `signup_error` signale un incident.

## Journal d’activité

La journalisation détaillée est désactivée par défaut. Activer puis Appliquer uniquement pour rechercher un problème. Les succès techniques marqués détaillés sont alors enregistrés ; les autres événements journalisés et les erreurs restent enregistrés même sans ce mode. Le journal ne constitue pas un historique exhaustif de toutes les actions Discord.

Les 50 entrées les plus récentes sont conservées, avec 10 entrées par page. Filtrer par module et statut ; les anciennes entrées sans classification sont indiquées comme non classées. Vider le journal nécessite une confirmation et supprime l’historique, pas les convocations. Les erreurs sont résumées sans réponse brute de Discord.

Les captures ci-dessus proviennent de l’installation de test avant la dernière refonte ; elles illustrent les commandes existantes, pas le rendu final complet.
