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

function throttleAnonymousUpload(int $max = 30, int $window = 3600): void {
    $file = sys_get_temp_dir() . '/atia_up_v2_' . md5($_SERVER['REMOTE_ADDR'] ?? 'x');
    $now  = time();
    $hits = array();
    if (is_file($file)) {
        foreach (file($file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $t) {
            $ts = (int)$t;
            if ($ts > $now - $window) $hits[] = $ts;
        }
    }
    if (count($hits) >= $max) {
        $oldest = min($hits);
        $retry  = max(1, $window - ($now - $oldest));
        header('Retry-After: ' . $retry);
        jsonResponse(array('error' => 'Trop de téléversements pour cette adresse IP. Réessayez dans ' . $retry . ' seconde(s).'), 429);
    }
    $hits[] = $now;
    @file_put_contents($file, implode("\n", $hits), LOCK_EX);
}

function encodeImageResource($src, $mime, $quality) {
    ob_start();
    $outMime = $mime;
    switch ($mime) {
        case 'image/png':
            imagepng($src, null, 9);
            break;
        case 'image/gif':
            imagegif($src);
            break;
        case 'image/webp':
            if (function_exists('imagewebp')) {
                imagewebp($src, null, $quality);
            } else {
                imagejpeg($src, null, $quality);
                $outMime = 'image/jpeg';
            }
            break;
        default:
            imagejpeg($src, null, $quality);
            $outMime = 'image/jpeg';
    }
    $data = ob_get_clean();
    return [is_string($data) ? $data : '', $outMime];
}

function rotateResource90($src, $clockwise) {
    $w = imagesx($src);
    $h = imagesy($src);
    $dst = imagecreatetruecolor($h, $w);
    imagealphablending($dst, false);
    imagesavealpha($dst, true);
    $transparent = imagecolorallocatealpha($dst, 0, 0, 0, 127);
    imagefill($dst, 0, 0, $transparent);
    imagealphablending($dst, true);
    for ($y = 0; $y < $h; $y++) {
        for ($x = 0; $x < $w; $x++) {
            $color = imagecolorat($src, $x, $y);
            $nx = $clockwise ? ($h - 1 - $y) : $y;
            $ny = $clockwise ? $x : ($w - 1 - $x);
            imagesetpixel($dst, $nx, $ny, $color);
        }
    }
    imagedestroy($src);
    return $dst;
}

function transposeResource($src, $transverse) {
    $w = imagesx($src);
    $h = imagesy($src);
    $dst = imagecreatetruecolor($h, $w);
    imagealphablending($dst, false);
    imagesavealpha($dst, true);
    $transparent = imagecolorallocatealpha($dst, 0, 0, 0, 127);
    imagefill($dst, 0, 0, $transparent);
    imagealphablending($dst, true);
    for ($y = 0; $y < $h; $y++) {
        for ($x = 0; $x < $w; $x++) {
            $color = imagecolorat($src, $x, $y);
            if ($transverse) {
                $nx = ($h - 1 - $y);
                $ny = ($w - 1 - $x);
            } else {
                $nx = $y;
                $ny = $x;
            }
            imagesetpixel($dst, $nx, $ny, $color);
        }
    }
    imagedestroy($src);
    return $dst;
}

function orientImageResource($src, $tmpPath) {
    $orientation = 1;
    if (function_exists('exif_read_data')) {
        $exif = @exif_read_data($tmpPath);
        if (is_array($exif) && isset($exif['Orientation'])) $orientation = (int)$exif['Orientation'];
    }
    switch ($orientation) {
        case 2:
            imageflip($src, IMG_FLIP_HORIZONTAL);
            break;
        case 3:
            $rotated = imagerotate($src, 180, 0);
            if ($rotated !== false) {
                imagedestroy($src);
                $src = $rotated;
            }
            break;
        case 4:
            imageflip($src, IMG_FLIP_VERTICAL);
            break;
        case 5:
            $src = transposeResource($src, false);
            break;
        case 6:
            $src = rotateResource90($src, true);
            break;
        case 7:
            $src = transposeResource($src, true);
            break;
        case 8:
            $src = rotateResource90($src, false);
            break;
    }
    return $src;
}

function compressImageUpload($tmpPath, $data, $mime) {
    if (strlen($data) <= 800000) return [$data, $mime];
    if (!function_exists('imagecreatefromstring') || !function_exists('imagecreatetruecolor')) return [$data, $mime];
    $src = @imagecreatefromstring($data);
    if (!$src) return [$data, $mime];
    $w = imagesx($src);
    $h = imagesy($src);
    $maxDim = 1600;
    $scale = min(1.0, $maxDim / max($w, $h));
    $tw = max(1, (int)round($w * $scale));
    $th = max(1, (int)round($h * $scale));
    $resized = imagecreatetruecolor($tw, $th);
    imagealphablending($resized, false);
    imagesavealpha($resized, true);
    $transparent = imagecolorallocatealpha($resized, 0, 0, 0, 127);
    imagefill($resized, 0, 0, $transparent);
    imagealphablending($resized, true);
    imagecopyresampled($resized, $src, 0, 0, 0, 0, $tw, $th, $w, $h);
    imagedestroy($src);
    $oriented = orientImageResource($resized, $tmpPath);
    if ($oriented !== $resized) {
        imagedestroy($resized);
        $resized = $oriented;
    }
    $target = 800000;
    $candidates = [];
    if (in_array($mime, ['image/png', 'image/jpeg', 'image/gif', 'image/webp'], true)) {
        $candidates[] = encodeImageResource($resized, $mime, 82);
        if (strlen($candidates[0][0]) > $target) {
            $candidates[] = encodeImageResource($resized, 'image/jpeg', 80);
            $candidates[] = encodeImageResource($resized, 'image/jpeg', 65);
        }
    } else {
        $candidates[] = encodeImageResource($resized, 'image/jpeg', 80);
    }
    foreach ($candidates as [$out, $outMime]) {
        if ($out !== '' && strlen($out) <= $target) {
            imagedestroy($resized);
            return [$out, $outMime];
        }
    }
    $tw2 = max(1, (int)round($tw * 1200 / max($tw, $th)));
    $th2 = max(1, (int)round($th * 1200 / max($tw, $th)));
    $small = imagecreatetruecolor($tw2, $th2);
    imagealphablending($small, false);
    imagesavealpha($small, true);
    imagecopyresampled($small, $resized, 0, 0, 0, 0, $tw2, $th2, $tw, $th);
    imagedestroy($resized);
    [$out, $outMime] = encodeImageResource($small, 'image/jpeg', 60);
    imagedestroy($small);
    if ($out !== '' && strlen($out) <= 950000) return [$out, $outMime];
    return [$data, $mime];
}

function imageExtensionForMime($mime) {
    $map = [
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'image/gif' => 'gif',
        'image/webp' => 'webp',
    ];
    return $map[$mime] ?? 'bin';
}

function applyImageExtension($fileName, $mime) {
    $ext = imageExtensionForMime($mime);
    $base = preg_replace('/\.[^.]+$/', '', $fileName);
    return $base . '.' . $ext;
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

        [$fileData, $detectedMime] = compressImageUpload($tmpName, $fileData, $detectedMime);
        $fileName = applyImageExtension($fileName, $detectedMime);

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