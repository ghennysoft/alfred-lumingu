<?php
declare(strict_types=1);

require __DIR__ . '/includes/bootstrap.php';

function panierE($valeur): string
{
    return htmlspecialchars((string) $valeur, ENT_QUOTES, 'UTF-8');
}

if (!isset($_SESSION['panier_livres']) || !is_array($_SESSION['panier_livres'])) {
    $_SESSION['panier_livres'] = [];
}

if (
    !isset($_SESSION['csrf_panier']) ||
    !is_string($_SESSION['csrf_panier']) ||
    strlen($_SESSION['csrf_panier']) !== 64
) {
    $_SESSION['csrf_panier'] = bin2hex(random_bytes(32));
}

$panier = &$_SESSION['panier_livres'];
$message = '';
$typeMessage = 'erreur';

/*
|--------------------------------------------------------------------------
| TRAITEMENT DES FORMULAIRES
|--------------------------------------------------------------------------
*/

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $jeton = (string) (
        $_POST['csrf_token']
        ?? $_POST['csrf']
        ?? ''
    );

    if (
        $jeton === '' ||
        !hash_equals($_SESSION['csrf_panier'], $jeton)
    ) {
        $_SESSION['flash_panier'] = [
            'type' => 'erreur',
            'texte' => 'La vérification de sécurité a échoué. Veuillez réessayer.'
        ];

        header('Location: panier.php');
        exit;
    }

    $action = (string) ($_POST['action'] ?? '');

    /*
    |--------------------------------------------------------------------------
    | AJOUTER UN LIVRE
    |--------------------------------------------------------------------------
    */

    if ($action === 'ajouter') {
        $livreId = filter_var(
            $_POST['livre_id'] ?? null,
            FILTER_VALIDATE_INT
        );

        if (!$livreId || $livreId < 1) {
            $message = 'Le livre sélectionné est invalide.';
        } else {
            $requete = $pdo->prepare(
                "SELECT id, prix_devise
                 FROM livres
                 WHERE id = ? AND actif = 1
                 LIMIT 1"
            );

            $requete->execute([$livreId]);
            $livreAjoute = $requete->fetch();

            if (!$livreAjoute) {
                $message = 'Ce livre est indisponible.';
            } else {
                // Vérification de la devise des livres déjà présents.
                $devisesExistantes = [];

                if (!empty($panier)) {
                    $idsExistants = array_map(
                        'intval',
                        array_keys($panier)
                    );

                    $idsExistants = array_values(
                        array_filter($idsExistants, fn($id) => $id > 0)
                    );

                    if (!empty($idsExistants)) {
                        $placeholders = implode(
                            ',',
                            array_fill(0, count($idsExistants), '?')
                        );

                        $requete = $pdo->prepare(
                            "SELECT id, prix_devise
                             FROM livres
                             WHERE id IN ($placeholders)
                             AND actif = 1"
                        );

                        $requete->execute($idsExistants);
                        $livresExistants = $requete->fetchAll();

                        $idsValides = [];

                        foreach ($livresExistants as $livreExistant) {
                            $idsValides[] = (int) $livreExistant['id'];

                            $devisesExistantes[] = strtoupper(
                                trim((string) $livreExistant['prix_devise'])
                            );
                        }

                        // Retrait des livres supprimés ou désactivés.
                        foreach (array_keys($panier) as $idExistant) {
                            if (!in_array(
                                (int) $idExistant,
                                $idsValides,
                                true
                            )) {
                                unset($panier[$idExistant]);
                            }
                        }
                    }
                }

                $nouvelleDevise = strtoupper(
                    trim((string) $livreAjoute['prix_devise'])
                );

                if (
                    !empty($devisesExistantes) &&
                    !in_array($nouvelleDevise, $devisesExistantes, true)
                ) {
                    $message = 'Vous ne pouvez pas mélanger plusieurs devises dans un même panier.';
                } else {
                    $cle = (string) $livreId;

                    $quantiteActuelle = isset($panier[$cle])
                        ? (int) $panier[$cle]
                        : 0;

                    if ($quantiteActuelle >= 10) {
                        $message = 'La quantité maximale pour un livre est de 10 exemplaires.';
                    } else {
                        $panier[$cle] = $quantiteActuelle + 1;
                        $message = 'Le livre a été ajouté à votre panier.';
                        $typeMessage = 'succes';
                    }
                }
            }
        }
    }

    /*
    |--------------------------------------------------------------------------
    | MODIFIER UNE QUANTITÉ
    |--------------------------------------------------------------------------
    */

    elseif ($action === 'modifier') {
        $livreId = filter_var(
            $_POST['livre_id'] ?? null,
            FILTER_VALIDATE_INT
        );

        $quantite = filter_var(
            $_POST['quantite'] ?? null,
            FILTER_VALIDATE_INT
        );

        if (
            !$livreId ||
            $livreId < 1 ||
            !isset($panier[(string) $livreId]) ||
            $quantite === false ||
            $quantite < 1 ||
            $quantite > 10
        ) {
            $message = 'La quantité demandée est invalide.';
        } else {
            $panier[(string) $livreId] = $quantite;
            $message = 'La quantité a été mise à jour.';
            $typeMessage = 'succes';
        }
    }

    /*
    |--------------------------------------------------------------------------
    | SUPPRIMER UN LIVRE
    |--------------------------------------------------------------------------
    */

    elseif ($action === 'supprimer') {
        $livreId = filter_var(
            $_POST['livre_id'] ?? null,
            FILTER_VALIDATE_INT
        );

        if ($livreId && $livreId > 0) {
            unset($panier[(string) $livreId]);
            $message = 'Le livre a été retiré du panier.';
            $typeMessage = 'succes';
        }
    }

    /*
    |--------------------------------------------------------------------------
    | VIDER LE PANIER
    |--------------------------------------------------------------------------
    */

    elseif ($action === 'vider') {
        $panier = [];
        $message = 'Votre panier est maintenant vide.';
        $typeMessage = 'succes';
    }

    else {
        $message = 'Action non reconnue.';
    }

    $_SESSION['flash_panier'] = [
        'type' => $typeMessage,
        'texte' => $message
    ];

    header('Location: panier.php');
    exit;
}

/*
|--------------------------------------------------------------------------
| MESSAGE DE CONFIRMATION
|--------------------------------------------------------------------------
*/

if (isset($_SESSION['flash_panier'])) {
    $flash = $_SESSION['flash_panier'];

    $message = (string) ($flash['texte'] ?? '');
    $typeMessage = (string) ($flash['type'] ?? 'erreur');

    unset($_SESSION['flash_panier']);
}

/*
|--------------------------------------------------------------------------
| NETTOYAGE ET CHARGEMENT DES LIVRES
|--------------------------------------------------------------------------
*/

$livres = [];
$total = 0;
$devise = '';
$panierInvalide = false;

// Nettoyage des identifiants et quantités.
foreach ($panier as $id => $quantite) {
    $id = (int) $id;
    $quantite = (int) $quantite;

    if ($id < 1 || $quantite < 1 || $quantite > 10) {
        unset($panier[(string) $id]);
        continue;
    }

    $panier[(string) $id] = $quantite;
}

if (!empty($panier)) {
    $ids = array_map('intval', array_keys($panier));

    $placeholders = implode(
        ',',
        array_fill(0, count($ids), '?')
    );

    $requete = $pdo->prepare(
        "SELECT id, titre, sous_titre, prix, prix_devise, couverture
         FROM livres
         WHERE id IN ($placeholders)
         AND actif = 1"
    );

    $requete->execute($ids);
    $livresTrouves = $requete->fetchAll();

    $idsTrouves = [];

    foreach ($livresTrouves as $livre) {
        $id = (int) $livre['id'];
        $idsTrouves[] = $id;

        $quantite = (int) $panier[(string) $id];
        $prix = (float) $livre['prix'];

        $livre['quantite'] = $quantite;
        $livre['sous_total'] = $prix * $quantite;

        $livres[] = $livre;

        $deviseLivre = strtoupper(
            trim((string) $livre['prix_devise'])
        );

        if ($devise === '') {
            $devise = $deviseLivre;
        } elseif ($devise !== $deviseLivre) {
            $panierInvalide = true;
        }

        $total += $livre['sous_total'];
    }

    // Les livres devenus indisponibles sont retirés.
    foreach (array_keys($panier) as $id) {
        if (!in_array((int) $id, $idsTrouves, true)) {
            unset($panier[$id]);
        }
    }
}

$panierVide = empty($livres);
?>

<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Mon panier | LUMINGU Alfred</title>

    <link rel="stylesheet" href="assets/style.css">

    <style>
        .conteneur-panier {
            max-width: 1000px;
            margin: 40px auto;
            padding: 20px;
        }

        .table-panier {
            width: 100%;
            border-collapse: collapse;
            margin: 25px 0;
        }

        .table-panier th,
        .table-panier td {
            padding: 14px;
            border-bottom: 1px solid #ddd;
            text-align: left;
        }

        .table-panier th {
            background: #f2f5f9;
        }

        .couverture-panier {
            width: 65px;
            height: 85px;
            object-fit: cover;
            border-radius: 5px;
        }

        .formulaire-panier {
            display: flex;
            align-items: center;
            gap: 8px;
            flex-wrap: wrap;
        }

        .formulaire-panier input[type="number"] {
            width: 65px;
            padding: 8px;
        }

        .bouton-panier {
            display: inline-block;
            padding: 10px 16px;
            border: none;
            border-radius: 5px;
            cursor: pointer;
            text-decoration: none;
            margin: 4px;
        }

        .bouton-principal {
            background: #12345a;
            color: white;
        }

        .bouton-secondaire {
            background: #e5e9ef;
            color: #172b45;
        }

        .bouton-danger {
            background: #a83232;
            color: white;
        }

        .message-panier {
            padding: 14px;
            margin: 15px 0;
            border-radius: 5px;
        }

        .message-panier.succes {
            background: #e4f5e9;
            color: #17652d;
        }

        .message-panier.erreur {
            background: #fbe8e8;
            color: #8a2020;
        }

        .total-panier {
            text-align: right;
            font-size: 1.4rem;
            font-weight: bold;
            margin: 25px 0;
        }

        @media (max-width: 650px) {
            .table-panier,
            .table-panier tbody,
            .table-panier tr,
            .table-panier td {
                display: block;
                width: 100%;
                box-sizing: border-box;
            }

            .table-panier thead {
                display: none;
            }

            .table-panier tr {
                margin-bottom: 20px;
                border: 1px solid #ddd;
                padding: 12px;
            }

            .table-panier td {
                border: none;
                padding: 8px 0;
            }
        }
    </style>
</head>

<body>

<header>
    <nav>
        <a href="index.php">Accueil</a>
        <a href="index.php#livres">Les livres</a>
        <a href="panier.php">Mon panier</a>
    </nav>
</header>

<main class="conteneur-panier">

    <h1>Mon panier</h1>

    <?php if ($message !== ''): ?>
        <div class="message-panier <?= panierE($typeMessage) ?>">
            <?= panierE($message) ?>
        </div>
    <?php endif; ?>

    <?php if ($panierVide): ?>

        <p>Votre panier est actuellement vide.</p>

        <a href="index.php#livres" class="bouton-panier bouton-principal">
            Découvrir les livres
        </a>

    <?php else: ?>

        <?php if ($panierInvalide): ?>
            <div class="message-panier erreur">
                Votre panier contient des livres dans des devises différentes.
                Veuillez retirer certains livres avant de continuer.
            </div>
        <?php endif; ?>

        <table class="table-panier">

            <thead>
                <tr>
                    <th>Livre</th>
                    <th>Prix unitaire</th>
                    <th>Quantité</th>
                    <th>Sous-total</th>
                    <th>Action</th>
                </tr>
            </thead>

            <tbody>

                <?php foreach ($livres as $livre): ?>

                    <tr>
                        <td>
                            <?php if (!empty($livre['couverture'])): ?>
                                <img
                                    src="<?= panierE($livre['couverture']) ?>"
                                    alt="<?= panierE($livre['titre']) ?>"
                                    class="couverture-panier"
                                >
                            <?php endif; ?>

                            <br>

                            <strong><?= panierE($livre['titre']) ?></strong>

                            <?php if (!empty($livre['sous_titre'])): ?>
                                <br>
                                <small><?= panierE($livre['sous_titre']) ?></small>
                            <?php endif; ?>
                        </td>

                        <td>
                            <?= number_format((float) $livre['prix'], 2, ',', ' ') ?>
                            <?= panierE($livre['prix_devise']) ?>
                        </td>

                        <td>
                            <form method="POST" class="formulaire-panier">

                                <input
                                    type="hidden"
                                    name="csrf_token"
                                    value="<?= panierE($_SESSION['csrf_panier']) ?>"
                                >

                                <input
                                    type="hidden"
                                    name="action"
                                    value="modifier"
                                >

                                <input
                                    type="hidden"
                                    name="livre_id"
                                    value="<?= (int) $livre['id'] ?>"
                                >

                                <input
                                    type="number"
                                    name="quantite"
                                    min="1"
                                    max="10"
                                    value="<?= (int) $livre['quantite'] ?>"
                                    required
                                >

                                <button
                                    type="submit"
                                    class="bouton-panier bouton-secondaire"
                                >
                                    Mettre à jour
                                </button>

                            </form>
                        </td>

                        <td>
                            <?= number_format((float) $livre['sous_total'], 2, ',', ' ') ?>
                            <?= panierE($livre['prix_devise']) ?>
                        </td>

                        <td>
                            <form method="POST">

                                <input
                                    type="hidden"
                                    name="csrf_token"
                                    value="<?= panierE($_SESSION['csrf_panier']) ?>"
                                >

                                <input
                                    type="hidden"
                                    name="action"
                                    value="supprimer"
                                >

                                <input
                                    type="hidden"
                                    name="livre_id"
                                    value="<?= (int) $livre['id'] ?>"
                                >

                                <button
                                    type="submit"
                                    class="bouton-panier bouton-danger"
                                >
                                    Supprimer
                                </button>

                            </form>
                        </td>
                    </tr>

                <?php endforeach; ?>

            </tbody>

        </table>

        <div class="total-panier">
            Total :
            <?= number_format($total, 2, ',', ' ') ?>
            <?= panierE($devise) ?>
        </div>

        <form method="POST">

            <input
                type="hidden"
                name="csrf_token"
                value="<?= panierE($_SESSION['csrf_panier']) ?>"
            >

            <input type="hidden" name="action" value="vider">

            <button
                type="submit"
                class="bouton-panier bouton-danger"
                onclick="return confirm('Voulez-vous vraiment vider votre panier ?');"
            >
                Vider le panier
            </button>

        </form>

        <div style="margin-top: 25px;">

            <a href="index.php#livres" class="bouton-panier bouton-secondaire">
                Continuer les achats
            </a>

            <?php if (!$panierInvalide): ?>

                <a
                    href="commander.php"
                    class="bouton-panier bouton-principal"
                >
                    Passer commande
                </a>

            <?php endif; ?>

        </div>

    <?php endif; ?>

</main>

</body>
</html>