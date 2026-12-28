<?php
// ============================================================
// api/image.php — Gestion des images (upload/récupération BLOB MySQL)
// Equivalent Spring Boot: ImageRestController.java
// Images stockées directement en BLOB dans MySQL (conforme CCK)
// ============================================================
require_once '../config/db.php';

$action = isset($_GET['action']) ? sanitize($_GET['action']) : '';
$id     = isset($_GET['id'])     ? (int)$_GET['id']         : 0;
$db     = getDB();
$method = $_SERVER['REQUEST_METHOD'];

function throttleAnonymousUpload(int $max = 12, int $window = 3600): void {
    $file = sys_get_temp_dir() . '/atia_up_' . md5($_SERVER['REMOTE_ADDR'] ?? 'x');
    $now  = time();
    $hits = array();
    if (is_file($file)) {
        foreach (file($file, FILE_IGNORE_NEW_LINES) as $t) {
            if ((int)$t > $now - $window) $hits[] = (int)$t;
        }
    }
    if (count($hits) >= $max) {
        jsonResponse(array('error' => 'Trop de televersements, reessayez plus tard.'), 429);
    }
    $hits[] = $now;
    @file_put_contents($file, implode("\n", $hits), LOCK_EX);
}

switch ($action) {

    // POST ?action=upload — Téléverser une image
    case 'upload':
        if ($method !== 'POST') jsonResponse(array('error' => 'Méthode non autorisée'), 405);
        if (getAuthorizationToken() !== null) {
            requireAuth(['ADMIN', 'ADMINISTRATIF', 'MEMBRE']);
        } else {
            throttleAnonymousUpload();
        }

        if (!isset($_FILES['file']) || $_FILES['file']['error'] !== UPLOAD_ERR_OK) {
            jsonResponse(array('error' => 'Aucun fichier reçu ou erreur d\'upload.'), 400);
        }

        if ($_FILES['file']['size'] > 5 * 1024 * 1024) {
            jsonResponse(array('error' => 'Fichier trop volumineux (5 Mo maximum).'), 413);
        }

        $tmpName = $_FILES['file']['tmp_name'];
        $fileData = file_get_contents($tmpName);
        $fileName = sanitize($_FILES['file']['name']);
        $finfo = new finfo(FILEINFO_MIME_TYPE);
        $detectedMime = $finfo->file($tmpName);
        $allowedTypes = array('image/jpeg', 'image/png', 'image/gif', 'image/webp');

        if ($fileData === false || !is_string($detectedMime) || !in_array($detectedMime, $allowedTypes, true)) {
            jsonResponse(array('error' => 'Type de fichier non autorisé. Uniquement images JPEG, PNG, GIF ou WebP acceptées.'), 400);
        }

        $stmt = $db->prepare('INSERT INTO image (name, type, image) VALUES (?, ?, ?)');
        $stmt->execute(array($fileName, $detectedMime, $fileData));
        $newId = $db->lastInsertId();
        $stmt = null;

        jsonResponse(array(
            'idImage' => $newId,
            'name'    => $fileName,
            'type'    => $detectedMime
        ), 201);
        break;

    // GET ?action=details&id=X — Détails de l'image (sans les données binaires)
    case 'details':
        $stmt = $db->prepare('SELECT id_image, name, type FROM image WHERE id_image = ?');
        $stmt->execute(array($id));
        $img = $stmt->fetch();
        $stmt = null;
        if (!$img) jsonResponse(array('error' => 'Image introuvable'), 404);
        jsonResponse($img);
        break;

    // GET ?action=get&id=X — Récupérer l'image binaire (affichage direct)
    case 'get':
        $stmt = $db->prepare('SELECT 1 FROM membre WHERE cin_image_id = ? OR justificatif_image_id = ? OR recu_paiement_image_id = ? LIMIT 1');
        $stmt->execute(array($id, $id, $id));
        $isPrivate = (bool)$stmt->fetchColumn();
        $stmt = null;
        if ($isPrivate) {
            requireAuth(['ADMIN', 'ADMINISTRATIF']);
        }
        $stmt = $db->prepare('SELECT type, image FROM image WHERE id_image = ?');
        $stmt->execute(array($id));
        $img = $stmt->fetch();
        $stmt = null;
        if (!$img || !$img['image']) {
            http_response_code(404);
            exit;
        }
        // Retourner directement les bytes de l'image
        header('Content-Type: ' . $img['type']);
        header('Cache-Control: public, max-age=86400');
        echo $img['image'];
        exit;
        break;

    // DELETE ?action=delete&id=X
    case 'delete':
        if ($method !== 'DELETE') jsonResponse(array('error' => 'Méthode non autorisée'), 405);
        requireAuth(['ADMIN', 'ADMINISTRATIF']);
        $stmt = $db->prepare('DELETE FROM image WHERE id_image = ?');
        $stmt->execute(array($id));
        $stmt = null;
        jsonResponse(array('message' => 'Image supprimée'));
        break;

    default:
        jsonResponse(array('message' => 'Action non reconnue.'), 400);
}

closeDB();