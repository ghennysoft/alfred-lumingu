<?php
declare(strict_types=1);

require __DIR__ . '/../includes/bootstrap.php';

/*
|--------------------------------------------------------------------------
| GESTION DES VENTES - LUMINGU ALFRED
|--------------------------------------------------------------------------
| Consultation du chiffre d'affaires et de l'historique des ventes.
| Les commandes payées ou livrées sont considérées comme des ventes.
|--------------------------------------------------------------------------
*/

// Vérifier la connexion de l'administrateur.
if (empty($_SESSION['admin_id'])) {
    header('Location: login.php');
    exit;
}

// Vérifier que le compte administrateur est actif.
$verificationAdmin = $pdo->prepare(
    "SELECT id
     FROM administrateurs
     WHERE id = ?
     AND actif = 1
     LIMIT 1"
);

$verificationAdmin->execute([
    (int) $_SESSION['admin_id']
]);

if (!$verificationAdmin->fetch()) {
    $_SESSION = [];
    session_destroy();

    header('Location: login.php');
    exit;
}

$_SESSION['admin_derniere_activite'] = time();

// Protection de l'affichage HTML.
function e($valeur): string
{
    return htmlspecialchars(
        (string) $valeur,
        ENT_QUOTES | ENT_SUBSTITUTE,
        'UTF-8'
    );
}

// Formater les montants.
function montantVente($montant): string
{
    return number_format(
        (float) $montant,
        2,
        ',',
        ' '
    );
}

// Formater les dates.
function dateVente(?string $date): string
{
    if (!$date) {
        return 'Non disponible';
    }

    try {
        return (new DateTime($date))->format('d/m/Y à H:i');
    } catch (Exception $erreur) {
        return 'Date invalide';
    }
}

/*
|--------------------------------------------------------------------------
| STATISTIQUES GÉNÉRALES
|--------------------------------------------------------------------------
*/

// Nombre de ventes et chiffre d'affaires par devise.
$requeteTotaux = $pdo->query(
    "SELECT
        devise,
        COUNT(*) AS nombre_ventes,
        COALESCE(SUM(total), 0) AS chiffre_affaires
     FROM commandes
     WHERE statut IN ('Payée', 'Livrée')
     GROUP BY devise
     ORDER BY devise ASC"
);

$totauxParDevise = $requeteTotaux->fetchAll();

// Nombre total de ventes, toutes devises confondues.
$requeteNombreVentes = $pdo->query(
    "SELECT COUNT(*)
     FROM commandes
     WHERE statut IN ('Payée', 'Livrée')"
);

$totalVentes = (int) $requeteNombreVentes->fetchColumn();

// Nombre de commandes en attente.
$requeteAttente = $pdo->query(
    "SELECT COUNT(*)
     FROM commandes
     WHERE statut = 'En attente'"
);

$totalAttente = (int) $requeteAttente->fetchColumn();

// Nombre de commandes annulées.
$requeteAnnulees = $pdo->query(
    "SELECT COUNT(*)
     FROM commandes
     WHERE statut = 'Annulée'"
);

$totalAnnulees = (int) $requeteAnnulees->fetchColumn();

/*
|--------------------------------------------------------------------------
| VENTES DU MOIS EN COURS
|--------------------------------------------------------------------------
*/

$requeteMois = $pdo->query(
    "SELECT
        devise,
        COUNT(*) AS nombre_ventes,
        COALESCE(SUM(total), 0) AS chiffre_affaires
     FROM commandes
     WHERE statut IN ('Payée', 'Livrée')
     AND cree_le >= DATE_FORMAT(CURRENT_DATE(), '%Y-%m-01')
     AND cree_le < DATE_ADD(
         DATE_FORMAT(CURRENT_DATE(), '%Y-%m-01'),
         INTERVAL 1 MONTH
     )
     GROUP BY devise
     ORDER BY devise ASC"
);

$ventesMois = $requeteMois->fetchAll();

/*
|--------------------------------------------------------------------------
| HISTORIQUE DES VENTES
|--------------------------------------------------------------------------
*/

$requeteHistorique = $pdo->query(
    "SELECT
        id,
        reference,
        nom_client,
        email_client,
        total,
        devise,
        statut,
        cree_le
     FROM commandes
     WHERE statut IN ('Payée', 'Livrée')
     ORDER BY cree_le DESC, id DESC
     LIMIT 200"
);

$historique = $requeteHistorique->fetchAll();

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

    <title>Gestion des ventes | LUMINGU Alfred</title>

    <link rel="stylesheet" href="../assets/style.css">

    <style>
        .ventes-container {
            max-width: 1200px;
            margin: 35px auto;
            padding: 0 20px;
        }

        .ventes-retour {
            display: inline-block;
            margin-bottom: 20px;
            text-decoration: none;
        }

        .ventes-header {
            margin-bottom: 25px;
        }

        .ventes-header h1 {
            margin-bottom: 6px;
        }

        .ventes-cartes {
            display: grid;
            grid-template-columns: repeat(3, 1fr);
            gap: 15px;
            margin-bottom: 30px;
        }

        .ventes-carte {
            background: #fff;
            border: 1px solid #e2e8f0;
            border-radius: 12px;
            padding: 20px;
        }

        .ventes-carte strong {
            display: block;
            font-size: 28px;
            margin-top: 8px;
        }

        .ventes-section {
            background: #fff;
            border: 1px solid #e2e8f0;
            border-radius: 14px;
            padding: 22px;
            margin-bottom: 25px;
        }

        .ventes-section h2 {
            margin-top: 0;
        }

        .ventes-table-responsive {
            overflow-x: auto;
        }

        .ventes-table {
            width: 100%;
            border-collapse: collapse;
        }

        .ventes-table th,
        .ventes-table td {
            padding: 13px 10px;
            border-bottom: 1px solid #e2e8f0;
            text-align: left;
            vertical-align: top;
        }

        .ventes-table th {
            background: #f8fafc;
        }

        .ventes-statut {
            display: inline-block;
            padding: 5px 10px;
            border-radius: 20px;
            background: #dcfce7;
            color: #166534;
            font-size: 12px;
            font-weight: bold;
        }

        .ventes-lien {
            color: #1d4ed8;
            font-weight: 600;
            text-decoration: none;
        }

        .ventes-vide {
            padding: 20px;
            text-align: center;
            color: #64748b;
        }

        .ventes-note {
            color: #64748b;
            font-size: 13px;
            margin-top: 15px;
        }

        @media (max-width: 750px) {
            .ventes-cartes {
                grid-template-columns: 1fr;
            }

            .ventes-section {
                padding: 15px;
            }
        }
    </style>

</head>

<body class="admin-bg">

<main class="ventes-container">

    <a class="ventes-retour" href="index.php">
        ← Retour au tableau de bord
    </a>

    <header class="ventes-header">

        <h1>Gestion des ventes</h1>

        <p class="muted">
            Suivi du chiffre d'affaires et historique des ventes.
        </p>

    </header>

    <section class="ventes-cartes">

        <div class="ventes-carte">

            <span class="muted">Nombre total de ventes</span>

            <strong><?= $totalVentes ?></strong>

        </div>

        <div class="ventes-carte">

            <span class="muted">Commandes en attente</span>

            <strong><?= $totalAttente ?></strong>

        </div>

        <div class="ventes-carte">

            <span class="muted">Commandes annulées</span>

            <strong><?= $totalAnnulees ?></strong>

        </div>

    </section>

    <section class="ventes-section">

        <h2>Chiffre d'affaires total</h2>

        <?php if (empty($totauxParDevise)): ?>

            <p class="ventes-vide">
                Aucune vente confirmée pour le moment.
            </p>

        <?php else: ?>

            <div class="ventes-table-responsive">

                <table class="ventes-table">

                    <thead>
                        <tr>
                            <th>Devise</th>
                            <th>Nombre de ventes</th>
                            <th>Chiffre d'affaires</th>
                        </tr>
                    </thead>

                    <tbody>

                        <?php foreach ($totauxParDevise as $total): ?>

                            <tr>

                                <td>
                                    <?= e($total['devise']) ?>
                                </td>

                                <td>
                                    <?= (int) $total['nombre_ventes'] ?>
                                </td>

                                <td>
                                    <strong>
                                        <?= e(montantVente($total['chiffre_affaires'])) ?>
                                        <?= e($total['devise']) ?>
                                    </strong>
                                </td>

                            </tr>

                        <?php endforeach; ?>

                    </tbody>

                </table>

            </div>

        <?php endif; ?>

        <p class="ventes-note">
            Les montants sont séparés par devise. Aucune conversion
            entre dollars et francs congolais n'est effectuée.
        </p>

    </section>

    <section class="ventes-section">

        <h2>Ventes du mois en cours</h2>

        <?php if (empty($ventesMois)): ?>

            <p class="ventes-vide">
                Aucune vente confirmée ce mois-ci.
            </p>

        <?php else: ?>

            <div class="ventes-table-responsive">

                <table class="ventes-table">

                    <thead>
                        <tr>
                            <th>Devise</th>
                            <th>Nombre de ventes</th>
                            <th>Chiffre d'affaires</th>
                        </tr>
                    </thead>

                    <tbody>

                        <?php foreach ($ventesMois as $vente): ?>

                            <tr>

                                <td>
                                    <?= e($vente['devise']) ?>
                                </td>

                                <td>
                                    <?= (int) $vente['nombre_ventes'] ?>
                                </td>

                                <td>
                                    <strong>
                                        <?= e(montantVente($vente['chiffre_affaires'])) ?>
                                        <?= e($vente['devise']) ?>
                                    </strong>
                                </td>

                            </tr>

                        <?php endforeach; ?>

                    </tbody>

                </table>

            </div>

        <?php endif; ?>

    </section>

    <section class="ventes-section">

        <h2>Historique des ventes</h2>

        <?php if (empty($historique)): ?>

            <p class="ventes-vide">
                Aucune vente enregistrée pour le moment.
            </p>

        <?php else: ?>

            <div class="ventes-table-responsive">

                <table class="ventes-table">

                    <thead>

                        <tr>
                            <th>Référence</th>
                            <th>Client</th>
                            <th>Montant</th>
                            <th>Statut</th>
                            <th>Date</th>
                            <th>Détails</th>
                        </tr>

                    </thead>

                    <tbody>

                        <?php foreach ($historique as $vente): ?>

                            <tr>

                                <td>
                                    <?= e($vente['reference']) ?>
                                </td>

                                <td>

                                    <strong>
                                        <?= e($vente['nom_client']) ?>
                                    </strong>

                                    <br>

                                    <small>
                                        <?= e($vente['email_client']) ?>
                                    </small>

                                </td>

                                <td>
                                    <?= e(montantVente($vente['total'])) ?>
                                    <?= e($vente['devise']) ?>
                                </td>

                                <td>

                                    <span class="ventes-statut">
                                        <?= e($vente['statut']) ?>
                                    </span>

                                </td>

                                <td>
                                    <?= e(dateVente($vente['cree_le'])) ?>
                                </td>

                                <td>

                                    <a
                                        class="ventes-lien"
                                        href="gestion-commandes.php?id=<?= (int) $vente['id'] ?>"
                                    >
                                        Consulter
                                    </a>

                                </td>

                            </tr>

                        <?php endforeach; ?>

                    </tbody>

                </table>

            </div>

            <?php if (count($historique) === 200): ?>

                <p class="ventes-note">
                    Les 200 ventes les plus récentes sont affichées.
                </p>

            <?php endif; ?>

        <?php endif; ?>

    </section>

</main>

</body>
</html>