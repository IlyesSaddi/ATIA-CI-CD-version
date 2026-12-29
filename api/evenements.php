<?php
// ============================================================
// api/evenements.php — Gestion des événements
// Equivalent Spring Boot: EvenementRestController.java
// ============================================================
require_once '../config/db.php';

$action = isset($_GET['action']) ? sanitize($_GET['action']) : '';
$id     = isset($_GET['id'])     ? (int)$_GET['id']         : 0;
$body   = getRequestBody();
$db     = getDB();
$method = $_SERVER['REQUEST_METHOD'];

function hydrateImageEvenement($evt) {
    if ($evt && !empty($evt['image_id'])) {
        $evt['imageStr'] = rtrim(APP_PUBLIC_URL, '/') . '/api/image.php?action=get&id=' . (int)$evt['image_id'];
    }
    return $evt;
}

function etatEvenement($date) {
    if (!$date) return 'INCONNU';
    $today = date('Y-m-d');
    if ($date > $today)   return 'A VENIR';
    if ($date === $today) return 'EN COURS';
    return 'TERMINE';
}

function typeEvenement($type) {
    $types = array('WORKSHOP', 'CONFERENCE', 'HACKATHON', 'MEETUP', 'FORMATION');
    return in_array($type, $types, true) ? $type : null;
}

function getEvenementComplet($db, $id) {
    $stmt = $db->prepare('SELECT * FROM evenement WHERE id = ?');
    $stmt->execute(array($id));
    $evt = $stmt->fetch();
    $stmt = null;
    if (!$evt) return null;
    $evt = hydrateImageEvenement($evt);
    $evt['etat'] = etatEvenement($evt['date'] ?? null);
    $agg = getAvisAggregats($db, $id);
    $evt['noteMoyenne'] = $agg['noteMoyenne'];
    $evt['nombreAvis'] = $agg['nombreAvis'];
    return $evt;
}

function getAvisAggregats($db, $evenementId) {
    $stmt = $db->prepare('SELECT COUNT(*) AS nombreAvis, AVG(note) AS noteMoyenne FROM avis_evenements WHERE evenement_id = ?');
    $stmt->execute(array($evenementId));
    $r = $stmt->fetch();
    $stmt = null;
    return array(
        'nombreAvis' => (int)($r['nombreAvis'] ?? 0),
        'noteMoyenne' => ($r && (int)$r['nombreAvis'] > 0) ? round((float)$r['noteMoyenne'], 1) : null,
    );
}

switch ($action) {

    // POST ?action=ajouter — Créer un événement
    case 'ajouter':
        if ($method !== 'POST') jsonResponse(array('error' => 'Méthode non autorisée'), 405);
        requireAuth(['ADMIN', 'ADMINISTRATIF']);
        $titre      = sanitize($body['titre'] ?? '');
        $desc       = sanitize($body['description'] ?? '');
        $date       = sanitize($body['date'] ?? '');
        $heure      = sanitize($body['heure'] ?? '');
        $lieu       = sanitize($body['lieu'] ?? '');
        $type       = typeEvenement(sanitize($body['type'] ?? ''));
        $imageId    = !empty($body['imageId']) ? (int)$body['imageId'] : null;

        $stmt = $db->prepare('INSERT INTO evenement (titre, description, date, heure, lieu, type, image_id) VALUES (?, ?, ?, ?, ?, ?, ?)');
        $stmt->execute(array($titre, $desc, $date ?: null, $heure ?: null, $lieu, $type, $imageId));
        $newId = $db->lastInsertId();
        $stmt = null;

        jsonResponse(getEvenementComplet($db, $newId), 201);
        break;

    // PUT ?action=update — Modifier un événement
    case 'update':
        if ($method !== 'PUT') jsonResponse(array('error' => 'Méthode non autorisée'), 405);
        requireAuth(['ADMIN', 'ADMINISTRATIF']);
        $id         = isset($body['id']) ? (int)$body['id'] : $id;
        $titre      = sanitize($body['titre'] ?? '');
        $desc       = sanitize($body['description'] ?? '');
        $date       = sanitize($body['date'] ?? '');
        $heure      = sanitize($body['heure'] ?? '');
        $lieu       = sanitize($body['lieu'] ?? '');
        $type       = typeEvenement(sanitize($body['type'] ?? ''));
        $imageId    = !empty($body['imageId']) ? (int)$body['imageId'] : null;

        $stmt = $db->prepare('UPDATE evenement SET titre=?, description=?, date=?, heure=?, lieu=?, type=?, image_id=? WHERE id=?');
        $stmt->execute(array($titre, $desc, $date ?: null, $heure ?: null, $lieu, $type, $imageId, $id));
        $stmt = null;
        jsonResponse(getEvenementComplet($db, $id));
        break;

    // DELETE ?action=delete&id=X — Supprimer un événement
    case 'delete':
        if ($method !== 'DELETE') jsonResponse(array('error' => 'Méthode non autorisée'), 405);
        requireAuth(['ADMIN', 'ADMINISTRATIF']);
        if ($id <= 0) jsonResponse(array('error' => 'Identifiant invalide'), 400);
        $stmt = $db->prepare('SELECT image_id FROM evenement WHERE id = ?');
        $stmt->execute(array($id));
        $evt = $stmt->fetch();
        $stmt = null;
        $db->prepare('DELETE FROM avis WHERE evenement_id = ?')->execute(array($id));
        $db->prepare('DELETE FROM avis_evenements WHERE evenement_id = ?')->execute(array($id));
        $db->prepare('DELETE FROM recommandation WHERE evenement_id = ?')->execute(array($id));
        $stmt = $db->prepare('DELETE FROM evenement WHERE id = ?');
        $stmt->execute(array($id));
        $stmt = null;
        if ($evt && !empty($evt['image_id'])) {
            $db->prepare('DELETE FROM image WHERE id_image = ?')->execute(array($evt['image_id']));
        }
        jsonResponse(array('message' => 'Événement supprimé'));
        break;

    // GET ?action=all — Tous les événements
    case 'all':
        $stmt = $db->query('SELECT * FROM evenement ORDER BY date DESC');
        $evts = $stmt->fetchAll();
        $stmt = null;
        foreach ($evts as $k => $evt) {
            $evt['etat'] = etatEvenement($evt['date'] ?? null);
            $agg = getAvisAggregats($db, $evt['id']);
            $evt['noteMoyenne'] = $agg['noteMoyenne'];
            $evt['nombreAvis'] = $agg['nombreAvis'];
            $evts[$k] = hydrateImageEvenement($evt);
        }
        jsonResponse($evts);
        break;

    // GET ?action=get&id=X — Un événement par ID
    case 'get':
        $evt = getEvenementComplet($db, $id);
        if (!$evt) jsonResponse(array('message' => 'Événement introuvable'), 404);
        jsonResponse($evt);
        break;

    default:
        jsonResponse(array('message' => 'Action non reconnue.'), 400);
}

closeDB();