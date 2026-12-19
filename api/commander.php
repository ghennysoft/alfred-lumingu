<?php
declare(strict_types=1);

require __DIR__ . '/includes/bootstrap.php';

function e(string $valeur): string
{
    return htmlspecialchars($valeur, ENT_QUOTES, 'UTF-8');
}

/*
|--------------------------------------------------------------------------
| VÉRIFICATION DU PANIER
|--------------------------------------------------------------------------
*/

$panier = $_SESSION['panier_livres'] ?? [];

if (!is_array($panier) || count($panier) === 0) {
    header('Location: panier.php');
    exit;
}

/*
|--------------------------------------------------------------------------
| TOKEN DE SÉCURITÉ
|--------------------------------------------------------------------------
*/

if (
    empty($_SESSION['csrf_commande']) ||
    !is_string($_SESSION['csrf_commande'])
) {
    $_SESSION['csrf_commande'] = bin2hex(random_bytes(32));
}

/*
|--------------------------------------------------------------------------
| DONNÉES DU FORMULAIRE
|--------------------------------------------------------------------------
*/

$nom = '';
$email = '';
$whatsapp = '';
$pays = '';

$erreurs = [];
$commandeCreee = false;
$referenceCommande = '';
$totalCommande = '';
$deviseCommande = '';

/*
|--------------------------------------------------------------------------
| VALIDATION DU PANIER
|--------------------------------------------------------------------------
*/

$ids = [];

foreach ($panier as $id => $quantite) {
    $idValide = filter_var($id, FILTER_VALIDATE_INT);
    $quantiteValide = filter_var($quantite, FILTER_VALIDATE_INT);

    if (
        $idValide !== false &&
        $idValide > 0 &&
        $quantiteValide !== false &&
        $quantiteValide >= 1 &&
        $quantiteValide <= 10
    ) {
        $ids[$idValide] = $quantiteValide;
    }
}

if (count($ids) === 0) {
    $_SESSION['panier_livres'] = [];
    header('Location: panier.php');
    exit;
}

/*
|--------------------------------------------------------------------------
| RECHARGEMENT DES LIVRES DEPUIS MYSQL
|--------------------------------------------------------------------------
*/

$placeholders = implode(',', array_fill(0, count($ids), '?'));

$requete = $pdo->prepare(
    "SELECT id, titre, prix, prix_devise
     FROM livres
     WHERE actif = 1
     AND id IN ($placeholders)
     ORDER BY ordre ASC, id DESC"
);

$requete->execute(array_keys($ids));

$livres = $requete->fetchAll();

if (count($livres) !== count($ids)) {
    $erreurs[] = 'Un ou plusieurs livres de votre panier ne sont plus disponibles.';
}

$total = 0;
$devise = '';

foreach ($livres as $livre) {
    $id = (int) $livre['id'];
    $quantite = $ids[$id] ?? 0;

    $deviseLivre = strtoupper(trim((string) $livre['prix_devise']));

    if ($devise === '') {
        $devise = $deviseLivre;
    } elseif ($devise !== $deviseLivre) {
        $erreurs[] = 'Votre panier contient plusieurs devises. Veuillez corriger votre panier.';
        break;
    }

    $total += (float) $livre['prix'] * $quantite;
}

/*
|--------------------------------------------------------------------------
| TRAITEMENT DU FORMULAIRE
|--------------------------------------------------------------------------
*/

if ($_SERVER['REQUEST_METHOD'] === 'POST' && !$erreurs) {

    $nom = trim((string) ($_POST['nom'] ?? ''));
    $email = trim((string) ($_POST['email'] ?? ''));
    $whatsapp = trim((string) ($_POST['whatsapp'] ?? ''));
    $pays = trim((string) ($_POST['pays'] ?? ''));

    $jeton = (string) ($_POST['csrf_token'] ?? '');

    /*
    |--------------------------------------------------------------------------
    | CONTRÔLE CSRF
    |--------------------------------------------------------------------------
    */

    if (
        !hash_equals(
            (string) $_SESSION['csrf_commande'],
            $jeton
        )
    ) {
        $erreurs[] = 'Votre session a expiré. Actualisez la page et recommencez.';
    }

    /*
    |--------------------------------------------------------------------------
    | VALIDATION DU NOM
    |--------------------------------------------------------------------------
    */

    if (mb_strlen($nom) < 2 || mb_strlen($nom) > 150) {
        $erreurs[] = 'Veuillez saisir un nom complet valide.';
    }

    /*
    |--------------------------------------------------------------------------
    | VALIDATION DE L'EMAIL
    |--------------------------------------------------------------------------
    */

    if (
        strlen($email) > 190 ||
        !filter_var($email, FILTER_VALIDATE_EMAIL)
    ) {
        $erreurs[] = 'Veuillez saisir une adresse e-mail valide.';
    }

    /*
    |--------------------------------------------------------------------------
    | VALIDATION WHATSAPP
    |--------------------------------------------------------------------------
    */

    if (
        strlen($whatsapp) < 8 ||
        strlen($whatsapp) > 30 ||
        !preg_match('/^\+?[0-9\s().-]+$/', $whatsapp) ||
        preg_match_all('/[0-9]/', $whatsapp) < 8
    ) {
        $erreurs[] = 'Veuillez saisir un numéro WhatsApp valide avec son indicatif international.';
    }

    /*
    |--------------------------------------------------------------------------
    | VALIDATION DU PAYS
    |--------------------------------------------------------------------------
    */

    if (
        mb_strlen($pays) < 2 ||
        mb_strlen($pays) > 100
    ) {
        $erreurs[] = 'Veuillez indiquer votre pays.';
    }

    /*
    |--------------------------------------------------------------------------
    | ENREGISTREMENT DE LA COMMANDE
    |--------------------------------------------------------------------------
    */

    if (!$erreurs) {

        try {

            $pdo->beginTransaction();

            /*
             * Vérification finale des livres et des prix.
             */

            $requete = $pdo->prepare(
                "SELECT id, titre, prix, prix_devise
                 FROM livres
                 WHERE actif = 1
                 AND id IN ($placeholders)
                 FOR UPDATE"
            );

            $requete->execute(array_keys($ids));

            $livresVerifies = $requete->fetchAll();

            if (count($livresVerifies) !== count($ids)) {
                throw new RuntimeException(
                    'Un livre de votre panier n’est plus disponible.'
                );
            }

            $totalVerifie = 0;
            $deviseVerifiee = '';

            foreach ($livresVerifies as $livre) {

                $id = (int) $livre['id'];
                $quantite = $ids[$id];

                $deviseLivre = strtoupper(
                    trim((string) $livre['prix_devise'])
                );

                if ($deviseVerifiee === '') {
                    $deviseVerifiee = $deviseLivre;
                } elseif ($deviseVerifiee !== $deviseLivre) {
                    throw new RuntimeException(
                        'Les devises des livres ne correspondent pas.'
                    );
                }

                $totalVerifie += (float) $livre['prix'] * $quantite;
            }

            /*
             * Détection du statut d'attente autorisé par MySQL.
             */

            $colonneStatut = $pdo->query(
                "SHOW COLUMNS FROM commandes LIKE 'statut'"
            )->fetch();

            if (!$colonneStatut || empty($colonneStatut['Type'])) {
                throw new RuntimeException(
                    'Impossible de vérifier le statut des commandes.'
                );
            }

            preg_match_all(
                "/'((?:[^'\\\\]|\\\\.)*)'/",
                (string) $colonneStatut['Type'],
                $correspondances
            );

            $statutsAutorises = array_map(
                'stripcslashes',
                $correspondances[1] ?? []
            );

            $statutAttente = null;

            foreach (
                ['En attente de paiement', 'En attente', 'En cours']
                as $candidat
            ) {
                if (in_array($candidat, $statutsAutorises, true)) {
                    $statutAttente = $candidat;
                    break;
                }
            }

            if ($statutAttente === null) {
                throw new RuntimeException(
                    'Aucun statut de commande en attente compatible avec la base de données.'
                );
            }

            /*
             * Création d'une référence unique.
             */

            $referenceCommande = 'CMD-'
                . date('YmdHis')
                . '-'
                . strtoupper(bin2hex(random_bytes(6)));

            /*
             * Protection de l'adresse IP.
             */

            $adresseIp = (string) ($_SERVER['REMOTE_ADDR'] ?? '');

            $adresseIpHash = $adresseIp !== ''
                ? hash('sha256', $adresseIp)
                : null;

            /*
             * Enregistrement de la commande et des coordonnées.
             */

            $insertion = $pdo->prepare(
                "INSERT INTO commandes
                (
                    reference,
                    nom_client,
                    email_client,
                    whatsapp,
                    pays,
                    total,
                    devise,
                    statut,
                    adresse_ip_hash
                )
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)"
            );

            $insertion->execute([
                $referenceCommande,
                $nom,
                $email,
                $whatsapp,
                $pays,
                number_format($totalVerifie, 2, '.', ''),
                $deviseVerifiee,
                $statutAttente,
                $adresseIpHash
            ]);

            $commandeId = (int) $pdo->lastInsertId();

            /*
             * Enregistrement du détail des livres.
             *
             * Une ligne par exemplaire acheté.
             */

            $insertionLivre = $pdo->prepare(
                "INSERT INTO commande_livres
                (
                    commande_id,
                    livre_id,
                    titre_snapshot,
                    prix_snapshot
                )
                VALUES (?, ?, ?, ?)"
            );

            foreach ($livresVerifies as $livre) {

                $id = (int) $livre['id'];
                $quantite = $ids[$id];

                for ($i = 0; $i < $quantite; $i++) {

                    $insertionLivre->execute([
                        $commandeId,
                        $id,
                        (string) $livre['titre'],
                        number_format(
                            (float) $livre['prix'],
                            2,
                            '.',
                            ''
                        )
                    ]);
                }
            }

            /*
             * Validation définitive de la transaction.
             */

            $pdo->commit();

            // Conserver uniquement l'identifiant de cette commande
            // pour autoriser le lancement du paiement dans l'étape suivante.
            $_SESSION['commande_paiement_id'] = $commandeId;

            // Jeton CSRF distinct pour la future demande de paiement.
            $_SESSION['csrf_paiement'] = bin2hex(random_bytes(32));

            $_SESSION['panier_livres'] = [];

            unset($_SESSION['csrf_commande']);

            $totalCommande = number_format(
                $totalVerifie,
                2,
                '.',
                ''
            );

            $deviseCommande = $deviseVerifiee;

            $commandeCreee = true;

        } catch (Throwable $e) {

            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }

            error_log(
                'Erreur création commande : ' . $e->getMessage()
            );

            $erreurs[] = 'Impossible d’enregistrer votre commande pour le moment. Veuillez réessayer.';
        }
    }
}

?>
<!DOCTYPE html>
<html lang="fr">

<head>

    <meta charset="UTF-8">

    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Finaliser ma commande | LUMINGU Alfred</title>

    <link rel="stylesheet" href="assets/style.css">

    <style>

        .commande-conteneur {
            max-width: 760px;
            margin: 50px auto;
            padding: 25px;
        }

        .commande-carte {
            background: #fff;
            padding: 30px;
            border-radius: 14px;
            box-shadow: 0 5px 25px rgba(0,0,0,.07);
        }

        .commande-carte h1 {
            margin-top: 0;
            color: #173b63;
        }

        .commande-champ {
            margin-bottom: 20px;
        }

        .commande-champ label {
            display: block;
            margin-bottom: 8px;
            font-weight: 600;
        }

        .commande-champ input {
            width: 100%;
            padding: 13px;
            border: 1px solid #ccd5df;
            border-radius: 7px;
            font-size: 16px;
            box-sizing: border-box;
        }

        .commande-aide {
            display: block;
            margin-top: 6px;
            font-size: 13px;
            color: #657386;
        }

        .commande-resume {
            background: #f4f7fa;
            padding: 18px;
            border-radius: 9px;
            margin: 25px 0;
        }

        .commande-total {
            font-size: 21px;
            font-weight: bold;
            color: #173b63;
        }

        .commande-erreur {
            background: #fff0f0;
            color: #9b2020;
            padding: 14px;
            border-radius: 7px;
            margin-bottom: 15px;
        }

        .commande-succes {
            background: #edf8f0;
            border: 1px solid #b8dfc2;
            padding: 25px;
            border-radius: 10px;
        }

        .commande-bouton {
            display: inline-block;
            width: 100%;
            padding: 15px;
            border: 0;
            border-radius: 8px;
            background: #173b63;
            color: white;
            font-size: 16px;
            font-weight: bold;
            cursor: pointer;
            text-align: center;
            text-decoration: none;
        }

        .commande-bouton:hover {
            background: #245783;
        }

        .commande-retour {
            display: inline-block;
            margin-top: 20px;
            color: #173b63;
        }

    </style>

</head>

<body>

<?php if ($commandeCreee): ?>

    <main class="commande-conteneur">

        <section class="commande-succes">

            <h1>Votre commande a été enregistrée !</h1>

            <p>
                Votre commande a bien été enregistrée.
            </p>

            <p>
                <strong>Référence de commande :</strong><br>
                <?= e($referenceCommande) ?>
            </p>

            <p>
                <strong>Montant total :</strong><br>
                <?= e($totalCommande) ?>
                <?= e($deviseCommande) ?>
            </p>

            <p>
                Votre commande est enregistrée, mais elle n'est pas encore payée.
                Cliquez sur le bouton ci-dessous pour accéder au paiement sécurisé.
            </p>

            <form method="post" action="creer-paiement.php">
                <input
                    type="hidden"
                    name="csrf_paiement"
                    value="<?= e((string) $_SESSION['csrf_paiement']) ?>"
                >

                <button class="commande-bouton" type="submit">
                    Payer maintenant
                </button>
            </form>

            <a class="commande-retour" href="index.php">
                Retour à l'accueil
            </a>

        </section>

    </main>

<?php else: ?>

    <main class="commande-conteneur">

        <section class="commande-carte">

            <h1>Finaliser votre commande</h1>

            <p>
                Veuillez renseigner vos coordonnées pour enregistrer votre commande.
            </p>

            <?php foreach ($erreurs as $erreur): ?>

                <div class="commande-erreur">
                    <?= e($erreur) ?>
                </div>

            <?php endforeach; ?>

            <div class="commande-resume">

                <h2>Résumé de votre commande</h2>

                <?php foreach ($livres as $livre): ?>

                    <?php
                    $id = (int) $livre['id'];
                    $quantite = $ids[$id] ?? 0;
                    ?>

                    <p>
                        <?= e((string) $livre['titre']) ?>
                        × <?= $quantite ?>
                    </p>

                <?php endforeach; ?>

                <p class="commande-total">

                    Total :
                    <?= number_format($total, 2, ',', ' ') ?>
                    <?= e($devise) ?>

                </p>

            </div>

            <form method="post" action="commander.php">

                <input
                    type="hidden"
                    name="csrf_token"
                    value="<?= e((string) $_SESSION['csrf_commande']) ?>"
                >

                <div class="commande-champ">

                    <label for="nom">
                        Nom complet *
                    </label>

                    <input
                        type="text"
                        id="nom"
                        name="nom"
                        maxlength="150"
                        autocomplete="name"
                        required
                        value="<?= e($nom) ?>"
                    >

                </div>

                <div class="commande-champ">

                    <label for="email">
                        Adresse e-mail *
                    </label>

                    <input
                        type="email"
                        id="email"
                        name="email"
                        maxlength="190"
                        autocomplete="email"
                        required
                        value="<?= e($email) ?>"
                    >

                </div>

                <div class="commande-champ">

                    <label for="whatsapp">
                        Numéro WhatsApp *
                    </label>

                    <input
                        type="tel"
                        id="whatsapp"
                        name="whatsapp"
                        maxlength="30"
                        autocomplete="tel"
                        placeholder="+243 000 000 000"
                        required
                        value="<?= e($whatsapp) ?>"
                    >

                    <small class="commande-aide">
                        Indiquez votre numéro avec l'indicatif international de votre pays.
                        Exemple : +243 pour la RDC.
                    </small>

                </div>

                <div class="commande-champ">

                    <label for="pays">
                        Pays de résidence *
                    </label>

                    <input
                        type="text"
                        id="pays"
                        name="pays"
                        maxlength="100"
                        autocomplete="country-name"
                        placeholder="Exemple : République démocratique du Congo"
                        required
                        value="<?= e($pays) ?>"
                    >

                </div>

                <button
                    class="commande-bouton"
                    type="submit"
                >
                    Enregistrer ma commande
                </button>

            </form>

            <a class="commande-retour" href="panier.php">
                ← Retour au panier
            </a>

        </section>

    </main>

<?php endif; ?>

</body>
</html>