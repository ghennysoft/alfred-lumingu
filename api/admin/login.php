<?php
declare(strict_types=1);

require __DIR__ . '/../includes/bootstrap.php';

/*
|--------------------------------------------------------------------------
| CONNEXION ADMINISTRATEUR
|--------------------------------------------------------------------------
| Protection CSRF
| Vérification du compte administrateur
| Limitation des tentatives de connexion
|--------------------------------------------------------------------------
*/

if (!empty($_SESSION['admin_id'])) {
    header('Location: index.php');
    exit;
}

$message = '';

/*
|--------------------------------------------------------------------------
| JETON CSRF
|--------------------------------------------------------------------------
*/

if (empty($_SESSION['csrf'])) {
    $_SESSION['csrf'] = bin2hex(random_bytes(32));
}

/*
|--------------------------------------------------------------------------
| IDENTIFICATION ANONYME POUR LIMITER LES TENTATIVES
|--------------------------------------------------------------------------
*/

$secretLimitation = hash('sha256', DB_NAME . '|' . DB_USER);

$emailSoumis = strtolower(trim((string) ($_POST['email'] ?? '')));

$identifiantHash = hash_hmac(
    'sha256',
    $emailSoumis,
    $secretLimitation
);

$adresseIpHash = hash_hmac(
    'sha256',
    (string) ($_SERVER['REMOTE_ADDR'] ?? 'inconnue'),
    $secretLimitation
);

/*
|--------------------------------------------------------------------------
| TRAITEMENT DU FORMULAIRE
|--------------------------------------------------------------------------
*/

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $csrf = (string) ($_POST['csrf'] ?? '');
    $csrfSession = (string) ($_SESSION['csrf'] ?? '');

    if (
        $csrfSession === ''
        || !hash_equals($csrfSession, $csrf)
    ) {
        $message = 'Session expirée. Veuillez actualiser la page.';

    } else {

        $email = trim((string) ($_POST['email'] ?? ''));
        $motDePasse = (string) ($_POST['password'] ?? '');

        if (
            !filter_var($email, FILTER_VALIDATE_EMAIL)
            || $motDePasse === ''
            || strlen($email) > 190
        ) {
            $message = 'Identifiants incorrects.';

        } else {

            try {

                /*
                |--------------------------------------------------------------------------
                | VÉRIFIER UN ÉVENTUEL BLOCAGE
                |--------------------------------------------------------------------------
                */

                $requeteLimite = $pdo->prepare(
                    "SELECT MAX(bloque_jusqua)
                     FROM tentatives_connexion
                     WHERE identifiant_hash = ?
                     AND adresse_ip_hash = ?
                     AND bloque_jusqua > NOW()"
                );

                $requeteLimite->execute([
                    $identifiantHash,
                    $adresseIpHash
                ]);

                $blocage = $requeteLimite->fetchColumn();

                if ($blocage !== false && $blocage !== null) {

                    $message = 'Trop de tentatives. Réessayez dans quelques minutes.';

                } else {

                    /*
                    |--------------------------------------------------------------------------
                    | RECHERCHER LE COMPTE ADMINISTRATEUR
                    |--------------------------------------------------------------------------
                    */

                    $requete = $pdo->prepare(
                        "SELECT id, nom, email, mot_de_passe
                         FROM administrateurs
                         WHERE email = ?
                         AND actif = 1
                         LIMIT 1"
                    );

                    $requete->execute([$email]);

                    $administrateur = $requete->fetch(PDO::FETCH_ASSOC);

                    /*
                    |--------------------------------------------------------------------------
                    | IDENTIFIANTS CORRECTS
                    |--------------------------------------------------------------------------
                    */

                    if (
                        $administrateur
                        && password_verify(
                            $motDePasse,
                            $administrateur['mot_de_passe']
                        )
                    ) {

                        /*
                        | Mettre à jour la dernière connexion.
                        */

                        $miseAJour = $pdo->prepare(
                            "UPDATE administrateurs
                             SET derniere_connexion = NOW()
                             WHERE id = ?"
                        );

                        $miseAJour->execute([
                            $administrateur['id']
                        ]);

                        /*
                        | Supprimer les anciennes tentatives.
                        */

                        $suppression = $pdo->prepare(
                            "DELETE FROM tentatives_connexion
                             WHERE identifiant_hash = ?
                             AND adresse_ip_hash = ?"
                        );

                        $suppression->execute([
                            $identifiantHash,
                            $adresseIpHash
                        ]);

                        /*
                        | Renouveler l'identifiant de session.
                        */

                        session_regenerate_id(true);

                        $_SESSION['admin_id'] = (int) $administrateur['id'];
                        $_SESSION['admin_nom'] = $administrateur['nom'];
                        $_SESSION['admin_email'] = $administrateur['email'];
                        $_SESSION['admin_derniere_activite'] = time();

                        /*
                        | Renouveler le jeton CSRF.
                        */

                        $_SESSION['csrf'] = bin2hex(random_bytes(32));

                        header('Location: index.php');
                        exit;

                    } else {

                        /*
                        |--------------------------------------------------------------------------
                        | ENREGISTRER UNE TENTATIVE ÉCHOUÉE
                        |--------------------------------------------------------------------------
                        |
                        | L'index unique uq_identifiant_adresse permet
                        | d'utiliser INSERT ... ON DUPLICATE KEY UPDATE.
                        |
                        | Après 5 tentatives échouées, blocage de 15 minutes.
                        |--------------------------------------------------------------------------
                        */

                        $enregistrement = $pdo->prepare(
                            "INSERT INTO tentatives_connexion (
                                identifiant_hash,
                                adresse_ip_hash,
                                tentatives,
                                derniere_tentative
                            )
                            VALUES (?, ?, 1, NOW())

                            ON DUPLICATE KEY UPDATE

                                tentatives = IF(
                                    bloque_jusqua IS NOT NULL
                                    AND bloque_jusqua <= NOW(),
                                    1,
                                    tentatives + 1
                                ),

                                bloque_jusqua = IF(
                                    bloque_jusqua IS NOT NULL
                                    AND bloque_jusqua <= NOW(),
                                    NULL,
                                    IF(
                                        tentatives >= 5,
                                        DATE_ADD(NOW(), INTERVAL 15 MINUTE),
                                        bloque_jusqua
                                    )
                                ),

                                derniere_tentative = NOW()"
                        );

                        $enregistrement->execute([
                            $identifiantHash,
                            $adresseIpHash
                        ]);

                        $message = 'Identifiants incorrects.';
                    }
                }

            } catch (Throwable $e) {

                error_log(
                    'LUMINGU - Erreur connexion administrateur : '
                    . $e->getMessage()
                );

                $message = 'Connexion temporairement indisponible.';
            }
        }
    }
}

/*
|--------------------------------------------------------------------------
| RENOUVELER LE JETON CSRF POUR LE FORMULAIRE
|--------------------------------------------------------------------------
*/

$_SESSION['csrf'] = bin2hex(random_bytes(32));

/*
|--------------------------------------------------------------------------
| PROTECTION DE L'AFFICHAGE
|--------------------------------------------------------------------------
*/

function e(string $valeur): string
{
    return htmlspecialchars(
        $valeur,
        ENT_QUOTES | ENT_SUBSTITUTE,
        'UTF-8'
    );
}
?>

<!doctype html>
<html lang="fr">

<head>
    <meta charset="utf-8">

    <meta name="viewport" content="width=device-width, initial-scale=1">

    <meta name="robots" content="noindex, nofollow">

    <title>Administration | LUMINGU Alfred</title>

    <link rel="stylesheet" href="../assets/style.css">
</head>

<body class="admin-bg">

<form class="login-card" method="post" action="login.php">

    <a href="../index.php" class="text-link">
        ← Retour au site
    </a>

    <p class="eyebrow">ESPACE PRIVÉ</p>

    <h1>Administration</h1>

    <p class="muted">
        Connectez-vous pour gérer votre librairie numérique.
    </p>

    <?php if ($message !== ''): ?>

        <p class="alert" role="alert">
            <?= e($message) ?>
        </p>

    <?php endif; ?>

    <input
        type="hidden"
        name="csrf"
        value="<?= e($_SESSION['csrf']) ?>"
    >

    <label for="email">
        Adresse e-mail

        <input
            type="email"
            id="email"
            name="email"
            required
            maxlength="190"
            autocomplete="username"
            value="<?= e((string) ($_POST['email'] ?? '')) ?>"
        >
    </label>

    <label for="password">
        Mot de passe

        <input
            type="password"
            id="password"
            name="password"
            required
            autocomplete="current-password"
        >
    </label>

    <button type="submit" class="button">
        Se connecter
    </button>

</form>

</body>
</html>