# Portabilité vers d’autres jeux

Objectif d’architecture, pas une fonctionnalité livrée : séparer les comptes, permissions, salles, inscriptions, planification et Discord des classes, rôles, statistiques, avatars et catalogues spécifiques au jeu.

- Utiliser des paramètres d’installation plutôt que des domaines codés en dur.
- Réutiliser les catalogues et permissions existants plutôt que les dupliquer.
- Isoler les intégrations AION 2 et les illustrations spécifiques.
- Conserver les secrets et les données propres à chaque installation.

> [!NOTE]
> Le moteur actuel reste dédié à AION 2. Une adaptation à un autre jeu nécessitera un audit et des tests spécifiques.
