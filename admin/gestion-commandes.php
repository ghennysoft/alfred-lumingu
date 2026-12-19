<?php
declare(strict_types=1);

require __DIR__ . '/../includes/bootstrap.php';

/*
|--------------------------------------------------------------------------
| GESTION DES COMMANDES - LUMINGU ALFRED
|--------------------------------------------------------------------------
| Consultation des commandes, des articles et des paiements.
| Aucune validation manuelle des paiements.
|--------------------------------------------------------------------------
*/

// Vérifier la connexion de l'administrateur.
if (empty($_SESSION['admin_id'])) {
    header('Location: login.php');
    exit;
}

// Vérifier que le compte administrateur est toujours actif.
$verificationAdmin = $pdo->prepare(
    "SELECT id, nom, email
     FROM administrateurs
     WHERE id = ?
     AND actif = 1
     LIMIT 1"
);

$verificationAdmin->execute([
    (int) $_SESSION['admin_id']
]);

$administrateur = $verificationAdmin->fetch();

if (!$administrateur) {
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

// Formater une date.
function formaterDate(?string $date): string
{
    if (!$date) {
        return 'Non disponible';
    }

    try {
        $dateObjet = new DateTime($date);

        return $dateObjet->format('d/m/Y à H:i');

    } catch (Exception $erreur) {
        return 'Date invalide';
    }
}

// Déterminer la classe visuelle du statut.
function classeStatut(string $statut): string
{
    $statut = strtolower(trim($statut));

    if ($statut === 'payée' || $statut === 'payee') {
        return 'statut-paye';
    }

    if ($statut === 'livrée' || $statut === 'livree') {
        return 'statut-livree';
    }

    if ($statut === 'annulée' || $statut === 'annulee') {
        return 'statut-annule';
    }

    if ($statut === 'échouée' || $statut === 'echouee') {
        return 'statut-echoue';
    }

    return 'statut-attente';
}

// Vérifier si un identifiant de commande est demandé.
$idCommande = filter_input(
    INPUT_GET,
    'id',
    FILTER_VALIDATE_INT,
    [
        'options' => [
            'min_range' => 1
        ]
    ]
);

if ($idCommande === false) {
    $idCommande = null;
}

$commande = null;
$articles = [];
$paiements = [];

// Consulter une commande précise.
if ($idCommande !== null) {

    $requeteCommande = $pdo->prepare(
        "SELECT
            id,
            reference,
            nom_client,
            email_client,
            total,
            devise,
            statut,
            reference_paiement,
            cree_le,
            modifie_le
         FROM commandes
         WHERE id = ?
         LIMIT 1"
    );

    $requeteCommande->execute([
        $idCommande
    ]);

    $commande = $requeteCommande->fetch();

    if (!$commande) {
        http_response_code(404);
        exit('Commande introuvable.');
    }

    // Récupérer les livres associés à la commande.
    $requeteArticles = $pdo->prepare(
        "SELECT
            id,
            livre_id,
            titre_snapshot,
            prix_snapshot
         FROM commande_livres
         WHERE commande_id = ?
         ORDER BY id ASC"
    );

    $requeteArticles->execute([
        $idCommande
    ]);

    $articles = $requeteArticles->fetchAll();

    // Récupérer les paiements associés.
    $requetePaiements = $pdo->prepare(
        "SELECT
            id,
            fournisseur,
            reference_transaction,
            reference_session,
            montant,
            devise,
            statut,
            url_paiement,
            date_confirmation,
            cree_le
         FROM paiements
         WHERE commande_id = ?
         ORDER BY id DESC"
    );

    $requetePaiements->execute([
        $idCommande
    ]);

    $paiements = $requetePaiements->fetchAll();
}

// Charger la liste des commandes.
$requeteCommandes = $pdo->query(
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
     ORDER BY id DESC
     LIMIT 200"
);

$commandes = $requeteCommandes->fetchAll();

// Statistiques générales.
$statistiques = $pdo->query(
    "SELECT
        COUNT(*) AS total_commandes,
        COALESCE(
            SUM(CASE WHEN statut = 'Payée' THEN 1 ELSE 0 END),
            0
        ) AS commandes_payees,
        COALESCE(
            SUM(CASE WHEN statut = 'En attente' THEN 1 ELSE 0 END),
            0
        ) AS commandes_attente,
        COALESCE(
            SUM(CASE WHEN statut = 'Annulée' THEN 1 ELSE 0 END),
            0
        ) AS commandes_annulees
     FROM commandes"
)->fetch();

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

    <title>Gestion des commandes | Administration</title>

    <link rel="stylesheet" href="../assets/style.css">

    <style>
        .gestion-container {
            max-width: 1250px;
            margin: 35px auto;
            padding: 0 20px;
        }

        .retour-dashboard {
            display: inline-block;
            margin-bottom: 20px;
            text-decoration: none;
        }

        .gestion-header {
            margin-bottom: 25px;
        }

        .gestion-header h1 {
            margin-bottom: 6px;
        }

        .statistiques-commandes {
            display: grid;
            grid-template-columns: repeat(4, 1fr);
            gap: 15px;
            margin-bottom: 30px;
        }

        .statistique-commande {
            background: #fff;
            border: 1px solid #e2e8f0;
            border-radius: 12px;
            padding: 20px;
        }

        .statistique-commande strong {
            display: block;
            font-size: 27px;
            margin-top: 8px;
        }

        .bloc-commandes {
            background: #fff;
            border: 1px solid #e2e8f0;
            border-radius: 14px;
            padding: 22px;
            margin-bottom: 25px;
        }

        .table-commandes {
            width: 100%;
            border-collapse: collapse;
        }

        .table-commandes th,
        .table-commandes td {
            padding: 13px 10px;
            border-bottom: 1px solid #e2e8f0;
            text-align: left;
            vertical-align: top;
        }

        .table-commandes th {
            background: #f8fafc;
        }

        .table-responsive {
            overflow-x: auto;
        }

        .statut-commande {
            display: inline-block;
            padding: 5px 10px;
            border-radius: 20px;
            font-size: 12px;
            font-weight: bold;
            white-space: nowrap;
        }

        .statut-paye {
            background: #dcfce7;
            color: #166534;
        }

        .statut-livree {
            background: #dbeafe;
            color: #1e40af;
        }

        .statut-attente {
            background: #fef3c7;
            color: #92400e;
        }

        .statut-annule {
            background: #fee2e2;
            color: #991b1b;
        }

        .statut-echoue {
            background: #fce7f3;
            color: #9d174d;
        }

        .lien-commande {
            color: #1d4ed8;
            font-weight: 600;
            text-decoration: none;
        }

        .detail-commande {
            display: grid;
            grid-template-columns: repeat(2, 1fr);
            gap: 15px;
            margin-top: 20px;
        }

        .detail-element {
            padding: 15px;
            background: #f8fafc;
            border-radius: 9px;
            overflow-wrap: anywhere;
        }

        .detail-element small {
            display: block;
            color: #64748b;
            margin-bottom: 5px;
        }

        .detail-element strong {
            overflow-wrap: anywhere;
        }

        .retour-liste {
            display: inline-block;
            margin-bottom: 20px;
            text-decoration: none;
        }

        .message-vide {
            padding: 25px;
            text-align: center;
            color: #64748b;
        }

        @media (max-width: 850px) {
            .statistiques-commandes {
                grid-template-columns: repeat(2, 1fr);
            }
        }

        @media (max-width: 600px) {
            .statistiques-commandes {
                grid-template-columns: 1fr;
            }

            .detail-commande {
                grid-template-columns: 1fr;
            }

            .bloc-commandes {
                padding: 15px;
            }
        }
    </style>

</head>

<body class="admin-bg">

<main class="gestion-container">

    <a class="retour-dashboard" href="index.php">
        ← Retour au tableau de bord
    </a>

    <?php if ($commande): ?>

        <!-- DÉTAIL D'UNE COMMANDE -->

        <div class="gestion-header">

            <h1>Détail de la commande</h1>

            <p class="muted">
                Référence : <?= e($commande['reference']) ?>
            </p>

        </div>

        <a
            class="retour-liste"
            href="gestion-commandes.php"
        >
            ← Retour à la liste des commandes
        </a>

        <section class="bloc-commandes">

            <h2>Informations du client</h2>

            <div class="detail-commande">

                <div class="detail-element">
                    <small>Nom du client</small>
                    <strong><?= e($commande['nom_client']) ?></strong>
                </div>

                <div class="detail-element">
                    <small>Adresse e-mail</small>
                    <strong><?= e($commande['email_client']) ?></strong>
                </div>

                <div class="detail-element">
                    <small>Référence de commande</small>
                    <strong><?= e($commande['reference']) ?></strong>
                </div>

                <div class="detail-element">
                    <small>Date de création</small>
                    <strong><?= e(formaterDate($commande['cree_le'])) ?></strong>
                </div>

                <div class="detail-element">
                    <small>Montant total</small>
                    <strong>
                        <?= e(number_format(
                            (float) $commande['total'],
                            2,
                            ',',
                            ' '
                        )) ?>
                        <?= e($commande['devise']) ?>
                    </strong>
                </div>

                <div class="detail-element">
                    <small>Statut</small>

                    <span class="statut-commande <?= e(classeStatut((string) $commande['statut'])) ?>">
                        <?= e($commande['statut']) ?>
                    </span>
                </div>

                <div class="detail-element">
                    <small>Référence de paiement</small>
                    <strong>
                        <?= e($commande['reference_paiement'] ?: 'Non renseignée') ?>
                    </strong>
                </div>

                <div class="detail-element">
                    <small>Dernière modification</small>
                    <strong>
                        <?= e(formaterDate($commande['modifie_le'])) ?>
                    </strong>
                </div>

            </div>

        </section>

        <section class="bloc-commandes">

            <h2>Livres commandés</h2>

            <?php if (empty($articles)): ?>

                <p class="message-vide">
                    Aucun article enregistré pour cette commande.
                </p>

            <?php else: ?>

                <div class="table-responsive">

                    <table class="table-commandes">

                        <thead>
                            <tr>
                                <th>Ouvrage</th>
                                <th>Prix au moment de la commande</th>
                            </tr>
                        </thead>

                        <tbody>

                            <?php foreach ($articles as $article): ?>

                                <tr>

                                    <td>
                                        <?= e($article['titre_snapshot']) ?>
                                    </td>

                                    <td>
                                        <?= e(number_format(
                                            (float) $article['prix_snapshot'],
                                            2,
                                            ',',
                                            ' '
                                        )) ?>
                                    </td>

                                </tr>

                            <?php endforeach; ?>

                        </tbody>

                    </table>

                </div>

            <?php endif; ?>

        </section>

        <section class="bloc-commandes">

            <h2>Historique des paiements</h2>

            <?php if (empty($paiements)): ?>

                <p class="message-vide">
                    Aucun paiement enregistré pour cette commande.
                </p>

            <?php else: ?>

                <div class="table-responsive">

                    <table class="table-commandes">

                        <thead>
                            <tr>
                                <th>Fournisseur</th>
                                <th>Transaction</th>
                                <th>Montant</th>
                                <th>Statut</th>
                                <th>Confirmation</th>
                            </tr>
                        </thead>

                        <tbody>

                            <?php foreach ($paiements as $paiement): ?>

                                <tr>

                                    <td>
                                        <?= e($paiement['fournisseur']) ?>
                                    </td>

                                    <td>
                                        <?= e(
                                            $paiement['reference_transaction']
                                            ?: $paiement['reference_session']
                                            ?: 'Non renseignée'
                                        ) ?>
                                    </td>

                                    <td>
                                        <?= e(number_format(
                                            (float) $paiement['montant'],
                                            2,
                                            ',',
                                            ' '
                                        )) ?>
                                        <?= e($paiement['devise']) ?>
                                    </td>

                                    <td>
                                        <span class="statut-commande <?= e(classeStatut((string) $paiement['statut'])) ?>">
                                            <?= e($paiement['statut']) ?>
                                        </span>
                                    </td>

                                    <td>
                                        <?= e(formaterDate($paiement['date_confirmation'])) ?>
                                    </td>

                                </tr>

                            <?php endforeach; ?>

                        </tbody>

                    </table>

                </div>

            <?php endif; ?>

        </section>

    <?php else: ?>

        <!-- LISTE DES COMMANDES -->

        <div class="gestion-header">

            <h1>Gestion des commandes</h1>

            <p class="muted">
                Consultation des commandes et suivi des paiements.
            </p>

        </div>

        <section class="statistiques-commandes">

            <div class="statistique-commande">
                <span class="muted">Total des commandes</span>
                <strong>
                    <?= (int) $statistiques['total_commandes'] ?>
                </strong>
            </div>

            <div class="statistique-commande">
                <span class="muted">Commandes payées</span>
                <strong>
                    <?= (int) $statistiques['commandes_payees'] ?>
                </strong>
            </div>

            <div class="statistique-commande">
                <span class="muted">En attente</span>
                <strong>
                    <?= (int) $statistiques['commandes_attente'] ?>
                </strong>
            </div>

            <div class="statistique-commande">
                <span class="muted">Commandes annulées</span>
                <strong>
                    <?= (int) $statistiques['commandes_annulees'] ?>
                </strong>
            </div>

        </section>

        <section class="bloc-commandes">

            <h2>Liste des commandes</h2>

            <?php if (empty($commandes)): ?>

                <p class="message-vide">
                    Aucune commande enregistrée pour le moment.
                </p>

            <?php else: ?>

                <div class="table-responsive">

                    <table class="table-commandes">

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

                            <?php foreach ($commandes as $commandeListe): ?>

                                <tr>

                                    <td>
                                        <?= e($commandeListe['reference']) ?>
                                    </td>

                                    <td>
                                        <strong>
                                            <?= e($commandeListe['nom_client']) ?>
                                        </strong>
                                        <br>
                                        <small>
                                            <?= e($commandeListe['email_client']) ?>
                                        </small>
                                    </td>

                                    <td>
                                        <?= e(number_format(
                                            (float) $commandeListe['total'],
                                            2,
                                            ',',
                                            ' '
                                        )) ?>
                                        <?= e($commandeListe['devise']) ?>
                                    </td>

                                    <td>

                                        <span class="statut-commande <?= e(classeStatut((string) $commandeListe['statut'])) ?>">
                                            <?= e($commandeListe['statut']) ?>
                                        </span>

                                    </td>

                                    <td>
                                        <?= e(formaterDate($commandeListe['cree_le'])) ?>
                                    </td>

                                    <td>

                                        <a
                                            class="lien-commande"
                                            href="gestion-commandes.php?id=<?= (int) $commandeListe['id'] ?>"
                                        >
                                            Consulter
                                        </a>

                                    </td>

                                </tr>

                            <?php endforeach; ?>

                        </tbody>

                    </table>

                </div>

                <?php if (count($commandes) === 200): ?>

                    <p class="muted">
                        Les 200 commandes les plus récentes sont affichées.
                    </p>

                <?php endif; ?>

            <?php endif; ?>

        </section>

    <?php endif; ?>

</main>

</body>
</html>