<?php
declare(strict_types=1);

/**
 * SYSTÈME CENTRALISÉ D'ENVOI DES E-MAILS
 * Site personnel de LUMINGU Alfred
 *
 * Fonctions :
 * - Chiffrement AES-256-GCM du contenu des e-mails.
 * - Déchiffrement sécurisé.
 * - Enregistrement dans la file d'attente MySQL.
 * - Envoi avec PHPMailer.
 * - Gestion des erreurs et des tentatives.
 */

use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception as MailerException;

/**
 * Vérifie que la clé de chiffrement est correctement configurée.
 */
function obtenirCleChiffrementEmail(): string
{
    if (!defined('EMAIL_ENCRYPTION_KEY')) {
        throw new RuntimeException(
            'La clé de chiffrement des e-mails est absente.'
        );
    }

    $cle = hex2bin(EMAIL_ENCRYPTION_KEY);

    if ($cle === false || strlen($cle) !== 32) {
        throw new RuntimeException(
            'La clé de chiffrement des e-mails est invalide.'
        );
    }

    return $cle;
}

/**
 * Chiffre un contenu avec AES-256-GCM.
 */
function chiffrerContenuEmail(string $contenu): string
{
    $cle = obtenirCleChiffrementEmail();

    $iv = random_bytes(12);
    $tag = '';

    $contenuChiffre = openssl_encrypt(
        $contenu,
        'aes-256-gcm',
        $cle,
        OPENSSL_RAW_DATA,
        $iv,
        $tag
    );

    if ($contenuChiffre === false) {
        throw new RuntimeException(
            'Impossible de chiffrer le contenu de l’e-mail.'
        );
    }

    return json_encode([
        'version' => 1,
        'iv' => base64_encode($iv),
        'tag' => base64_encode($tag),
        'contenu' => base64_encode($contenuChiffre)
    ], JSON_THROW_ON_ERROR);
}

/**
 * Déchiffre un contenu enregistré dans la file d'attente.
 */
function dechiffrerContenuEmail(string $donnees): string
{
    $cle = obtenirCleChiffrementEmail();

    $structure = json_decode(
        $donnees,
        true,
        512,
        JSON_THROW_ON_ERROR
    );

    if (
        !is_array($structure)
        || ($structure['version'] ?? null) !== 1
        || empty($structure['iv'])
        || empty($structure['tag'])
        || empty($structure['contenu'])
    ) {
        throw new RuntimeException(
            'Les données chiffrées de cet e-mail sont invalides.'
        );
    }

    $iv = base64_decode($structure['iv'], true);
    $tag = base64_decode($structure['tag'], true);
    $contenu = base64_decode($structure['contenu'], true);

    if (
        $iv === false
        || $tag === false
        || $contenu === false
        || strlen($iv) !== 12
        || strlen($tag) !== 16
    ) {
        throw new RuntimeException(
            'Les données de chiffrement sont corrompues.'
        );
    }

    $resultat = openssl_decrypt(
        $contenu,
        'aes-256-gcm',
        $cle,
        OPENSSL_RAW_DATA,
        $iv,
        $tag
    );

    if ($resultat === false) {
        throw new RuntimeException(
            'Impossible de déchiffrer le contenu de cet e-mail.'
        );
    }

    return $resultat;
}

/**
 * Ajoute un e-mail chiffré dans la file d'attente.
 *
 * L'identifiant d'idempotence empêche les doublons.
 */
function mettreEmailEnFile(
    PDO $pdo,
    int $commandeId,
    string $destinataire,
    string $sujet,
    string $contenu,
    string $cleIdempotence
): int {

    if ($commandeId <= 0) {
        throw new InvalidArgumentException('Commande invalide.');
    }

    if (!filter_var($destinataire, FILTER_VALIDATE_EMAIL)) {
        throw new InvalidArgumentException('Adresse e-mail invalide.');
    }

    if (trim($sujet) === '' || trim($contenu) === '') {
        throw new InvalidArgumentException(
            'Le sujet et le contenu sont obligatoires.'
        );
    }

    if (!preg_match('/^[a-f0-9]{64}$/', $cleIdempotence)) {
        throw new InvalidArgumentException(
            'Clé d’idempotence invalide.'
        );
    }

    $contenuChiffre = chiffrerContenuEmail($contenu);

    $sql = "
        INSERT INTO file_emails (
            commande_id,
            destinataire,
            sujet,
            contenu_chiffre,
            cle_idempotence,
            statut
        ) VALUES (
            :commande_id,
            :destinataire,
            :sujet,
            :contenu_chiffre,
            :cle_idempotence,
            'En attente'
        )
        ON DUPLICATE KEY UPDATE id = LAST_INSERT_ID(id)
    ";

    $requete = $pdo->prepare($sql);

    $requete->execute([
        ':commande_id' => $commandeId,
        ':destinataire' => $destinataire,
        ':sujet' => $sujet,
        ':contenu_chiffre' => $contenuChiffre,
        ':cle_idempotence' => $cleIdempotence
    ]);

    return (int) $pdo->lastInsertId();
}

/**
 * Vérifie la configuration SMTP.
 */
function verifierConfigurationSMTP(): void
{
    $constantes = [
        'SMTP_HOST',
        'SMTP_PORT',
        'SMTP_USERNAME',
        'SMTP_PASSWORD',
        'SMTP_ENCRYPTION',
        'SMTP_FROM_EMAIL',
        'SMTP_FROM_NAME'
    ];

    foreach ($constantes as $constante) {
        if (!defined($constante) || constant($constante) === '') {
            throw new RuntimeException(
                'Configuration SMTP incomplète.'
            );
        }
    }

    if (!filter_var(SMTP_FROM_EMAIL, FILTER_VALIDATE_EMAIL)) {
        throw new RuntimeException(
            'Adresse d’expédition SMTP invalide.'
        );
    }

    if (!in_array(SMTP_ENCRYPTION, ['tls', 'ssl'], true)) {
        throw new RuntimeException(
            'Mode de chiffrement SMTP invalide.'
        );
    }
}

/**
 * Envoie un e-mail enregistré dans la file d'attente.
 *
 * Les erreurs sont enregistrées dans MySQL.
 */
function envoyerEmailEnAttente(PDO $pdo, int $emailId): bool
{
    if ($emailId <= 0) {
        throw new InvalidArgumentException('Identifiant invalide.');
    }

    $email = null;

    try {
        $pdo->beginTransaction();

        $requete = $pdo->prepare("
            SELECT *
            FROM file_emails
            WHERE id = :id
            FOR UPDATE
        ");

        $requete->execute([':id' => $emailId]);

        $email = $requete->fetch(PDO::FETCH_ASSOC);

        if (!$email) {
            $pdo->rollBack();
            throw new RuntimeException('E-mail introuvable.');
        }

        if ($email['statut'] === 'Envoyé') {
            $pdo->commit();
            return true;
        }

        if ($email['statut'] === 'En cours') {
            $pdo->commit();
            return false;
        }

        if (
            $email['statut'] === 'Échec'
            && !empty($email['prochain_essai'])
            && strtotime($email['prochain_essai']) > time()
        ) {
            $pdo->commit();
            return false;
        }

        $verrou = $pdo->prepare("
            UPDATE file_emails
            SET statut = 'En cours',
                tentatives = tentatives + 1,
                verrouille_jusqua = DATE_ADD(NOW(), INTERVAL 5 MINUTE)
            WHERE id = :id
        ");

        $verrou->execute([':id' => $emailId]);

        $pdo->commit();

        verifierConfigurationSMTP();

        $contenu = dechiffrerContenuEmail(
            $email['contenu_chiffre']
        );

        $autoload = dirname(__DIR__) . '/vendor/autoload.php';

        if (!is_file($autoload)) {
            throw new RuntimeException(
                'La bibliothèque PHPMailer est introuvable.'
            );
        }

        require_once $autoload;

        $mail = new PHPMailer(true);

        $mail->isSMTP();
        $mail->Host = SMTP_HOST;
        $mail->SMTPAuth = true;
        $mail->Username = SMTP_USERNAME;
        $mail->Password = SMTP_PASSWORD;
        $mail->Port = (int) SMTP_PORT;
        $mail->SMTPSecure = SMTP_ENCRYPTION;

        $mail->CharSet = 'UTF-8';
        $mail->isHTML(true);

        $mail->setFrom(
            SMTP_FROM_EMAIL,
            SMTP_FROM_NAME
        );

        $mail->addAddress($email['destinataire']);

        $mail->Subject = $email['sujet'];
        $mail->Body = $contenu;
        $mail->AltBody = trim(
            strip_tags(
                str_replace(
                    ['<br>', '<br/>', '<br />'],
                    "\n",
                    $contenu
                )
            )
        );

        $mail->send();

        $pdo->beginTransaction();

        $miseAJour = $pdo->prepare("
            UPDATE file_emails
            SET statut = 'Envoyé',
                envoye_le = NOW(),
                prochain_essai = NULL,
                verrouille_jusqua = NULL,
                derniere_erreur = NULL
            WHERE id = :id
        ");

        $miseAJour->execute([':id' => $emailId]);

        $journal = $pdo->prepare("
            INSERT INTO journal_emails (
                commande_id,
                destinataire,
                sujet,
                statut,
                erreur,
                date_envoi
            ) VALUES (
                :commande_id,
                :destinataire,
                :sujet,
                'Envoyé',
                NULL,
                NOW()
            )
        ");

        $journal->execute([
            ':commande_id' => $email['commande_id'],
            ':destinataire' => $email['destinataire'],
            ':sujet' => $email['sujet']
        ]);

        $pdo->commit();

        return true;

    } catch (Throwable $erreur) {

        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }

        $message = mb_substr(
            $erreur->getMessage(),
            0,
            2000,
            'UTF-8'
        );

        if ($email !== null) {
            try {
                $pdo->beginTransaction();

                $echec = $pdo->prepare("
                    UPDATE file_emails
                    SET statut = 'Échec',
                        derniere_erreur = :erreur,
                        prochain_essai = DATE_ADD(
                            NOW(),
                            INTERVAL LEAST(
                                60 * POW(2, LEAST(tentatives, 6)),
                                3600
                            ) SECOND
                        ),
                        verrouille_jusqua = NULL
                    WHERE id = :id
                    AND statut <> 'Envoyé'
                ");

                $echec->execute([
                    ':erreur' => $message,
                    ':id' => $emailId
                ]);

                $journal = $pdo->prepare("
                    INSERT INTO journal_emails (
                        commande_id,
                        destinataire,
                        sujet,
                        statut,
                        erreur,
                        date_envoi
                    ) VALUES (
                        :commande_id,
                        :destinataire,
                        :sujet,
                        'Échec',
                        :erreur,
                        NULL
                    )
                ");

                $journal->execute([
                    ':commande_id' => $email['commande_id'],
                    ':destinataire' => $email['destinataire'],
                    ':sujet' => $email['sujet'],
                    ':erreur' => $message
                ]);

                $pdo->commit();

            } catch (Throwable $erreurJournal) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }

                error_log(
                    'Erreur journal e-mail : '
                    . $erreurJournal->getMessage()
                );
            }
        }

        error_log(
            'Erreur envoi e-mail : ' . $message
        );

        return false;
    }
}