USE lumingu_db;

-- Retirer temporairement l'ancienne relation
ALTER TABLE commande_livres
    DROP FOREIGN KEY commande_livres_ibfk_2;

-- Autoriser une ligne de commande à conserver
-- son historique même si le livre est supprimé
ALTER TABLE commande_livres
    MODIFY COLUMN livre_id INT UNSIGNED DEFAULT NULL;

-- Recréer la relation avec la bonne règle
ALTER TABLE commande_livres
    ADD CONSTRAINT fk_commande_livres_livre
    FOREIGN KEY (livre_id)
    REFERENCES livres(id)
    ON DELETE SET NULL
    ON UPDATE RESTRICT;