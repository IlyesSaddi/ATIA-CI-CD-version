<?php
require_once '../config/db.php';
$action = isset($_GET['action']) ? sanitize($_GET['action']) : '';
$db = getDB();
$method = $_SERVER['REQUEST_METHOD'];

function sliderUpload($file) {
    if (!isset($file) || $file['error'] !== UPLOAD_ERR_OK) return null;
    if ($file['size'] > 5 * 1024 * 1024) {
        jsonResponse(array('error' => 'Fichier trop volumineux (5 Mo max).'), 413);
    }
    $tmp = $file['tmp_name'];
    $finfo = new finfo(FILEINFO_MIME_TYPE);
    $mime = $finfo->file($tmp);
    $allowed = array('image/jpeg','image/png','image/gif','image/webp');
    if (!in_array($mime, $allowed, true)) {
        jsonResponse(array('error' => 'Type de fichier non autorise.'), 400);
    }
    $ext = pathinfo($file['name'], PATHINFO_EXTENSION);
    $name = bin2hex(random_bytes(8)) . '.' . ($ext ?: 'jpg');
    $dir = __DIR__ . '/../uploads/slider';
    if (!is_dir($dir)) mkdir($dir, 0755, true);
    $dest = $dir . '/' . $name;
    if (!move_uploaded_file($tmp, $dest)) {
        jsonResponse(array('error' => 'Echec upload.'), 500);
    }
    return '/uploads/slider/' . $name;
}

switch ($action) {
    case 'list':
        // public active
        $stmt = $db->query('SELECT id,image_path,title,subtitle,button_text,button_link,button_mode,button2_text,button2_link,position,is_active FROM slider WHERE is_active=1 ORDER BY position ASC, id ASC');
        $rows = $stmt->fetchAll();
        $stmt=null;
        // build image_url
        foreach ($rows as &$r) {
            $r['image_url'] = APP_PUBLIC_URL . $r['image_path'];
        }
        jsonResponse($rows);
        break;

    case 'admin-list':
        requireAuth(array('ADMIN','ADMINISTRATIF'));
        $stmt = $db->query('SELECT * FROM slider ORDER BY position ASC, id ASC');
        $rows = $stmt->fetchAll();
        $stmt=null;
        foreach ($rows as &$r) {
            $r['image_url'] = APP_PUBLIC_URL . $r['image_path'];
        }
        jsonResponse($rows);
        break;

    case 'create':
        requireAuth(array('ADMIN','ADMINISTRATIF'));
        if ($method !== 'POST') jsonResponse(array('error'=>'Methode non autorisee'),405);
        $title = sanitize($_POST['title'] ?? '');
        $subtitle = sanitize($_POST['subtitle'] ?? '');
        $btnText = sanitize($_POST['button_text'] ?? '');
        $btnLink = sanitize($_POST['button_link'] ?? '');
        $btnMode = sanitize($_POST['button_mode'] ?? 'SINGLE');
        if (!in_array($btnMode, ['NONE','SINGLE','DUAL'], true)) $btnMode = 'SINGLE';
        $btn2Text = sanitize($_POST['button2_text'] ?? '');
        $btn2Link = sanitize($_POST['button2_link'] ?? '');
        if ($btnMode === 'DUAL') { $btnText = "Rejoindre l'ATIA →"; $btnLink = sanitize($_POST['button1_link'] ?? ''); $btn2Text = 'En savoir plus'; $btn2Link = sanitize($_POST['button2_link'] ?? ''); }
        $position = (int)($_POST['position'] ?? 0);
        $isActive = isset($_POST['is_active']) ? (int)$_POST['is_active'] : 1;
        $path = sliderUpload($_FILES['image'] ?? null);
        if (!$path) jsonResponse(array('error'=>'Image requise'),400);
        $stmt = $db->prepare('INSERT INTO slider (image_path,title,subtitle,button_text,button_link,button_mode,button2_text,button2_link,position,is_active) VALUES (?,?,?,?,?,?,?,?,?,?)');
        $stmt->execute(array($path,$title,$subtitle,$btnText,$btnLink,$btnMode,$btn2Text,$btn2Link,$position,$isActive));
        $id = $db->lastInsertId();
        $stmt=null;
        jsonResponse(array('id'=>$id,'message'=>'Slide cree'),201);
        break;

    case 'update':
        requireAuth(array('ADMIN','ADMINISTRATIF'));
        if ($method !== 'POST' && $method !== 'PUT') jsonResponse(array('error'=>'Methode non autorisee'),405);
        $id = (int)($_POST['id'] ?? ($_GET['id'] ?? 0));
        if (!$id) jsonResponse(array('error'=>'ID requis'),400);
        // fetch existing
        $stmt = $db->prepare('SELECT * FROM slider WHERE id=?');
        $stmt->execute(array($id));
        $existing = $stmt->fetch();
        $stmt=null;
        if (!$existing) jsonResponse(array('error'=>'Slide introuvable'),404);
        $title = sanitize($_POST['title'] ?? $existing['title']);
        $subtitle = sanitize($_POST['subtitle'] ?? $existing['subtitle']);
        $btnText = sanitize($_POST['button_text'] ?? $existing['button_text']);
        $btnLink = sanitize($_POST['button_link'] ?? $existing['button_link']);
        $btnMode = sanitize($_POST['button_mode'] ?? $existing['button_mode'] ?? 'SINGLE');
        if (!in_array($btnMode, ['NONE','SINGLE','DUAL'], true)) $btnMode = 'SINGLE';
        $btn2Text = sanitize($_POST['button2_text'] ?? $existing['button2_text'] ?? '');
        $btn2Link = sanitize($_POST['button2_link'] ?? $existing['button2_link'] ?? '');
        if ($btnMode === 'DUAL') { $btnText = "Rejoindre l'ATIA →"; $btnLink = sanitize($_POST['button1_link'] ?? $existing['button_link'] ?? ''); $btn2Text = 'En savoir plus'; $btn2Link = sanitize($_POST['button2_link'] ?? $existing['button2_link'] ?? ''); }
        $position = isset($_POST['position']) ? (int)$_POST['position'] : (int)$existing['position'];
        $isActive = isset($_POST['is_active']) ? (int)$_POST['is_active'] : (int)$existing['is_active'];
        $path = $existing['image_path'];
        if (isset($_FILES['image']) && $_FILES['image']['error'] === UPLOAD_ERR_OK) {
            $newPath = sliderUpload($_FILES['image']);
            if ($newPath) $path = $newPath;
        }
        $stmt = $db->prepare('UPDATE slider SET image_path=?,title=?,subtitle=?,button_text=?,button_link=?,button_mode=?,button2_text=?,button2_link=?,position=?,is_active=?,updated_at=NOW() WHERE id=?');
        $stmt->execute(array($path,$title,$subtitle,$btnText,$btnLink,$btnMode,$btn2Text,$btn2Link,$position,$isActive,$id));
        $stmt=null;
        jsonResponse(array('message'=>'Slide mis a jour'));
        break;

    case 'delete':
        requireAuth(array('ADMIN','ADMINISTRATIF'));
        if ($method !== 'POST' && $method !== 'DELETE') jsonResponse(array('error'=>'Methode non autorisee'),405);
        $id = (int)($_GET['id'] ?? 0);
        if (!$id) jsonResponse(array('error'=>'ID requis'),400);
        $stmt = $db->prepare('DELETE FROM slider WHERE id=?');
        $stmt->execute(array($id));
        $stmt=null;
        jsonResponse(array('message'=>'Slide supprime'));
        break;

    default:
        jsonResponse(array('message'=>'Action non reconnue'),400);
}
closeDB();
?>