<?php
declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| GESTION SÉCURISÉE DES LIVRES PDF
|--------------------------------------------------------------------------
| Les PDF sont conservés hors du dossier public du site.
| Le nom du fichier enregistré en base de données doit être
| uniquement son nom, par exemple : mon-livre.pdf
*/

/**
 * Vérifie qu'un nom de fichier PDF est autorisé.
 */
function nomPdfValide(string $nom): bool
{
    if ($nom === '' || strlen($nom) > 200) {
        return false;
    }

    // Interdire les chemins et les caractères dangereux.
    if (
        strpos($nom, '/') !== false ||
        strpos($nom, '\\') !== false ||
        strpos($nom, "\0") !== false ||
        strpos($nom, '..') !== false
    ) {
        return false;
    }

    // Autoriser uniquement les noms de fichiers simples.
    if (!preg_match('/^[a-zA-Z0-9._ -]+\.pdf$/i', $nom)) {
        return false;
    }

    return true;
}

/**
 * Retourne le chemin réel d'un PDF privé existant.
 * Retourne null si le fichier est absent ou invalide.
 */
function cheminPdfPrive(string $nom): ?string
{
    if (!nomPdfValide($nom)) {
        return null;
    }

    if (
        !defined('BOOKS_STORAGE_PATH') ||
        !is_dir(BOOKS_STORAGE_PATH)
    ) {
        return null;
    }

    $dossier = realpath(BOOKS_STORAGE_PATH);

    if ($dossier === false || !is_readable($dossier)) {
        return null;
    }

    $fichier = realpath(
        $dossier . DIRECTORY_SEPARATOR . $nom
    );

    if ($fichier === false || !is_file($fichier)) {
        return null;
    }

    // Vérifier que le fichier reste dans le dossier privé.
    $prefixe = rtrim($dossier, DIRECTORY_SEPARATOR)
        . DIRECTORY_SEPARATOR;

    if (strncmp($fichier, $prefixe, strlen($prefixe)) !== 0) {
        return null;
    }

    if (!is_readable($fichier)) {
        return null;
    }

    return $fichier;
}