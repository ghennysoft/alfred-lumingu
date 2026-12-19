USE lumingu_db;

-- 1. Compléter la table des administrateurs
ALTER TABLE administrateurs
    ADD COLUMN actif TINYINT(1) NOT NULL DEFAULT 1,
    ADD COLUMN derniere_connexion DATETIME DEFAULT NULL,
    ADD COLUMN modifie_le TIMESTAMP DEFAULT CURRENT_TIMESTAMP
        ON UPDATE CURRENT_TIMESTAMP;


-- 2. Compléter la table des commandes
ALTER TABLE commandes
    ADD COLUMN adresse_ip_hash CHAR(64) DEFAULT NULL,
    ADD COLUMN modifie_le TIMESTAMP DEFAULT CURRENT_TIMESTAMP
        ON UPDATE CURRENT_TIMESTAMP;

-- Ajouter le statut Annulée sans supprimer les statuts existants
ALTER TABLE commandes
    MODIFY COLUMN statut ENUM(
        'En attente',
        'Payée',
        'Échec',
        'Remboursée',
        'Annulée'
    ) NOT NULL DEFAULT 'En attente';


-- 3. Compléter les jetons de téléchargement
ALTER TABLE jetons_telechargement
    ADD COLUMN limite_telechargements INT UNSIGNED NOT NULL DEFAULT 5,
    ADD COLUMN dernier_telechargement DATETIME DEFAULT NULL,
    ADD COLUMN desactive TINYINT(1) NOT NULL DEFAULT 0,
    ADD COLUMN cree_le TIMESTAMP DEFAULT CURRENT_TIMESTAMP;


-- 4. Compléter le profil
ALTER TABLE profil
    ADD COLUMN modifie_le TIMESTAMP DEFAULT CURRENT_TIMESTAMP
        ON UPDATE CURRENT_TIMESTAMP;