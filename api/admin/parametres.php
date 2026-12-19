<?php
declare(strict_types=1);

require __DIR__ . '/../includes/bootstrap.php';

/*
|--------------------------------------------------------------------------
| PARAMÈTRES DU COMPTE ADMINISTRATEUR
|--------------------------------------------------------------------------
| Modification du nom, de l'adresse e-mail et du mot de passe.
|--------------------------------------------------------------------------
*/

// Vérifier la connexion.
if (empty($_SESSION['admin_id'])) {
    header('Location: login.php');
    exit;
}

$adminId = (int) $_SESSION['admin_id'];

// Vérifier que le compte existe et qu'il est actif.
$requeteAdmin = $pdo->prepare(
    "SELECT id, nom, email, mot_de_passe, actif
     FROM administrateurs
     WHERE id = ?
     LIMIT 1"
);

$requeteAdmin->execute([$adminId]);

$administrateur = $requeteAdmin->fetch();

if (!$administrateur || (int) $administrateur['actif'] !== 1) {
    $_SESSION = [];
    session_destroy();

    header('Location: login.php');
    exit;
}

$_SESSION['admin_derniere_activite'] = time();

// Protection HTML.
function e($valeur): string
{
    return htmlspecialchars(
        (string) $valeur,
        ENT_QUOTES | ENT_SUBSTITUTE,
        'UTF-8'
    );
}

// Initialiser le jeton CSRF.
if (empty($_SESSION['csrf'])) {
    $_SESSION['csrf'] = bin2hex(random_bytes(32));
}

$message = '';
$typeMessage = '';

// Traitement du formulaire.
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $jeton = (string) ($_POST['csrf'] ?? '');

    if (
        empty($_SESSION['csrf'])
        || !hash_equals($_SESSION['csrf'], $jeton)
    ) {
        $message = 'La vérification de sécurité a échoué. Recharge la page.';
        $typeMessage = 'erreur';

    } else {

        $nom = trim((string) ($_POST['nom'] ?? ''));
        $email = trim((string) ($_POST['email'] ?? ''));

        $ancienMotDePasse = (string) ($_POST['ancien_mot_de_passe'] ?? '');
        $nouveauMotDePasse = (string) ($_POST['nouveau_mot_de_passe'] ?? '');
        $confirmationMotDePasse = (string) ($_POST['confirmation_mot_de_passe'] ?? '');

        // Vérifier les informations personnelles.
        if ($nom === '' || strlen($nom) > 150) {

            $message = 'Le nom est obligatoire et ne doit pas dépasser 150 caractères.';
            $typeMessage = 'erreur';

        } elseif (
            strlen($email) > 190
            || !filter_var($email, FILTER_VALIDATE_EMAIL)
        ) {

            $message = 'L’adresse e-mail saisie est invalide.';
            $typeMessage = 'erreur';

        } elseif (
            strlen($ancienMotDePasse) > 4096
            || strlen($nouveauMotDePasse) > 4096
            || strlen($confirmationMotDePasse) > 4096
        ) {

            $message = 'Un des champs du mot de passe est trop long.';
            $typeMessage = 'erreur';

        } else {

            // Déterminer si l'administrateur souhaite changer son mot de passe.
            $changementMotDePasse = (
                $ancienMotDePasse !== ''
                || $nouveauMotDePasse !== ''
                || $confirmationMotDePasse !== ''
            );

            if ($changementMotDePasse) {

                if (
                    $ancienMotDePasse === ''
                    || $nouveauMotDePasse === ''
                    || $confirmationMotDePasse === ''
                ) {

                    $message = 'Pour changer le mot de passe, remplis les trois champs.';
                    $typeMessage = 'erreur';

                } elseif (!password_verify(
                    $ancienMotDePasse,
                    $administrateur['mot_de_passe']
                )) {

                    $message = 'L’ancien mot de passe est incorrect.';
                    $typeMessage = 'erreur';

                } elseif (strlen($nouveauMotDePasse) < 12) {

                    $message = 'Le nouveau mot de passe doit contenir au moins 12 caractères.';
                    $typeMessage = 'erreur';

                } elseif ($nouveauMotDePasse !== $confirmationMotDePasse) {

                    $message = 'La confirmation du nouveau mot de passe ne correspond pas.';
                    $typeMessage = 'erreur';

                } elseif ($ancienMotDePasse === $nouveauMotDePasse) {

                    $message = 'Le nouveau mot de passe doit être différent de l’ancien.';
                    $typeMessage = 'erreur';
                }
            }

            // Enregistrer si aucune erreur n'a été détectée.
            if ($message === '') {

                try {

                    // Vérifier que l'adresse e-mail n'appartient pas à un autre compte.
                    $verificationEmail = $pdo->prepare(
                        "SELECT id
                         FROM administrateurs
                         WHERE email = ?
                         AND id <> ?
                         LIMIT 1"
                    );

                    $verificationEmail->execute([
                        $email,
                        $adminId
                    ]);

                    if ($verificationEmail->fetch()) {

                        $message = 'Cette adresse e-mail est déjà utilisée par un autre compte.';
                        $typeMessage = 'erreur';

                    } else {

                        if ($changementMotDePasse) {

                            $nouveauHash = password_hash(
                                $nouveauMotDePasse,
                                PASSWORD_DEFAULT
                            );

                            if ($nouveauHash === false) {
                                throw new RuntimeException(
                                    'Impossible de sécuriser le nouveau mot de passe.'
                                );
                            }

                            $miseAJour = $pdo->prepare(
                                "UPDATE administrateurs
                                 SET nom = ?,
                                     email = ?,
                                     mot_de_passe = ?,
                                     modifie_le = NOW()
                                 WHERE id = ?"
                            );

                            $miseAJour->execute([
                                $nom,
                                $email,
                                $nouveauHash,
                                $adminId
                            ]);

                        } else {

                            $miseAJour = $pdo->prepare(
                                "UPDATE administrateurs
                                 SET nom = ?,
                                     email = ?,
                                     modifie_le = NOW()
                                 WHERE id = ?"
                            );

                            $miseAJour->execute([
                                $nom,
                                $email,
                                $adminId
                            ]);
                        }

                        // Actualiser les informations de session.
                        $_SESSION['admin_nom'] = $nom;
                        $_SESSION['admin_email'] = $email;
                        $_SESSION['admin_derniere_activite'] = time();

                        // Renouveler le jeton CSRF.
                        $_SESSION['csrf'] = bin2hex(random_bytes(32));

                        // Effacer les champs de mot de passe.
                        $ancienMotDePasse = '';
                        $nouveauMotDePasse = '';
                        $confirmationMotDePasse = '';

                        // Recharger les informations.
                        $requeteAdmin->execute([$adminId]);
                        $administrateur = $requeteAdmin->fetch();

                        $message = 'Les paramètres de votre compte ont été enregistrés.';
                        $typeMessage = 'succes';
                    }

                } catch (PDOException $erreur) {

                    error_log(
                        'Erreur paramètres administrateur : '
                        . $erreur->getMessage()
                    );

                    $message = 'Une erreur est survenue pendant la mise à jour du compte.';
                    $typeMessage = 'erreur';

                } catch (RuntimeException $erreur) {

                    error_log(
                        'Erreur sécurité mot de passe : '
                        . $erreur->getMessage()
                    );

                    $message = 'Impossible de sécuriser le nouveau mot de passe.';
                    $typeMessage = 'erreur';
                }
            }
        }
    }
}

?>
<!doctype html>
<html lang="fr">

<head>

    <meta charset="utf-8">

    <meta
        name="viewport"
        content="width=device-width, initial-scale=1"
    >

    <meta name="robots" content="noindex, nofollow">

    <title>Paramètres du compte | LUMINGU Alfred</title>

    <link rel="stylesheet" href="../assets/style.css">

    <style>
        .parametres-container {
            max-width: 850px;
            margin: 35px auto;
            padding: 0 20px;
        }

        .parametres-retour {
            display: inline-block;
            margin-bottom: 20px;
            text-decoration: none;
        }

        .parametres-panel {
            background: #fff;
            border: 1px solid #e2e8f0;
            border-radius: 14px;
            padding: 25px;
            margin-bottom: 25px;
        }

        .parametres-panel h2 {
            margin-top: 0;
        }

        .parametres-groupe {
            margin-bottom: 20px;
        }

        .parametres-groupe label {
            display: block;
            margin-bottom: 7px;
            font-weight: 600;
        }

        .parametres-groupe input {
            width: 100%;
            box-sizing: border-box;
            padding: 12px;
            border: 1px solid #cbd5e1;
            border-radius: 8px;
            font: inherit;
        }

        .parametres-aide {
            display: block;
            margin-top: 6px;
            color: #64748b;
            font-size: 13px;
        }

        .parametres-bouton {
            display: inline-block;
            padding: 12px 22px;
            border: none;
            border-radius: 8px;
            background: #173b65;
            color: white;
            font-weight: 600;
            cursor: pointer;
        }

        .parametres-message {
            padding: 13px 16px;
            border-radius: 8px;
            margin-bottom: 20px;
        }

        .parametres-message.succes {
            background: #dcfce7;
            color: #166534;
        }

        .parametres-message.erreur {
            background: #fee2e2;
            color: #991b1b;
        }

        .parametres-separation {
            border: 0;
            border-top: 1px solid #e2e8f0;
            margin: 28px 0;
        }

        .parametres-info {
            background: #f1f5f9;
            padding: 15px;
            border-radius: 8px;
            color: #334155;
            line-height: 1.6;
        }

        @media (max-width: 600px) {
            .parametres-panel {
                padding: 17px;
            }
        }
    </style>

</head>

<body class="admin-bg">

<main class="parametres-container">

    <a href="index.php" class="parametres-retour">
        ← Retour au tableau de bord
    </a>

    <header>

        <h1>Paramètres du compte</h1>

        <p class="muted">
            Gère les informations et la sécurité de ton compte administrateur.
        </p>

    </header>

    <?php if ($message !== ''): ?>

        <div class="parametres-message <?= e($typeMessage) ?>">
            <?= e($message) ?>
        </div>

    <?php endif; ?>

    <section class="parametres-panel">

        <h2>Informations du compte</h2>

        <form method="post" action="parametres.php">

            <input
                type="hidden"
                name="csrf"
                value="<?= e($_SESSION['csrf']) ?>"
            >

            <div class="parametres-groupe">

                <label for="nom">
                    Nom de l'administrateur
                </label>

                <input
                    type="text"
                    id="nom"
                    name="nom"
                    maxlength="150"
                    required
                    value="<?= e(
                        $_POST['nom'] ?? $administrateur['nom']
                    ) ?>"
                    autocomplete="name"
                >

            </div>

            <div class="parametres-groupe">

                <label for="email">
                    Adresse e-mail
                </label>

                <input
                    type="email"
                    id="email"
                    name="email"
                    maxlength="190"
                    required
                    value="<?= e(
                        $_POST['email'] ?? $administrateur['email']
                    ) ?>"
                    autocomplete="email"
                >

            </div>

            <hr class="parametres-separation">

            <h2>Changer le mot de passe</h2>

            <p class="muted">
                Laisse ces trois champs vides si tu ne souhaites
                pas changer ton mot de passe.
            </p>

            <div class="parametres-groupe">

                <label for="ancien_mot_de_passe">
                    Ancien mot de passe
                </label>

                <input
                    type="password"
                    id="ancien_mot_de_passe"
                    name="ancien_mot_de_passe"
                    autocomplete="current-password"
                >

            </div>

            <div class="parametres-groupe">

                <label for="nouveau_mot_de_passe">
                    Nouveau mot de passe
                </label>

                <input
                    type="password"
                    id="nouveau_mot_de_passe"
                    name="nouveau_mot_de_passe"
                    minlength="12"
                    autocomplete="new-password"
                >

                <small class="parametres-aide">
                    Minimum 12 caractères.
                </small>

            </div>

            <div class="parametres-groupe">

                <label for="confirmation_mot_de_passe">
                    Confirmer le nouveau mot de passe
                </label>

                <input
                    type="password"
                    id="confirmation_mot_de_passe"
                    name="confirmation_mot_de_passe"
                    minlength="12"
                    autocomplete="new-password"
                >

            </div>

            <button
                type="submit"
                class="parametres-bouton"
            >
                Enregistrer les modifications
            </button>

        </form>

    </section>

    <section class="parametres-panel">

        <h2>Sécurité de la session</h2>

        <div class="parametres-info">

            <p>
                <strong>Durée d'inactivité autorisée :</strong>
                5 minutes.
            </p>

            <p>
                Après cinq minutes sans activité sur le site
                d'administration, la session sera automatiquement
                considérée comme expirée lors de la prochaine requête.
            </p>

            <p>
                Ce mécanisme protège l'accès au tableau de bord
                si tu oublies de te déconnecter.
            </p>

        </div>

    </section>

</main>

</body>
</html>