<?php
declare(strict_types=1);

require __DIR__ . '/../includes/bootstrap.php';

/*
|--------------------------------------------------------------------------
| TABLEAU DE BORD ADMINISTRATEUR
|--------------------------------------------------------------------------
*/

// Vérifier que l'administrateur est connecté.
if (empty($_SESSION['admin_id'])) {
    header('Location: login.php');
    exit;
}

// Vérifier que le compte existe toujours et reste actif.
$verification = $pdo->prepare(
    "SELECT id, nom, email
     FROM administrateurs
     WHERE id = ?
     AND actif = 1
     LIMIT 1"
);

$verification->execute([(int) $_SESSION['admin_id']]);
$administrateur = $verification->fetch();

if (!$administrateur) {
    $_SESSION = [];
    session_destroy();

    header('Location: login.php');
    exit;
}

// Actualiser les informations de session.
$_SESSION['admin_nom'] = $administrateur['nom'];
$_SESSION['admin_email'] = $administrateur['email'];
$_SESSION['admin_derniere_activite'] = time();

// Fonction de protection de l'affichage HTML.
function e($valeur): string
{
    return htmlspecialchars(
        (string) $valeur,
        ENT_QUOTES | ENT_SUBSTITUTE,
        'UTF-8'
    );
}

try {

    // Nombre total de livres.
    $totalLivres = (int) $pdo->query(
        "SELECT COUNT(*) FROM livres"
    )->fetchColumn();

    // Nombre de livres publiés.
    $livresPublies = (int) $pdo->query(
        "SELECT COUNT(*) FROM livres WHERE actif = 1"
    )->fetchColumn();

    // Nombre total de commandes.
    $totalCommandes = (int) $pdo->query(
        "SELECT COUNT(*) FROM commandes"
    )->fetchColumn();

    // Nombre de commandes payées.
    $commandesPayees = (int) $pdo->query(
        "SELECT COUNT(*) FROM commandes WHERE statut = 'Payée'"
    )->fetchColumn();

    // Chiffre d'affaires des commandes payées.
    $chiffreAffaires = (float) $pdo->query(
        "SELECT COALESCE(SUM(total), 0)
         FROM commandes
         WHERE statut = 'Payée'"
    )->fetchColumn();

    // Dernières commandes enregistrées.
    $requeteCommandes = $pdo->query(
        "SELECT reference, nom_client, email_client,
                total, devise, statut, cree_le
         FROM commandes
         ORDER BY id DESC
         LIMIT 8"
    );

    $dernieresCommandes = $requeteCommandes->fetchAll();

} catch (PDOException $e) {

    error_log(
        'LUMINGU - Erreur tableau de bord : '
        . $e->getMessage()
    );

    http_response_code(500);
    exit('Impossible de charger le tableau de bord.');
}

?>
<!doctype html>
<html lang="fr">

<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">

    <meta name="robots" content="noindex, nofollow">

    <title>Tableau de bord | LUMINGU Alfred</title>

    <link rel="stylesheet" href="../assets/style.css">
</head>

<body>

<header class="topbar">

    <a class="brand" href="../index.php">
        <span class="brand-mark">LA</span>

        <span>
            LUMINGU <b>ADMIN</b>
            <small>Administration</small>
        </span>
    </a>

    <nav>
        <a href="../index.php" target="_blank" rel="noopener">
            Voir le site
        </a>

        <a href="logout.php">
            Déconnexion
        </a>
    </nav>

</header>

<main class="section admin-main">

    <p class="eyebrow">ESPACE DE GESTION</p>

    <h1>
        Bonjour <?= e($administrateur['nom']) ?>
    </h1>

    <p class="muted">
        Bienvenue dans l'espace d'administration de votre librairie numérique.
    </p>

    <!-- STATISTIQUES -->

    <div class="admin-stats">

        <div class="admin-panel">
            <p class="muted">Livres enregistrés</p>
            <h2><?= $totalLivres ?></h2>
            <p class="small-note">
                <?= $livresPublies ?> livre(s) publié(s)
            </p>
        </div>

        <div class="admin-panel">
            <p class="muted">Commandes</p>
            <h2><?= $totalCommandes ?></h2>
            <p class="small-note">
                <?= $commandesPayees ?> commande(s) payée(s)
            </p>
        </div>

        <div class="admin-panel">
            <p class="muted">Chiffre d'affaires</p>
            <h2>
                <?= number_format($chiffreAffaires, 2, ',', ' ') ?>
                USD
            </h2>
            <p class="small-note">
                Total des commandes payées
            </p>
        </div>

    </div>

    <!-- MENU ADMINISTRATION -->

    <section class="admin-panel">

        <h2>Gestion du site</h2>

        <div class="admin-menu">

            <a href="gestion-livres.php" class="button">
                Gestion des livres
            </a>

            <a href="gestion-commandes.php" class="button">
                Gestion des commandes
            </a>

            <a href="gestion-ventes.php" class="button">
                Ventes et statistiques
            </a>

            <a href="gestion-emails.php" class="button">
                Gestion des e-mails
            </a>

            <a href="profil.php" class="button">
                Profil de l'auteur
            </a>

            <a href="parametres.php" class="button">
                Paramètres du site
            </a>

        </div>

        <p class="small-note">
            Gérez vos livres, commandes, ventes, e-mails et informations du site.
        </p>

    </section>

    <!-- DERNIÈRES COMMANDES -->

    <section class="admin-panel">

        <h2>Dernières commandes</h2>

        <?php if (empty($dernieresCommandes)): ?>

            <p class="muted">
                Aucune commande enregistrée pour le moment.
            </p>

        <?php else: ?>

            <div class="admin-table-wrapper">

                <table>

                    <thead>
                        <tr>
                            <th>Référence</th>
                            <th>Client</th>
                            <th>Montant</th>
                            <th>Statut</th>
                            <th>Date</th>
                        </tr>
                    </thead>

                    <tbody>

                    <?php foreach ($dernieresCommandes as $commande): ?>

                        <tr>

                            <td>
                                <?= e($commande['reference']) ?>
                            </td>

                            <td>
                                <?= e($commande['nom_client']) ?>
                                <br>
                                <small>
                                    <?= e($commande['email_client']) ?>
                                </small>
                            </td>

                            <td>
                                <?= number_format(
                                    (float) $commande['total'],
                                    2,
                                    ',',
                                    ' '
                                ) ?>
                                <?= e($commande['devise']) ?>
                            </td>

                            <td>
                                <?= e($commande['statut']) ?>
                            </td>

                            <td>
                                <?= e($commande['cree_le']) ?>
                            </td>

                        </tr>

                    <?php endforeach; ?>

                    </tbody>

                </table>

            </div>

        <?php endif; ?>

    </section>

</main>

<footer>
    <p>
        © <?= date('Y') ?> LUMINGU Alfred — Administration
    </p>
</footer>

</body>
</html>