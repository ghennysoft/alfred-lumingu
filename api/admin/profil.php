<?php
declare(strict_types=1);

require __DIR__ . '/../includes/bootstrap.php';

/* PROFIL DU SITE - LUMINGU ALFRED
 * Gestion du profil, de la photo, du support client, des rubriques et des activités.
 */

if (empty($_SESSION['admin_id'])) {
    header('Location: login.php');
    exit;
}

$verificationAdmin = $pdo->prepare(
    "SELECT id FROM administrateurs WHERE id = ? AND actif = 1 LIMIT 1"
);
$verificationAdmin->execute([(int) $_SESSION['admin_id']]);
if (!$verificationAdmin->fetch()) {
    $_SESSION = [];
    session_destroy();
    header('Location: login.php');
    exit;
}
$_SESSION['admin_derniere_activite'] = time();

function e($valeur): string
{
    return htmlspecialchars((string) $valeur, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

if (empty($_SESSION['csrf'])) {
    $_SESSION['csrf'] = bin2hex(random_bytes(32));
}

$message = '';
$typeMessage = '';
$cleModification = isset($_GET['modifier']) ? substr(trim((string) $_GET['modifier']), 0, 100) : '';
$idActiviteModification = filter_input(INPUT_GET, 'modifier_activite', FILTER_VALIDATE_INT) ?: 0;

$rubriquesProtegees = [
    'nom_site', 'accroche', 'description_site', 'biographie',
    'parcours_academique', 'parcours_professionnel', 'photo_auteur',
    'email_public', 'telephone', 'adresse', 'whatsapp',
    'support_nom', 'support_telephone', 'support_email', 'support_whatsapp'
];

$dossierPhotosAuteur = __DIR__ . '/../uploads/auteurs';
$cheminPublicPhotosAuteur = 'uploads/auteurs/';
$dossierPhotosActivites = __DIR__ . '/../uploads/activites';
$cheminPublicPhotosActivites = 'uploads/activites/';

function supprimerAnciennePhoto(string $chemin): void
{
    if (!preg_match('#^uploads/auteurs/[a-f0-9]{32}\.(jpg|png|webp)$#', $chemin)) {
        return;
    }
    $fichier = dirname(__DIR__) . '/' . $chemin;
    if (is_file($fichier)) {
        @unlink($fichier);
    }
}

function obtenirPhotoActuelle(PDO $pdo): string
{
    $requete = $pdo->prepare("SELECT valeur FROM profil WHERE cle = 'photo_auteur' LIMIT 1");
    $requete->execute();
    return trim((string) $requete->fetchColumn());
}

/** Valide et stocke une image téléchargée. Retourne son chemin relatif public. */
function enregistrerPhotoActivite(array $fichier, string $dossier, string $cheminPublic): string
{
    if (($fichier['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
        $erreurs = [
            UPLOAD_ERR_INI_SIZE => 'Une photo dépasse la limite autorisée par le serveur.',
            UPLOAD_ERR_FORM_SIZE => 'Une photo est trop volumineuse.',
            UPLOAD_ERR_PARTIAL => 'Le téléchargement d’une photo est incomplet.',
            UPLOAD_ERR_NO_FILE => 'Aucune photo reçue.',
            UPLOAD_ERR_NO_TMP_DIR => 'Le dossier temporaire du serveur est indisponible.',
            UPLOAD_ERR_CANT_WRITE => 'Impossible d’enregistrer une photo.',
            UPLOAD_ERR_EXTENSION => 'Le serveur a bloqué le téléchargement d’une photo.'
        ];
        throw new RuntimeException($erreurs[(int) $fichier['error']] ?? 'Erreur de téléchargement d’une photo.');
    }

    if (!isset($fichier['tmp_name']) || !is_uploaded_file($fichier['tmp_name'])) {
        throw new RuntimeException('Le fichier image reçu est invalide.');
    }
    if ((int) ($fichier['size'] ?? 0) <= 0 || (int) $fichier['size'] > 5 * 1024 * 1024) {
        throw new RuntimeException('Chaque photo doit peser au maximum 5 Mo.');
    }

    $finfo = new finfo(FILEINFO_MIME_TYPE);
    $mime = $finfo->file($fichier['tmp_name']);
    $extensions = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];
    $extension = $extensions[$mime] ?? null;
    $dimensions = @getimagesize($fichier['tmp_name']);
    if ($extension === null || $dimensions === false || ($dimensions['mime'] ?? '') !== $mime) {
        throw new RuntimeException('Format photo invalide. Utilise JPG, PNG ou WebP.');
    }
    if ($dimensions[0] > 6000 || $dimensions[1] > 6000) {
        throw new RuntimeException('Les dimensions d’une photo ne peuvent pas dépasser 6000 × 6000 pixels.');
    }

    if (!is_dir($dossier) && !mkdir($dossier, 0755, true) && !is_dir($dossier)) {
        throw new RuntimeException('Impossible de créer le dossier de stockage des photos.');
    }
    if (!is_writable($dossier)) {
        throw new RuntimeException('Le dossier de stockage des photos n’est pas accessible en écriture.');
    }

    $nom = bin2hex(random_bytes(16)) . '.' . $extension;
    $destination = $dossier . DIRECTORY_SEPARATOR . $nom;
    if (!move_uploaded_file($fichier['tmp_name'], $destination)) {
        throw new RuntimeException('Impossible de déplacer une photo vers son dossier définitif.');
    }
    return $cheminPublic . $nom;
}

function supprimerPhotoActiviteFichier(string $chemin): void
{
    if (!preg_match('#^uploads/activites/[a-f0-9]{32}\.(jpg|png|webp)$#', $chemin)) {
        return;
    }
    $fichier = dirname(__DIR__) . '/' . $chemin;
    if (is_file($fichier)) {
        @unlink($fichier);
    }
}

function photosTeleversees(array $fichiers): array
{
    $resultat = [];
    if (!isset($fichiers['name']) || !is_array($fichiers['name'])) {
        return $resultat;
    }
    $nombre = count($fichiers['name']);
    if ($nombre > 10) {
        throw new RuntimeException('Tu peux sélectionner au maximum 10 photos à la fois.');
    }
    for ($i = 0; $i < $nombre; $i++) {
        if (($fichiers['error'][$i] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
            continue;
        }
        $resultat[] = [
            'name' => $fichiers['name'][$i] ?? '',
            'type' => $fichiers['type'][$i] ?? '',
            'tmp_name' => $fichiers['tmp_name'][$i] ?? '',
            'error' => $fichiers['error'][$i] ?? UPLOAD_ERR_NO_FILE,
            'size' => $fichiers['size'][$i] ?? 0
        ];
    }
    return $resultat;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $jeton = (string) ($_POST['csrf'] ?? '');
    if (empty($_SESSION['csrf']) || !hash_equals($_SESSION['csrf'], $jeton)) {
        $message = 'La vérification de sécurité a échoué. Recharge la page.';
        $typeMessage = 'erreur';
    } else {
        $action = (string) ($_POST['action'] ?? 'enregistrer');

        // PHOTO DE L'AUTEUR
        if ($action === 'photo') {
            if (!isset($_FILES['photo']) || !is_array($_FILES['photo'])) {
                $message = 'Aucune photo reçue.';
                $typeMessage = 'erreur';
            } else {
                $fichier = $_FILES['photo'];
                $erreurUpload = (int) ($fichier['error'] ?? UPLOAD_ERR_NO_FILE);
                $erreursUpload = [
                    UPLOAD_ERR_INI_SIZE => 'La photo dépasse la limite autorisée par le serveur.',
                    UPLOAD_ERR_FORM_SIZE => 'La photo est trop volumineuse.',
                    UPLOAD_ERR_PARTIAL => 'Le téléchargement est incomplet.',
                    UPLOAD_ERR_NO_FILE => 'Sélectionne une photo.',
                    UPLOAD_ERR_NO_TMP_DIR => 'Le dossier temporaire du serveur est indisponible.',
                    UPLOAD_ERR_CANT_WRITE => 'Impossible d’enregistrer le fichier.',
                    UPLOAD_ERR_EXTENSION => 'Le téléchargement a été bloqué par le serveur.'
                ];
                if ($erreurUpload !== UPLOAD_ERR_OK) {
                    $message = $erreursUpload[$erreurUpload] ?? 'Erreur de téléchargement.';
                    $typeMessage = 'erreur';
                } elseif ((int) $fichier['size'] > 5 * 1024 * 1024 || !is_uploaded_file($fichier['tmp_name'])) {
                    $message = 'Le fichier est invalide ou dépasse 5 Mo.';
                    $typeMessage = 'erreur';
                } else {
                    $finfo = new finfo(FILEINFO_MIME_TYPE);
                    $mime = $finfo->file($fichier['tmp_name']);
                    $extensions = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];
                    $extension = $extensions[$mime] ?? null;
                    $dimensions = @getimagesize($fichier['tmp_name']);
                    if ($extension === null || $dimensions === false || ($dimensions['mime'] ?? '') !== $mime) {
                        $message = 'Format invalide. Utilise une image JPG, PNG ou WebP.';
                        $typeMessage = 'erreur';
                    } elseif ($dimensions[0] > 6000 || $dimensions[1] > 6000) {
                        $message = 'Les dimensions de la photo sont trop importantes.';
                        $typeMessage = 'erreur';
                    } else {
                        try {
                            if (!is_dir($dossierPhotosAuteur) && !mkdir($dossierPhotosAuteur, 0755, true) && !is_dir($dossierPhotosAuteur)) {
                                throw new RuntimeException('Impossible de créer le dossier des photos.');
                            }
                            if (!is_writable($dossierPhotosAuteur)) {
                                throw new RuntimeException('Le dossier des photos n’est pas accessible en écriture.');
                            }
                            $ancienChemin = obtenirPhotoActuelle($pdo);
                            $nomFichier = bin2hex(random_bytes(16)) . '.' . $extension;
                            $destination = $dossierPhotosAuteur . DIRECTORY_SEPARATOR . $nomFichier;
                            if (!move_uploaded_file($fichier['tmp_name'], $destination)) {
                                throw new RuntimeException('Impossible de déplacer la photo.');
                            }
                            $nouveauChemin = $cheminPublicPhotosAuteur . $nomFichier;
                            try {
                                $requete = $pdo->prepare(
                                    "INSERT INTO profil (cle, valeur, modifie_le) VALUES ('photo_auteur', ?, NOW())
                                     ON DUPLICATE KEY UPDATE valeur = VALUES(valeur), modifie_le = NOW()"
                                );
                                $requete->execute([$nouveauChemin]);
                            } catch (Throwable $erreur) {
                                @unlink($destination);
                                throw $erreur;
                            }
                            if ($ancienChemin !== $nouveauChemin) {
                                supprimerAnciennePhoto($ancienChemin);
                            }
                            $message = 'La photo de l’auteur a été enregistrée avec succès.';
                            $typeMessage = 'succes';
                            $_SESSION['csrf'] = bin2hex(random_bytes(32));
                        } catch (Throwable $erreur) {
                            error_log('Erreur photo profil LUMINGU : ' . $erreur->getMessage());
                            $message = 'Une erreur est survenue pendant l’enregistrement de la photo.';
                            $typeMessage = 'erreur';
                        }
                    }
                }
            }
        }

        // COORDONNEES DU SUPPORT CLIENT
        elseif ($action === 'support') {
            $supportNom = trim((string) ($_POST['support_nom'] ?? ''));
            $supportTelephone = trim((string) ($_POST['support_telephone'] ?? ''));
            $supportEmail = trim((string) ($_POST['support_email'] ?? ''));
            $supportWhatsapp = trim((string) ($_POST['support_whatsapp'] ?? ''));
            if (strlen($supportNom) > 150 || strlen($supportTelephone) > 40 || strlen($supportEmail) > 190 || strlen($supportWhatsapp) > 40) {
                $message = 'Une des coordonnées du support dépasse la longueur autorisée.';
                $typeMessage = 'erreur';
            } elseif ($supportEmail !== '' && !filter_var($supportEmail, FILTER_VALIDATE_EMAIL)) {
                $message = 'L’adresse e-mail du support client n’est pas valide.';
                $typeMessage = 'erreur';
            } else {
                try {
                    $pdo->beginTransaction();
                    $requete = $pdo->prepare(
                        "INSERT INTO profil (cle, valeur, modifie_le) VALUES (?, ?, NOW())
                         ON DUPLICATE KEY UPDATE valeur = VALUES(valeur), modifie_le = NOW()"
                    );
                    foreach ([
                        'support_nom' => $supportNom,
                        'support_telephone' => $supportTelephone,
                        'support_email' => $supportEmail,
                        'support_whatsapp' => $supportWhatsapp
                    ] as $cle => $valeur) {
                        $requete->execute([$cle, $valeur]);
                    }
                    $pdo->commit();
                    $message = 'Les coordonnées du support client ont été enregistrées avec succès.';
                    $typeMessage = 'succes';
                    $_SESSION['csrf'] = bin2hex(random_bytes(32));
                } catch (Throwable $erreur) {
                    if ($pdo->inTransaction()) {
                        $pdo->rollBack();
                    }
                    error_log('Erreur coordonnées support LUMINGU : ' . $erreur->getMessage());
                    $message = 'Impossible d’enregistrer les coordonnées du support client.';
                    $typeMessage = 'erreur';
                }
            }
        }

        // AJOUT OU MODIFICATION D'UNE ACTIVITE ET DE SES PHOTOS
        elseif ($action === 'enregistrer_activite') {
            $id = filter_var($_POST['activite_id'] ?? 0, FILTER_VALIDATE_INT);
            $id = $id === false ? 0 : (int) $id;
            $titre = trim((string) ($_POST['activite_titre'] ?? ''));
            $description = trim((string) ($_POST['activite_description'] ?? ''));
            try {
                if ($titre === '' || mb_strlen($titre, 'UTF-8') > 180) {
                    throw new RuntimeException('Le titre est obligatoire et ne doit pas dépasser 180 caractères.');
                }
                if (mb_strlen($description, 'UTF-8') > 20000) {
                    throw new RuntimeException('La description ne doit pas dépasser 20 000 caractères.');
                }
                $fichiers = photosTeleversees($_FILES['photos'] ?? []);
                if ($id > 0) {
                    $verif = $pdo->prepare('SELECT id FROM activites WHERE id = ? LIMIT 1');
                    $verif->execute([$id]);
                    if (!$verif->fetchColumn()) {
                        throw new RuntimeException('Cette activité est introuvable.');
                    }
                    $requete = $pdo->prepare('UPDATE activites SET titre = ?, description = ?, modifie_le = NOW() WHERE id = ?');
                    $requete->execute([$titre, $description, $id]);
                    $idActivite = $id;
                } else {
                    $requete = $pdo->prepare('INSERT INTO activites (titre, description, cree_le, modifie_le) VALUES (?, ?, NOW(), NOW())');
                    $requete->execute([$titre, $description]);
                    $idActivite = (int) $pdo->lastInsertId();
                }

                $cheminsAjoutes = [];
                try {
                    foreach ($fichiers as $fichier) {
                        $chemin = enregistrerPhotoActivite($fichier, $dossierPhotosActivites, $cheminPublicPhotosActivites);
                        $cheminsAjoutes[] = $chemin;
                        $requetePhoto = $pdo->prepare('INSERT INTO activites_photos (activite_id, chemin, cree_le) VALUES (?, ?, NOW())');
                        $requetePhoto->execute([$idActivite, $chemin]);
                    }
                } catch (Throwable $erreurPhoto) {
                    foreach ($cheminsAjoutes as $chemin) {
                        supprimerPhotoActiviteFichier($chemin);
                    }
                    throw $erreurPhoto;
                }
                $message = $id > 0 ? 'L’activité a été modifiée avec succès.' : 'La nouvelle activité a été ajoutée avec succès.';
                $typeMessage = 'succes';
                $_SESSION['csrf'] = bin2hex(random_bytes(32));
                $idActiviteModification = 0;
            } catch (Throwable $erreur) {
                error_log('Erreur gestion activités LUMINGU : ' . $erreur->getMessage());
                $message = $erreur instanceof RuntimeException ? $erreur->getMessage() : 'Une erreur est survenue pendant l’enregistrement de l’activité.';
                $typeMessage = 'erreur';
            }
        }

        // SUPPRIMER UNE PHOTO D'UNE ACTIVITE
        elseif ($action === 'supprimer_photo_activite') {
            $photoId = filter_var($_POST['photo_id'] ?? 0, FILTER_VALIDATE_INT);
            $photoId = $photoId === false ? 0 : (int) $photoId;
            try {
                $requete = $pdo->prepare('SELECT id, chemin FROM activites_photos WHERE id = ? LIMIT 1');
                $requete->execute([$photoId]);
                $photo = $requete->fetch(PDO::FETCH_ASSOC);
                if (!$photo) {
                    throw new RuntimeException('Cette photo est introuvable.');
                }
                $suppression = $pdo->prepare('DELETE FROM activites_photos WHERE id = ?');
                $suppression->execute([$photoId]);
                supprimerPhotoActiviteFichier((string) $photo['chemin']);
                $message = 'La photo a été supprimée de cette activité.';
                $typeMessage = 'succes';
                $_SESSION['csrf'] = bin2hex(random_bytes(32));
            } catch (Throwable $erreur) {
                error_log('Erreur suppression photo activité LUMINGU : ' . $erreur->getMessage());
                $message = $erreur instanceof RuntimeException ? $erreur->getMessage() : 'Impossible de supprimer cette photo.';
                $typeMessage = 'erreur';
            }
        }

        // SUPPRIMER UNE ACTIVITE ET SES PHOTOS
        elseif ($action === 'supprimer_activite') {
            $id = filter_var($_POST['activite_id'] ?? 0, FILTER_VALIDATE_INT);
            $id = $id === false ? 0 : (int) $id;
            try {
                $requete = $pdo->prepare('SELECT chemin FROM activites_photos WHERE activite_id = ?');
                $requete->execute([$id]);
                $chemins = $requete->fetchAll(PDO::FETCH_COLUMN);
                $suppression = $pdo->prepare('DELETE FROM activites WHERE id = ?');
                $suppression->execute([$id]);
                if ($suppression->rowCount() < 1) {
                    throw new RuntimeException('Cette activité est introuvable.');
                }
                foreach ($chemins as $chemin) {
                    supprimerPhotoActiviteFichier((string) $chemin);
                }
                $message = 'L’activité et ses photos ont été supprimées.';
                $typeMessage = 'succes';
                $_SESSION['csrf'] = bin2hex(random_bytes(32));
                $idActiviteModification = 0;
            } catch (Throwable $erreur) {
                error_log('Erreur suppression activité LUMINGU : ' . $erreur->getMessage());
                $message = $erreur instanceof RuntimeException ? $erreur->getMessage() : 'Impossible de supprimer cette activité.';
                $typeMessage = 'erreur';
            }
        }

        // SUPPRESSION D'UNE RUBRIQUE
        elseif ($action === 'supprimer') {
            $cle = trim((string) ($_POST['cle'] ?? ''));
            if ($cle === '') {
                $message = 'Rubrique invalide.';
                $typeMessage = 'erreur';
            } elseif (in_array($cle, $rubriquesProtegees, true)) {
                $message = 'Cette rubrique est essentielle et ne peut pas être supprimée.';
                $typeMessage = 'erreur';
            } else {
                try {
                    $suppression = $pdo->prepare('DELETE FROM profil WHERE cle = ?');
                    $suppression->execute([$cle]);
                    if ($suppression->rowCount() > 0) {
                        $message = 'La rubrique a été supprimée avec succès.';
                        $typeMessage = 'succes';
                        $_SESSION['csrf'] = bin2hex(random_bytes(32));
                    } else {
                        $message = 'Cette rubrique est introuvable.';
                        $typeMessage = 'erreur';
                    }
                } catch (PDOException $erreur) {
                    error_log('Erreur suppression profil LUMINGU : ' . $erreur->getMessage());
                    $message = 'Impossible de supprimer cette rubrique.';
                    $typeMessage = 'erreur';
                }
            }
        }

        // AJOUT OU MODIFICATION D'UNE RUBRIQUE
        else {
            $cle = trim((string) ($_POST['cle'] ?? ''));
            $valeur = trim((string) ($_POST['valeur'] ?? ''));
            if ($cle === '') {
                $message = 'Le nom de la rubrique est obligatoire.';
                $typeMessage = 'erreur';
            } elseif (strlen($cle) > 100) {
                $message = 'Le nom de la rubrique est trop long.';
                $typeMessage = 'erreur';
            } elseif (strlen($valeur) > 100000) {
                $message = 'Le contenu est trop long.';
                $typeMessage = 'erreur';
            } elseif (!preg_match('/^[a-zA-Z0-9_.-]+$/', $cle)) {
                $message = 'Utilise uniquement des lettres, chiffres, points, tirets et underscores pour le nom technique.';
                $typeMessage = 'erreur';
            } else {
                try {
                    $verification = $pdo->prepare('SELECT cle FROM profil WHERE cle = ? LIMIT 1');
                    $verification->execute([$cle]);
                    $existe = (bool) $verification->fetchColumn();
                    $requete = $pdo->prepare(
                        'INSERT INTO profil (cle, valeur, modifie_le) VALUES (:cle, :valeur, NOW())
                         ON DUPLICATE KEY UPDATE valeur = VALUES(valeur), modifie_le = NOW()'
                    );
                    $requete->execute([':cle' => $cle, ':valeur' => $valeur]);
                    $message = $existe ? 'La rubrique a été modifiée avec succès.' : 'La nouvelle rubrique a été ajoutée avec succès.';
                    $typeMessage = 'succes';
                    $cleModification = '';
                    $_SESSION['csrf'] = bin2hex(random_bytes(32));
                } catch (PDOException $erreur) {
                    error_log('Erreur profil administrateur : ' . $erreur->getMessage());
                    $message = 'Une erreur est survenue pendant l’enregistrement.';
                    $typeMessage = 'erreur';
                }
            }
        }
    }
}

// CHARGEMENT DES DONNEES
$rubriques = $pdo->query('SELECT cle, valeur, modifie_le FROM profil ORDER BY cle ASC')->fetchAll(PDO::FETCH_ASSOC);
$valeursProfil = [];
foreach ($rubriques as $rubrique) {
    $valeursProfil[$rubrique['cle']] = $rubrique['valeur'];
}

$rubriqueEnCours = null;
if ($cleModification !== '') {
    $requete = $pdo->prepare('SELECT cle, valeur FROM profil WHERE cle = ? LIMIT 1');
    $requete->execute([$cleModification]);
    $rubriqueEnCours = $requete->fetch(PDO::FETCH_ASSOC) ?: null;
    if (!$rubriqueEnCours) {
        $message = 'Cette rubrique est introuvable.';
        $typeMessage = 'erreur';
        $cleModification = '';
    }
}

$photoActuelle = obtenirPhotoActuelle($pdo);
$photoExiste = false;
$photoAuteurFichier = '';
if (preg_match('#^uploads/auteurs/[a-f0-9]{32}\.(jpg|png|webp)$#', $photoActuelle)) {
    $photoAuteurFichier = dirname(__DIR__) . '/' . $photoActuelle;
    $photoExiste = is_file($photoAuteurFichier);
}

$activites = $pdo->query(
    'SELECT a.id, a.titre, a.description, a.cree_le, a.modifie_le,
            (SELECT COUNT(*) FROM activites_photos p WHERE p.activite_id = a.id) AS nombre_photos
     FROM activites a ORDER BY a.id DESC'
)->fetchAll(PDO::FETCH_ASSOC);

$activiteEnCours = null;
$photosActiviteEnCours = [];
if ($idActiviteModification > 0) {
    $requete = $pdo->prepare('SELECT id, titre, description FROM activites WHERE id = ? LIMIT 1');
    $requete->execute([$idActiviteModification]);
    $activiteEnCours = $requete->fetch(PDO::FETCH_ASSOC) ?: null;
    if ($activiteEnCours) {
        $requetePhotos = $pdo->prepare('SELECT id, chemin FROM activites_photos WHERE activite_id = ? ORDER BY id ASC');
        $requetePhotos->execute([$idActiviteModification]);
        $photosActiviteEnCours = $requetePhotos->fetchAll(PDO::FETCH_ASSOC);
    } else {
        $message = 'Cette activité est introuvable.';
        $typeMessage = 'erreur';
        $idActiviteModification = 0;
    }
}
?>
<!doctype html>
<html lang="fr">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title>Profil du site | LUMINGU Alfred</title>
    <link rel="stylesheet" href="../assets/style.css">
    <style>
        .profil-container{max-width:1150px;margin:35px auto;padding:0 20px}
        .profil-retour{display:inline-block;margin-bottom:20px;text-decoration:none}
        .profil-header{margin-bottom:25px}
        .profil-panel{background:#fff;border:1px solid #e2e8f0;border-radius:14px;padding:24px;margin-bottom:25px}
        .profil-panel h2{margin-top:0}
        .profil-form-group{margin-bottom:18px}
        .profil-form-group label{display:block;margin-bottom:7px;font-weight:600}
        .profil-form-group input,.profil-form-group textarea{width:100%;box-sizing:border-box;padding:12px;border:1px solid #cbd5e1;border-radius:8px;font:inherit}
        .profil-form-group textarea{min-height:180px;resize:vertical}
        .profil-aide{display:block;margin-top:6px;color:#64748b;font-size:13px}
        .profil-bouton{display:inline-block;padding:11px 20px;border:0;border-radius:8px;background:#173b65;color:#fff;font-weight:600;cursor:pointer;text-decoration:none}
        .profil-bouton-secondaire{background:#64748b}.profil-bouton-danger{background:#b91c1c}
        .profil-photo-actuelle,.profil-photo-apercu{width:190px;height:220px;object-fit:cover;border-radius:12px;border:1px solid #e2e8f0;margin:0 12px 12px 0}
        .profil-photo-apercu{display:none;margin-top:15px}
        .profil-table-wrapper{overflow-x:auto}.profil-table{width:100%;border-collapse:collapse}
        .profil-table th,.profil-table td{padding:13px 10px;border-bottom:1px solid #e2e8f0;text-align:left;vertical-align:top}
        .profil-table th{background:#f8fafc}.profil-cle{font-family:monospace;font-weight:bold;color:#173b65}
        .profil-contenu{max-width:400px;overflow-wrap:anywhere;white-space:pre-wrap}
        .profil-message{padding:13px 16px;border-radius:8px;margin-bottom:20px}
        .profil-message.succes{background:#dcfce7;color:#166534}.profil-message.erreur{background:#fee2e2;color:#991b1b}
        .profil-vide{color:#64748b;text-align:center;padding:20px}.profil-actions{display:flex;flex-wrap:wrap;gap:7px}
        .activite-cartes{display:grid;grid-template-columns:repeat(auto-fit,minmax(230px,1fr));gap:16px}
        .activite-carte{border:1px solid #e2e8f0;border-radius:10px;padding:15px;min-width:0}
        .activite-miniatures{display:flex;flex-wrap:wrap;gap:9px;margin:12px 0}
        .activite-miniatures img{width:100px;height:75px;object-fit:cover;border-radius:7px;border:1px solid #e2e8f0}
        .activite-photos-existantes{display:flex;flex-wrap:wrap;gap:14px;margin:12px 0}
        .activite-photo-item{width:125px}.activite-photo-item img{width:125px;height:95px;object-fit:cover;border-radius:7px;display:block;margin-bottom:6px}
        .activite-photo-item form{margin:0}.activite-photo-item button{font-size:12px;padding:7px 9px}
        @media(max-width:700px){.profil-panel{padding:16px}.profil-actions{flex-direction:column}.profil-photo-actuelle{max-width:100%}}
    </style>
</head>
<body class="admin-bg">
<main class="profil-container">
    <a href="index.php" class="profil-retour">← Retour au tableau de bord</a>
    <header class="profil-header">
        <h1>Profil du site</h1>
        <p class="muted">Gère les informations de présentation de LUMINGU Alfred.</p>
    </header>

    <?php if ($message !== ''): ?>
        <div class="profil-message <?= e($typeMessage) ?>" role="status"><?= e($message) ?></div>
    <?php endif; ?>

    <section class="profil-panel">
        <h2>Photo de l'auteur</h2>
        <p class="muted">Ajoute ou remplace le portrait qui apparaît sur la page d'accueil.</p>
        <?php if ($photoExiste): ?>
            <img src="../<?= e($photoActuelle) ?>?v=<?= (int) filemtime($photoAuteurFichier) ?>" alt="Photo actuelle de LUMINGU Alfred" class="profil-photo-actuelle">
        <?php else: ?>
            <p class="profil-aide">Aucune photo personnelle n'est encore enregistrée.</p>
        <?php endif; ?>
        <form method="post" action="profil.php" enctype="multipart/form-data">
            <input type="hidden" name="csrf" value="<?= e($_SESSION['csrf']) ?>">
            <input type="hidden" name="action" value="photo">
            <div class="profil-form-group">
                <label for="photo">Choisir une photo</label>
                <input type="file" id="photo" name="photo" accept=".jpg,.jpeg,.png,.webp,image/jpeg,image/png,image/webp" required>
                <small class="profil-aide">Formats acceptés : JPG, PNG et WebP. Taille maximale : 5 Mo.</small>
                <img id="photo-apercu" class="profil-photo-apercu" alt="Aperçu de la nouvelle photo">
            </div>
            <button type="submit" class="profil-bouton">Enregistrer la photo</button>
        </form>
    </section>

    <section class="profil-panel">
        <h2>Coordonnées du support client</h2>
        <p class="muted">Ces coordonnées seront affichées dans la partie Service client du site public.</p>
        <form method="post" action="profil.php">
            <input type="hidden" name="csrf" value="<?= e($_SESSION['csrf']) ?>">
            <input type="hidden" name="action" value="support">
            <div class="profil-form-group"><label for="support_nom">Nom du service client</label><input type="text" id="support_nom" name="support_nom" maxlength="150" value="<?= e($valeursProfil['support_nom'] ?? '') ?>" placeholder="Exemple : Service client LUMINGU Alfred"></div>
            <div class="profil-form-group"><label for="support_telephone">Téléphone du support client</label><input type="tel" id="support_telephone" name="support_telephone" maxlength="40" value="<?= e($valeursProfil['support_telephone'] ?? '') ?>" placeholder="Exemple : +243..."></div>
            <div class="profil-form-group"><label for="support_email">Adresse e-mail du support client</label><input type="email" id="support_email" name="support_email" maxlength="190" value="<?= e($valeursProfil['support_email'] ?? '') ?>" placeholder="Exemple : support@exemple.com"></div>
            <div class="profil-form-group"><label for="support_whatsapp">Numéro WhatsApp du support client</label><input type="tel" id="support_whatsapp" name="support_whatsapp" maxlength="40" value="<?= e($valeursProfil['support_whatsapp'] ?? '') ?>" placeholder="Exemple : +243..."><small class="profil-aide">Indique le numéro avec l’indicatif du pays. Les champs non disponibles peuvent rester vides.</small></div>
            <button type="submit" class="profil-bouton">Enregistrer les coordonnées du support</button>
        </form>
    </section>

    <!-- GESTION DES ACTIVITES -->
    <section class="profil-panel" id="gestion-activites">
        <h2><?= $activiteEnCours ? 'Modifier une activité' : 'Ajouter une activité' ?></h2>
        <p class="muted">Présente les autres activités de l’auteur avec un titre, une description et plusieurs photos.</p>
        <form method="post" action="profil.php#gestion-activites" enctype="multipart/form-data">
            <input type="hidden" name="csrf" value="<?= e($_SESSION['csrf']) ?>">
            <input type="hidden" name="action" value="enregistrer_activite">
            <input type="hidden" name="activite_id" value="<?= (int) ($activiteEnCours['id'] ?? 0) ?>">
            <div class="profil-form-group"><label for="activite_titre">Titre de l’activité</label><input type="text" id="activite_titre" name="activite_titre" maxlength="180" required value="<?= e($activiteEnCours['titre'] ?? '') ?>" placeholder="Exemple : Conférences et interventions"></div>
            <div class="profil-form-group"><label for="activite_description">Description</label><textarea id="activite_description" name="activite_description" maxlength="20000" placeholder="Décris cette activité..."><?= e($activiteEnCours['description'] ?? '') ?></textarea><small class="profil-aide">Maximum 20 000 caractères.</small></div>
            <div class="profil-form-group">
                <label for="activite_photos">Ajouter des photos<?= $activiteEnCours ? ' supplémentaires' : '' ?></label>
                <input type="file" id="activite_photos" name="photos[]" accept=".jpg,.jpeg,.png,.webp,image/jpeg,image/png,image/webp" multiple>
                <small class="profil-aide">Tu peux sélectionner plusieurs photos à la fois. JPG, PNG ou WebP, 5 Mo maximum par photo, 10 photos maximum par envoi.</small>
                <div id="apercu-photos-activite" class="activite-miniatures"></div>
            </div>
            <button type="submit" class="profil-bouton"><?= $activiteEnCours ? 'Enregistrer les modifications' : 'Ajouter l’activité' ?></button>
            <?php if ($activiteEnCours): ?>
                <a href="profil.php#gestion-activites" class="profil-bouton profil-bouton-secondaire">Annuler</a>
            <?php endif; ?>
        </form>
        <?php if ($activiteEnCours && $photosActiviteEnCours): ?>
            <div class="profil-form-group">
                <label>Photos déjà associées à cette activité</label>
                <div class="activite-photos-existantes">
                    <?php foreach ($photosActiviteEnCours as $photoActivite): ?>
                        <div class="activite-photo-item">
                            <img src="../<?= e($photoActivite['chemin']) ?>" alt="Photo de l’activité">
                            <form method="post" action="profil.php?modifier_activite=<?= (int) $activiteEnCours['id'] ?>#gestion-activites" onsubmit="return confirm('Supprimer définitivement cette photo ?');">
                                <input type="hidden" name="csrf" value="<?= e($_SESSION['csrf']) ?>">
                                <input type="hidden" name="action" value="supprimer_photo_activite">
                                <input type="hidden" name="photo_id" value="<?= (int) $photoActivite['id'] ?>">
                                <button type="submit" class="profil-bouton profil-bouton-danger">Supprimer la photo</button>
                            </form>
                        </div>
                    <?php endforeach; ?>
                </div>
            </div>
        <?php endif; ?>
    </section>

    <section class="profil-panel">
        <h2>Activités enregistrées</h2>
        <?php if (!$activites): ?>
            <p class="profil-vide">Aucune activité n’a encore été ajoutée.</p>
        <?php else: ?>
            <div class="activite-cartes">
                <?php foreach ($activites as $activite): ?>
                    <article class="activite-carte">
                        <h3><?= e($activite['titre']) ?></h3>
                        <p><?= nl2br(e($activite['description'])) ?></p>
                        <p class="profil-aide"><?= (int) $activite['nombre_photos'] ?> photo(s)</p>
                        <div class="profil-actions">
                            <a class="profil-bouton" href="profil.php?modifier_activite=<?= (int) $activite['id'] ?>#gestion-activites">Modifier</a>
                            <form method="post" action="profil.php" onsubmit="return confirm('Supprimer cette activité ainsi que toutes ses photos ? Cette action est irréversible.');">
                                <input type="hidden" name="csrf" value="<?= e($_SESSION['csrf']) ?>">
                                <input type="hidden" name="action" value="supprimer_activite">
                                <input type="hidden" name="activite_id" value="<?= (int) $activite['id'] ?>">
                                <button type="submit" class="profil-bouton profil-bouton-danger">Supprimer</button>
                            </form>
                        </div>
                    </article>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </section>

    <section class="profil-panel">
        <h2><?= $rubriqueEnCours ? 'Modifier une rubrique' : 'Ajouter une rubrique' ?></h2>
        <form method="post" action="profil.php">
            <input type="hidden" name="csrf" value="<?= e($_SESSION['csrf']) ?>">
            <input type="hidden" name="action" value="enregistrer">
            <div class="profil-form-group">
                <label for="cle">Nom technique de la rubrique</label>
                <input type="text" id="cle" name="cle" maxlength="100" required value="<?= e($rubriqueEnCours['cle'] ?? '') ?>" <?= $rubriqueEnCours ? 'readonly' : '' ?> placeholder="Exemple : biographie">
                <small class="profil-aide">Utilise un nom simple sans espaces ni accents. Exemple : biographie, email, telephone.</small>
            </div>
            <div class="profil-form-group"><label for="valeur">Contenu de la rubrique</label><textarea id="valeur" name="valeur" maxlength="100000" placeholder="Saisis ici le contenu..."><?= e($rubriqueEnCours['valeur'] ?? '') ?></textarea></div>
            <button type="submit" class="profil-bouton">Enregistrer</button>
            <?php if ($rubriqueEnCours): ?><a href="profil.php" class="profil-bouton profil-bouton-secondaire">Annuler</a><?php endif; ?>
        </form>
    </section>

    <section class="profil-panel">
        <h2>Informations enregistrées</h2>
        <?php if (empty($rubriques)): ?>
            <p class="profil-vide">Aucune information enregistrée pour le moment.</p>
        <?php else: ?>
            <div class="profil-table-wrapper"><table class="profil-table">
                <thead><tr><th>Rubrique</th><th>Contenu</th><th>Dernière modification</th><th>Actions</th></tr></thead>
                <tbody>
                <?php foreach ($rubriques as $rubrique): ?>
                    <tr>
                        <td><span class="profil-cle"><?= e($rubrique['cle']) ?></span></td>
                        <td><div class="profil-contenu"><?= e($rubrique['valeur']) ?></div></td>
                        <td><?= e($rubrique['modifie_le'] ?? 'Non disponible') ?></td>
                        <td><div class="profil-actions">
                            <a href="profil.php?modifier=<?= rawurlencode($rubrique['cle']) ?>" class="profil-bouton">Modifier</a>
                            <?php if (!in_array($rubrique['cle'], $rubriquesProtegees, true)): ?>
                                <form method="post" action="profil.php" onsubmit="return confirm('Veux-tu vraiment supprimer cette rubrique ? Cette opération est irréversible.');">
                                    <input type="hidden" name="csrf" value="<?= e($_SESSION['csrf']) ?>">
                                    <input type="hidden" name="action" value="supprimer">
                                    <input type="hidden" name="cle" value="<?= e($rubrique['cle']) ?>">
                                    <button type="submit" class="profil-bouton profil-bouton-danger">Supprimer</button>
                                </form>
                            <?php else: ?><small class="profil-aide">Rubrique protégée</small><?php endif; ?>
                        </div></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table></div>
        <?php endif; ?>
    </section>

    <section class="profil-panel">
        <h2>Information importante</h2>
        <p>Les noms techniques des rubriques permettent au site public de retrouver les informations correspondantes. Conserve les noms des rubriques existantes lorsque tu modifies leur contenu.</p>
        <p>Les rubriques essentielles sont protégées contre une suppression accidentelle.</p>
        <p>La photo de l’auteur est enregistrée dans <code>uploads/auteurs</code>. Les photos des activités sont enregistrées dans <code>uploads/activites</code>.</p>
    </section>
</main>
<script>
document.addEventListener('DOMContentLoaded', function () {
    const champPhoto = document.getElementById('photo');
    const apercu = document.getElementById('photo-apercu');
    if (champPhoto && apercu) {
        champPhoto.addEventListener('change', function () {
            const fichier = this.files[0];
            if (!fichier) { apercu.style.display = 'none'; apercu.removeAttribute('src'); return; }
            if (!['image/jpeg','image/png','image/webp'].includes(fichier.type)) {
                alert('Choisis une image JPG, PNG ou WebP.'); this.value = ''; apercu.style.display = 'none'; return;
            }
            if (fichier.size > 5 * 1024 * 1024) { alert('La photo ne doit pas dépasser 5 Mo.'); this.value = ''; apercu.style.display = 'none'; return; }
            const lecteur = new FileReader();
            lecteur.onload = function (event) { apercu.src = event.target.result; apercu.style.display = 'block'; };
            lecteur.readAsDataURL(fichier);
        });
    }

    const champPhotosActivite = document.getElementById('activite_photos');
    const apercuPhotosActivite = document.getElementById('apercu-photos-activite');
    if (champPhotosActivite && apercuPhotosActivite) {
        champPhotosActivite.addEventListener('change', function () {
            apercuPhotosActivite.innerHTML = '';
            const fichiers = Array.from(this.files || []);
            if (fichiers.length > 10) { alert('Tu peux sélectionner au maximum 10 photos à la fois.'); this.value = ''; return; }
            for (const fichier of fichiers) {
                if (!['image/jpeg','image/png','image/webp'].includes(fichier.type)) {
                    alert('Une photo n’est pas au format JPG, PNG ou WebP.'); this.value = ''; apercuPhotosActivite.innerHTML = ''; return;
                }
                if (fichier.size > 5 * 1024 * 1024) {
                    alert('Chaque photo doit peser au maximum 5 Mo.'); this.value = ''; apercuPhotosActivite.innerHTML = ''; return;
                }
                const lecteur = new FileReader();
                lecteur.onload = function (event) {
                    const image = document.createElement('img');
                    image.src = event.target.result;
                    image.alt = 'Aperçu d’une photo sélectionnée';
                    apercuPhotosActivite.appendChild(image);
                };
                lecteur.readAsDataURL(fichier);
            }
        });
    }
});
</script>
</body>
</html>
