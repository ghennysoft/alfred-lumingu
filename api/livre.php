<?php
declare(strict_types=1);

require __DIR__ . '/includes/bootstrap.php';

/*
|--------------------------------------------------------------------------
| PAGE DÉTAIL D'UN LIVRE
|--------------------------------------------------------------------------
| Affichage sécurisé des ouvrages publiés.
| Compatible PHP 7.4 et versions supérieures.
|--------------------------------------------------------------------------
*/

// Protection des données affichées en HTML.
function e($valeur): string
{
    return htmlspecialchars(
        (string) $valeur,
        ENT_QUOTES | ENT_SUBSTITUTE,
        'UTF-8'
    );
}

// Raccourcir un texte sans couper les caractères UTF-8.
function tronquerDescription(string $texte, int $longueur = 155): string
{
    if (function_exists('mb_substr')) {
        return mb_substr($texte, 0, $longueur, 'UTF-8');
    }

    if (preg_match_all('/./us', $texte, $caracteres)) {
        $liste = $caracteres[0];

        if (count($liste) <= $longueur) {
            return $texte;
        }

        return implode('', array_slice($liste, 0, $longueur)) . '…';
    }

    return substr($texte, 0, $longueur);
}

// Vérifier la validité de l'adresse de couverture.
function couvertureValide(?string $url): bool
{
    if ($url === null) {
        return false;
    }

    $url = trim($url);

    if ($url === '' || strpos($url, '\\') !== false) {
        return false;
    }

    // Accepter uniquement les chemins locaux autorisés.
    if (
        strpos($url, 'assets/') === 0
        || strpos($url, 'uploads/') === 0
    ) {
        $cheminDecode = rawurldecode($url);

        if (
            strpos($cheminDecode, '..') !== false
            || strpos($cheminDecode, "\0") !== false
            || strpos($cheminDecode, '?') !== false
            || strpos($cheminDecode, '#') !== false
        ) {
            return false;
        }

        return (bool) preg_match(
            '~^(assets|uploads)/[A-Za-z0-9 _./-]+$~',
            $cheminDecode
        );
    }

    // Les images externes doivent obligatoirement utiliser HTTPS.
    $composants = parse_url($url);

    return (
        is_array($composants)
        && strtolower((string) ($composants['scheme'] ?? '')) === 'https'
        && !empty($composants['host'])
        && empty($composants['user'])
        && empty($composants['pass'])
    );
}

// Récupérer et vérifier l'identifiant du livre.
$id = filter_input(
    INPUT_GET,
    'id',
    FILTER_VALIDATE_INT,
    [
        'options' => [
            'min_range' => 1
        ]
    ]
);

if ($id === false || $id === null) {
    http_response_code(404);
    exit('Ouvrage introuvable.');
}

// Rechercher uniquement un livre publié.
try {

    $requete = $pdo->prepare(
        "SELECT
            id,
            titre,
            sous_titre,
            description,
            prix,
            prix_devise,
            couverture
         FROM livres
         WHERE id = :id
         AND actif = 1
         LIMIT 1"
    );

    $requete->execute([
        ':id' => $id
    ]);

    $livre = $requete->fetch();

} catch (PDOException $erreur) {

    error_log(
        'LUMINGU - Erreur page détail livre : '
        . $erreur->getMessage()
    );

    http_response_code(500);
    exit('Impossible de charger cet ouvrage pour le moment.');
}

// Vérifier l'existence du livre.
if (!$livre) {
    http_response_code(404);
    exit('Ouvrage introuvable.');
}

// Préparer les informations du livre.
$titre = trim((string) $livre['titre']);

$sousTitre = trim(
    (string) ($livre['sous_titre'] ?? '')
);

$description = (string) ($livre['description'] ?? '');

$prixNumerique = (float) $livre['prix'];

$prix = number_format(
    $prixNumerique,
    2,
    ',',
    ' '
);

$devise = (string) $livre['prix_devise'];

$adresseCouverture = (string) (
    $livre['couverture'] ?? ''
);

$couverture = couvertureValide($adresseCouverture);

// Préparer la description destinée aux moteurs de recherche.
$descriptionSEO = trim(
    strip_tags($description)
);

if ($descriptionSEO === '') {
    $descriptionSEO = 'Découvrez cet ouvrage de LUMINGU Alfred.';
}

$descriptionSEO = tronquerDescription(
    $descriptionSEO,
    155
);

?>
<!doctype html>
<html lang="fr">

<head>

    <meta charset="utf-8">

    <meta
        name="viewport"
        content="width=device-width, initial-scale=1"
    >

    <meta
        name="robots"
        content="index, follow"
    >

    <meta
        name="description"
        content="<?= e($descriptionSEO) ?>"
    >

    <meta name="author" content="LUMINGU Alfred">

    <meta name="theme-color" content="#ffffff">

    <title>
        <?= e($titre) ?> | LUMINGU Alfred
    </title>

    <link rel="stylesheet" href="assets/style.css">

</head>

<body>

<header class="topbar">

    <a class="brand" href="index.php">

        <span class="brand-mark">LA</span>

        <span>
            LUMINGU <b>ALFRED</b>
            <small>Auteur</small>
        </span>

    </a>

    <nav aria-label="Navigation principale">

        <a href="index.php#livres">
            ← Retour à la librairie
        </a>

    </nav>

</header>

<main class="detail section">

    <div class="detail-cover">

        <?php if ($couverture): ?>

            <img
                src="<?= e($adresseCouverture) ?>"
                alt="Couverture du livre <?= e($titre) ?>"
                loading="eager"
                decoding="async"
            >

        <?php else: ?>

            <div class="cover-placeholder">

                <small>LUMINGU ALFRED</small>

                <strong>
                    <?= e($titre) ?>
                </strong>

                <i>OUVRAGE NUMÉRIQUE</i>

            </div>

        <?php endif; ?>

    </div>

    <div>

        <p class="eyebrow">
            OUVRAGE DE LUMINGU ALFRED
        </p>

        <h1><?= e($titre) ?></h1>

        <?php if ($sousTitre !== ''): ?>

            <p class="muted">
                <?= e($sousTitre) ?>
            </p>

        <?php endif; ?>

        <div class="book-description">

            <?= nl2br(e($description)) ?>

        </div>

        <div class="detail-price">

            <?= e($prix) ?>
            <?= e($devise) ?>

        </div>

        <p class="muted">
            Version numérique PDF.
            Téléchargement après confirmation du paiement.
        </p>

        <button
            class="button"
            type="button"
            disabled
            title="Le paiement sera activé après intégration d'OPGateway"
        >
            Achat bientôt disponible
        </button>

        <p class="small-note">
            Le paiement en ligne sera activé après la mise en place
            complète du système de commande et de paiement sécurisé.
        </p>

    </div>

</main>

<footer>

    <p>
        © <?= date('Y') ?> LUMINGU Alfred.
        Tous droits réservés.
    </p>

    <a href="index.php">
        Accueil
    </a>

</footer>

</body>
</html>