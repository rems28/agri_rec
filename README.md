## agri_rec s'installe simplement dans le DocumentRoot de votre serveur Web.

### Ce projet fonctionne correctement sur Debian 13 et PHP 8.4.

### En cas d'exposition extérieure à votre réseau local, veuillez à vous assurer de configurer votre serveur Web pour que la communication soit sécurisée.

Le couple utilisateur /mot de passe est à créer à la première connexion.
Vous serez normalement guidé pendant le processus.

Le projet a pour but d'enregistrer simplement ses interventions culturales dans des formulaires simples.

En utilisant l'impression PDF, vous exporterez sous un format commun les visualisations des interventions d'engrais et de phytosanitaires.

Le projet ne réalise absolument aucun contrôle sur les mélanges ou si la matière active utilisée est autorisée ou non, vous devrez vous en assurer via les sites comme https://melanges.arvalisinstitutduvegetal.fr/ et https://ephy.anses.fr/ à minima.

Le projet n'a aucune connaissance de votre plan prévisionnel de fumure, veuillez à respecter celui ci lors de vos enregistrements.

### Sécurité

- Tous les formulaires sont protégés contre les attaques CSRF (jeton de session vérifié à chaque envoi). La déconnexion se fait par le bouton « Déconnexion » (POST).
- La session est régénérée à la connexion, le cookie est `HttpOnly` / `SameSite=Lax` (et `Secure` en HTTPS) et expire après 2 h d'inactivité.
- Le mode debug est désactivé par défaut : aucune erreur technique n'est affichée à l'écran (elles vont dans le journal PHP). Pour l'activer en développement uniquement, définir la variable d'environnement `AGRIREC_DEBUG=1`.
- La synchronisation des produits publics (`produits-publics.php`) n'est accessible qu'aux utilisateurs connectés ou en ligne de commande (`php produits-publics.php`, par exemple via cron).

### Contrôle des saisies

Les formats sont vérifiés côté serveur avant enregistrement (un message explique l'erreur le cas échéant) :

- N° SIRET : 14 chiffres avec clé de contrôle (exploitation et intervenants externes) ;
- N° d'AMM : 7 chiffres (annexe II de l'arrêté du 24 décembre 2025) ;
- dates et heures valides, fin d'intervention postérieure au début ;
- pourcentage de parcelle traité entre 0 (exclu) et 100, décimales acceptées (virgule ou point) ;
- surfaces, quantités et volumes strictement positifs ; parcelle, produit, engrais et intervenant existants.

Les données déjà enregistrées ne sont pas modifiées : un enregistrement ancien non conforme (ex. AMM à 6 chiffres) devra être corrigé lors de sa prochaine modification.
