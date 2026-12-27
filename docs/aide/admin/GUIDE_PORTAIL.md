# Portail et transfert de contenu

Le portail et les annonces de la Légion s’activent séparément dans **Administration → Configurer le site → Fonctionnalités**. Le portail désactivé reste accessible en aperçu aux officiers.

## Dispositions Public et Membres

Dans **Administration → Personnaliser l’accueil → Disposition de l’accueil**, choisis **Public** pour les visiteurs ou **Membres** pour les comptes connectés. Place les blocs, choisis leurs dimensions, enregistre puis ouvre **Prévisualiser la disposition**.

![Deux dispositions pour l’accueil.](assets/docs/portail-dispositions.png)

Les inscriptions et les événements de la légion sont réservés aux membres. Les autres blocs suivent leurs réglages de visibilité. Les actualités AION 2 ont trois onglets et le badge **Nouveau** signale les annonces publiées depuis moins de 24 heures.

## Actualités de la légion

Dans **Activités → Annonces de la légion**, clique sur **Nouvelle annonce**, renseigne le titre et le texte, puis publie. La corbeille rouge permet de supprimer une annonce publiée après confirmation. Les administrateurs, officiers et raid leads peuvent publier et supprimer les annonces. Un clic sur un titre ouvre la page de lecture.

Si le module **Annonces de la légion** du [bot Discord](GUIDE_BOT_ADMIN.md#annonces-du-portail) est actif, le planificateur envoie les nouvelles annonces dans le salon configuré. Une modification actualise le même message et un retrait le supprime sur Discord.

## Bannière, emblème et hymne

1. Ouvre la carte correspondante dans **Personnaliser l’accueil**.
2. Choisis un fichier disponible ou ajoute un fichier depuis ton appareil.
3. Prévisualise le fichier, puis clique sur **Utiliser ce fichier**.
4. Règle la visibilité du média pour les visiteurs et les rôles concernés.

La bannière et l’emblème acceptent JPG, PNG ou WebP jusqu’à 2 Mio. L’hymne accepte les MP3 jusqu’à 10 Mo. Dans l’administration des raids et donjons, le sélecteur d’illustrations permet de réutiliser une image du dossier de l’activité.

## Fichiers stockés et corbeille

Dans **Administration → Configurer le site → Fichiers stockés**, sélectionne un dossier. Coche les médias inutilisés, puis clique sur **Mettre la sélection à la corbeille**. Les médias actifs et les ressources fournies avec le site sont protégés. La corbeille permet de restaurer un fichier ou de le supprimer définitivement après confirmation.

## Transfert ZIP

Ouvre **Fichiers stockés → Transfert de contenu** avec un compte administrateur.

![Deux exports et un formulaire d’import commun.](assets/docs/portail-transfert.png)

- **Exporter le catalogue** transfère les raids et donjons sélectionnés, leurs réglages, dont le CP minimum par défaut, et leurs illustrations associées.
- **Exporter les dossiers** transfère les fichiers compatibles des dossiers cochés.

Dépose le ZIP une fois, clique sur **Analyser**, puis sélectionne les éléments à reprendre. En cas de conflit d’activité, tu peux l’ignorer, créer une copie ou remplacer sa description, son illustration et son ordre après confirmation. Si une instance manque, crée-la dans **Configurer les activités → Listes**, puis analyse de nouveau le ZIP.

Les comptes, salles existantes, inscriptions et historiques restent sur leur installation. Le transfert est limité à 24 Mio de médias par archive et 8 Mio par fichier. Les illustrations associées aux raids et donjons sont limitées à 5 Mio chacune.
