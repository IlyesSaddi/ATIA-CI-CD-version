
<?php
// ============================================================
// api/validation.php — Validation de la demande d'adhésion
// ============================================================

require_once '../config/db.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    jsonResponse(array(
        'valide' => false,
        'motifsRejet' => ['Méthode non autorisée']
    ), 405);
}

// Montants attendus par statut
$MONTANTS = array(
    'etudiant'      => 20,
    'chercheur'     => 30,
    'enseignant'    => 30,
    'professionnel' => 50
);

// Lire les champs
$nom           = sanitize($_POST['nom'] ?? '');
$prenom        = sanitize($_POST['prenom'] ?? '');
$statut        = strtolower(sanitize($_POST['statut'] ?? ''));
$dateNaissance = sanitize($_POST['date_naissance'] ?? '');

$motifsRejet = array();

// Vérification des champs
if (empty($nom)) {
    $motifsRejet[] = 'Nom requis';
}

if (empty($prenom)) {
    $motifsRejet[] = 'Prénom requis';
}

if (empty($dateNaissance)) {
    $motifsRejet[] = 'Date de naissance requise';
}

if (empty($statut) || !isset($MONTANTS[$statut])) {
    $motifsRejet[] = 'Statut invalide';
}

// Vérifier les trois fichiers
$fichiers = array(
    'justificatif' => 'Justificatif de statut requis',
    'recu' => 'Reçu de paiement requis'
);

foreach ($fichiers as $cle => $message) {
    if (
        !isset($_FILES[$cle]) ||
        $_FILES[$cle]['error'] !== UPLOAD_ERR_OK
    ) {
        $motifsRejet[] = $message;
    }
}

if (!empty($motifsRejet)) {
    jsonResponse(array(
        'valide' => false,
        'motifsRejet' => $motifsRejet
    ));
}

// Vérifier les formats et tailles
$typesAcceptes = array(
    'image/jpeg',
    'image/png'
);

$tailleMax = 5 * 1024 * 1024;
$errFichiers = array();

foreach (array('justificatif', 'recu') as $cle) {

    $f = $_FILES[$cle];

    if (!is_uploaded_file($f['tmp_name'])) {
        $errFichiers[] = "$cle : fichier invalide";
        continue;
    }

    if (!function_exists('mime_content_type')) {
        jsonResponse(array(
            'valide' => false,
            'motifsRejet' => ['Extension PHP Fileinfo indisponible sur le serveur']
        ), 500);
    }

    $mime = mime_content_type($f['tmp_name']);

    if (!in_array($mime, $typesAcceptes, true)) {
        $errFichiers[] = "$cle : format non accepté (JPG ou PNG uniquement)";
    } elseif ($f['size'] > $tailleMax) {
        $errFichiers[] = "$cle : fichier trop grand (max 5 Mo)";
    }
}

if (!empty($errFichiers)) {
    jsonResponse(array(
        'valide' => false,
        'motifsRejet' => $errFichiers
    ));
}

// Tous les contrôles sont validés
jsonResponse(array(
    'valide' => true,
    'motifsRejet' => array(),
    'message' => 'Dossier complet. Votre demande sera examinée par un administrateur.',
    'montantAttendu' => $MONTANTS[$statut]
));
