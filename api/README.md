# Site personnel de LUMINGU Alfred

Site vitrine et librairie numérique de LUMINGU Alfred.

Ce projet a pour objectif de présenter le parcours de l'auteur, ses publications et de permettre la vente sécurisée de ses livres numériques.

## 1. Technologies

- PHP 7.4 ou supérieur.
- MySQL 8+ ou MariaDB compatible.
- HTML5 et CSS3.
- PDO pour les connexions à la base de données.
- HTTPS obligatoire en production.

## 2. Structure du projet

- `admin/` : espace d'administration.
- `assets/` : feuilles de style et ressources graphiques.
- `database/` : structure et migrations de la base de données.
- `includes/` : configuration et initialisation du site.
- `tools/` : outils de configuration initiale.
- `index.php` : page d'accueil publique.
- `livre.php` : présentation détaillée d'un ouvrage.

D'autres fichiers et modules seront ajoutés progressivement pendant le développement.

## 3. Configuration locale

Le site utilise une base MySQL nommée `lumingu_db` en environnement local.

Les paramètres locaux sont définis dans :

`includes/config.php`

Le fichier `includes/config.example.php`, s'il est présent, est uniquement un modèle. Il ne doit contenir aucun véritable mot de passe.

## 4. Configuration de production

En production, les identifiants MySQL doivent être conservés dans un fichier privé situé en dehors du répertoire public du site.

Le fichier privé attendu est :

`lumingu_config.php`

Il doit définir les constantes suivantes :

- `DB_HOST`
- `DB_NAME`
- `DB_USER`
- `DB_PASS`

Les clés de paiement et les identifiants SMTP devront également être conservés hors du répertoire public.

## 5. Base de données

Le fichier `database/schema.sql` décrit la structure prévue pour la version complète du site.

Il prévoit notamment :

- les administrateurs ;
- les tentatives de connexion ;
- le profil de l'auteur ;
- les livres ;
- les commandes ;
- les lignes de commande ;
- les paiements ;
- les événements webhook ;
- les jetons de téléchargement ;
- le journal des e-mails.

**Attention :** la base de données locale possède déjà des tables et des migrations ont été appliquées.

Ne pas importer directement `database/schema.sql` dans une base existante sans avoir préparé et vérifié une migration adaptée.

Toute modification future de la structure devra être harmonisée avec les fichiers PHP concernés.

## 6. Sécurité

Les mesures de sécurité prévues comprennent :

- protection des sessions ;
- expiration des sessions administrateur après cinq minutes d'inactivité ;
- protection CSRF ;
- mots de passe hachés ;
- requêtes SQL préparées ;
- limitation des tentatives de connexion ;
- protection des fichiers sensibles ;
- stockage privé des documents PDF ;
- confirmation des paiements par webhook signé ;
- protection des liens de téléchargement.

Le dossier `tools/` doit être supprimé après la création du premier administrateur. Il ne doit pas être conservé sur l'hébergement de production.

## 7. Paiement et livraison numérique

L'intégration complète d'OPGateway reste à finaliser.

Avant toute vente réelle, il faudra notamment :

1. intégrer le SDK PHP officiel ;
2. configurer les clés de production ;
3. créer le système de commandes ;
4. intégrer le paiement ;
5. sécuriser et tester le webhook ;
6. envoyer les e-mails de confirmation ;
7. générer les liens de téléchargement protégés ;
8. protéger les fichiers PDF ;
9. tester le parcours complet d'achat.

Les paiements ne sont pas encore activés.

## 8. Préparation à l'hébergement

Avant la mise en ligne, vérifier :

- la compatibilité PHP et MySQL ;
- l'activation de PDO MySQL, cURL et JSON ;
- la configuration SMTP ;
- la disponibilité du HTTPS ;
- l'accès aux fichiers privés hors de `public_html` ;
- l'importation contrôlée de la base de données ;
- la configuration des clés de production ;
- le fonctionnement du webhook OPTGateway ;
- la réception des e-mails ;
- le téléchargement sécurisé des livres.

## 9. État du projet

Le site est actuellement en cours de développement.

La mise en production ne sera autorisée qu'après :

- la finalisation des modules publics et administratifs ;
- l'intégration du système de commande ;
- l'intégration du paiement OPTGateway ;
- la sécurisation de la livraison des PDF ;
- l'harmonisation de la base de données ;
- l'audit de sécurité ;
- les tests complets sur l'hébergement.

**Aucune vente réelle ne doit être activée avant la validation de l'ensemble de ces étapes.**