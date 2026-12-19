<?php
declare(strict_types=1);

/**
 * ADMINISTRATION DES EMAILS
 * Site personnel de LUMINGU Alfred
 */

require_once dirname(__DIR__, 2) . '/includes/bootstrap.php';

// --------------------------------------------------
// 1. VÉRIFICATION DE LA SESSION ADMINISTRATEUR
// --------------------------------------------------

if (
    !isset($_SESSION['admin_id'])
    || !is_numeric($_SESSION['admin_id'])
) {
    header('Location: ../login.php');
    exit;
}

$adminId = (int) $_SESSION['admin_id'];

$verificationAdmin = $pdo->prepare("
    SELECT id
    FROM administrateurs
    WHERE id = :id AND actif = 1
    LIMIT 1
");

$verificationAdmin->execute(['id' => $adminId]);

if (!$verificationAdmin->fetchColumn()) {
    $_SESSION = [];
    session_destroy();

    header('Location: ../login.php');
    exit;
}

$_SESSION['admin_derniere_activite'] = time();

// --------------------------------------------------
// 2. PROTECTION CSRF
// --------------------------------------------------

if (
    !isset($_SESSION['csrf_gestion_emails'])
    || !is_string($_SESSION['csrf_gestion_emails'])
) {
    $_SESSION['csrf_gestion_emails'] = bin2hex(random_bytes(32));
}

$csrfToken = $_SESSION['csrf_gestion_emails'];

// --------------------------------------------------
// 3. FONCTION D'ÉCHAPPEMENT HTML
// --------------------------------------------------

function eEmail(mixed $valeur): string
{
    return htmlspecialchars(
        (string) $valeur,
        ENT_QUOTES | ENT_SUBSTITUTE,
        'UTF-8'
    );
}

// --------------------------------------------------
// 4. TRAITEMENT DE LA RELANCE MANUELLE
// --------------------------------------------------

$message = '';
$typeMessage = 'success';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $tokenRecu = $_POST['csrf_token'] ?? '';

    if (
        !is_string($tokenRecu)
        || !hash_equals($csrfToken, $tokenRecu)
    ) {
        http_response_code(403);
        exit('Requête refusée : vérification de sécurité échouée.');
    }

    $emailId = filter_var(
        $_POST['email_id'] ?? null,
        FILTER_VALIDATE_INT,
        ['options' => ['min_range' => 1]]
    );

    if ($emailId === false) {

        $message = "Identifiant d'e-mail invalide.";
        $typeMessage = 'error';

    } else {

        try {

            $pdo->beginTransaction();

            $requete = $pdo->prepare("
                SELECT id, statut
                FROM file_emails
                WHERE id = :id
                FOR UPDATE
            ");

            $requete->execute(['id' => $emailId]);

            $email = $requete->fetch(PDO::FETCH_ASSOC);

            if (!$email) {
                throw new RuntimeException(
                    "Cet e-mail n'existe pas."
                );
            }

            if ($email['statut'] !== 'Échec') {
                throw new RuntimeException(
                    "Seuls les e-mails en échec peuvent être relancés."
                );
            }

            $miseAJour = $pdo->prepare("
                UPDATE file_emails
                SET
                    statut = 'En attente',
                    prochain_essai = NOW(),
                    verrouille_jusqua = NULL,
                    derniere_erreur = NULL
                WHERE id = :id
            ");

            $miseAJour->execute(['id' => $emailId]);

            $pdo->commit();

            $message = "L'e-mail a été remis dans la file d'attente.";

        } catch (Throwable $exception) {

            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }

            $message = $exception instanceof RuntimeException
                ? $exception->getMessage()
                : "Impossible de relancer cet e-mail.";

            if (!$exception instanceof RuntimeException) {
                error_log(
                    '[Administration emails] '
                    . $exception->getMessage()
                );
            }

            $typeMessage = 'error';
        }
    }
}

// --------------------------------------------------
// 5. FILTRAGE DES EMAILS
// --------------------------------------------------

$filtre = $_GET['statut'] ?? 'Tous';

$statutsAutorises = [
    'Tous',
    'En attente',
    'En cours',
    'Envoyé',
    'Échec'
];

if (!in_array($filtre, $statutsAutorises, true)) {
    $filtre = 'Tous';
}

// --------------------------------------------------
// 6. STATISTIQUES
// --------------------------------------------------

$statistiques = $pdo->query("
    SELECT
        COUNT(*) AS total,
        SUM(statut = 'En attente') AS attente,
        SUM(statut = 'En cours') AS en_cours,
        SUM(statut = 'Envoyé') AS envoyes,
        SUM(statut = 'Échec') AS echecs
    FROM file_emails
")->fetch(PDO::FETCH_ASSOC);

// --------------------------------------------------
// 7. RÉCUPÉRATION DES EMAILS
// --------------------------------------------------

if ($filtre === 'Tous') {

    $requete = $pdo->query("
        SELECT
            id,
            commande_id,
            destinataire,
            sujet,
            statut,
            tentatives,
            prochain_essai,
            derniere_erreur,
            cree_le,
            envoye_le
        FROM file_emails
        ORDER BY id DESC
        LIMIT 200
    ");

} else {

    $requete = $pdo->prepare("
        SELECT
            id,
            commande_id,
            destinataire,
            sujet,
            statut,
            tentatives,
            prochain_essai,
            derniere_erreur,
            cree_le,
            envoye_le
        FROM file_emails
        WHERE statut = :statut
        ORDER BY id DESC
        LIMIT 200
    ");

    $requete->execute(['statut' => $filtre]);
}

$emails = $requete->fetchAll(PDO::FETCH_ASSOC);

// --------------------------------------------------
// 8. CLASSES CSS SELON LE STATUT
// --------------------------------------------------

function classeStatutEmail(string $statut): string
{
    return match ($statut) {
        'Envoyé' => 'envoye',
        'Échec' => 'echec',
        'En cours' => 'encours',
        default => 'attente'
    };
}

?>
<!DOCTYPE html>
<html lang="fr">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex,nofollow">

    <title>Gestion des e-mails | Administration</title>

    <style>
        * {
            box-sizing: border-box;
        }

        body {
            margin: 0;
            padding: 25px;
            font-family: Arial, sans-serif;
            background: #f4f6f8;
            color: #222;
        }

        .conteneur {
            max-width: 1250px;
            margin: auto;
        }

        h1 {
            color: #171717;
        }

        .retour {
            display: inline-block;
            margin-bottom: 20px;
            color: #176b43;
            text-decoration: none;
            font-weight: bold;
        }

        .statistiques {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(150px, 1fr));
            gap: 15px;
            margin: 25px 0;
        }

        .carte {
            padding: 20px;
            background: white;
            border-radius: 10px;
            box-shadow: 0 2px 8px rgba(0,0,0,.06);
        }

        .carte strong {
            display: block;
            font-size: 27px;
            margin-top: 8px;
        }

        .message {
            padding: 14px;
            margin: 15px 0;
            border-radius: 7px;
        }

        .success {
            background: #d9f3e3;
            color: #145b31;
        }

        .error {
            background: #f9dddd;
            color: #8a1717;
        }

        .filtres {
            display: flex;
            flex-wrap: wrap;
            gap: 10px;
            margin: 20px 0;
        }

        .filtres a {
            padding: 9px 14px;
            background: white;
            color: #222;
            text-decoration: none;
            border-radius: 6px;
            border: 1px solid #ddd;
        }

        .filtres a.actif {
            background: #176b43;
            color: white;
        }

        .table-conteneur {
            overflow-x: auto;
            background: white;
            border-radius: 10px;
            box-shadow: 0 2px 8px rgba(0,0,0,.06);
        }

        table {
            width: 100%;
            min-width: 950px;
            border-collapse: collapse;
        }

        th, td {
            padding: 13px;
            text-align: left;
            border-bottom: 1px solid #eee;
            vertical-align: top;
        }

        th {
            background: #f0f3f1;
        }

        .badge {
            display: inline-block;
            padding: 6px 10px;
            border-radius: 20px;
            font-size: 12px;
            font-weight: bold;
        }

        .envoye {
            background: #d9f3e3;
            color: #145b31;
        }

        .echec {
            background: #f9dddd;
            color: #8a1717;
        }

        .encours {
            background: #fff0c7;
            color: #765500;
        }

        .attente {
            background: #e5e9ed;
            color: #39434c;
        }

        .erreur-detail {
            max-width: 300px;
            color: #a32626;
            font-size: 12px;
            overflow-wrap: anywhere;
        }

        .bouton {
            border: none;
            padding: 9px 12px;
            border-radius: 6px;
            background: #176b43;
            color: white;
            cursor: pointer;
        }

        .bouton:hover {
            background: #105331;
        }

        .vide {
            padding: 25px;
            text-align: center;
        }

        @media (max-width: 600px) {
            body {
                padding: 12px;
            }
        }
    </style>
</head>

<body>

<div class="conteneur">

    <a class="retour" href="../index.php">
        ← Retour au tableau de bord
    </a>

    <h1>Gestion des e-mails</h1>

    <p>
        Consultation des e-mails automatiques liés aux commandes
        et gestion des tentatives d'envoi.
    </p>

    <?php if ($message !== ''): ?>
        <div class="message <?= eEmail($typeMessage) ?>">
            <?= eEmail($message) ?>
        </div>
    <?php endif; ?>

    <div class="statistiques">

        <div class="carte">
            Total
            <strong><?= (int) ($statistiques['total'] ?? 0) ?></strong>
        </div>

        <div class="carte">
            En attente
            <strong><?= (int) ($statistiques['attente'] ?? 0) ?></strong>
        </div>

        <div class="carte">
            En cours
            <strong><?= (int) ($statistiques['en_cours'] ?? 0) ?></strong>
        </div>

        <div class="carte">
            Envoyés
            <strong><?= (int) ($statistiques['envoyes'] ?? 0) ?></strong>
        </div>

        <div class="carte">
            En échec
            <strong><?= (int) ($statistiques['echecs'] ?? 0) ?></strong>
        </div>

    </div>

    <h2>Historique des e-mails</h2>

    <div class="filtres">

        <?php foreach ($statutsAutorises as $statut): ?>

            <a
                href="?statut=<?= urlencode($statut) ?>"
                class="<?= $filtre === $statut ? 'actif' : '' ?>"
            >
                <?= eEmail($statut) ?>
            </a>

        <?php endforeach; ?>

    </div>

    <div class="table-conteneur">

        <?php if (empty($emails)): ?>

            <div class="vide">
                Aucun e-mail dans cette catégorie.
            </div>

        <?php else: ?>

            <table>

                <thead>
                    <tr>
                        <th>ID</th>
                        <th>Commande</th>
                        <th>Destinataire</th>
                        <th>Sujet</th>
                        <th>Statut</th>
                        <th>Tentatives</th>
                        <th>Dernière erreur</th>
                        <th>Date</th>
                        <th>Action</th>
                    </tr>
                </thead>

                <tbody>

                <?php foreach ($emails as $email): ?>

                    <tr>

                        <td>
                            #<?= (int) $email['id'] ?>
                        </td>

                        <td>
                            #<?= (int) $email['commande_id'] ?>
                        </td>

                        <td>
                            <?= eEmail($email['destinataire']) ?>
                        </td>

                        <td>
                            <?= eEmail($email['sujet']) ?>
                        </td>

                        <td>
                            <span class="badge <?= eEmail(classeStatutEmail($email['statut'])) ?>">
                                <?= eEmail($email['statut']) ?>
                            </span>
                        </td>

                        <td>
                            <?= (int) $email['tentatives'] ?>
                        </td>

                        <td>
                            <?php if (!empty($email['derniere_erreur'])): ?>

                                <div class="erreur-detail">
                                    <?= eEmail($email['derniere_erreur']) ?>
                                </div>

                            <?php else: ?>

                                —

                            <?php endif; ?>
                        </td>

                        <td>
                            <?= eEmail($email['cree_le']) ?>
                        </td>

                        <td>

                            <?php if ($email['statut'] === 'Échec'): ?>

                                <form
                                    method="POST"
                                    onsubmit="return confirm('Remettre cet e-mail dans la file d’attente ?');"
                                >

                                    <input
                                        type="hidden"
                                        name="csrf_token"
                                        value="<?= eEmail($csrfToken) ?>"
                                    >

                                    <input
                                        type="hidden"
                                        name="email_id"
                                        value="<?= (int) $email['id'] ?>"
                                    >

                                    <button class="bouton" type="submit">
                                        Relancer
                                    </button>

                                </form>

                            <?php else: ?>

                                —

                            <?php endif; ?>

                        </td>

                    </tr>

                <?php endforeach; ?>

                </tbody>

            </table>

        <?php endif; ?>

    </div>

</div>

</body>
</html>