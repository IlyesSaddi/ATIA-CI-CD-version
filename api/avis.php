<?php
// ============================================================
// api/avis.php — Gestion des avis (reviews)
// Equivalent Spring Boot: AvisRestController.java
// ============================================================
require_once '../config/db.php';

$callerPayload = verifyToken(getAuthorizationToken());
$showEmail = is_array($callerPayload) && in_array($callerPayload['role'] ?? '', array('ADMIN', 'ADMINISTRATIF'), true);

function avisTableExists(PDO $db, string $table): bool {
    $stmt = $db->prepare("SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?");
    $stmt->execute([$table]);
    return (int)$stmt->fetchColumn() > 0;
}

function avisColumns(PDO $db, string $table): array {
    $stmt = $db->prepare("SELECT COLUMN_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?");
    $stmt->execute([$table]);
    return array_map('strval', $stmt->fetchAll(PDO::FETCH_COLUMN));
}

function avisColumnExists(PDO $db, string $table, string $column): bool {
    return in_array($column, avisColumns($db, $table), true);
}

function avisEventTable(PDO $db): string {
    if (avisTableExists($db, 'evenements')) return 'evenements';
    if (avisTableExists($db, 'evenement')) return 'evenement';
    return '';
}

function avisEventDateColumn(PDO $db, string $table): string {
    foreach (['date', 'date_evenement', 'date_debut', 'starts_at', 'datetime'] as $column) {
        if (avisColumnExists($db, $table, $column)) return $column;
    }
    return '';
}

function avisJunctionInfo(PDO $db): ?array {
    if (!avisTableExists($db, 'avis_evenements')) return null;
    $cols = avisColumns($db, 'avis_evenements');
    $avisCol = in_array('avis_id', $cols, true) ? 'avis_id' : (in_array('id_avis', $cols, true) ? 'id_avis' : null);
    $eventCol = in_array('evenement_id', $cols, true) ? 'evenement_id' : (in_array('id_evenement', $cols, true) ? 'id_evenement' : null);
    if ($avisCol === null || $eventCol === null) return null;
    return ['table' => 'avis_evenements', 'avis_col' => $avisCol, 'event_col' => $eventCol];
}

function avisUsesJunction(PDO $db): ?array {
    $junction = avisJunctionInfo($db);
    if ($junction === null) return null;
    if (avisColumnExists($db, 'avis', 'evenement_id')) return null;
    return $junction;
}

function ensureAvisSchema(PDO $db): void {
    $columns = avisColumns($db, 'avis');
    if (empty($columns)) {
        $junction = avisJunctionInfo($db);
        if ($junction !== null) {
            $db->exec("CREATE TABLE IF NOT EXISTS avis (
                id INT AUTO_INCREMENT PRIMARY KEY,
                contenu TEXT NOT NULL,
                date_avis DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                membre_id INT NOT NULL,
                note TINYINT UNSIGNED NOT NULL DEFAULT 0,
                statut ENUM('PUBLISHED','HIDDEN') NOT NULL DEFAULT 'PUBLISHED'
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        } else {
            $db->exec("CREATE TABLE IF NOT EXISTS avis (
                id INT AUTO_INCREMENT PRIMARY KEY,
                contenu TEXT NOT NULL,
                date_avis DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                membre_id INT NOT NULL,
                evenement_id INT NOT NULL,
                note TINYINT UNSIGNED NOT NULL DEFAULT 0,
                statut ENUM('PUBLISHED','HIDDEN') NOT NULL DEFAULT 'PUBLISHED'
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        }
        $columns = avisColumns($db, 'avis');
    }

    if (!in_array('note', $columns, true)) {
        $db->exec("ALTER TABLE avis ADD COLUMN note TINYINT UNSIGNED NOT NULL DEFAULT 0");
        $columns[] = 'note';
    }

    if (avisTableExists($db, 'avis_evenements') && avisJunctionInfo($db) === null) {
        $junctionCols = avisColumns($db, 'avis_evenements');
        if (!in_array('avis_id', $junctionCols, true)) $db->exec("ALTER TABLE avis_evenements ADD COLUMN avis_id INT NULL");
        if (!in_array('evenement_id', $junctionCols, true)) $db->exec("ALTER TABLE avis_evenements ADD COLUMN evenement_id INT NULL");
    }

    if (!in_array('evenement_id', $columns, true) && avisJunctionInfo($db) === null) {
        $db->exec("ALTER TABLE avis ADD COLUMN evenement_id INT NULL");
    }

    if (!in_array('statut', $columns, true)) {
        $db->exec("ALTER TABLE avis ADD COLUMN statut ENUM('PUBLISHED','HIDDEN') NOT NULL DEFAULT 'PUBLISHED'");
        $columns[] = 'statut';
    }
}

function avisSelect(PDO $db, string $where = '', array $params = array()): array {
    $eventTable = avisEventTable($db);
    $junction = avisUsesJunction($db);
    $select = 'SELECT a.*, m.nom, m.prenom, m.email';
    $join = ' LEFT JOIN membre m ON a.membre_id = m.id';
    if ($eventTable !== '') {
        $dateColumn = avisEventDateColumn($db, $eventTable);
        $eventFields = 'e.titre AS evenement_titre';
        if ($dateColumn !== '') $eventFields .= ', e.' . $dateColumn . ' AS evenement_date';
        if ($junction !== null) {
            $join .= ' LEFT JOIN avis_evenements ae ON ae.' . $junction['avis_col'] . ' = a.id';
            $join .= ' LEFT JOIN ' . $eventTable . ' e ON e.id = ae.' . $junction['event_col'];
            $select .= ', ae.' . $junction['event_col'] . ' AS evenement_id, ' . $eventFields;
        } else {
            $join .= ' LEFT JOIN ' . $eventTable . ' e ON e.id = a.evenement_id';
            $select .= ', ' . $eventFields;
            if (avisColumnExists($db, $eventTable, 'image_id')) {
                $select .= ', e.image_id AS evenement_image_id';
            }
        }
    }
    $sql = $select . ' FROM avis a' . $join;
    if ($where !== '') $sql .= ' ' . $where;
    return array($sql, $params);
}

function avisEventLinkColumn(PDO $db): string {
    $junction = avisUsesJunction($db);
    if ($junction !== null) return 'ae.' . $junction['event_col'];
    return 'a.evenement_id';
}

function hydrateAvis($a, $db = null) {
    global $showEmail;
    if (!$a) return $a;
    $a['membre'] = array(
        'id'     => $a['membre_id'] ?? null,
        'nom'    => $a['nom'] ?? '',
        'prenom' => $a['prenom'] ?? '',
        'email'  => $showEmail ? ($a['email'] ?? null) : null,
    );
    $a['evenement'] = array(
        'id'    => $a['evenement_id'] ?? null,
        'titre' => $a['evenement_titre'] ?? null,
        'date'  => $a['evenement_date'] ?? null,
    );
    if ($db && !empty($a['evenement_image_id'])) {
        $stmt = $db->prepare('SELECT image AS img_data, type AS img_type FROM image WHERE id_image = ?');
        $stmt->execute(array($a['evenement_image_id']));
        $img = $stmt->fetch();
        $stmt = null;
        if ($img && $img['img_data'] !== null) {
            $a['evenement']['imageStr'] = 'data:' . ($img['img_type'] ?? 'image/png') . ';base64,' . base64_encode($img['img_data']);
        }
    }
    $a['commentaire'] = $a['contenu'] ?? '';
    $a['statut'] = $a['statut'] ?? 'PUBLISHED';
    $a['authorId'] = $a['membre_id'] ?? null;
    $a['eventId'] = $a['evenement_id'] ?? null;
    $a['eventTitle'] = $a['evenement_titre'] ?? null;
    $a['authorName'] = trim(($a['prenom'] ?? '') . ' ' . ($a['nom'] ?? ''));
    if ($a['authorName'] === '' && $a['authorId'] !== null) {
        $a['authorName'] = 'Membre ' . $a['authorId'];
    }
    unset($a['nom'], $a['prenom'], $a['email'], $a['evenement_image_id']);
    return $a;
}

function avisIsAdmin(array $auth): bool {
    return in_array($auth['role'] ?? null, ['ADMIN', 'ADMINISTRATIF'], true);
}

function avisRequireMemberOrAdmin(): array {
    $auth = requireAuth(['MEMBRE', 'ADMIN', 'ADMINISTRATIF']);
    if (($auth['role'] ?? null) === 'MEMBRE') {
        $memberId = (int)($auth['id'] ?? $auth['membreId'] ?? $auth['membre_id'] ?? 0);
        if ($memberId > 0) {
            $stmt = getDB()->prepare('SELECT statut_membre FROM membre WHERE id = ? LIMIT 1');
            $stmt->execute([$memberId]);
            $membre = $stmt->fetch();
            if ($membre && $membre['statut_membre'] !== 'ACTIF') {
                jsonResponse(['message' => 'Compte membre non actif.', 'code' => 'forbidden_role'], 403);
            }
        }
        $status = $auth['statutMembre'] ?? $auth['statusMembre'] ?? $auth['statut_membre'] ?? null;
        if ($status !== null && $status !== 'ACTIF') {
            jsonResponse(['message' => 'Compte membre non actif.', 'code' => 'forbidden_role'], 403);
        }
    }
    return $auth;
}

function fetchAvisRows(PDO $db, string $sql, array $params = array()): array {
    try {
        $stmt = $db->prepare($sql);
        $stmt->execute($params);
        return array_map(function($row) use ($db) { return hydrateAvis($row, $db); }, $stmt->fetchAll());
    } catch (Throwable $e) {
        error_log('ATIA avis GET: ' . $e->getMessage());
        return array();
    }
}

function updateAvisStatut(PDO $db, int $id, string $statut): ?array {
    $stmt = $db->prepare('UPDATE avis SET statut = ? WHERE id = ?');
    $stmt->execute(array($statut, $id));
    if ($stmt->rowCount() === 0) {
        $check = $db->prepare('SELECT id FROM avis WHERE id = ?');
        $check->execute(array($id));
        if (!$check->fetch()) return null;
    }
    list($selectSql, $selectParams) = avisSelect($db, 'WHERE a.id = ?', array($id));
    $stmt = $db->prepare($selectSql);
    $stmt->execute($selectParams);
    $avis = $stmt->fetch();
    return $avis ? hydrateAvis($avis, $db) : null;
}

$action = isset($_GET['action']) ? sanitize($_GET['action']) : '';
$id     = isset($_GET['id'])          ? (int)$_GET['id']              : 0;
$membreId    = isset($_GET['membreId'])    ? (int)$_GET['membreId']    : (isset($_GET['membre_id']) ? (int)$_GET['membre_id'] : $id);
$evenementId = isset($_GET['evenementId']) ? (int)$_GET['evenementId'] : (isset($_GET['evenement_id']) ? (int)$_GET['evenement_id'] : $id);
$body   = getRequestBody();
$db     = getDB();
try { ensureAvisSchema($db); } catch (Throwable $e) { error_log('ATIA avis schema: ' . $e->getMessage()); }
$method = $_SERVER['REQUEST_METHOD'];

if ($action === '') {
    if ($method === 'POST') {
        $action = 'ajouter';
    } elseif (isset($_GET['evenement_id']) || isset($_GET['evenementId'])) {
        $action = 'by-evenement';
    } elseif ($method === 'GET') {
        $action = 'published';
    } else {
        $action = 'all';
    }
}

try {
    switch ($action) {

        // POST ?action=ajouter — Ajouter un avis
        case 'ajouter':
            if ($method !== 'POST') jsonResponse(array('error' => 'Méthode non autorisée'), 405);
            $auth = avisRequireMemberOrAdmin();
            $contenu     = sanitize($body['commentaire'] ?? $body['contenu'] ?? '');
            $tokenMemberId = (int)($auth['id'] ?? $auth['membreId'] ?? $auth['sub'] ?? 0);
            $membreId    = (int)($body['membre_id'] ?? $body['membreId'] ?? $tokenMemberId);
            $evenementId = (int)($body['evenement_id'] ?? $body['evenementId'] ?? 0);
            $note        = max(0, min(5, (int)($body['note'] ?? 0)));
            if (($auth['role'] ?? null) !== 'ADMIN' && ($auth['role'] ?? null) !== 'ADMINISTRATIF' && $tokenMemberId !== $membreId) {
                jsonResponse(array('message' => 'Accès interdit : rôle non autorisé.', 'code' => 'forbidden_role'), 403);
            }
            if ($membreId <= 0) jsonResponse(array('message' => 'Membre introuvable dans le token.'), 401);
            if ($evenementId <= 0) jsonResponse(array('message' => 'Événement invalide.'), 400);

            try {
                $junction = avisUsesJunction($db);
                if ($junction !== null) {
                    $stmt = $db->prepare('INSERT INTO avis (contenu, date_avis, membre_id, note, statut) VALUES (?, NOW(), ?, ?, \'PUBLISHED\')');
                    $stmt->execute(array($contenu, $membreId, $note));
                    $newId = (int)$db->lastInsertId();
                    $stmt = $db->prepare('INSERT INTO avis_evenements (' . $junction['avis_col'] . ', ' . $junction['event_col'] . ') VALUES (?, ?)');
                    $stmt->execute(array($newId, $evenementId));
                } else {
                    $stmt = $db->prepare('INSERT INTO avis (contenu, date_avis, membre_id, evenement_id, note, statut) VALUES (?, NOW(), ?, ?, ?, \'PUBLISHED\')');
                    $stmt->execute(array($contenu, $membreId, $evenementId, $note));
                    $newId = (int)$db->lastInsertId();
                }
                $stmt = null;

                list($selectSql, $selectParams) = avisSelect($db, 'WHERE a.id = ?', array($newId));
                $stmt = $db->prepare($selectSql);
                $stmt->execute($selectParams);
                $avis = $stmt->fetch();
                $stmt = null;
                if (!$avis) jsonResponse(array('message' => 'Avis créé mais non trouvé.'), 500);
                jsonResponse(hydrateAvis($avis, $db), 200);
            } catch (Throwable $e) {
                error_log('ATIA avis POST: ' . $e->getMessage());
                jsonResponse(array('message' => $e->getMessage()), 500);
            }
            break;

        // PUT ?action=modifier&id=X — Modifier un avis
        case 'modifier':
            if ($method !== 'PUT') jsonResponse(array('error' => 'Méthode non autorisée'), 405);
            $auth = avisRequireMemberOrAdmin();
            $stmt = $db->prepare('SELECT membre_id FROM avis WHERE id = ?');
            $stmt->execute(array($id));
            $avis = $stmt->fetch();
            $stmt = null;
            if (!$avis) jsonResponse(array('message' => 'Avis introuvable'), 404);
            if (($auth['role'] ?? null) !== 'ADMIN' && ($auth['role'] ?? null) !== 'ADMINISTRATIF' && ((int)($auth['id'] ?? 0) !== (int)($avis['membre_id'] ?? 0))) {
                jsonResponse(array('message' => 'Accès interdit : rôle non autorisé.', 'code' => 'forbidden_role'), 403);
            }
            $contenu = sanitize($body['contenu'] ?? '');
            $noteProvided = array_key_exists('note', $body);
            $note = max(0, min(5, (int)($body['note'] ?? 0)));
            if ($noteProvided) {
                $stmt = $db->prepare('UPDATE avis SET contenu = ?, note = ? WHERE id = ?');
                $stmt->execute(array($contenu, $note, $id));
            } else {
                $stmt = $db->prepare('UPDATE avis SET contenu = ? WHERE id = ?');
                $stmt->execute(array($contenu, $id));
            }
            $stmt = null;
            list($selectSql, $selectParams) = avisSelect($db, 'WHERE a.id = ?', array($id));
            $stmt = $db->prepare($selectSql);
            $stmt->execute($selectParams);
            jsonResponse(hydrateAvis($stmt->fetch(), $db));
            break;

        // GET ?action=published (default) — avis publiés pour un membre actif ou un admin
        case 'published':
            $auth = avisRequireMemberOrAdmin();
            $isAdmin = avisIsAdmin($auth);
            $mine = isset($_GET['mine']) && $_GET['mine'] === '1';
            $membreId = null;
            if ($mine && !$isAdmin) {
                $membreId = (int)($auth['id'] ?? $auth['membreId'] ?? $auth['membre_id'] ?? $auth['sub'] ?? 0);
                if ($membreId <= 0) {
                    jsonResponse(array('message' => 'Membre introuvable dans le token.', 'code' => 'forbidden_role'), 403);
                }
            }
            $where = "WHERE a.statut = 'PUBLISHED'";
            $params = [];
            if ($membreId !== null) {
                $where .= ' AND a.membre_id = ?';
                $params[] = $membreId;
            }
            $eventFilter = isset($_GET['event_id']) ? (int)$_GET['event_id'] : (isset($_GET['eventId']) ? (int)$_GET['eventId'] : 0);
            if ($eventFilter > 0) {
                $where .= ' AND ' . avisEventLinkColumn($db) . ' = ?';
                $params[] = $eventFilter;
            }
            list($selectSql, $selectParams) = avisSelect($db, $where, $params);
            jsonResponse(fetchAvisRows($db, $selectSql, $selectParams));
            break;

        // GET ?action=all — Tous les avis (admin uniquement)
        case 'all':
            $auth = requireAuth(['ADMIN', 'ADMINISTRATIF']);
            list($selectSql, $selectParams) = avisSelect($db);
            jsonResponse(fetchAvisRows($db, $selectSql, $selectParams));
            break;

        // GET ?action=by-membre&membreId=X — Avis d'un membre (publiés pour un membre, tous pour un admin)
        case 'by-membre':
            $auth = avisRequireMemberOrAdmin();
            if (($auth['role'] ?? null) !== 'ADMIN' && ($auth['role'] ?? null) !== 'ADMINISTRATIF' && ((int)($auth['id'] ?? 0) !== (int)$membreId)) {
                jsonResponse(array('message' => 'Accès interdit : rôle non autorisé.', 'code' => 'forbidden_role'), 403);
            }
            $isAdmin = in_array($auth['role'] ?? null, ['ADMIN', 'ADMINISTRATIF'], true);
            $where = 'WHERE a.membre_id = ?';
            if (!$isAdmin) $where .= " AND a.statut = 'PUBLISHED'";
            list($selectSql, $selectParams) = avisSelect($db, $where, array($membreId));
            jsonResponse(fetchAvisRows($db, $selectSql, $selectParams));
            break;

        // GET ?action=by-evenement&evenementId=X — Avis publiés d'un événement
        case 'by-evenement':
            if ($evenementId <= 0) {
                jsonResponse(array('error' => 'missing_event_id', 'message' => 'Paramètre evenementId requis.', 'code' => 'missing_event_id'), 400);
            }
            list($selectSql, $selectParams) = avisSelect($db, 'WHERE ' . avisEventLinkColumn($db) . ' = ? AND a.statut = \'PUBLISHED\'', array($evenementId));
            jsonResponse(fetchAvisRows($db, $selectSql, $selectParams));
            break;

        // PUT ?action=masquer&id=X — Masquer un avis (admin)
        case 'masquer':
            if ($method !== 'PUT') jsonResponse(array('error' => 'Méthode non autorisée'), 405);
            $auth = requireAuth(['ADMIN', 'ADMINISTRATIF']);
            $updated = updateAvisStatut($db, $id, 'HIDDEN');
            if ($updated === null) jsonResponse(array('message' => 'Avis introuvable'), 404);
            jsonResponse($updated);
            break;

        // PUT ?action=publier&id=X — Réafficher un avis masqué (admin)
        case 'publier':
            if ($method !== 'PUT') jsonResponse(array('error' => 'Méthode non autorisée'), 405);
            $auth = requireAuth(['ADMIN', 'ADMINISTRATIF']);
            $updated = updateAvisStatut($db, $id, 'PUBLISHED');
            if ($updated === null) jsonResponse(array('message' => 'Avis introuvable'), 404);
            jsonResponse($updated);
            break;

        // DELETE ?action=supprimer&id=X — Supprimer un avis
        case 'supprimer':
            if ($method !== 'DELETE') jsonResponse(array('error' => 'Méthode non autorisée'), 405);
            $auth = avisRequireMemberOrAdmin();
            $stmt = $db->prepare('SELECT membre_id FROM avis WHERE id = ?');
            $stmt->execute(array($id));
            $avis = $stmt->fetch();
            $stmt = null;
            if (!$avis) jsonResponse(array('message' => 'Avis introuvable'), 404);
            if (($auth['role'] ?? null) !== 'ADMIN' && ($auth['role'] ?? null) !== 'ADMINISTRATIF' && ((int)($auth['id'] ?? 0) !== (int)($avis['membre_id'] ?? 0))) {
                jsonResponse(array('message' => 'Accès interdit : rôle non autorisé.', 'code' => 'forbidden_role'), 403);
            }
            $stmt = $db->prepare('DELETE FROM avis WHERE id = ?');
            $stmt->execute(array($id));
            $stmt = null;
            jsonResponse(array('message' => 'Avis supprimé'));
            break;

        // GET ?action=top — Top avis publiés (par longueur de contenu comme proxy de qualité)
        case 'top':
            list($selectSql, $selectParams) = avisSelect($db);
            $stmt = $db->prepare($selectSql . " WHERE a.statut = 'PUBLISHED' ORDER BY LENGTH(a.contenu) DESC LIMIT 5");
            $stmt->execute($selectParams);
            jsonResponse(array_map(function($row) use ($db) { return hydrateAvis($row, $db); }, $stmt->fetchAll()));
            break;

        default:
            jsonResponse(array('error' => 'unknown_action', 'message' => 'Action non reconnue.', 'code' => 'unknown_action'), 400);
    }
} catch (Throwable $e) {
    error_log('ATIA avis ' . $action . ': ' . $e->getMessage());
    jsonResponse(array('message' => $e->getMessage()), 500);
}

closeDB();