<?php
require_once '../config/db.php';

function avisSanitize($value) {
    if ($value === null) return '';
    if (!is_string($value) && !is_numeric($value)) return '';
    return trim(strip_tags((string)$value));
}

function avisValidateNote($value) {
    if (!isset($value) || !is_numeric($value)) return null;
    $note = (int)$value;
    return ($note >= 1 && $note <= 5) ? $note : null;
}

function avisImageUrl($imageId) {
    if (empty($imageId)) return null;
    return rtrim(APP_PUBLIC_URL, '/') . '/api/image.php?action=get&id=' . (int)$imageId;
}

function avisHydrate($row, $viewerId = null, $viewerIsAdmin = false) {
    if (!$row) return null;

    $membreId = (int)$row['membre_id'];
    $membre = array(
        'id' => $membreId,
        'nom' => $row['nom'] ?? '',
        'prenom' => $row['prenom'] ?? '',
        'role' => $row['membre_statut'] ?? '',
        'statutMembre' => $row['statut_membre'] ?? '',
        'email' => ($viewerIsAdmin || ((int)$viewerId === $membreId)) ? ($row['email'] ?? null) : null,
    );

    $evenement = array(
        'id' => (int)$row['evenement_id'],
        'titre' => $row['evenement_titre'] ?? '',
        'date' => $row['evenement_date'] ?? null,
        'heure' => $row['evenement_heure'] ?? null,
        'lieu' => $row['evenement_lieu'] ?? null,
        'type' => $row['evenement_type'] ?? null,
        'imageStr' => avisImageUrl($row['evenement_image_id'] ?? null),
    );

    return array(
        'id' => (int)$row['id'],
        'evenementId' => (int)$row['evenement_id'],
        'evenement' => $evenement,
        'membreId' => $membreId,
        'membre' => $membre,
        'note' => (int)$row['note'],
        'commentaire' => $row['commentaire'] ?? '',
        'createdAt' => $row['created_at'] ?? null,
    );
}

function avisSelectSql() {
    return "SELECT r.id, r.evenement_id, r.membre_id, r.note, r.commentaire, r.created_at,
                   m.nom, m.prenom, m.email, m.statut AS membre_statut, m.statut_membre,
                   e.titre AS evenement_titre, e.date AS evenement_date, e.heure AS evenement_heure,
                   e.lieu AS evenement_lieu, e.type AS evenement_type, e.image_id AS evenement_image_id
            FROM avis_evenements r
            LEFT JOIN membre m ON r.membre_id = m.id
            LEFT JOIN evenement e ON r.evenement_id = e.id";
}

function avisFetch($db, $where = '', array $params = array(), $limit = 200) {
    $sql = avisSelectSql() . " WHERE 1 = 1" . $where . " ORDER BY r.created_at DESC, r.id DESC LIMIT " . (int)$limit;
    $stmt = $db->prepare($sql);
    $stmt->execute($params);
    $rows = $stmt->fetchAll();
    $stmt = null;
    return $rows;
}

function avisFind($db, $id) {
    $rows = avisFetch($db, ' AND r.id = ?', array($id), 1);
    return $rows[0] ?? null;
}

$method = $_SERVER['REQUEST_METHOD'];
$body = getRequestBody();
$db = getDB();

if ($method === 'GET') {
    $evenementId = isset($_GET['evenement_id']) ? (int)$_GET['evenement_id'] : (isset($_GET['evenementId']) ? (int)$_GET['evenementId'] : 0);
    $membreId = isset($_GET['membre_id']) ? (int)$_GET['membre_id'] : (isset($_GET['membreId']) ? (int)$_GET['membreId'] : 0);
    $limit = 200;
    if (isset($_GET['limit']) && is_numeric($_GET['limit'])) {
        $limit = max(1, min(500, (int)$_GET['limit']));
    }

    $where = '';
    $params = array();
    if ($evenementId > 0) {
        $where .= ' AND r.evenement_id = ?';
        $params[] = $evenementId;
    }
    if ($membreId > 0) {
        $where .= ' AND r.membre_id = ?';
        $params[] = $membreId;
    }

    $viewer = null;
    $token = getAuthorizationToken();
    if ($token) {
        $verified = verifyToken($token);
        if (is_array($verified)) $viewer = $verified;
    }
    $viewerId = $viewer ? (int)($viewer['id'] ?? 0) : null;
    $viewerIsAdmin = $viewer && in_array($viewer['role'] ?? '', array('ADMIN', 'ADMINISTRATIF'), true);

    $rows = avisFetch($db, $where, $params, $limit);
    jsonResponse(array_map(function ($row) use ($viewerId, $viewerIsAdmin) {
        return avisHydrate($row, $viewerId, $viewerIsAdmin);
    }, $rows));
}

if ($method === 'POST') {
    $auth = requireAuth(array('MEMBRE', 'ADMIN', 'ADMINISTRATIF'));
    $evenementId = (int)($body['evenement_id'] ?? $body['evenementId'] ?? 0);
    $note = avisValidateNote($body['note'] ?? null);
    $commentaire = avisSanitize($body['commentaire'] ?? $body['contenu'] ?? '');
    $membreId = (int)($body['membre_id'] ?? $body['membreId'] ?? 0);
    $isAdmin = in_array($auth['role'] ?? '', array('ADMIN', 'ADMINISTRATIF'), true);
    if (!$isAdmin || $membreId <= 0) $membreId = (int)($auth['id'] ?? 0);

    if ($evenementId <= 0) {
        jsonResponse(array('code' => 'INVALID_EVENT', 'field' => 'evenement_id', 'message' => 'Événement manquant.'), 400);
    }
    if ($note === null) {
        jsonResponse(array('code' => 'INVALID_NOTE', 'field' => 'note', 'message' => 'La note doit être comprise entre 1 et 5.'), 422);
    }

    $stmt = $db->prepare('SELECT id FROM evenement WHERE id = ? LIMIT 1');
    $stmt->execute(array($evenementId));
    if (!$stmt->fetch()) {
        $stmt = null;
        jsonResponse(array('code' => 'EVENT_NOT_FOUND', 'field' => 'evenement_id', 'message' => 'Événement introuvable.'), 404);
    }
    $stmt = null;

    $stmt = $db->prepare('SELECT id FROM membre WHERE id = ? LIMIT 1');
    $stmt->execute(array($membreId));
    if (!$stmt->fetch()) {
        $stmt = null;
        jsonResponse(array('code' => 'MEMBER_NOT_FOUND', 'field' => 'membre_id', 'message' => 'Membre introuvable.'), 404);
    }
    $stmt = null;

    $stmt = $db->prepare('SELECT id FROM avis_evenements WHERE evenement_id = ? AND membre_id = ? LIMIT 1');
    $stmt->execute(array($evenementId, $membreId));
    $existing = $stmt->fetch();
    $stmt = null;

    if ($existing) {
        $stmt = $db->prepare('UPDATE avis_evenements SET note = ?, commentaire = ? WHERE id = ?');
        $stmt->execute(array($note, $commentaire, (int)$existing['id']));
        $reviewId = (int)$existing['id'];
        $status = 200;
    } else {
        $stmt = $db->prepare('INSERT INTO avis_evenements (evenement_id, membre_id, note, commentaire) VALUES (?, ?, ?, ?)');
        $stmt->execute(array($evenementId, $membreId, $note, $commentaire));
        $reviewId = (int)$db->lastInsertId();
        $status = 201;
    }
    $stmt = null;

    $row = avisFind($db, $reviewId);
    jsonResponse(avisHydrate($row, (int)($auth['id'] ?? 0), true), $status);
}

if ($method === 'PUT') {
    $auth = requireAuth(array('MEMBRE', 'ADMIN', 'ADMINISTRATIF'));
    $id = isset($_GET['id']) ? (int)$_GET['id'] : (int)($body['id'] ?? 0);
    $review = avisFind($db, $id);
    if (!$review) jsonResponse(array('message' => 'Avis introuvable'), 404);

    $isAdmin = in_array($auth['role'] ?? '', array('ADMIN', 'ADMINISTRATIF'), true);
    if (!$isAdmin && (int)($auth['id'] ?? 0) !== (int)$review['membre_id']) {
        jsonResponse(array('message' => 'Accès interdit.'), 403);
    }

    $note = avisValidateNote($body['note'] ?? null);
    if ($note === null) {
        jsonResponse(array('code' => 'INVALID_NOTE', 'field' => 'note', 'message' => 'La note doit être comprise entre 1 et 5.'), 422);
    }
    $commentaire = avisSanitize($body['commentaire'] ?? $body['contenu'] ?? '');

    $stmt = $db->prepare('UPDATE avis_evenements SET note = ?, commentaire = ? WHERE id = ?');
    $stmt->execute(array($note, $commentaire, $id));
    $stmt = null;

    jsonResponse(avisHydrate(avisFind($db, $id), (int)($auth['id'] ?? 0), true));
}

if ($method === 'DELETE') {
    $auth = requireAuth(array('MEMBRE', 'ADMIN', 'ADMINISTRATIF'));
    $id = isset($_GET['id']) ? (int)$_GET['id'] : (int)($body['id'] ?? 0);
    $review = avisFind($db, $id);
    if (!$review) jsonResponse(array('message' => 'Avis introuvable'), 404);

    $isAdmin = in_array($auth['role'] ?? '', array('ADMIN', 'ADMINISTRATIF'), true);
    if (!$isAdmin && (int)($auth['id'] ?? 0) !== (int)$review['membre_id']) {
        jsonResponse(array('message' => 'Accès interdit.'), 403);
    }

    $stmt = $db->prepare('DELETE FROM avis_evenements WHERE id = ?');
    $stmt->execute(array($id));
    $stmt = null;
    jsonResponse(array('message' => 'Avis supprimé'));
}

jsonResponse(array('message' => 'Méthode non autorisée.'), 405);