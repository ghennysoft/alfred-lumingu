<?php
declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| CRÉATION D'UNE SESSION DE PAIEMENT OPTGATEWAY
|--------------------------------------------------------------------------
| Le paiement est créé uniquement pour la dernière commande enregistrée
| dans la session du client. La confirmation définitive sera faite
| ultérieurement par le webhook signé d'OPGateway.
*/

require __DIR__ . '/includes/bootstrap.php';

function paiementE(string $valeur): string
{
    return htmlspecialchars($valeur, ENT_QUOTES, 'UTF-8');
}

function paiementErreur(string $message, int $code = 400): void
{
    http_response_code($code);
    ?>
    <!DOCTYPE html>
    <html lang="fr">
    <head>
        <meta charset="UTF-8">
        <meta name="viewport" content="width=device-width, initial-scale=1.0">
        <title>Paiement indisponible | LUMINGU Alfred</title>
        <link rel="stylesheet" href="assets/style.css">
        <style>
            .paiement-conteneur{max-width:700px;margin:50px auto;padding:25px}
            .paiement-carte{background:#fff;padding:30px;border-radius:14px;
                box-shadow:0 5px 25px rgba(0,0,0,.07)}
            .paiement-carte h1{color:#173b63}
            .paiement-message{padding:15px;background:#fff0f0;color:#9b2020;
                border-radius:8px}
            .paiement-lien{display:inline-block;margin-top:20px;color:#173b63}
        </style>
    </head>
    <body>
        <main class="paiement-conteneur">
            <section class="paiement-carte">
                <h1>Paiement indisponible</h1>
                <p class="paiement-message"><?= paiementE($message) ?></p>
                <a class="paiement-lien" href="index.php">Retour à l'accueil</a>
            </section>
        </main>
    </body>
    </html>
    <?php
    exit;
}

/*
|--------------------------------------------------------------------------
| MÉTHODE ET PROTECTION CSRF
|--------------------------------------------------------------------------
*/

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: panier.php', true, 303);
    exit;
}

$jeton = (string) ($_POST['csrf_paiement'] ?? '');
$jetonSession = (string) ($_SESSION['csrf_paiement'] ?? '');

if (
    $jeton === '' ||
    $jetonSession === '' ||
    !hash_equals($jetonSession, $jeton)
) {
    paiementErreur(
        'Votre session de sécurité a expiré. Revenez à votre commande et recommencez.',
        403
    );
}

/*
|--------------------------------------------------------------------------
| IDENTIFICATION DE LA COMMANDE
|--------------------------------------------------------------------------
*/

$commandeId = filter_var(
    $_SESSION['commande_paiement_id'] ?? null,
    FILTER_VALIDATE_INT
);

if ($commandeId === false || $commandeId === null || $commandeId < 1) {
    paiementErreur(
        'Aucune commande récente ne peut être associée à cette demande.',
        403
    );
}

try {
    $requete = $pdo->prepare(
        "SELECT id, reference, total, devise, statut, reference_paiement
         FROM commandes
         WHERE id = ?
         LIMIT 1"
    );
    $requete->execute([$commandeId]);
    $commande = $requete->fetch();

    if (!$commande) {
        paiementErreur('La commande demandée est introuvable.', 404);
    }

    $statutCommande = trim((string) $commande['statut']);

    if (
        !in_array(
            $statutCommande,
            ['En attente de paiement', 'En attente', 'En cours'],
            true
        )
    ) {
        paiementErreur(
            'Cette commande n’est pas en attente de paiement. Aucun nouveau paiement ne sera créé.'
        );
    }

    $montant = (float) $commande['total'];
    $devise = strtoupper(trim((string) $commande['devise']));

    if (!is_finite($montant) || $montant <= 0) {
        paiementErreur('Le montant de cette commande est invalide.');
    }

    if (!in_array($devise, ['USD', 'CDF'], true)) {
        paiementErreur('La devise de cette commande n’est pas prise en charge.');
    }

    /*
    |--------------------------------------------------------------------------
    | CONFIGURATION DU SITE ET DU SDK
    |--------------------------------------------------------------------------
    */

    if (!defined('SITE_URL') || trim((string) SITE_URL) === '') {
        error_log('OPTGATEWAY : SITE_URL est absente de la configuration privée.');
        paiementErreur(
            'La configuration de l’adresse HTTPS du site doit être terminée avant de lancer le paiement.',
            503
        );
    }

    $siteUrl = rtrim((string) SITE_URL, '/');

    if (
        !filter_var($siteUrl, FILTER_VALIDATE_URL) ||
        strtolower((string) parse_url($siteUrl, PHP_URL_SCHEME)) !== 'https'
    ) {
        error_log('OPTGATEWAY : SITE_URL doit être une adresse HTTPS valide.');
        paiementErreur(
            'L’adresse HTTPS du site est incorrecte. Le paiement est temporairement indisponible.',
            503
        );
    }

    require_once __DIR__ . '/connexion-optgateway.php';

    if (!defined('OPTGATEWAY_SDK_READY') || !isset($optg)) {
        throw new RuntimeException('Le client OPTGateway n’est pas prêt.');
    }

    /*
    |--------------------------------------------------------------------------
    | RÉUTILISATION D'UNE SESSION DÉJÀ CRÉÉE
    |--------------------------------------------------------------------------
    | Le même numéro de référence est conservé pour éviter de multiplier
    | les sessions de paiement lors d'un double clic ou d'une actualisation.
    */

    $requetePaiement = $pdo->prepare(
        "SELECT id, url_paiement, statut
         FROM paiements
         WHERE commande_id = ?
           AND fournisseur = 'OPTGATEWAY'
         ORDER BY id DESC
         LIMIT 1"
    );
    $requetePaiement->execute([$commandeId]);
    $paiementExistant = $requetePaiement->fetch();

    if (
        $paiementExistant &&
        !empty($paiementExistant['url_paiement']) &&
        in_array(
            strtolower((string) $paiementExistant['statut']),
            ['pending', 'created', 'open', 'requires_payment'],
            true
        )
    ) {
        $urlExistante = (string) $paiementExistant['url_paiement'];

        if (
            filter_var($urlExistante, FILTER_VALIDATE_URL) &&
            strtolower((string) parse_url($urlExistante, PHP_URL_SCHEME)) === 'https'
        ) {
            header('Location: ' . $urlExistante, true, 303);
            exit;
        }
    }

    /*
    |--------------------------------------------------------------------------
    | CRÉATION DE LA SESSION CHEZ OPTGATEWAY
    |--------------------------------------------------------------------------
    */

    $montantApi = $devise === 'USD'
        ? number_format($montant, 2, '.', '')
        : number_format($montant, 0, '.', '');

    $sessionPaiement = $optg->checkout->createSession([
        'amount' => $montantApi,
        'currency' => $devise,
        'reference' => (string) $commande['reference'],
        'description' => 'Commande de livres numériques - '
            . (string) $commande['reference'],
        'methods' => ['illicocash', 'mobile_money', 'card'],
        'return_url' => $siteUrl . '/paiement-retour.php',
    ]);

    if (!is_array($sessionPaiement)) {
        throw new RuntimeException('Réponse OPTGateway invalide.');
    }

    $urlPaiement = (string) ($sessionPaiement['url'] ?? '');
    $referenceSession = (string) ($sessionPaiement['id'] ?? '');
    $statutSession = strtolower(
        trim((string) ($sessionPaiement['status'] ?? 'pending'))
    );

    if (
        $urlPaiement === '' ||
        !filter_var($urlPaiement, FILTER_VALIDATE_URL) ||
        strtolower((string) parse_url($urlPaiement, PHP_URL_SCHEME)) !== 'https'
    ) {
        throw new RuntimeException('URL de paiement HTTPS absente ou invalide.');
    }

    if ($referenceSession === '') {
        throw new RuntimeException('Référence de session OPTGateway absente.');
    }

    /*
    |--------------------------------------------------------------------------
    | ENREGISTREMENT DU PAIEMENT DANS MYSQL
    |--------------------------------------------------------------------------
    */

    $details = json_encode(
        [
            'session_id' => $referenceSession,
            'status' => $statutSession,
            'reference' => (string) $commande['reference'],
        ],
        JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
    );

    if ($details === false) {
        $details = '{}';
    }

    if ($paiementExistant) {
        $miseAJour = $pdo->prepare(
            "UPDATE paiements
             SET reference_session = ?,
                 montant = ?,
                 devise = ?,
                 statut = ?,
                 url_paiement = ?,
                 details = ?,
                 modifie_le = NOW()
             WHERE id = ?"
        );

        $miseAJour->execute([
            $referenceSession,
            $montantApi,
            $devise,
            $statutSession,
            $urlPaiement,
            $details,
            (int) $paiementExistant['id'],
        ]);
    } else {
        $insertion = $pdo->prepare(
            "INSERT INTO paiements
             (
                 commande_id,
                 fournisseur,
                 reference_session,
                 montant,
                 devise,
                 statut,
                 url_paiement,
                 details,
                 cree_le,
                 modifie_le
             )
             VALUES (?, 'OPTGATEWAY', ?, ?, ?, ?, ?, ?, NOW(), NOW())"
        );

        $insertion->execute([
            $commandeId,
            $referenceSession,
            $montantApi,
            $devise,
            $statutSession,
            $urlPaiement,
            $details,
        ]);
    }

    $miseAJourCommande = $pdo->prepare(
        "UPDATE commandes
         SET reference_paiement = ?,
             modifie_le = NOW()
         WHERE id = ?"
    );
    $miseAJourCommande->execute([
        $referenceSession,
        $commandeId,
    ]);

    // La commande reste en attente : seul le webhook signé pourra la déclarer payée.
    unset(
        $_SESSION['commande_paiement_id'],
        $_SESSION['csrf_paiement']
    );

    header('Location: ' . $urlPaiement, true, 303);
    exit;

} catch (Throwable $exception) {
    error_log(
        'Erreur création paiement OPTGateway pour commande '
        . (int) $commandeId
        . ' : '
        . $exception->getMessage()
    );

    paiementErreur(
        'Impossible de préparer le paiement pour le moment. Votre commande reste enregistrée. Veuillez réessayer plus tard.',
        503
    );
}
