<?php
declare(strict_types=1);

require __DIR__ . '/includes/bootstrap.php';

/*
|--------------------------------------------------------------------------
| PAGE D'ACCUEIL - LUMINGU ALFRED
|--------------------------------------------------------------------------
*/

function e($valeur): string
{
    return htmlspecialchars(
        (string) $valeur,
        ENT_QUOTES | ENT_SUBSTITUTE,
        'UTF-8'
    );
}

// Jeton de sécurité utilisé par le panier.
if (
    !isset($_SESSION['csrf_panier'])
    || !is_string($_SESSION['csrf_panier'])
    || strlen($_SESSION['csrf_panier']) !== 64
) {
    $_SESSION['csrf_panier'] = bin2hex(random_bytes(32));
}

// Récupérer les informations du profil, les livres et les activités.
try {

    // PROFIL
    $profil = $pdo->query(
        "SELECT cle, valeur FROM profil"
    )->fetchAll();

    $informations = [];

    foreach ($profil as $ligne) {
        $informations[$ligne['cle']] = $ligne['valeur'];
    }

    // LIVRES
    $requeteLivres = $pdo->query(
        "SELECT id, titre, sous_titre, description,
                prix, prix_devise, couverture
         FROM livres
         WHERE actif = 1
         ORDER BY ordre ASC, id DESC"
    );

    $livres = $requeteLivres->fetchAll();

    // ACTIVITÉS
    $requeteActivites = $pdo->query(
        "SELECT id, titre, description
         FROM activites
         ORDER BY cree_le DESC, id DESC"
    );

    $activites = $requeteActivites->fetchAll();

    // PHOTOS DES ACTIVITÉS
    $requetePhotosActivites = $pdo->query(
        "SELECT id, activite_id, chemin
         FROM activites_photos
         ORDER BY id ASC"
    );

    $photosActivites = [];

    foreach ($requetePhotosActivites->fetchAll() as $photoActivite) {

        $activiteId = (int) $photoActivite['activite_id'];

        if (!isset($photosActivites[$activiteId])) {
            $photosActivites[$activiteId] = [];
        }

        $photosActivites[$activiteId][] = $photoActivite;
    }

} catch (PDOException $erreur) {

    error_log(
        'LUMINGU - Erreur page accueil : '
        . $erreur->getMessage()
    );

    http_response_code(500);
    exit('Le site est temporairement indisponible.');
}

// INFORMATIONS GÉNÉRALES
$nomSite = $informations['nom_site']
    ?? 'LUMINGU Alfred | Auteur';

$accroche = $informations['accroche']
    ?? 'Des réflexions sur la gouvernance, la démocratie et le développement.';

$biographie = $informations['biographie'] ?? '';

$parcoursAcademique = $informations['parcours_academique'] ?? '';

$parcoursProfessionnel = $informations['parcours_professionnel'] ?? '';

$photoAuteur = trim((string) ($informations['photo_auteur'] ?? ''));

$email = trim((string) ($informations['email_public'] ?? ''));

$telephone = trim((string) ($informations['telephone'] ?? ''));

$adresse = trim((string) ($informations['adresse'] ?? ''));

$whatsapp = trim((string) ($informations['whatsapp'] ?? ''));

// COORDONNÉES DU SUPPORT CLIENT
$supportNom = trim((string) ($informations['support_nom'] ?? ''));

$supportTelephone = trim((string) ($informations['support_telephone'] ?? ''));

$supportEmail = trim((string) ($informations['support_email'] ?? ''));

$supportWhatsapp = trim((string) ($informations['support_whatsapp'] ?? ''));

// Vérifier les adresses des images.
function imageValide(string $url): bool
{
    if ($url === '') {
        return false;
    }

    if (
        strpos($url, 'assets/') === 0
        || strpos($url, 'uploads/') === 0
    ) {
        return strpos($url, '..') === false;
    }

    $composants = parse_url($url);

    return (
        is_array($composants)
        && ($composants['scheme'] ?? '') === 'https'
        && !empty($composants['host'])
    );
}

function couvertureValide(string $url): bool
{
    return imageValide($url);
}

// Préparer le lien WhatsApp de l'auteur.
$lienWhatsapp = '';

if ($whatsapp !== '') {

    $numeroWhatsapp = preg_replace('/[^0-9]/', '', $whatsapp);

    if ($numeroWhatsapp !== '') {
        $lienWhatsapp = 'https://wa.me/' . $numeroWhatsapp;
    }
}

// Préparer le lien WhatsApp du support.
$lienSupportWhatsapp = '';

if ($supportWhatsapp !== '') {

    $numeroSupportWhatsapp = preg_replace(
        '/[^0-9]/',
        '',
        $supportWhatsapp
    );

    if ($numeroSupportWhatsapp !== '') {
        $lienSupportWhatsapp = 'https://wa.me/' . $numeroSupportWhatsapp;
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

    <meta
        name="description"
        content="<?= e($informations['description_site'] ?? $accroche) ?>"
    >

    <meta name="author" content="LUMINGU Alfred">

    <meta name="theme-color" content="#ffffff">

    <title><?= e($nomSite) ?></title>

    <link rel="stylesheet" href="assets/style.css">

    <style>
        /* RUBRIQUE MES ACTIVITÉS */

        .activities-section {
            background: #f7f9fc;
        }

        .activities-grid {
            display: grid;
            grid-template-columns: repeat(
                auto-fit,
                minmax(260px, 1fr)
            );
            gap: 25px;
            margin-top: 30px;
        }

        .activity-card {
            background: #ffffff;
            border: 1px solid #e5eaf0;
            border-radius: 14px;
            overflow: hidden;
            box-shadow: 0 5px 20px rgba(16, 43, 78, 0.06);
        }

        .activity-card-content {
            padding: 22px;
        }

        .activity-card-content h3 {
            margin-top: 0;
            margin-bottom: 14px;
        }

        .activity-description {
            line-height: 1.8;
            overflow-wrap: anywhere;
        }

        .activity-photos {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: 8px;
            padding: 0 15px 15px;
        }

        .activity-photos a {
            display: block;
            overflow: hidden;
            border-radius: 9px;
        }

        .activity-photos img {
    display: block;
    width: 100%;
    height: 220px;
    object-fit: contain;
    background: #f1f3f6;
    border-radius: 9px;
    transition: transform 0.3s ease;
}
        .activity-photos a:hover img {
            transform: scale(1.04);
        }

        .activity-no-photo {
            padding: 0 22px 22px;
            color: #777;
            font-size: 0.9rem;
        }

        @media (max-width: 600px) {

            .activities-grid {
                grid-template-columns: 1fr;
            }

            .activity-photos img {
    height: 180px;
     }   
 }

        /* SUPPORT CLIENT */

        .support-section {
            margin-top: 35px;
            padding: 28px;
            border-radius: 14px;
            background: #f7f9fc;
            border: 1px solid #e5eaf0;
        }

        .support-grid {
            display: grid;
            grid-template-columns: repeat(
                auto-fit,
                minmax(200px, 1fr)
            );
            gap: 18px;
            margin-top: 20px;
        }

        .support-card {
            background: #ffffff;
            padding: 18px;
            border-radius: 10px;
            border: 1px solid #e5eaf0;
            overflow-wrap: anywhere;
        }

        .support-card h4 {
            margin-top: 0;
            margin-bottom: 10px;
        }
    </style>

</head>

<body>

<!-- NAVIGATION -->

<header class="topbar">

    <a class="brand" href="index.php">

        <span class="brand-mark">LA</span>

        <span>
            LUMINGU <b>ALFRED</b>
            <small>Auteur</small>
        </span>

    </a>

    <nav>

        <a href="#accueil">Accueil</a>

        <a href="#biographie">Biographie</a>

        <a href="#parcours">Parcours</a>

        <a href="#activites">Mes activités</a>

        <a href="#livres">Librairie</a>

        <a href="#contact">Contact</a>

        <a href="panier.php">Mon panier</a>

    </nav>

</header>

<main>

<!-- ACCUEIL -->

<section class="hero section" id="accueil">

    <div class="hero-content">

        <p class="eyebrow">
            BIENVENUE SUR LE SITE OFFICIEL
        </p>

        <h1>
            LUMINGU <span>Alfred</span>
        </h1>

        <p class="hero-text">
            <?= nl2br(e($accroche)) ?>
        </p>

        <div class="hero-actions">

            <a href="#livres" class="button">
                Découvrir mes ouvrages
            </a>

            <a href="#biographie" class="text-link">
                Découvrir mon parcours →
            </a>

        </div>

    </div>

    <div class="hero-visual">

        <?php if (imageValide($photoAuteur)): ?>

            <img
                src="<?= e($photoAuteur) ?>"
                alt="Portrait de LUMINGU Alfred"
                loading="eager"
            >

        <?php else: ?>

            <div class="cover-placeholder">

                <small>LUMINGU ALFRED</small>

                <strong>Auteur</strong>

                <i>RÉFLEXION • ENGAGEMENT • DÉVELOPPEMENT</i>

            </div>

        <?php endif; ?>

    </div>

</section>

<!-- BIOGRAPHIE -->

<section class="section" id="biographie">

    <p class="eyebrow">
        À PROPOS DE L'AUTEUR
    </p>

    <h2>Qui est LUMINGU Alfred ?</h2>

    <?php if ($biographie !== ''): ?>

        <div class="bio-text">
            <?= nl2br(e($biographie)) ?>
        </div>

    <?php else: ?>

        <p>
            LUMINGU Alfred est un auteur dont les réflexions
            portent notamment sur la gouvernance, la démocratie et le
            développement de la République démocratique du Congo et de
            l'Afrique subsaharienne.
        </p>

        <p class="small-note">
            La biographie complète pourra être renseignée dans
            l'administration du site.
        </p>

    <?php endif; ?>

</section>

<!-- PARCOURS -->

<section class="section" id="parcours">

    <p class="eyebrow">
        FORMATION ET EXPÉRIENCE
    </p>

    <h2>Mon parcours</h2>

    <div class="bio-grid">

        <article class="bio-card">

            <h3>Parcours académique</h3>

            <?php if ($parcoursAcademique !== ''): ?>

                <?= nl2br(e($parcoursAcademique)) ?>

            <?php else: ?>

                <p>
                    Formé notamment dans les établissements de Kinzambi,
                    puis à l'UNAZA et à l'Institut supérieur de commerce
                    de Kinshasa.
                </p>

            <?php endif; ?>

        </article>

        <article class="bio-card">

            <h3>Parcours professionnel</h3>

            <?php if ($parcoursProfessionnel !== ''): ?>

                <?= nl2br(e($parcoursProfessionnel)) ?>

            <?php else: ?>

                <p>
                    Une carrière professionnelle entamée en 1978,
                    avec des responsabilités successives dans les
                    domaines de la comptabilité et de la gestion
                    financière.
                </p>

            <?php endif; ?>

        </article>

    </div>

</section>

<!-- MES ACTIVITÉS -->

<section class="section activities-section" id="activites">

    <p class="eyebrow">
        ENGAGEMENTS ET RÉALISATIONS
    </p>

    <h2>Mes activités</h2>

    <p class="muted">
        Découvrez les différentes activités, engagements et réalisations
        de LUMINGU Alfred.
    </p>

    <?php if (empty($activites)): ?>

        <div class="admin-panel">

            <p>
                Les activités seront bientôt présentées sur cette page.
            </p>

        </div>

    <?php else: ?>

        <div class="activities-grid">

            <?php foreach ($activites as $activite): ?>

                <?php

                $activiteId = (int) $activite['id'];

                $photosDeActivite = $photosActivites[$activiteId] ?? [];

                ?>

                <article class="activity-card">

                    <div class="activity-card-content">

                        <h3>
                            <?= e($activite['titre']) ?>
                        </h3>

                        <div class="activity-description">
                            <?= nl2br(e($activite['description'])) ?>
                        </div>

                    </div>

                    <?php

                    $photosValides = [];

                    foreach ($photosDeActivite as $photo) {

                        $cheminPhoto = trim(
                            (string) ($photo['chemin'] ?? '')
                        );

                        if (imageValide($cheminPhoto)) {
                            $photosValides[] = $cheminPhoto;
                        }
                    }

                    ?>

                    <?php if (!empty($photosValides)): ?>

                        <div class="activity-photos">

                            <?php foreach ($photosValides as $index => $cheminPhoto): ?>

                                <a
                                    href="<?= e($cheminPhoto) ?>"
                                    target="_blank"
                                    rel="noopener noreferrer"
                                    aria-label="Afficher la photo <?= $index + 1 ?> de <?= e($activite['titre']) ?>"
                                >

                                    <img
                                        src="<?= e($cheminPhoto) ?>"
                                        alt="<?= e($activite['titre']) ?> - Photo <?= $index + 1 ?>"
                                        loading="lazy"
                                    >

                                </a>

                            <?php endforeach; ?>

                        </div>

                    <?php else: ?>

                        <p class="activity-no-photo">
                            Aucune photo disponible pour cette activité.
                        </p>

                    <?php endif; ?>

                </article>

            <?php endforeach; ?>

        </div>

    <?php endif; ?>

</section>

<!-- LIBRAIRIE -->

<section class="section books-section" id="livres">

    <p class="eyebrow">
        LIBRAIRIE NUMÉRIQUE
    </p>

    <h2>Mes ouvrages</h2>

    <p class="muted">
        Découvrez les publications et les réflexions de LUMINGU Alfred.
    </p>

    <?php if (empty($livres)): ?>

        <div class="admin-panel">

            <p>
                Les ouvrages seront bientôt disponibles dans cette
                librairie numérique.
            </p>

        </div>

    <?php else: ?>

        <div class="books-grid">

            <?php foreach ($livres as $livre): ?>

                <article class="book-card">

                    <a
                        href="livre.php?id=<?= (int) $livre['id'] ?>"
                        class="book-cover-link"
                    >

                        <?php if (
                            couvertureValide(
                                (string) ($livre['couverture'] ?? '')
                            )
                        ): ?>

                            <img
                                src="<?= e($livre['couverture']) ?>"
                                alt="Couverture de <?= e($livre['titre']) ?>"
                                loading="lazy"
                            >

                        <?php else: ?>

                            <div class="cover-placeholder">

                                <small>LUMINGU ALFRED</small>

                                <strong>
                                    <?= e($livre['titre']) ?>
                                </strong>

                                <i>OUVRAGE NUMÉRIQUE</i>

                            </div>

                        <?php endif; ?>

                    </a>

                    <div class="book-info">

                        <h3>
                            <a href="livre.php?id=<?= (int) $livre['id'] ?>">
                                <?= e($livre['titre']) ?>
                            </a>
                        </h3>

                        <?php if (!empty($livre['sous_titre'])): ?>

                            <p class="muted">
                                <?= e($livre['sous_titre']) ?>
                            </p>

                        <?php endif; ?>

                        <p>
                            <?= e(mb_strimwidth(
                                (string) $livre['description'],
                                0,
                                150,
                                '…',
                                'UTF-8'
                            )) ?>
                        </p>

                        <div class="book-price">

                            <?= number_format(
                                (float) $livre['prix'],
                                2,
                                ',',
                                ' '
                            ) ?>

                            <?= e($livre['prix_devise']) ?>

                        </div>

                        <a
                            href="livre.php?id=<?= (int) $livre['id'] ?>"
                            class="button"
                        >
                            Voir l'ouvrage
                        </a>

                        <form
                            method="post"
                            action="panier.php"
                            class="cart-add-form"
                        >

                            <input
                                type="hidden"
                                name="csrf"
                                value="<?= e($_SESSION['csrf_panier']) ?>"
                            >

                            <input
                                type="hidden"
                                name="action"
                                value="ajouter"
                            >

                            <input
                                type="hidden"
                                name="livre_id"
                                value="<?= (int) $livre['id'] ?>"
                            >

                            <button type="submit" class="button">
                                Ajouter au panier
                            </button>

                        </form>

                    </div>

                </article>

            <?php endforeach; ?>

        </div>

    <?php endif; ?>

    <p style="margin-top: 25px;">

        <a href="panier.php" class="button">
            Consulter mon panier
        </a>

    </p>

</section>

<!-- CONTACT -->

<section class="section contact-section" id="contact">

    <p class="eyebrow">
        RESTONS EN CONTACT
    </p>

    <h2>Me contacter</h2>

    <p class="muted">
        Pour toute question concernant mes publications ou mes travaux,
        vous pouvez me contacter.
    </p>

    <div class="contact-grid">

        <?php if ($email !== ''): ?>

            <article class="contact-card">

                <h3>Adresse e-mail</h3>

                <a href="mailto:<?= e($email) ?>">
                    <?= e($email) ?>
                </a>

            </article>

        <?php endif; ?>

        <?php if ($telephone !== ''): ?>

            <article class="contact-card">

                <h3>Téléphone</h3>

                <a href="tel:<?= e($telephone) ?>">
                    <?= e($telephone) ?>
                </a>

            </article>

        <?php endif; ?>

        <?php if ($adresse !== ''): ?>

            <article class="contact-card">

                <h3>Adresse</h3>

                <p><?= e($adresse) ?></p>

            </article>

        <?php endif; ?>

        <?php if ($lienWhatsapp !== ''): ?>

            <article class="contact-card">

                <h3>WhatsApp</h3>

                <a
                    href="<?= e($lienWhatsapp) ?>"
                    target="_blank"
                    rel="noopener noreferrer"
                >
                    Me contacter sur WhatsApp
                </a>

            </article>

        <?php endif; ?>

    </div>

    <!-- SUPPORT CLIENT -->

    <?php if (
        $supportNom !== ''
        || $supportTelephone !== ''
        || $supportEmail !== ''
        || $lienSupportWhatsapp !== ''
    ): ?>

        <div class="support-section">

            <p class="eyebrow">
                BESOIN D'ASSISTANCE ?
            </p>

            <h3>Service client</h3>

            <p class="muted">
                Pour toute question concernant les commandes,
                les paiements ou le téléchargement de vos ouvrages,
                contactez notre service client.
            </p>

            <?php if ($supportNom !== ''): ?>

                <p>
                    <strong>Responsable du support :</strong>
                    <?= e($supportNom) ?>
                </p>

            <?php endif; ?>

            <div class="support-grid">

                <?php if ($supportTelephone !== ''): ?>

                    <article class="support-card">

                        <h4>Téléphone du support</h4>

                        <a href="tel:<?= e($supportTelephone) ?>">
                            <?= e($supportTelephone) ?>
                        </a>

                    </article>

                <?php endif; ?>

                <?php if ($supportEmail !== ''): ?>

                    <article class="support-card">

                        <h4>E-mail du support</h4>

                        <a href="mailto:<?= e($supportEmail) ?>">
                            <?= e($supportEmail) ?>
                        </a>

                    </article>

                <?php endif; ?>

                <?php if ($lienSupportWhatsapp !== ''): ?>

                    <article class="support-card">

                        <h4>WhatsApp du support</h4>

                        <a
                            href="<?= e($lienSupportWhatsapp) ?>"
                            target="_blank"
                            rel="noopener noreferrer"
                        >
                            Contacter le service client
                        </a>

                    </article>

                <?php endif; ?>

            </div>

        </div>

    <?php endif; ?>

</section>

</main>

<!-- PIED DE PAGE -->

<footer>

    <p>
        © <?= date('Y') ?> LUMINGU Alfred.
        Tous droits réservés.
    </p>

    <p>
        Auteur
    </p>

    <a href="#accueil">
        Retour en haut ↑
    </a>

</footer>

</body>
</html>