<?php
declare(strict_types=1);

/**
 * TRAITEMENT AUTOMATIQUE DE LA FILE D'EMAILS
 *
 * Site personnel de LUMINGU Alfred
 *
 * Fonctionnalités :
 * - Exécution exclusivement en ligne de commande (CLI).
 * - Vérification de la configuration SMTP avant traitement.
 * - Récupération des emails en attente.
 * - Relance des emails dont le délai est arrivé.
 * - Récupération des traitements interrompus.
 * - Limitation à 10 emails par exécution.
 * - Protection contre l'exécution simultanée excessive.
 */

// --------------------------------------------------
// 1. PROTECTION : EXÉCUTION CLI UNIQUEMENT
// --------------------------------------------------

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

// --------------------------------------------------
// 2. CHARGEMENT DES FICHIERS NÉCESSAIRES
// --------------------------------------------------

require_once __DIR__ . '/includes/bootstrap.php';
require_once __DIR__ . '/includes/mailer.php';

// --------------------------------------------------
// 3. VÉRIFICATION DE LA CONNEXION PDO
// --------------------------------------------------

if (!isset($pdo) || !$pdo instanceof PDO) {
    fwrite(STDERR, "ERREUR : connexion à la base de données indisponible.\n");
    exit(1);
}

// --------------------------------------------------
// 4. VÉRIFICATION DE LA CONFIGURATION SMTP
// --------------------------------------------------

$constantesSMTP = [
    'SMTP_HOST',
    'SMTP_PORT',
    'SMTP_USERNAME',
    'SMTP_PASSWORD',
    'SMTP_ENCRYPTION',
    'SMTP_FROM_EMAIL',
    'SMTP_FROM_NAME'
];

foreach ($constantesSMTP as $constante) {
    if (!defined($constante)) {
        fwrite(
            STDOUT,
            "ATTENTE : configuration SMTP incomplète.\n"
        );

        fwrite(
            STDOUT,
            "Aucun email n'a été traité. La configuration SMTP sera effectuée après le choix de l'hébergeur.\n"
        );

        exit(0);
    }
}

// --------------------------------------------------
// 5. PARAMÈTRES DU TRAITEMENT
// --------------------------------------------------

$limiteEmails = 10;

$traites = 0;
$envoyes = 0;
$echecs = 0;

// --------------------------------------------------
// 6. RÉCUPÉRATION DES TRAITEMENTS INTERROMPUS
// --------------------------------------------------

try {
    $sqlRecuperation = "
        UPDATE file_emails
        SET
            statut = 'Échec',
            prochain_essai = NOW(),
            verrouille_jusqua = NULL,
            derniere_erreur = 'Traitement interrompu ou verrou expiré. Nouvelle tentative programmée.'
        WHERE
            statut = 'En cours'
            AND (
                verrouille_jusqua IS NULL
                OR verrouille_jusqua <= NOW()
            )
    ";

    $pdo->exec($sqlRecuperation);

} catch (Throwable $e) {
    fwrite(
        STDERR,
        "ERREUR lors de la récupération des emails interrompus.\n"
    );

    error_log(
        '[File emails] Récupération impossible : ' . $e->getMessage()
    );

    exit(1);
}

// --------------------------------------------------
// 7. RÉCUPÉRATION DES EMAILS À TRAITER
// --------------------------------------------------

try {
    $sql = "
        SELECT id
        FROM file_emails
        WHERE
            statut IN ('En attente', 'Échec')
            AND (
                prochain_essai IS NULL
                OR prochain_essai <= NOW()
            )
        ORDER BY cree_le ASC
        LIMIT :limite
    ";

    $requete = $pdo->prepare($sql);

    $requete->bindValue(
        ':limite',
        $limiteEmails,
        PDO::PARAM_INT
    );

    $requete->execute();

    $emails = $requete->fetchAll(PDO::FETCH_COLUMN);

} catch (Throwable $e) {
    fwrite(
        STDERR,
        "ERREUR : impossible de récupérer les emails en attente.\n"
    );

    error_log(
        '[File emails] Lecture impossible : ' . $e->getMessage()
    );

    exit(1);
}

// --------------------------------------------------
// 8. SI AUCUN EMAIL N'EST À TRAITER
// --------------------------------------------------

if (empty($emails)) {
    fwrite(
        STDOUT,
        "Aucun email à traiter pour le moment.\n"
    );

    exit(0);
}

// --------------------------------------------------
// 9. TRAITEMENT DES EMAILS
// --------------------------------------------------

foreach ($emails as $emailId) {

    $emailId = (int) $emailId;

    try {

        $resultat = envoyerEmailEnAttente(
            $pdo,
            $emailId
        );

        $traites++;

        if ($resultat === true) {

            $envoyes++;

            fwrite(
                STDOUT,
                "Email ID {$emailId} : envoyé avec succès.\n"
            );

        } else {

            $echecs++;

            fwrite(
                STDOUT,
                "Email ID {$emailId} : échec ou traitement non effectué.\n"
            );
        }

    } catch (Throwable $e) {

        $traites++;
        $echecs++;

        error_log(
            '[File emails] Erreur email ID '
            . $emailId
            . ' : '
            . $e->getMessage()
        );

        fwrite(
            STDERR,
            "Email ID {$emailId} : erreur pendant le traitement.\n"
        );
    }
}

// --------------------------------------------------
// 10. RÉSUMÉ FINAL
// --------------------------------------------------

fwrite(STDOUT, "\n");
fwrite(STDOUT, "====================================\n");
fwrite(STDOUT, "RÉSUMÉ DU TRAITEMENT DES EMAILS\n");
fwrite(STDOUT, "====================================\n");

fwrite(
    STDOUT,
    "Emails traités : {$traites}\n"
);

fwrite(
    STDOUT,
    "Emails envoyés : {$envoyes}\n"
);

fwrite(
    STDOUT,
    "Emails en échec : {$echecs}\n"
);

fwrite(STDOUT, "====================================\n");

exit(0);