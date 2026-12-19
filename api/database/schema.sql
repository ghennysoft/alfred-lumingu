-- ============================================================
-- SITE PERSONNEL DE LUMINGU ALFRED
-- Structure de base de données - Version de production
-- Compatible MySQL 8+ et MariaDB récent
-- ============================================================

SET NAMES utf8mb4;
SET FOREIGN_KEY_CHECKS = 0;


-- ============================================================
-- 1. ADMINISTRATEURS
-- ============================================================

CREATE TABLE administrateurs (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    nom VARCHAR(120) NOT NULL,
    email VARCHAR(190) NOT NULL UNIQUE,
    mot_de_passe VARCHAR(255) NOT NULL,
    actif TINYINT(1) NOT NULL DEFAULT 1,
    derniere_connexion DATETIME DEFAULT NULL,
    cree_le TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    modifie_le TIMESTAMP DEFAULT CURRENT_TIMESTAMP
        ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


-- ============================================================
-- 2. TENTATIVES DE CONNEXION ADMINISTRATEUR
-- ============================================================

CREATE TABLE tentatives_connexion (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    identifiant_hash CHAR(64) NOT NULL,
    adresse_ip_hash CHAR(64) NOT NULL,
    tentatives INT UNSIGNED NOT NULL DEFAULT 1,
    derniere_tentative DATETIME NOT NULL,
    bloque_jusqua DATETIME DEFAULT NULL,
    cree_le TIMESTAMP DEFAULT CURRENT_TIMESTAMP,

    INDEX idx_identifiant (identifiant_hash),
    INDEX idx_adresse_ip (adresse_ip_hash),
    INDEX idx_blocage (bloque_jusqua)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


-- ============================================================
-- 3. PROFIL ET INFORMATIONS DU SITE
-- ============================================================

CREATE TABLE profil (
    cle VARCHAR(100) PRIMARY KEY,
    valeur TEXT DEFAULT NULL,
    modifie_le TIMESTAMP DEFAULT CURRENT_TIMESTAMP
        ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


INSERT INTO profil (cle, valeur) VALUES
('nom_site', 'LUMINGU Alfred | Auteur'),
('accroche', 'Des réflexions sur la gouvernance, la démocratie et le développement de la RDC et de l’Afrique subsaharienne.'),
('biographie', ''),
('parcours_academique', ''),
('parcours_professionnel', ''),
('photo_auteur', ''),
('email_public', ''),
('telephone', ''),
('adresse', ''),
('whatsapp', ''),
('description_site', 'Site officiel de LUMINGU Alfred, auteur.'),
('monnaie_defaut', 'USD');


-- ============================================================
-- 4. LIVRES
-- ============================================================

CREATE TABLE livres (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    titre VARCHAR(255) NOT NULL,
    sous_titre VARCHAR(255) DEFAULT NULL,
    description TEXT NOT NULL,
    prix DECIMAL(10,2) NOT NULL DEFAULT 0.00,
    prix_devise CHAR(3) NOT NULL DEFAULT 'USD',
    couverture VARCHAR(500) DEFAULT NULL,
    fichier_pdf_prive VARCHAR(500) DEFAULT NULL,
    actif TINYINT(1) NOT NULL DEFAULT 1,
    ordre INT NOT NULL DEFAULT 0,
    cree_le TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    modifie_le TIMESTAMP DEFAULT CURRENT_TIMESTAMP
        ON UPDATE CURRENT_TIMESTAMP,

    INDEX idx_livres_actifs (actif, ordre),
    INDEX idx_livres_titre (titre)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


-- ============================================================
-- 5. COMMANDES
-- ============================================================

CREATE TABLE commandes (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    reference VARCHAR(60) NOT NULL UNIQUE,
    nom_client VARCHAR(160) NOT NULL,
    email_client VARCHAR(190) NOT NULL,
    total DECIMAL(10,2) NOT NULL,
    devise CHAR(3) NOT NULL DEFAULT 'USD',

    statut ENUM(
        'En attente',
        'Payée',
        'Échec',
        'Remboursée',
        'Annulée'
    ) NOT NULL DEFAULT 'En attente',

    reference_paiement VARCHAR(190) DEFAULT NULL,
    adresse_ip_hash CHAR(64) DEFAULT NULL,
    cree_le TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    modifie_le TIMESTAMP DEFAULT CURRENT_TIMESTAMP
        ON UPDATE CURRENT_TIMESTAMP,

    INDEX idx_commandes_email (email_client),
    INDEX idx_commandes_statut (statut),
    INDEX idx_commandes_date (cree_le),
    INDEX idx_reference_paiement (reference_paiement)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


-- ============================================================
-- 6. LIVRES CONTENUS DANS LES COMMANDES
-- ============================================================

CREATE TABLE commande_livres (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    commande_id BIGINT UNSIGNED NOT NULL,
    livre_id INT UNSIGNED DEFAULT NULL,

    titre_snapshot VARCHAR(255) NOT NULL,
    prix_snapshot DECIMAL(10,2) NOT NULL,

    cree_le TIMESTAMP DEFAULT CURRENT_TIMESTAMP,

    CONSTRAINT fk_commande_livres_commande
        FOREIGN KEY (commande_id)
        REFERENCES commandes(id)
        ON DELETE CASCADE,

    CONSTRAINT fk_commande_livres_livre
        FOREIGN KEY (livre_id)
        REFERENCES livres(id)
        ON DELETE SET NULL,

    INDEX idx_commande_livres (commande_id),
    INDEX idx_livre_commande (livre_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


-- ============================================================
-- 7. PAIEMENTS OPTGATEWAY
-- ============================================================

CREATE TABLE paiements (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    commande_id BIGINT UNSIGNED NOT NULL,

    fournisseur VARCHAR(50) NOT NULL DEFAULT 'OPTGateway',
    reference_transaction VARCHAR(190) DEFAULT NULL,
    reference_session VARCHAR(190) DEFAULT NULL,

    montant DECIMAL(10,2) NOT NULL,
    devise CHAR(3) NOT NULL DEFAULT 'USD',

    statut ENUM(
        'Créé',
        'En attente',
        'Réussi',
        'Échoué',
        'Remboursé'
    ) NOT NULL DEFAULT 'Créé',

    url_paiement TEXT DEFAULT NULL,
    date_confirmation DATETIME DEFAULT NULL,
    details LONGTEXT DEFAULT NULL,

    cree_le TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    modifie_le TIMESTAMP DEFAULT CURRENT_TIMESTAMP
        ON UPDATE CURRENT_TIMESTAMP,

    CONSTRAINT fk_paiements_commande
        FOREIGN KEY (commande_id)
        REFERENCES commandes(id)
        ON DELETE RESTRICT,

    UNIQUE KEY uq_reference_transaction (reference_transaction),
    INDEX idx_paiements_commande (commande_id),
    INDEX idx_paiements_statut (statut)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


-- ============================================================
-- 8. EVENEMENTS WEBHOOK
-- ============================================================

CREATE TABLE webhook_evenements (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,

    fournisseur VARCHAR(50) NOT NULL DEFAULT 'OPTGateway',
    identifiant_evenement VARCHAR(190) NOT NULL,
    reference_transaction VARCHAR(190) DEFAULT NULL,

    type_evenement VARCHAR(120) DEFAULT NULL,
    signature_verifiee TINYINT(1) NOT NULL DEFAULT 0,
    traite TINYINT(1) NOT NULL DEFAULT 0,

    nombre_tentatives INT UNSIGNED NOT NULL DEFAULT 0,
    contenu LONGTEXT DEFAULT NULL,
    erreur TEXT DEFAULT NULL,

    date_traitement DATETIME DEFAULT NULL,
    cree_le TIMESTAMP DEFAULT CURRENT_TIMESTAMP,

    UNIQUE KEY uq_evenement_fournisseur (
        fournisseur,
        identifiant_evenement
    ),

    INDEX idx_webhook_transaction (reference_transaction),
    INDEX idx_webhook_traite (traite)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


-- ============================================================
-- 9. JETONS DE TELECHARGEMENT SECURISES
-- ============================================================

CREATE TABLE jetons_telechargement (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,

    commande_livre_id BIGINT UNSIGNED NOT NULL,
    jeton_hash CHAR(64) NOT NULL UNIQUE,

    expire_le DATETIME NOT NULL,
    telechargements INT UNSIGNED NOT NULL DEFAULT 0,
    limite_telechargements INT UNSIGNED NOT NULL DEFAULT 5,

    dernier_telechargement DATETIME DEFAULT NULL,
    desactive TINYINT(1) NOT NULL DEFAULT 0,

    cree_le TIMESTAMP DEFAULT CURRENT_TIMESTAMP,

    CONSTRAINT fk_jetons_commande_livre
        FOREIGN KEY (commande_livre_id)
        REFERENCES commande_livres(id)
        ON DELETE CASCADE,

    INDEX idx_jetons_expiration (expire_le)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


-- ============================================================
-- 10. JOURNAL DES E-MAILS
-- ============================================================

CREATE TABLE journal_emails (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,

    commande_id BIGINT UNSIGNED DEFAULT NULL,
    destinataire VARCHAR(190) NOT NULL,
    sujet VARCHAR(255) NOT NULL,

    statut ENUM(
        'En attente',
        'Envoyé',
        'Échec'
    ) NOT NULL DEFAULT 'En attente',

    erreur TEXT DEFAULT NULL,
    date_envoi DATETIME DEFAULT NULL,
    cree_le TIMESTAMP DEFAULT CURRENT_TIMESTAMP,

    CONSTRAINT fk_emails_commande
        FOREIGN KEY (commande_id)
        REFERENCES commandes(id)
        ON DELETE SET NULL,

    INDEX idx_emails_statut (statut),
    INDEX idx_emails_commande (commande_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


-- ============================================================
-- FIN DE LA STRUCTURE
-- ============================================================

SET FOREIGN_KEY_CHECKS = 1;