<?php
declare(strict_types=1);

/**
 * Retour du client après paiement OPTGateway.
 *
 * Cette page vérifie le paiement auprès d'OPGateway.
 * Elle ne marque jamais une commande comme payée.
 * Seul le webhook signé pourra confirmer définitivement le paiement.
 */

require __DIR__ . '/includes/bootstrap.php';

/**
 * Affiche le résultat au client.
 */
function afficherRetourPaiement(
    string $titre,
    string $message,
    string $type = 'info'
): never {

    http_response_code($type === 'erreur' ? 400 : 200);

    $couleur = match ($type) {
        'succes' => '#18794e',
        'erreur' => '#b42318',
        default => '#174ea6',
    };

    $titre = htmlspecialchars(
        $titre,
        ENT_QUOTES | ENT_SUBSTITUTE,
        'UTF-8'
    );

    $message = htmlspecialchars(
        $message,
        ENT_QUOTES | ENT_SUBSTITUTE,
        'UTF-8'
    );

    echo '<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">

    <title>' . $titre . ' | LUMINGU Alfred</title>

    <style>
        * {
            box-sizing: border-box;
        }

        body {
            margin: 0;
            padding: 24px;
            background: #f3f6fa;
            color: #172b4d;
            font-family: Arial, Helvetica, sans-serif;
            display: flex;
            min-height: 100vh;
            align-items: center;
            justify-content: center;
        }

        .carte {
            width: 100%;
            max-width: 620px;
            background: #fff;
            padding: 36px;
            border-radius: 16px;
            box-shadow: 0 12px 35px rgba(20,40,70,.09);
            text-align: center;
        }

        h1 {
            font-size: 26px;
            line-height: 1.3;
            margin: 0 0 16px;
            color: ' . $couleur . ';
        }

        p {
            font-size: 16px;
            line-height: 1.7;
            margin: 0 0 22px;
        }

        a {
            display: inline-block;
            padding: 12px 20px;
            border-radius: 8px;
            background: #17365d;
            color: #fff;
            text-decoration: none;
            font-weight: bold;
        }

        a:hover {
            background: #244b78;
        }

        .note {
            margin-top: 22px;
            font-size: 13px;
            color: #667085;
        }
    </style>
</head>

<body>

    <main class="carte">

        <h1>' . $titre . '</h1>

        <p>' . $message . '</p>

        <a href="index.php">Retour au site</a>

        <p class="note">
            La confirmation définitive de la commande
            est effectuée de manière sécurisée par notre serveur.
        </p>

    </main>

</body>
</html>';

    exit;
}


/*
|--------------------------------------------------------------------------
| 1. Vérifier la méthode de requête
|--------------------------------------------------------------------------
*/

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'GET') {

    afficherRetourPaiement(
        'Demande invalide',
        'Cette page ne peut pas traiter cette demande.',
        'erreur'
    );
}


/*
|--------------------------------------------------------------------------
| 2. Récupérer la référence de session OPTGateway
|--------------------------------------------------------------------------
*/

$sessionId = trim(
    (string)($_GET['session_id'] ?? '')
);

if (
    $sessionId === ''
    || strlen($sessionId) > 200
    || !preg_match('/^[A-Za-z0-9_-]+$/', $sessionId)
) {

    afficherRetourPaiement(
        'Paiement en attente de vérification',
        'Nous ne disposons pas de la référence de session nécessaire pour vérifier le paiement. Si vous venez de payer, ne recommencez pas immédiatement.'
    );
}


/*
|--------------------------------------------------------------------------
| 3. Retrouver la commande du client
|--------------------------------------------------------------------------
*/

$commandeId = (int)(
    $_SESSION['commande_paiement_id'] ?? 0
);

if ($commandeId <= 0) {

    afficherRetourPaiement(
        'Paiement en cours de vérification',
        'La session de votre commande n’est plus disponible sur ce navigateur. Ne recommencez pas le paiement. La confirmation officielle sera vérifiée par notre serveur.'
    );
}


/*
|--------------------------------------------------------------------------
| 4. Vérifier la session enregistrée dans la base de données
|--------------------------------------------------------------------------
*/

try {

    $requete = $pdo->prepare(
        'SELECT
            c.reference,
            c.statut,
            p.reference_session

         FROM commandes AS c

         INNER JOIN paiements AS p
            ON p.commande_id = c.id

         WHERE c.id = :commande_id
           AND p.fournisseur = :fournisseur

         ORDER BY p.id DESC

         LIMIT 1'
    );

    $requete->execute([
        ':commande_id' => $commandeId,
        ':fournisseur' => 'OPTGateway',
    ]);

    $donnees = $requete->fetch(PDO::FETCH_ASSOC);


    if (
        !$donnees
        || empty($donnees['reference_session'])
        || !hash_equals(
            (string)$donnees['reference_session'],
            $sessionId
        )
    ) {

        afficherRetourPaiement(
            'Paiement en cours de vérification',
            'La session reçue ne correspond pas à la commande de ce navigateur. Pour votre sécurité, aucun statut ne sera modifié depuis cette page.'
        );
    }


    /*
    |--------------------------------------------------------------------------
    | 5. Charger la connexion OPTGateway
    |--------------------------------------------------------------------------
    */

    require_once __DIR__ . '/connexion-optgateway.php';


    if (
        !defined('OPTGATEWAY_SDK_READY')
        || OPTGATEWAY_SDK_READY !== true
    ) {

        throw new RuntimeException(
            'Le SDK OPTGateway n’est pas prêt.'
        );
    }


    if (
        !defined('OPTGATEWAY_KEY')
        || !is_string(OPTGATEWAY_KEY)
        || OPTGATEWAY_KEY === ''
    ) {

        throw new RuntimeException(
            'La clé OPTGateway est absente.'
        );
    }


    /*
    |--------------------------------------------------------------------------
    | 6. Consulter le statut directement auprès d'OPGateway
    |--------------------------------------------------------------------------
    */

    $optg = new \Enywork\OPTGateway\Client(
        OPTGATEWAY_KEY,
        [
            'base_url' => 'https://pay.optgateway.com'
        ]
    );


    $sessionPaiement = $optg->checkout->retrieveSession(
        $sessionId
    );


    /*
    |--------------------------------------------------------------------------
    | 7. Vérifier la référence de la commande
    |--------------------------------------------------------------------------
    */

    $referenceDistante = (string)(
        $sessionPaiement['reference'] ?? ''
    );

    $statutDistant = strtolower(
        (string)($sessionPaiement['status'] ?? '')
    );


    if (
        $referenceDistante === ''
        || !hash_equals(
            (string)$donnees['reference'],
            $referenceDistante
        )
    ) {

        throw new RuntimeException(
            'La référence de session ne correspond pas à la commande.'
        );
    }


    /*
    |--------------------------------------------------------------------------
    | 8. Afficher le résultat
    |--------------------------------------------------------------------------
    |
    | IMPORTANT :
    | Même si OPTGateway indique "completed",
    | nous ne modifions pas le statut SQL ici.
    |
    | Le webhook signé sera responsable de cette opération.
    |
    */


    if ($statutDistant === 'completed') {

        afficherRetourPaiement(
            'Paiement transmis avec succès',

            'OPGateway indique que le paiement est terminé. Votre commande est en cours de confirmation sécurisée. Vous recevrez les informations de livraison par e-mail dès que notre serveur aura traité la notification officielle.',

            'succes'
        );
    }


    if (
        in_array(
            $statutDistant,
            ['failed', 'expired', 'cancelled'],
            true
        )
    ) {

        afficherRetourPaiement(
            'Paiement non finalisé',

            'Le paiement n’a pas été finalisé. Votre commande reste enregistrée, mais elle n’est pas considérée comme payée. Ne faites pas plusieurs tentatives successives.'
        );
    }


    afficherRetourPaiement(
        'Paiement en cours de confirmation',

        'OPGateway n’a pas encore confirmé définitivement le paiement. Ne payez pas une deuxième fois. Patientez quelques instants : notre serveur mettra à jour la commande dès réception de la confirmation officielle.'
    );


} catch (Throwable $e) {

    /*
     * L'erreur détaillée est conservée dans le journal serveur.
     * Elle n'est pas affichée au client.
     */

    error_log(
        '[LUMINGU paiement-retour] ' . $e->getMessage()
    );


    afficherRetourPaiement(
        'Vérification momentanément indisponible',

        'Nous ne parvenons pas à consulter le statut du paiement pour le moment. Ne recommencez pas le paiement. La confirmation officielle sera vérifiée par notre serveur. Vous pouvez revenir au site.'
    );
}