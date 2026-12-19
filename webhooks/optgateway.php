<?php
declare(strict_types=1);

/**
 * WEBHOOK OPTGATEWAY — LUMINGU ALFRED
 *
 * Fonctionnalités :
 * - Vérification de la signature OPTGateway.
 * - Vérification du montant, de la devise et de la session.
 * - Protection contre les événements répétés.
 * - Confirmation du paiement.
 * - Création des jetons de téléchargement.
 * - Un jeton par exemplaire acheté.
 * - Stockage des empreintes SHA-256 uniquement.
 * - Création des liens de téléchargement.
 * - Chiffrement et mise en file des e-mails.
 * - Traitement transactionnel.
 */

require_once dirname(__DIR__) . '/includes/bootstrap.php';
require_once dirname(__DIR__) . '/connexion-optgateway.php';
require_once dirname(__DIR__) . '/includes/mailer.php';

use Enywork\OPTGateway\Webhook;
use Enywork\OPTGateway\Exception\SignatureVerificationException;

/*
|--------------------------------------------------------------------------
| CONFIGURATION DE LA RÉPONSE
|--------------------------------------------------------------------------
*/

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

/**
 * Réponse JSON au fournisseur.
 */
function repondreWebhook(
    string $message,
    int $code = 200
): never {

    http_response_code($code);

    echo json_encode(
        [
            'success' => $code >= 200 && $code < 300,
            'message' => $message
        ],
        JSON_UNESCAPED_UNICODE
    );

    exit;
}

/**
 * Convertit un montant en unités mineures.
 */
function montantEnUnitesMineures(mixed $montant): ?int
{
    if (
        !is_string($montant)
        && !is_int($montant)
        && !is_float($montant)
    ) {
        return null;
    }

    $montant = trim((string) $montant);

    if (
        !preg_match(
            '/^\d{1,8}(?:\.\d{1,2})?$/',
            $montant
        )
    ) {
        return null;
    }

    $parties = explode('.', $montant, 2);

    $entier = (int) $parties[0];

    $decimales = str_pad(
        $parties[1] ?? '0',
        2,
        '0'
    );

    return ($entier * 100) + (int) $decimales;
}

/**
 * Génère un jeton de téléchargement.
 *
 * Le jeton brut n'est jamais enregistré dans la table
 * jetons_telechargement.
 */
function creerJetonTelechargement(
    PDO $pdo,
    int $commandeLivreId
): string {

    $jeton = bin2hex(random_bytes(32));

    $jetonHash = hash('sha256', $jeton);

    $requete = $pdo->prepare(
        "INSERT INTO jetons_telechargement
        (
            commande_livre_id,
            jeton_hash,
            expire_le,
            telechargements,
            limite_telechargements,
            desactive,
            cree_le
        )
        VALUES
        (
            ?,
            ?,
            DATE_ADD(NOW(), INTERVAL 7 DAY),
            0,
            5,
            0,
            NOW()
        )"
    );

    $requete->execute([
        $commandeLivreId,
        $jetonHash
    ]);

    return $jeton;
}

/**
 * Construit un lien de téléchargement.
 */
function construireLienTelechargement(string $jeton): string
{
    if (
        !defined('SITE_URL')
        || !is_string(SITE_URL)
        || SITE_URL === ''
    ) {
        throw new RuntimeException(
            'URL du site non configurée.'
        );
    }

    $url = rtrim(SITE_URL, '/');

    $informations = parse_url($url);

    if (
        !is_array($informations)
        || ($informations['scheme'] ?? '') !== 'https'
        || empty($informations['host'])
    ) {
        throw new RuntimeException(
            'Une URL HTTPS valide est nécessaire pour les téléchargements.'
        );
    }

    return $url
        . '/telecharger.php?jeton='
        . rawurlencode($jeton);
}

/**
 * Sécurise un texte pour son affichage HTML.
 */
function securiserTexteEmail(string $texte): string
{
    return htmlspecialchars(
        $texte,
        ENT_QUOTES | ENT_SUBSTITUTE,
        'UTF-8'
    );
}

/**
 * Construit le contenu HTML de l'e-mail.
 */
function construireEmailTelechargement(
    string $nomClient,
    string $reference,
    array $livres
): string {

    $nomClient = securiserTexteEmail($nomClient);
    $reference = securiserTexteEmail($reference);

    $contenuLivres = '';

    foreach ($livres as $livre) {

        $titre = securiserTexteEmail(
            (string) $livre['titre']
        );

        $lien = securiserTexteEmail(
            (string) $livre['lien']
        );

        $contenuLivres .= '
            <div style="
                margin:20px 0;
                padding:18px;
                border:1px solid #dddddd;
                border-radius:8px;
            ">
                <p style="
                    font-weight:bold;
                    margin-top:0;
                ">
                    ' . $titre . '
                </p>

                <a href="' . $lien . '"
                   style="
                       display:inline-block;
                       padding:12px 20px;
                       background:#26734d;
                       color:#ffffff;
                       text-decoration:none;
                       border-radius:5px;
                   ">
                    Télécharger le livre
                </a>

                <p style="
                    font-size:12px;
                    color:#666666;
                    word-break:break-all;
                ">
                    Si le bouton ne fonctionne pas, utilisez ce lien :
                    <br>
                    ' . $lien . '
                </p>
            </div>
        ';
    }

    return '
    <!DOCTYPE html>
    <html lang="fr">
    <head>
        <meta charset="UTF-8">
        <meta name="viewport" content="width=device-width, initial-scale=1.0">
        <title>Vos livres numériques</title>
    </head>

    <body style="
        margin:0;
        padding:20px;
        background:#f5f5f5;
        font-family:Arial,Helvetica,sans-serif;
        color:#333333;
    ">

        <div style="
            max-width:650px;
            margin:auto;
            padding:25px;
            background:#ffffff;
            border-radius:8px;
        ">

            <h2 style="color:#26734d;">
                Merci pour votre achat !
            </h2>

            <p>Bonjour ' . $nomClient . ',</p>

            <p>
                Votre paiement a été confirmé.
                Vous pouvez maintenant télécharger
                les livres numériques de votre commande.
            </p>

            <p>
                <strong>Référence de commande :</strong>
                ' . $reference . '
            </p>

            <h3>Vos livres numériques</h3>

            ' . $contenuLivres . '

            <p style="
                margin-top:30px;
                font-size:13px;
                color:#666666;
            ">
                Attention : les liens de téléchargement
                sont personnels, valables pendant 7 jours
                et limités à 5 téléchargements.
            </p>

            <hr style="
                border:none;
                border-top:1px solid #eeeeee;
                margin:25px 0;
            ">

            <p style="font-size:13px;">
                Site personnel de LUMINGU Alfred
            </p>

        </div>

    </body>
    </html>
    ';
}

/*
|--------------------------------------------------------------------------
| 1. VÉRIFIER LA MÉTHODE HTTP
|--------------------------------------------------------------------------
*/

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {

    header('Allow: POST');

    repondreWebhook(
        'Méthode non autorisée.',
        405
    );
}

/*
|--------------------------------------------------------------------------
| 2. RÉCUPÉRER LA NOTIFICATION
|--------------------------------------------------------------------------
*/

$corpsBrut = file_get_contents('php://input');

if (
    !is_string($corpsBrut)
    || $corpsBrut === ''
    || strlen($corpsBrut) > 1048576
) {

    repondreWebhook(
        'Notification vide ou trop volumineuse.',
        400
    );
}

$signature = (string) (
    $_SERVER['HTTP_OPTGATEWAY_SIGNATURE'] ?? ''
);

if ($signature === '') {

    repondreWebhook(
        'Signature manquante.',
        400
    );
}

/*
|--------------------------------------------------------------------------
| 3. VÉRIFIER LA SIGNATURE OPTGATEWAY
|--------------------------------------------------------------------------
*/

try {

    if (
        !defined('OPTGATEWAY_WEBHOOK_SECRET')
        || OPTGATEWAY_WEBHOOK_SECRET === ''
    ) {
        throw new RuntimeException(
            'Secret webhook non configuré.'
        );
    }

    $evenement = Webhook::constructEvent(
        $corpsBrut,
        $signature,
        OPTGATEWAY_WEBHOOK_SECRET
    );

} catch (SignatureVerificationException $e) {

    error_log(
        'LUMINGU : signature OPTGateway invalide.'
    );

    repondreWebhook(
        'Signature invalide ou notification expirée.',
        400
    );

} catch (Throwable $e) {

    error_log(
        'LUMINGU : erreur de vérification webhook : '
        . $e->getMessage()
    );

    repondreWebhook(
        'Impossible de vérifier la notification.',
        400
    );
}

/*
|--------------------------------------------------------------------------
| 4. VÉRIFIER LA STRUCTURE DE L'ÉVÉNEMENT
|--------------------------------------------------------------------------
*/

if (!is_array($evenement)) {

    repondreWebhook(
        'Format de notification invalide.',
        400
    );
}

$evenementId = $evenement['id'] ?? null;
$typeEvenement = $evenement['type'] ?? null;

if (
    !is_string($evenementId)
    || $evenementId === ''
    || strlen($evenementId) > 100
    || !is_string($typeEvenement)
    || $typeEvenement === ''
) {

    repondreWebhook(
        'Identifiant ou type de notification invalide.',
        400
    );
}

/*
|--------------------------------------------------------------------------
| 5. IGNORER LES AUTRES ÉVÉNEMENTS
|--------------------------------------------------------------------------
*/

if ($typeEvenement !== 'checkout.session.completed') {

    repondreWebhook(
        'Événement reçu sans traitement.'
    );
}

/*
|--------------------------------------------------------------------------
| 6. VÉRIFIER LES DONNÉES DU PAIEMENT
|--------------------------------------------------------------------------
*/

$donnees = $evenement['data'] ?? null;

if (!is_array($donnees)) {

    repondreWebhook(
        'Données du paiement invalides.',
        400
    );
}

$reference = $donnees['reference'] ?? null;
$montantRecu = $donnees['amount'] ?? null;
$deviseRecue = $donnees['currency'] ?? null;
$sessionId = $donnees['id'] ?? null;

if (
    !is_string($reference)
    || !preg_match(
        '/^CMD-[0-9]{14}-[A-Fa-f0-9]{12}$/',
        $reference
    )
) {

    repondreWebhook(
        'Référence de commande invalide.',
        400
    );
}

if (
    !is_string($deviseRecue)
    || !in_array(
        $deviseRecue,
        ['USD', 'CDF'],
        true
    )
) {

    repondreWebhook(
        'Devise non autorisée.',
        400
    );
}

$montantRecuUnites = montantEnUnitesMineures(
    $montantRecu
);

if (
    $montantRecuUnites === null
    || $montantRecuUnites <= 0
) {

    repondreWebhook(
        'Montant reçu invalide.',
        400
    );
}

if (
    $sessionId !== null
    && (
        !is_string($sessionId)
        || $sessionId === ''
        || strlen($sessionId) > 150
    )
) {

    repondreWebhook(
        'Identifiant de session invalide.',
        400
    );
}

/*
|--------------------------------------------------------------------------
| 7. TRAITEMENT TRANSACTIONNEL
|--------------------------------------------------------------------------
*/

try {

    $pdo->beginTransaction();

    /*
     * Enregistrer l'événement.
     */

    $insertionEvenement = $pdo->prepare(
        "INSERT INTO webhook_evenements
        (
            fournisseur,
            identifiant_evenement,
            reference_transaction,
            type_evenement,
            signature_verifiee,
            traite,
            nombre_tentatives,
            contenu,
            cree_le
        )
        VALUES
        (
            'OPTGateway',
            ?,
            ?,
            ?,
            1,
            0,
            1,
            ?,
            NOW()
        )"
    );

    $insertionEvenement->execute([
        $evenementId,
        $reference,
        $typeEvenement,
        $corpsBrut
    ]);

    /*
     * Verrouiller la commande.
     */

    $requeteCommande = $pdo->prepare(
        "SELECT
            id,
            reference,
            nom_client,
            email_client,
            total,
            devise,
            statut
         FROM commandes
         WHERE reference = ?
         LIMIT 1
         FOR UPDATE"
    );

    $requeteCommande->execute([$reference]);

    $commande = $requeteCommande->fetch(
        PDO::FETCH_ASSOC
    );

    if (!$commande) {

        throw new RuntimeException(
            'Commande introuvable.'
        );
    }

    $commandeId = (int) $commande['id'];

    /*
     * Vérifier l'adresse e-mail du client.
     */

    $emailClient = trim(
        (string) $commande['email_client']
    );

    if (!filter_var($emailClient, FILTER_VALIDATE_EMAIL)) {

        throw new RuntimeException(
            'Adresse e-mail du client invalide.'
        );
    }

    /*
     * Vérifier le montant de la commande.
     */

    $montantCommandeUnites = montantEnUnitesMineures(
        $commande['total']
    );

    if (
        $montantCommandeUnites === null
        || $montantCommandeUnites !== $montantRecuUnites
    ) {

        throw new RuntimeException(
            'Le montant reçu ne correspond pas à la commande.'
        );
    }

    /*
     * Vérifier la devise.
     */

    if (
        strtoupper((string) $commande['devise'])
        !== $deviseRecue
    ) {

        throw new RuntimeException(
            'La devise reçue ne correspond pas à la commande.'
        );
    }

    /*
     * Verrouiller le paiement.
     */

    $requetePaiement = $pdo->prepare(
        "SELECT
            id,
            reference_session,
            montant,
            devise,
            statut
         FROM paiements
         WHERE commande_id = ?
           AND fournisseur = 'OPTGateway'
         LIMIT 1
         FOR UPDATE"
    );

    $requetePaiement->execute([$commandeId]);

    $paiement = $requetePaiement->fetch(
        PDO::FETCH_ASSOC
    );

    if (!$paiement) {

        throw new RuntimeException(
            'Paiement correspondant introuvable.'
        );
    }

    /*
     * Vérifier le montant enregistré.
     */

    $montantPaiementUnites = montantEnUnitesMineures(
        $paiement['montant']
    );

    if (
        $montantPaiementUnites === null
        || $montantPaiementUnites !== $montantRecuUnites
    ) {

        throw new RuntimeException(
            'Le montant du paiement enregistré est différent.'
        );
    }

    /*
     * Vérifier la devise enregistrée.
     */

    if (
        strtoupper((string) $paiement['devise'])
        !== $deviseRecue
    ) {

        throw new RuntimeException(
            'La devise du paiement enregistré est différente.'
        );
    }

    /*
     * Vérifier l'identifiant de session.
     */

    if (is_string($sessionId) && $sessionId !== '') {

        $sessionEnregistree = (string) (
            $paiement['reference_session'] ?? ''
        );

        if (
            $sessionEnregistree === ''
            || !hash_equals(
                $sessionEnregistree,
                $sessionId
            )
        ) {

            throw new RuntimeException(
                'La session reçue ne correspond pas à la session enregistrée.'
            );
        }
    }

    /*
     * Ne pas payer une commande annulée.
     */

    if ((string) $commande['statut'] === 'Annulée') {

        throw new RuntimeException(
            'Cette commande a été annulée.'
        );
    }

    /*
     * Récupérer les livres achetés.
     */

    $requeteLivres = $pdo->prepare(
        "SELECT
            cl.id AS commande_livre_id,
            cl.titre_snapshot,
            l.fichier_pdf_prive
         FROM commande_livres cl
         LEFT JOIN livres l
            ON l.id = cl.livre_id
         WHERE cl.commande_id = ?
         ORDER BY cl.id ASC
         FOR UPDATE"
    );

    $requeteLivres->execute([$commandeId]);

    $livresAchetes = $requeteLivres->fetchAll(
        PDO::FETCH_ASSOC
    );

    if (count($livresAchetes) === 0) {

        throw new RuntimeException(
            'Aucun livre trouvé dans cette commande.'
        );
    }

    /*
     * Vérifier chaque fichier PDF.
     */

    foreach ($livresAchetes as $livre) {

        if (
            !is_string($livre['fichier_pdf_prive'])
            || trim($livre['fichier_pdf_prive']) === ''
        ) {

            throw new RuntimeException(
                'Un livre acheté ne possède pas de fichier PDF privé.'
            );
        }
    }

    /*
     * Confirmer le paiement.
     */

    $miseAJourPaiement = $pdo->prepare(
        "UPDATE paiements
         SET
            statut = 'succeeded',
            date_confirmation = NOW(),
            modifie_le = NOW()
         WHERE id = ?"
    );

    $miseAJourPaiement->execute([
        (int) $paiement['id']
    ]);

    /*
     * Confirmer la commande.
     */

    $miseAJourCommande = $pdo->prepare(
        "UPDATE commandes
         SET
            statut = 'Payée',
            modifie_le = NOW()
         WHERE id = ?"
    );

    $miseAJourCommande->execute([
        $commandeId
    ]);

    /*
     * Créer les jetons et construire les liens.
     *
     * IMPORTANT :
     * Si un jeton existe déjà, son contenu brut ne peut
     * pas être récupéré depuis son empreinte SHA-256.
     *
     * Nous ne le remplaçons donc pas automatiquement.
     */

    $rechercheJeton = $pdo->prepare(
        "SELECT id
         FROM jetons_telechargement
         WHERE commande_livre_id = ?
         LIMIT 1
         FOR UPDATE"
    );

    $livresPourEmail = [];

    foreach ($livresAchetes as $livre) {

        $commandeLivreId = (int) (
            $livre['commande_livre_id']
        );

        $rechercheJeton->execute([
            $commandeLivreId
        ]);

        $jetonExistant = $rechercheJeton->fetchColumn();

        if ($jetonExistant !== false) {

            throw new RuntimeException(
                'Un jeton existe déjà pour un exemplaire acheté. '
                . 'Aucun nouveau jeton ne sera créé automatiquement.'
            );
        }

        /*
         * Créer un nouveau jeton.
         */

        $jeton = creerJetonTelechargement(
            $pdo,
            $commandeLivreId
        );

        /*
         * Construire le lien correspondant.
         */

        $lien = construireLienTelechargement(
            $jeton
        );

        $livresPourEmail[] = [
            'titre' => (string) $livre['titre_snapshot'],
            'lien' => $lien
        ];
    }

    /*
     * Préparer l'e-mail.
     */

    $nomClient = trim(
        (string) $commande['nom_client']
    );

    if ($nomClient === '') {
        $nomClient = 'Client';
    }

    $sujetEmail = 'Vos livres numériques - Commande '
        . $reference;

    $contenuEmail = construireEmailTelechargement(
        $nomClient,
        $reference,
        $livresPourEmail
    );

    /*
     * Créer une clé d'idempotence stable.
     *
     * Un même événement ne peut pas créer plusieurs
     * e-mails identiques dans la file d'attente.
     */

    $cleIdempotence = hash(
        'sha256',
        'OPTGateway:' . $evenementId . ':confirmation-email'
    );

    /*
     * Enregistrer l'e-mail chiffré dans la file.
     *
     * Cette opération utilise la même transaction
     * que la confirmation du paiement.
     */

    $emailId = mettreEmailEnFile(
        $pdo,
        $commandeId,
        $emailClient,
        $sujetEmail,
        $contenuEmail,
        $cleIdempotence
    );

    if ($emailId <= 0) {

    throw new RuntimeException(
        "Impossible d'enregistrer l'e-mail dans la file d'attente."
    );
}

    /*
     * Marquer l'événement comme traité.
     */

    $miseAJourEvenement = $pdo->prepare(
        "UPDATE webhook_evenements
         SET
            traite = 1,
            date_traitement = NOW(),
            erreur = NULL
         WHERE identifiant_evenement = ?
           AND fournisseur = 'OPTGateway'"
    );

    $miseAJourEvenement->execute([
        $evenementId
    ]);

    if ($miseAJourEvenement->rowCount() !== 1) {

        throw new RuntimeException(
            'Impossible de confirmer le traitement de l’événement.'
        );
    }

    /*
     * Valider toutes les opérations.
     */

    $pdo->commit();

    repondreWebhook(
        'Paiement confirmé. '
        . count($livresPourEmail)
        . ' lien(s) préparé(s). '
        . 'E-mail enregistré dans la file d’attente.'
    );

} catch (PDOException $e) {

    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }

    /*
     * Vérifier si l'événement existe déjà.
     *
     * On ne considère pas toutes les erreurs SQL
     * comme des doublons.
     */

    try {

        $verificationDoublon = $pdo->prepare(
            "SELECT id
             FROM webhook_evenements
             WHERE fournisseur = 'OPTGateway'
               AND identifiant_evenement = ?
             LIMIT 1"
        );

        $verificationDoublon->execute([
            $evenementId
        ]);

        if ($verificationDoublon->fetchColumn() !== false) {

            repondreWebhook(
                'Notification déjà reçue.'
            );
        }

    } catch (Throwable $verificationErreur) {

        error_log(
            'LUMINGU : erreur de vérification du doublon : '
            . $verificationErreur->getMessage()
        );
    }

    error_log(
        'LUMINGU - Erreur SQL webhook OPTGateway : '
        . $e->getMessage()
    );

    repondreWebhook(
    "Erreur lors de l'enregistrement du paiement.",
    500
);
} catch (Throwable $e) {

    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }

    error_log(
        'LUMINGU - Erreur webhook OPTGateway : '
        . $e->getMessage()
    );

    repondreWebhook(
        'Le traitement du paiement a échoué.',
        500
    );
}