<?php
// ============================================================
// api/notifications.php — Gestion des notifications
// Equivalent Spring Boot: NotificationRestController.java
// Note: SSE (Server-Sent Events) remplacé par polling PHP
// ============================================================
require_once __DIR__ . '/../config/db.php';

$action   = isset($_GET['action'])   ? sanitize($_GET['action'])   : '';
$id       = isset($_GET['id'])       ? (int)$_GET['id']           : 0;
$membreId = isset($_GET['membreId']) ? (int)$_GET['membreId']     : $id;
$body     = getRequestBody();
$db       = getDB();
$method   = $_SERVER['REQUEST_METHOD'];

function notificationAdminId(PDO $db, array $auth): int {
    $role = $auth['role'] ?? '';
    $id = (int)($auth['id'] ?? 0);
    if ($id <= 0) jsonResponse(array('message' => 'Identité administrateur invalide.'), 403);

    // Les notifications sont liées à la table admin. Résoudre les comptes
    // administratifs par email évite de confondre les identifiants de tables.
    if ($role === 'ADMINISTRATIF') {
        $email = trim((string)($auth['email'] ?? ''));
        if ($email === '') jsonResponse(array('message' => 'Compte sans identité de notification.'), 403);
        $stmt = $db->prepare('SELECT id FROM admin WHERE email = ? LIMIT 1');
        $stmt->execute(array($email));
        $id = (int)$stmt->fetchColumn();
        if ($id <= 0) jsonResponse(array('message' => 'Aucun compte administrateur associé aux notifications.'), 403);
    }
    return $id;
}

switch ($action) {

    // GET ?action=admin — Notifications non lues de l'administrateur connecté
    case 'admin':
        $auth = requireAuth(['ADMIN', 'ADMINISTRATIF']);
        $adminId = notificationAdminId($db, $auth);
        $stmt = $db->prepare('SELECT n.id, n.titre, n.message, n.type, n.lue AS lu, n.date_creation, n.admin_id, n.membre_id, m.nom, m.prenom FROM notification n LEFT JOIN membre m ON n.membre_id = m.id WHERE n.admin_id = ? AND n.lue = 0 ORDER BY n.date_creation DESC, n.id DESC');
        $stmt->execute(array($adminId));
        jsonResponse($stmt->fetchAll());
        break;

    // GET ?action=all-admin — Toutes les notifications de l'administrateur connecté
    case 'all-admin':
        $auth = requireAuth(['ADMIN', 'ADMINISTRATIF']);
        $adminId = notificationAdminId($db, $auth);
        $stmt = $db->prepare('SELECT n.id, n.titre, n.message, n.type, n.lue AS lu, n.date_creation, n.admin_id, n.membre_id, m.nom, m.prenom FROM notification n LEFT JOIN membre m ON n.membre_id = m.id WHERE n.admin_id = ? ORDER BY n.date_creation DESC, n.id DESC');
        $stmt->execute(array($adminId));
        jsonResponse($stmt->fetchAll());
        break;

    // GET ?action=membre&membreId=X — Notifications non lues pour un membre
    case 'membre':
        $auth = requireAuth(['MEMBRE', 'ADMIN', 'ADMINISTRATIF']);
        if (($auth['role'] ?? null) !== 'ADMIN' && ($auth['role'] ?? null) !== 'ADMINISTRATIF' && ((int)($auth['id'] ?? 0) !== (int)$membreId)) {
            jsonResponse(array('message' => 'Accès interdit.'), 403);
        }
        $stmt = $db->prepare('SELECT * FROM notification WHERE membre_id = ? AND lue = 0 ORDER BY date_creation DESC');
        $stmt->execute(array($membreId));
        jsonResponse($stmt->fetchAll());
        break;

    // PUT ?action=lire&id=X — Marquer une notification comme lue
    case 'lire':
        if ($method !== 'PUT') jsonResponse(array('error' => 'Méthode non autorisée'), 405);
        $auth = requireAuth(['MEMBRE', 'ADMIN', 'ADMINISTRATIF']);
        $notification = $db->prepare('SELECT membre_id, admin_id FROM notification WHERE id = ?');
        $notification->execute(array($id));
        $row = $notification->fetch();
        $notification = null;
        if (!$row) jsonResponse(array('message' => 'Notification introuvable'), 404);
        if (in_array($auth['role'] ?? '', array('ADMIN', 'ADMINISTRATIF'), true)) {
            $adminId = notificationAdminId($db, $auth);
            if ((int)$row['admin_id'] !== $adminId) jsonResponse(array('message' => 'Accès interdit.'), 403);
            $stmt = $db->prepare('UPDATE notification SET lue = 1 WHERE id = ? AND admin_id = ? AND lue = 0');
            $stmt->execute(array($id, $adminId));
        } else {
            if ((int)($auth['id'] ?? 0) !== (int)($row['membre_id'] ?? 0)) {
                jsonResponse(array('message' => 'Accès interdit.'), 403);
            }
            $stmt = $db->prepare('UPDATE notification SET lue = 1 WHERE id = ? AND membre_id = ? AND lue = 0');
            $stmt->execute(array($id, (int)$auth['id']));
        }
        jsonResponse(array('message' => 'Notification marquée comme lue', 'updated' => $stmt->rowCount()));
        break;

    // PUT ?action=tout-lire — Marquer comme lues toutes les notifications de l'administrateur connecté
    case 'tout-lire':
        if ($method !== 'PUT') jsonResponse(array('error' => 'Méthode non autorisée'), 405);
        $auth = requireAuth(['ADMIN', 'ADMINISTRATIF']);
        $adminId = notificationAdminId($db, $auth);
        $stmt = $db->prepare('UPDATE notification SET lue = 1 WHERE admin_id = ? AND lue = 0');
        $stmt->execute(array($adminId));
        jsonResponse(array('message' => 'Toutes les notifications ont été marquées comme lues.', 'updated' => $stmt->rowCount()));
        break;

    // POST ?action=ajouter — Créer une notification (usage interne)
    case 'ajouter':
        if ($method !== 'POST') jsonResponse(array('error' => 'Méthode non autorisée'), 405);
        $auth = requireAuth(['ADMIN', 'ADMINISTRATIF']);
        $message  = sanitize($body['message'] ?? '');
        $type     = sanitize($body['type'] ?? 'AUTRE');
        $adminId  = notificationAdminId($db, $auth);
        $membreId = isset($body['membreId']) ? (int)$body['membreId'] : null;
        if ($message === '') jsonResponse(array('message' => 'Le message de notification est requis.'), 400);

        $stmt = $db->prepare('INSERT INTO notification (message, type, lue, date_creation, admin_id, membre_id) VALUES (?, ?, 0, NOW(), ?, ?)');
        $stmt->execute(array($message, $type, $adminId, $membreId));
        $stmt = null;
        jsonResponse(array('message' => 'Notification créée'), 201);
        break;

    // GET ?action=count-admin — Nombre de notifications non lues pour l'administrateur connecté
    case 'count-admin':
        $auth = requireAuth(['ADMIN', 'ADMINISTRATIF']);
        $adminId = notificationAdminId($db, $auth);
        $stmt = $db->prepare('SELECT COUNT(*) as count FROM notification WHERE admin_id = ? AND lue = 0');
        $stmt->execute(array($adminId));
        jsonResponse($stmt->fetch());
        break;

    default:
        jsonResponse(array('message' => 'Action non reconnue.'), 400);
}

closeDB();