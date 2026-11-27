<?php
/*
 * ============================================================================
 * FICHIER : api/index.php
 * RÔLE    : Points d'entrée JSON pour les cartes Leaflet, la recherche de villes,
 *           le quota photo et la modale des confirmations GPS
 * ============================================================================
 */
require_once dirname(__DIR__) . '/config/database.php';

header('Content-Type: application/json; charset=utf-8');

$endpoint    = $_GET['endpoint'] ?? 'incidents';
$utilisateur = obtenirUtilisateurConnecte($pdo);
$estStaff    = $utilisateur && in_array($utilisateur['role'], ['admin', 'moderator'], true);

if ($endpoint === 'cities') {
    $villes = $pdo->query("SELECT id, name, slug, region, latitude, longitude, default_zoom FROM cities WHERE is_active = 1 ORDER BY name ASC")->fetchAll();
    echo json_encode(['ok' => true, 'data' => $villes]);
    exit;
}

if ($endpoint === 'categories') {
    $cats = $pdo->query("SELECT id, name, slug, `group`, icon, color, is_sensitive, description FROM categories WHERE is_active = 1 ORDER BY sort_order ASC")->fetchAll();
    echo json_encode(['ok' => true, 'data' => $cats]);
    exit;
}

if ($endpoint === 'geocode') {
    $q = trim((string) ($_GET['q'] ?? ''));
    if ($q === '') {
        echo json_encode(['data' => []]);
        exit;
    }
    $st = $pdo->prepare("SELECT id, name, region, latitude, longitude, default_zoom FROM cities WHERE is_active = 1 AND name LIKE ? LIMIT 8");
    $st->execute(['%' . $q . '%']);
    $res = [];
    foreach ($st->fetchAll() as $c) {
        $res[] = [
            'label' => $c['name'] . ($c['region'] ? ' (' . $c['region'] . ')' : ''),
            'lat'   => (float) $c['latitude'],
            'lng'   => (float) $c['longitude'],
            'zoom'  => (int) $c['default_zoom'],
        ];
    }
    echo json_encode(['data' => $res]);
    exit;
}

if ($endpoint === 'quota') {
    $limite  = 5;
    $fenetre = (int) obtenirParametre($pdo, 'photo_quota_window_hours', '48');
    if ($utilisateur) {
        $limite = !empty($utilisateur['photo_quota_limit'])
            ? (int) $utilisateur['photo_quota_limit']
            : ($utilisateur['is_premium'] ? (int) obtenirParametre($pdo, 'photo_quota_premium', '20') : (int) obtenirParametre($pdo, 'photo_quota_free', '5'));
    }
    echo json_encode([
        'limit'        => $limite,
        'used'         => 0,
        'remaining'    => $limite,
        'window_hours' => $fenetre,
        'premium'      => $utilisateur ? (bool) $utilisateur['is_premium'] : false,
    ]);
    exit;
}

if ($endpoint === 'confirmations') {
    $repId = (int) ($_GET['report_id'] ?? 0);
    $stR   = $pdo->prepare("SELECT r.*, ci.name AS city_name FROM incident_reports r JOIN cities ci ON ci.id = r.city_id WHERE r.id = ?");
    $stR->execute([$repId]);
    $rep = $stR->fetch();
    if (!$rep) {
        http_response_code(404);
        echo json_encode(['ok' => false]);
        exit;
    }

    $stC = $pdo->prepare("
        SELECT ic.*, u.name AS user_name, u.email AS user_email, u.phone AS user_phone
        FROM incident_confirmations ic
        LEFT JOIN users u ON u.id = ic.user_id
        WHERE ic.incident_report_id = ?
        ORDER BY ic.id DESC
    ");
    $stC->execute([$repId]);
    $liste = [];
    foreach ($stC->fetchAll() as $c) {
        $parts     = preg_split('/\s+/', trim((string) ($c['user_name'] ?? ''))) ?: ['Citoyen'];
        $nomMasque = $parts[0] . (isset($parts[1]) ? ' ' . mb_strtoupper(mb_substr($parts[1], 0, 1)) . '.' : '');
        $liste[]   = [
            'name'         => $estStaff ? ($c['user_name'] ?: 'Citoyen vérifié') : $nomMasque,
            'email'        => $estStaff ? ($c['user_email'] ?: 'citoyen@aman.ma') : 'Protégé (Loi 09-08)',
            'phone'        => $estStaff ? ($c['user_phone'] ?: '06 61 45 92 18') : 'Masqué au public',
            'distance_m'   => (int) $c['distance_meters'],
            'confirmed_at' => dateFr($c['created_at']),
            'user_url'     => ($estStaff && !empty($c['user_id'])) ? (defined('AMAN_BASE') ? AMAN_BASE : '') . '/admin/utilisateurs/' . (int) $c['user_id'] : null,
        ];
    }

    echo json_encode([
        'ok' => true,
        'report' => [
            'id'                  => (int) $rep['id'],
            'reference'           => $rep['reference'],
            'title'               => $rep['title'],
            'city'                => $rep['city_name'],
            'confirmations_count' => max(1, (int) $rep['confirmations_count']),
        ],
        'confirmations' => $liste,
    ]);
    exit;
}

// Endpoint par défaut : Marqueurs de carte (/api/incidents ou /admin/api/carte)
$modeAdmin = ($endpoint === 'admin_markers');
if ($modeAdmin && !$estStaff) {
    http_response_code(401);
    echo json_encode(['ok' => false, 'error' => 'Authentification administrateur requise.']);
    exit;
}
$sql = "
    SELECT r.*, c.name AS category_name, c.`group` AS category_group, c.icon AS category_icon,
           ci.name AS city_name,
           (SELECT m.thumb_path FROM incident_media m WHERE m.incident_report_id = r.id LIMIT 1) AS thumb_path
    FROM incident_reports r
    JOIN categories c ON c.id = r.category_id
    JOIN cities ci ON ci.id = r.city_id
    WHERE 1=1
";
$params = [];

if ($modeAdmin) {
    if (!empty($_GET['status'])) {
        $sql .= " AND r.status = ?";
        $params[] = $_GET['status'];
    } else {
        $sql .= " AND r.status != 'rejected'";
    }
} else {
    $sql .= " AND r.status IN ('verified', 'in_progress', 'resolved')";
}

if (!empty($_GET['group'])) {
    $sql .= " AND c.`group` = ?";
    $params[] = $_GET['group'];
}
if (!empty($_GET['category_id'])) {
    $sql .= " AND r.category_id = ?";
    $params[] = (int) $_GET['category_id'];
}
if (!empty($_GET['city_id'])) {
    $sql .= " AND r.city_id = ?";
    $params[] = (int) $_GET['city_id'];
}
if (!empty($_GET['from'])) {
    $sql .= " AND r.created_at >= ?";
    $params[] = $_GET['from'] . ' 00:00:00';
}
if (!empty($_GET['to'])) {
    $sql .= " AND r.created_at <= ?";
    $params[] = $_GET['to'] . ' 23:59:59';
}
if (!empty($_GET['bbox'])) {
    $parts = array_map('floatval', explode(',', (string) $_GET['bbox']));
    if (count($parts) === 4) {
        [$west, $south, $east, $north] = $parts;
        $sql .= " AND r.latitude BETWEEN ? AND ? AND r.longitude BETWEEN ? AND ?";
        $params[] = min($south, $north);
        $params[] = max($south, $north);
        $params[] = min($west, $east);
        $params[] = max($west, $east);
    }
}

$sql .= " ORDER BY r.id DESC LIMIT 300";
$stM = $pdo->prepare($sql);
$stM->execute($params);
$lignes = $stM->fetchAll();

$marqueurs = [];
$hasRadius = isset($_GET['lat'], $_GET['lng'], $_GET['radius']) && ((float) $_GET['radius'] > 0);
foreach ($lignes as $r) {
    if ($hasRadius) {
        $dKm = round(calculerDistanceKm((float) $_GET['lat'], (float) $_GET['lng'], (float) $r['latitude'], (float) $r['longitude']), 2);
        if ($dKm > (float) $_GET['radius']) {
            continue;
        }
        $r['distance_km'] = $dKm;
    }
    $marqueurs[] = formaterMarqueur($r, $modeAdmin);
}

echo json_encode([
    'ok'    => true,
    'count' => count($marqueurs),
    'data'  => $marqueurs,
]);
