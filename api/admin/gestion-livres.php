<?php
declare(strict_types=1);

require __DIR__ . '/../includes/bootstrap.php';

/*
|--------------------------------------------------------------------------
| GESTION DES LIVRES - LUMINGU ALFRED
|--------------------------------------------------------------------------
| Ajout, modification, publication et dépublication des livres.
| Compatible PHP 7.4 et versions supérieures.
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

// Actualiser l'activité de la session.
$_SESSION['admin_derniere_activite'] = time();

// Fonction de protection HTML.
function e($valeur): string
{
    return htmlspecialchars(
        (string) $valeur,
        ENT_QUOTES | ENT_SUBSTITUTE,
        'UTF-8'
    );
}

// Préparer le jeton CSRF.
if (empty($_SESSION['csrf'])) {
    $_SESSION['csrf'] = bin2hex(random_bytes(32));
}

$message = '';
$typeMessage = '';

// Identifiant du livre à modifier.
$idModification = filter_input(
    INPUT_GET,
    'modifier',
    FILTER_VALIDATE_INT,
    [
        'options' => [
            'min_range' => 1
        ]
    ]
);

if ($idModification === false) {
    $idModification = null;
}

// Valeurs initiales du formulaire.
$livreFormulaire = [
    'id' => '',
    'titre' => '',
    'sous_titre' => '',
    'description' => '',
    'prix' => '',
    'prix_devise' => 'USD',
    'couverture' => '',
    'fichier_pdf_prive' => '',
    'actif' => 1,
    'ordre' => 0
];

// Récupérer les informations du livre à modifier.
if ($idModification !== null) {

    $requeteLivre = $pdo->prepare(
        "SELECT
            id,
            titre,
            sous_titre,
            description,
            prix,
            prix_devise,
            couverture,
            fichier_pdf_prive,
            actif,
            ordre
         FROM livres
         WHERE id = ?
         LIMIT 1"
    );

    $requeteLivre->execute([
        $idModification
    ]);

    $livreExistant = $requeteLivre->fetch();

    if (!$livreExistant) {
        http_response_code(404);
        exit('Livre introuvable.');
    }

    $livreFormulaire = $livreExistant;
}

// Traitement des formulaires.
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    // Vérifier le jeton CSRF.
    $jeton = (string) ($_POST['csrf'] ?? '');

    if (
        empty($_SESSION['csrf'])
        || !hash_equals($_SESSION['csrf'], $jeton)
    ) {
        http_response_code(403);
        exit('Requête refusée. Vérification de sécurité échouée.');
    }

    $action = (string) ($_POST['action'] ?? '');

    /*
    |--------------------------------------------------------------------------
    | AJOUT OU MODIFICATION D'UN LIVRE
    |--------------------------------------------------------------------------
    */

    if ($action === 'enregistrer') {

        $id = filter_var(
            $_POST['id'] ?? '',
            FILTER_VALIDATE_INT,
            [
                'options' => [
                    'min_range' => 1
                ]
            ]
        );

        $titre = trim((string) ($_POST['titre'] ?? ''));

        $sousTitre = trim(
            (string) ($_POST['sous_titre'] ?? '')
        );

        $description = trim(
            (string) ($_POST['description'] ?? '')
        );

        $prixSaisi = str_replace(
            ',',
            '.',
            trim((string) ($_POST['prix'] ?? ''))
        );

        $devise = strtoupper(
            trim((string) ($_POST['prix_devise'] ?? 'USD'))
        );

        $couverture = trim(
            (string) ($_POST['couverture'] ?? '')
        );

        $fichierPdf = trim(
            (string) ($_POST['fichier_pdf_prive'] ?? '')
        );

        $actif = isset($_POST['actif']) ? 1 : 0;

        $ordre = filter_var(
            $_POST['ordre'] ?? '0',
            FILTER_VALIDATE_INT
        );

        $erreurs = [];

        // Vérifier le titre.
        if ($titre === '' || strlen($titre) > 255) {
            $erreurs[] = 'Le titre est obligatoire et ne doit pas dépasser 255 caractères.';
        }

        // Vérifier le sous-titre.
        if (strlen($sousTitre) > 255) {
            $erreurs[] = 'Le sous-titre est trop long.';
        }

        // Vérifier la description.
        if (strlen($description) > 100000) {
            $erreurs[] = 'La description est trop longue.';
        }

        // Vérifier le prix.
        if (
            $prixSaisi === ''
            || !is_numeric($prixSaisi)
            || !is_finite((float) $prixSaisi)
            || (float) $prixSaisi < 0
            || (float) $prixSaisi > 999999999
        ) {
            $erreurs[] = 'Le prix indiqué est invalide.';
        }

        // Vérifier la devise.
        if (!preg_match('/^[A-Z]{3,8}$/', $devise)) {
            $erreurs[] = 'La devise doit contenir entre 3 et 8 lettres.';
        }

        // Vérifier les chemins des fichiers.
        if (strlen($couverture) > 500) {
            $erreurs[] = 'Le chemin de la couverture est trop long.';
        }

        if (strlen($fichierPdf) > 500) {
            $erreurs[] = 'Le chemin du PDF est trop long.';
        }

        // Vérifier l'ordre d'affichage.
        if ($ordre === false || $ordre < 0) {
            $erreurs[] = 'L’ordre d’affichage doit être un nombre positif ou nul.';
        }

        // Vérifier le format du chemin PDF privé.
        if (
            $fichierPdf !== ''
            && (
                strpos($fichierPdf, "\0") !== false
                || strpos($fichierPdf, '..') !== false
            )
        ) {
            $erreurs[] = 'Le chemin du PDF privé contient des caractères interdits.';
        }

        if (empty($erreurs)) {

            try {

                if ($id !== false && $id !== null) {

                    // Vérifier l'existence du livre.
                    $verificationLivre = $pdo->prepare(
                        "SELECT id FROM livres WHERE id = ? LIMIT 1"
                    );

                    $verificationLivre->execute([$id]);

                    if (!$verificationLivre->fetch()) {
                        throw new RuntimeException(
                            'Le livre à modifier est introuvable.'
                        );
                    }

                    // Modifier le livre.
                    $requete = $pdo->prepare(
                        "UPDATE livres SET
                            titre = :titre,
                            sous_titre = :sous_titre,
                            description = :description,
                            prix = :prix,
                            prix_devise = :devise,
                            couverture = :couverture,
                            fichier_pdf_prive = :pdf,
                            actif = :actif,
                            ordre = :ordre
                         WHERE id = :id"
                    );

                    $requete->execute([
                        ':titre' => $titre,
                        ':sous_titre' => $sousTitre,
                        ':description' => $description,
                        ':prix' => $prixSaisi,
                        ':devise' => $devise,
                        ':couverture' => $couverture,
                        ':pdf' => $fichierPdf,
                        ':actif' => $actif,
                        ':ordre' => $ordre,
                        ':id' => $id
                    ]);

                    $message = 'Le livre a été modifié avec succès.';

                } else {

                    // Ajouter un nouveau livre.
                    $requete = $pdo->prepare(
                        "INSERT INTO livres (
                            titre,
                            sous_titre,
                            description,
                            prix,
                            prix_devise,
                            couverture,
                            fichier_pdf_prive,
                            actif,
                            ordre
                        ) VALUES (
                            :titre,
                            :sous_titre,
                            :description,
                            :prix,
                            :devise,
                            :couverture,
                            :pdf,
                            :actif,
                            :ordre
                        )"
                    );

                    $requete->execute([
                        ':titre' => $titre,
                        ':sous_titre' => $sousTitre,
                        ':description' => $description,
                        ':prix' => $prixSaisi,
                        ':devise' => $devise,
                        ':couverture' => $couverture,
                        ':pdf' => $fichierPdf,
                        ':actif' => $actif,
                        ':ordre' => $ordre
                    ]);

                    $message = 'Le nouveau livre a été ajouté avec succès.';
                }

                // Renouveler le jeton CSRF.
                $_SESSION['csrf'] = bin2hex(random_bytes(32));

                // Éviter la répétition du formulaire après actualisation.
                $_SESSION['flash_livres'] = [
                    'message' => $message,
                    'type' => 'success'
                ];

                header('Location: gestion-livres.php');
                exit;

            } catch (Throwable $erreur) {

                error_log(
                    'LUMINGU - Gestion des livres : '
                    . $erreur->getMessage()
                );

                $message = $erreur instanceof RuntimeException
                    ? $erreur->getMessage()
                    : 'Une erreur est survenue lors de l’enregistrement.';

                $typeMessage = 'error';
            }

        } else {

            $message = implode(' ', $erreurs);
            $typeMessage = 'error';

            $livreFormulaire = [
                'id' => $id ?: '',
                'titre' => $titre,
                'sous_titre' => $sousTitre,
                'description' => $description,
                'prix' => $prixSaisi,
                'prix_devise' => $devise,
                'couverture' => $couverture,
                'fichier_pdf_prive' => $fichierPdf,
                'actif' => $actif,
                'ordre' => $ordre
            ];
        }
    }

    /*
    |--------------------------------------------------------------------------
    | DÉPUBLICATION D'UN LIVRE
    |--------------------------------------------------------------------------
    */

    if ($action === 'depublier') {

        $id = filter_var(
            $_POST['id'] ?? '',
            FILTER_VALIDATE_INT,
            [
                'options' => [
                    'min_range' => 1
                ]
            ]
        );

        if ($id === false) {

            $message = 'Identifiant de livre invalide.';
            $typeMessage = 'error';

        } else {

            $requete = $pdo->prepare(
                "UPDATE livres
                 SET actif = 0
                 WHERE id = ?"
            );

            $requete->execute([$id]);

            $_SESSION['csrf'] = bin2hex(random_bytes(32));

            $_SESSION['flash_livres'] = [
                'message' => 'Le livre a été dépublié.',
                'type' => 'success'
            ];

            header('Location: gestion-livres.php');
            exit;
        }
    }
}

// Récupérer un éventuel message temporaire.
if (!empty($_SESSION['flash_livres'])) {

    $message = (string) $_SESSION['flash_livres']['message'];

    $typeMessage = (string) $_SESSION['flash_livres']['type'];

    unset($_SESSION['flash_livres']);
}

// Charger la liste des livres.
$requeteLivres = $pdo->query(
    "SELECT
        id,
        titre,
        prix,
        prix_devise,
        actif,
        ordre,
        cree_le
     FROM livres
     ORDER BY ordre ASC, id DESC"
);

$livres = $requeteLivres->fetchAll();

$totalLivres = count($livres);

$totalPublies = 0;

foreach ($livres as $livre) {
    if ((int) $livre['actif'] === 1) {
        $totalPublies++;
    }
}

$totalNonPublies = $totalLivres - $totalPublies;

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

    <title>Gestion des livres | Administration</title>

    <link rel="stylesheet" href="../assets/style.css">

    <style>
        .gestion-container {
            max-width: 1200px;
            margin: 35px auto;
            padding: 0 20px;
        }

        .gestion-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 15px;
            flex-wrap: wrap;
            margin-bottom: 25px;
        }

        .gestion-header h1 {
            margin-bottom: 5px;
        }

        .gestion-cartes {
            display: grid;
            grid-template-columns: repeat(3, 1fr);
            gap: 15px;
            margin-bottom: 30px;
        }

        .gestion-carte {
            background: #fff;
            border: 1px solid #e2e8f0;
            border-radius: 12px;
            padding: 20px;
        }

        .gestion-carte strong {
            display: block;
            font-size: 27px;
            margin-top: 8px;
        }

        .gestion-formulaire {
            background: #fff;
            padding: 25px;
            border-radius: 14px;
            border: 1px solid #e2e8f0;
            margin-bottom: 30px;
        }

        .gestion-formulaire h2 {
            margin-top: 0;
            margin-bottom: 20px;
        }

        .gestion-champs {
            display: grid;
            grid-template-columns: repeat(2, 1fr);
            gap: 18px;
        }

        .gestion-champ {
            display: flex;
            flex-direction: column;
            gap: 7px;
        }

        .gestion-champ.large {
            grid-column: 1 / -1;
        }

        .gestion-champ label {
            font-weight: 600;
        }

        .gestion-champ input,
        .gestion-champ textarea,
        .gestion-champ select {
            width: 100%;
            padding: 11px;
            border: 1px solid #cbd5e1;
            border-radius: 7px;
            font: inherit;
        }

        .gestion-champ textarea {
            min-height: 130px;
            resize: vertical;
        }

        .gestion-aide {
            font-size: 13px;
            color: #64748b;
        }

        .gestion-checkbox {
            display: flex;
            align-items: center;
            gap: 10px;
            margin-top: 20px;
        }

        .gestion-actions {
            display: flex;
            gap: 10px;
            flex-wrap: wrap;
            margin-top: 22px;
        }

        .gestion-table {
            background: #fff;
            padding: 20px;
            border-radius: 14px;
            border: 1px solid #e2e8f0;
        }

        .gestion-table table {
            width: 100%;
            border-collapse: collapse;
        }

        .gestion-table th,
        .gestion-table td {
            padding: 13px 10px;
            border-bottom: 1px solid #e2e8f0;
            text-align: left;
        }

        .gestion-table th {
            background: #f8fafc;
        }

        .statut-livre {
            display: inline-block;
            padding: 5px 9px;
            border-radius: 20px;
            font-size: 12px;
            font-weight: bold;
        }

        .statut-publie {
            background: #dcfce7;
            color: #166534;
        }

        .statut-inactif {
            background: #fee2e2;
            color: #991b1b;
        }

        .gestion-lien {
            color: #1d4ed8;
            font-weight: 600;
            text-decoration: none;
        }

        .gestion-depublier {
            border: 0;
            background: transparent;
            color: #b91c1c;
            cursor: pointer;
            font: inherit;
            font-weight: 600;
        }

        .gestion-message {
            padding: 14px 17px;
            border-radius: 8px;
            margin-bottom: 20px;
        }

        .gestion-message.success {
            background: #dcfce7;
            color: #166534;
        }

        .gestion-message.error {
            background: #fee2e2;
            color: #991b1b;
        }

        .gestion-retour {
            display: inline-block;
            margin-bottom: 20px;
            text-decoration: none;
        }

        @media (max-width: 750px) {
            .gestion-cartes {
                grid-template-columns: 1fr;
            }

            .gestion-champs {
                grid-template-columns: 1fr;
            }

            .gestion-champ.large {
                grid-column: auto;
            }

            .gestion-table {
                overflow-x: auto;
            }

            .gestion-table table {
                min-width: 650px;
            }
        }
    </style>

</head>

<body class="admin-bg">

<main class="gestion-container">

    <a class="gestion-retour" href="index.php">
        ← Retour au tableau de bord
    </a>

    <div class="gestion-header">

        <div>
            <h1>Gestion des livres</h1>

            <p class="muted">
                Ajouter, modifier et organiser les publications.
            </p>
        </div>

        <a class="button" href="gestion-livres.php">
            + Nouveau livre
        </a>

    </div>

    <?php if ($message !== ''): ?>

        <div class="gestion-message <?= e($typeMessage) ?>">
            <?= e($message) ?>
        </div>

    <?php endif; ?>

    <section class="gestion-cartes">

        <div class="gestion-carte">
            <span class="muted">Total des livres</span>
            <strong><?= $totalLivres ?></strong>
        </div>

        <div class="gestion-carte">
            <span class="muted">Livres publiés</span>
            <strong><?= $totalPublies ?></strong>
        </div>

        <div class="gestion-carte">
            <span class="muted">Livres dépubliés</span>
            <strong><?= $totalNonPublies ?></strong>
        </div>

    </section>

    <section class="gestion-formulaire">

        <h2>
            <?= !empty($livreFormulaire['id'])
                ? 'Modifier un livre'
                : 'Ajouter un nouveau livre' ?>
        </h2>

        <form method="post" action="gestion-livres.php">

            <input
                type="hidden"
                name="csrf"
                value="<?= e($_SESSION['csrf']) ?>"
            >

            <input
                type="hidden"
                name="action"
                value="enregistrer"
            >

            <input
                type="hidden"
                name="id"
                value="<?= e($livreFormulaire['id'] ?? '') ?>"
            >

            <div class="gestion-champs">

                <div class="gestion-champ large">

                    <label for="titre">Titre du livre *</label>

                    <input
                        type="text"
                        id="titre"
                        name="titre"
                        maxlength="255"
                        required
                        value="<?= e($livreFormulaire['titre'] ?? '') ?>"
                    >

                </div>

                <div class="gestion-champ large">

                    <label for="sous_titre">Sous-titre</label>

                    <input
                        type="text"
                        id="sous_titre"
                        name="sous_titre"
                        maxlength="255"
                        value="<?= e($livreFormulaire['sous_titre'] ?? '') ?>"
                    >

                </div>

                <div class="gestion-champ large">

                    <label for="description">Description du livre</label>

                    <textarea
                        id="description"
                        name="description"
                    ><?= e($livreFormulaire['description'] ?? '') ?></textarea>

                </div>

                <div class="gestion-champ">

                    <label for="prix">Prix *</label>

                    <input
                        type="number"
                        id="prix"
                        name="prix"
                        min="0"
                        max="999999999"
                        step="0.01"
                        required
                        value="<?= e($livreFormulaire['prix'] ?? '') ?>"
                    >

                </div>

                <div class="gestion-champ">

                    <label for="prix_devise">Devise *</label>

                    <select id="prix_devise" name="prix_devise" required>

                        <option
                            value="USD"
                            <?= ($livreFormulaire['prix_devise'] ?? 'USD') === 'USD' ? 'selected' : '' ?>
                        >
                            USD - Dollar américain
                        </option>

                        <option
                            value="CDF"
                            <?= ($livreFormulaire['prix_devise'] ?? '') === 'CDF' ? 'selected' : '' ?>
                        >
                            CDF - Franc congolais
                        </option>

                    </select>

                </div>

                <div class="gestion-champ large">

                    <label for="couverture">
                        Chemin de la couverture
                    </label>

                    <input
                        type="text"
                        id="couverture"
                        name="couverture"
                        maxlength="500"
                        value="<?= e($livreFormulaire['couverture'] ?? '') ?>"
                        placeholder="Exemple : uploads/couverture-livre.jpg"
                    >

                    <span class="gestion-aide">
                        Indiquer le chemin de l'image déjà présente dans le site.
                    </span>

                </div>

                <div class="gestion-champ large">

                    <label for="fichier_pdf_prive">
                        Chemin privé du fichier PDF
                    </label>

                    <input
                        type="text"
                        id="fichier_pdf_prive"
                        name="fichier_pdf_prive"
                        maxlength="500"
                        value="<?= e($livreFormulaire['fichier_pdf_prive'] ?? '') ?>"
                        placeholder="Exemple : livres/ouvrage.pdf"
                    >

                    <span class="gestion-aide">
                        Le PDF devra être conservé hors du dossier public du site.
                    </span>

                </div>

                <div class="gestion-champ">

                    <label for="ordre">Ordre d'affichage</label>

                    <input
                        type="number"
                        id="ordre"
                        name="ordre"
                        min="0"
                        step="1"
                        value="<?= e($livreFormulaire['ordre'] ?? 0) ?>"
                    >

                </div>

            </div>

            <label class="gestion-checkbox">

                <input
                    type="checkbox"
                    name="actif"
                    value="1"
                    <?= (int) ($livreFormulaire['actif'] ?? 1) === 1 ? 'checked' : '' ?>
                >

                Publier ce livre sur le site

            </label>

            <div class="gestion-actions">

                <button class="button" type="submit">
                    <?= !empty($livreFormulaire['id'])
                        ? 'Enregistrer les modifications'
                        : 'Ajouter le livre' ?>
                </button>

                <?php if (!empty($livreFormulaire['id'])): ?>

                    <a
                        class="button"
                        href="gestion-livres.php"
                    >
                        Annuler
                    </a>

                <?php endif; ?>

            </div>

        </form>

    </section>

    <section class="gestion-table">

        <h2>Liste des livres</h2>

        <?php if (empty($livres)): ?>

            <p class="muted">
                Aucun livre enregistré pour le moment.
            </p>

        <?php else: ?>

            <table>

                <thead>

                    <tr>
                        <th>ID</th>
                        <th>Titre</th>
                        <th>Prix</th>
                        <th>Statut</th>
                        <th>Ordre</th>
                        <th>Actions</th>
                    </tr>

                </thead>

                <tbody>

                    <?php foreach ($livres as $livre): ?>

                        <tr>

                            <td><?= (int) $livre['id'] ?></td>

                            <td><?= e($livre['titre']) ?></td>

                            <td>
                                <?= e(number_format(
                                    (float) $livre['prix'],
                                    2,
                                    ',',
                                    ' '
                                )) ?>
                                <?= e($livre['prix_devise']) ?>
                            </td>

                            <td>

                                <?php if ((int) $livre['actif'] === 1): ?>

                                    <span class="statut-livre statut-publie">
                                        Publié
                                    </span>

                                <?php else: ?>

                                    <span class="statut-livre statut-inactif">
                                        Dépublié
                                    </span>

                                <?php endif; ?>

                            </td>

                            <td><?= (int) $livre['ordre'] ?></td>

                            <td>

                                <a
                                    class="gestion-lien"
                                    href="gestion-livres.php?modifier=<?= (int) $livre['id'] ?>"
                                >
                                    Modifier
                                </a>

                                <?php if ((int) $livre['actif'] === 1): ?>

                                    <br><br>

                                    <form
                                        method="post"
                                        action="gestion-livres.php"
                                        onsubmit="return confirm('Voulez-vous vraiment dépublier ce livre ?');"
                                    >

                                        <input
                                            type="hidden"
                                            name="csrf"
                                            value="<?= e($_SESSION['csrf']) ?>"
                                        >

                                        <input
                                            type="hidden"
                                            name="action"
                                            value="depublier"
                                        >

                                        <input
                                            type="hidden"
                                            name="id"
                                            value="<?= (int) $livre['id'] ?>"
                                        >

                                        <button
                                            class="gestion-depublier"
                                            type="submit"
                                        >
                                            Dépublier
                                        </button>

                                    </form>

                                <?php endif; ?>

                            </td>

                        </tr>

                    <?php endforeach; ?>

                </tbody>

            </table>

        <?php endif; ?>

    </section>

</main>

</body>
</html>