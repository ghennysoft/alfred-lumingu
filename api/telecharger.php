<?php
declare(strict_types=1);

/**
 * TÉLÉCHARGEMENT SÉCURISÉ DES LIVRES
 * Site personnel de LUMINGU Alfred
 *
 * Sécurité :
 * - Jeton aléatoire vérifié par SHA-256.
 * - Commande obligatoirement payée.
 * - Expiration du lien.
 * - Maximum de téléchargements autorisés.
 * - PDF stocké hors du dossier public.
 * - Protection contre les chemins de fichiers dangereux.
 * - Réservation atomique des téléchargements.
 */

require __DIR__ . '/includes/bootstrap.php';

/**
 * Afficher une erreur sans révéler d'informations techniques.
 */
function afficherErreurTelechargement(
    string $message,
    int $code = 403
): never {
    http_response_code($code);

    header('Content-Type: text/html; charset=utf-8');
    header('Cache-Control: no-store, no-cache, must-revalidate');
    header('X-Content-Type-Options: nosniff');

    $messageSecurise = htmlspecialchars(
        $message,
        ENT_QUOTES | ENT_SUBSTITUTE,
        'UTF-8'
    );

    echo '<!DOCTYPE html>
    <html lang="fr">
    <head>
        <meta charset="UTF-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <title>Téléchargement indisponible</title>
        <style>
            body {
                font-family: Arial, sans-serif;
                background: #f4f6f9;
                display: flex;
                align-items: center;
                justify-content: center;
                min-height: 100vh;
                margin: 0;
                padding: 20px;
            }
            .carte {
                max-width: 520px;
                background: white;
                padding: 35px;
                border-radius: 12px;
                text-align: center;
                box-shadow: 0 5px 25px rgba(0,0,0,.08);
            }
            h1 { color: #173b63; }
            p { color: #555; line-height: 1.6; }
            a {
                display: inline-block;
                margin-top: 15px;
                color: white;
                background: #173b63;
                padding: 12px 20px;
                border-radius: 6px;
                text-decoration: none;
            }
        </style>
    </head>
    <body>
        <div class="carte">
            <h1>Téléchargement indisponible</h1>
            <p>' . $messageSecurise . '</p>
            <a href="index.php">Retour au site</a>
        </div>
    </body>
    </html>';

    exit;
}

/**
 * Résoudre et sécuriser le chemin du PDF.
 *
 * Le fichier doit obligatoirement se trouver
 * à l'intérieur du répertoire privé autorisé.
 */
function cheminPdfSecurise(
    string $cheminEnregistre,
    string $repertoirePrive
): string {
    if (
        $cheminEnregistre === ''
        || str_contains($cheminEnregistre, "\0")
    ) {
        throw new RuntimeException('Chemin PDF invalide.');
    }

    $racine = realpath($repertoirePrive);

    if ($racine === false || !is_dir($racine)) {
        throw new RuntimeException('Stockage privé inaccessible.');
    }

    // Détecter les chemins absolus Windows et Unix.
    $cheminAbsolu = (
        str_starts_with($cheminEnregistre, '/')
        || str_starts_with($cheminEnregistre, '\\\\')
        || preg_match('/^[A-Za-z]:[\\\\\/]/', $cheminEnregistre) === 1
    );

    if ($cheminAbsolu) {
        $cheminCandidat = $cheminEnregistre;
    } else {
        $cheminCandidat = $racine
            . DIRECTORY_SEPARATOR
            . str_replace(
                ['/', '\\'],
                DIRECTORY_SEPARATOR,
                $cheminEnregistre
            );
    }

    $cheminReel = realpath($cheminCandidat);

    if (
        $cheminReel === false
        || !is_file($cheminReel)
        || !is_readable($cheminReel)
    ) {
        throw new RuntimeException('Document indisponible.');
    }

    // Vérifier que le fichier reste dans le stockage privé.
    $racineNormalisee = strtolower(
        rtrim($racine, DIRECTORY_SEPARATOR)
    );

    $fichierNormalise = strtolower($cheminReel);

    $prefixeAutorise = $racineNormalisee
        . DIRECTORY_SEPARATOR;

    if (
        !str_starts_with($fichierNormalise, $prefixeAutorise)
    ) {
        throw new RuntimeException('Accès au fichier refusé.');
    }

    return $cheminReel;
}

/**
 * Nettoyer le titre pour fabriquer un nom de fichier sûr.
 */
function nomFichierTelechargement(string $titre): string
{
    $titre = trim($titre);

    $nom = iconv(
        'UTF-8',
        'ASCII//TRANSLIT//IGNORE',
        $titre
    );

    if ($nom === false || $nom === '') {
        $nom = 'livre-lumingu';
    }

    $nom = preg_replace('/[^A-Za-z0-9_-]+/', '-', $nom);

    $nom = trim((string) $nom, '-_');

    if ($nom === '') {
        $nom = 'livre-lumingu';
    }

    return substr($nom, 0, 120);
}

// Autoriser uniquement les requêtes GET.
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'GET') {
    header('Allow: GET');

    afficherErreurTelechargement(
        'Méthode de requête non autorisée.',
        405
    );
}

// Récupérer le jeton.
$jeton = $_GET['jeton'] ?? '';

if (
    !is_string($jeton)
    || preg_match('/^[a-f0-9]{64}$/', $jeton) !== 1
) {
    afficherErreurTelechargement(
        'Le lien de téléchargement est invalide.'
    );
}

// Le jeton brut n'est jamais recherché en base.
$jetonHash = hash('sha256', $jeton);

$fichier = false;

try {
    if (!defined('BOOKS_STORAGE_PATH')) {
        throw new RuntimeException(
            'Configuration du stockage privé absente.'
        );
    }

    /*
     * Retrouver le jeton, la commande et le livre.
     *
     * LEFT JOIN permet de distinguer un livre supprimé
     * d'un jeton inexistant.
     */
    $requete = $pdo->prepare(
        "SELECT
            jt.id AS jeton_id,
            jt.expire_le,
            jt.telechargements,
            jt.limite_telechargements,
            jt.desactive,
            cl.titre_snapshot,
            c.statut AS statut_commande,
            l.fichier_pdf_prive
         FROM jetons_telechargement jt
         INNER JOIN commande_livres cl
            ON cl.id = jt.commande_livre_id
         INNER JOIN commandes c
            ON c.id = cl.commande_id
         LEFT JOIN livres l
            ON l.id = cl.livre_id
         WHERE jt.jeton_hash = ?
         LIMIT 1"
    );

    $requete->execute([$jetonHash]);

    $donnees = $requete->fetch(PDO::FETCH_ASSOC);

    if (!$donnees) {
        afficherErreurTelechargement(
            'Ce lien de téléchargement est invalide ou n’existe plus.'
        );
    }

    // Vérifier que le paiement est confirmé.
    if ($donnees['statut_commande'] !== 'Payée') {
        afficherErreurTelechargement(
            'Le paiement de cette commande n’est pas confirmé.'
        );
    }

    // Vérifier que le jeton n'est pas désactivé.
    if ((int) $donnees['desactive'] !== 0) {
        afficherErreurTelechargement(
            'Ce lien de téléchargement a été désactivé.'
        );
    }

    // Vérifier l'expiration.
    $expiration = strtotime((string) $donnees['expire_le']);

    if (
        $expiration === false
        || $expiration <= time()
    ) {
        afficherErreurTelechargement(
            'Ce lien a expiré. Veuillez contacter l’assistance.'
        );
    }

    // Vérifier le nombre de téléchargements.
    if (
        (int) $donnees['telechargements']
        >= (int) $donnees['limite_telechargements']
    ) {
        afficherErreurTelechargement(
            'La limite de téléchargements autorisés a été atteinte.'
        );
    }

    // Vérifier la présence du fichier associé au livre.
    if (
        !is_string($donnees['fichier_pdf_prive'])
        || $donnees['fichier_pdf_prive'] === ''
    ) {
        throw new RuntimeException(
            'Aucun fichier PDF associé à ce livre.'
        );
    }

    /*
     * Vérifier le chemin du PDF privé.
     */
    $cheminPdf = cheminPdfSecurise(
        $donnees['fichier_pdf_prive'],
        BOOKS_STORAGE_PATH
    );

    /*
     * Ouvrir le PDF avant de réserver le téléchargement.
     *
     * Ainsi, un fichier absent ou impossible à ouvrir
     * ne consomme pas inutilement un téléchargement.
     */
    $fichier = fopen($cheminPdf, 'rb');

    if ($fichier === false) {
        throw new RuntimeException(
            'Impossible d’ouvrir le document.'
        );
    }

    $taille = filesize($cheminPdf);

    if ($taille === false || $taille <= 0) {
        fclose($fichier);
        $fichier = false;

        throw new RuntimeException(
            'Taille du document invalide.'
        );
    }

    /*
     * Réserver atomiquement un téléchargement.
     *
     * La mise à jour conditionnelle empêche deux requêtes
     * simultanées de dépasser la limite autorisée.
     */
    $miseAJour = $pdo->prepare(
        "UPDATE jetons_telechargement
         SET
            telechargements = telechargements + 1,
            dernier_telechargement = NOW()
         WHERE id = ?
           AND desactive = 0
           AND expire_le > NOW()
           AND telechargements < limite_telechargements"
    );

    $miseAJour->execute([
        (int) $donnees['jeton_id']
    ]);

    if ($miseAJour->rowCount() !== 1) {
        fclose($fichier);
        $fichier = false;

        afficherErreurTelechargement(
            'Ce lien est expiré ou sa limite de téléchargements est atteinte.'
        );
    }

    /*
     * Préparer le téléchargement.
     */
    $nomFichier = nomFichierTelechargement(
        (string) $donnees['titre_snapshot']
    );

    /*
     * Envoyer le PDF sans exposer son chemin privé.
     */
    while (ob_get_level() > 0) {
        ob_end_clean();
    }

    header('Content-Type: application/pdf');

    header(
        'Content-Disposition: attachment; filename="'
        . $nomFichier
        . '.pdf"; filename*=UTF-8\'\''
        . rawurlencode($nomFichier . '.pdf')
    );

    header('Content-Length: ' . $taille);
    header('X-Content-Type-Options: nosniff');
    header('Cache-Control: private, no-store, no-cache, must-revalidate');
    header('Pragma: no-cache');
    header('Expires: 0');

    fpassthru($fichier);

    fclose($fichier);
    $fichier = false;

    exit;

} catch (Throwable $e) {

    // Fermer le fichier si une erreur survient.
    if (is_resource($fichier)) {
        fclose($fichier);
    }

    error_log(
        'LUMINGU - Erreur téléchargement sécurisé : '
        . $e->getMessage()
    );

    afficherErreurTelechargement(
        'Une erreur technique empêche actuellement le téléchargement. Veuillez réessayer ultérieurement.',
        500
    );
}