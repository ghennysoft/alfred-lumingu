USE lumingu_db;

-- 1. Gestion des tentatives de connexion
CREATE TABLE IF NOT EXISTS tentatives_connexion (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    identifiant_hash CHAR(64) NOT NULL,
    adresse_ip_hash CHAR(64) NOT NULL,
    tentatives INT UNSIGNED NOT NULL DEFAULT 1,
    derniere_tentative DATETIME NOT NULL,
    bloque_jusqua DATETIME DEFAULT NULL,
    cree_le TIMESTAMP DEFAULT CURRENT_TIMESTAMP,

    UNIQUE KEY uq_identifiant_adresse (
        identifiant_hash,
        adresse_ip_hash
    ),

    INDEX idx_blocage (bloque_jusqua)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
COLLATE=utf8mb4_unicode_ci;


-- 2. Historique des paiements
CREATE TABLE IF NOT EXISTS paiements (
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

    UNIQUE KEY uq_reference_transaction (reference_transaction),
    INDEX idx_paiements_commande (commande_id),
    INDEX idx_paiements_statut (statut),

    CONSTRAINT fk_paiements_commande
        FOREIGN KEY (commande_id)
        REFERENCES commandes(id)
        ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
COLLATE=utf8mb4_unicode_ci;


-- 3. Réception des notifications OPTGateway
CREATE TABLE IF NOT EXISTS webhook_evenements (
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
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
COLLATE=utf8mb4_unicode_ci;


-- 4. Journal des e-mails
CREATE TABLE IF NOT EXISTS journal_emails (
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

    INDEX idx_emails_statut (statut),
    INDEX idx_emails_commande (commande_id),

    CONSTRAINT fk_emails_commande
        FOREIGN KEY (commande_id)
        REFERENCES commandes(id)
        ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
COLLATE=utf8mb4_unicode_ci;