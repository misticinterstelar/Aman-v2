<?php
/*
 * ============================================================================
 * FICHIER : storage/router.php
 * RÔLE    : Routeur PHP natif reliant les URLs propres aux fichiers organisés
 *           dans auth/, citoyen/, admin/, api/ et public/
 * ============================================================================
 */
if (!defined('AMAN_ROOT')) {
    define('AMAN_ROOT', dirname(__DIR__));
}

if (!defined('AMAN_BASE')) {
    $baseDetectee = '';
    if (PHP_SAPI !== 'cli-server' && !empty($_SERVER['DOCUMENT_ROOT'])) {
        $racineProjet = str_replace('\\', '/', realpath(AMAN_ROOT) ?: AMAN_ROOT);
        $racineDoc    = rtrim(str_replace('\\', '/', realpath($_SERVER['DOCUMENT_ROOT']) ?: $_SERVER['DOCUMENT_ROOT']), '/');
        if ($racineDoc !== '' && stripos($racineProjet, $racineDoc) === 0) {
            $sousDossier = substr($racineProjet, strlen($racineDoc));
            if ($sousDossier !== '' && $sousDossier !== '/') {
                $baseDetectee = '/' . trim($sousDossier, '/');
            }
        }
    }
    define('AMAN_BASE', $baseDetectee);
}

$uriBrute = $_SERVER['REQUEST_URI'] ?? '/';
$chemin   = parse_url($uriBrute, PHP_URL_PATH) ?: '/';
if (AMAN_BASE !== '' && stripos($chemin, AMAN_BASE) === 0) {
    $chemin = substr($chemin, strlen(AMAN_BASE));
    if ($chemin === '' || $chemin[0] !== '/') {
        $chemin = '/' . $chemin;
    }
}

// 1. Servir directement les fichiers statiques depuis public/ (CSS, JS, images, polices, icônes, uploads)
$fichierPublic = AMAN_ROOT . '/public' . $chemin;
if ($chemin !== '/' && is_file($fichierPublic) && !str_ends_with(strtolower($chemin), '.php')) {
    if (PHP_SAPI === 'cli-server') {
        return false;
    }
    $ext  = strtolower(pathinfo($fichierPublic, PATHINFO_EXTENSION));
    $mimes = [
        'css'         => 'text/css; charset=utf-8',
        'js'          => 'application/javascript; charset=utf-8',
        'json'        => 'application/json; charset=utf-8',
        'webmanifest' => 'application/manifest+json; charset=utf-8',
        'svg'         => 'image/svg+xml',
        'png'         => 'image/png',
        'jpg'         => 'image/jpeg',
        'jpeg'        => 'image/jpeg',
        'webp'        => 'image/webp',
        'ico'         => 'image/x-icon',
        'woff2'       => 'font/woff2',
        'woff'        => 'font/woff',
    ];
    header('Content-Type: ' . ($mimes[$ext] ?? 'application/octet-stream'));
    readfile($fichierPublic);
    exit;
}

// 2. Permettre aussi l'ouverture directe d'un fichier .php organisé (ex: /citoyen/accueil.php ou /admin/dashboard.php)
$fichierPhpDirect = AMAN_ROOT . $chemin;
if ($chemin !== '/' && str_ends_with(strtolower($chemin), '.php') && is_file($fichierPhpDirect)) {
    require $fichierPhpDirect;
    exit;
}

$chemin = rtrim($chemin, '/') ?: '/';

// ============================================================================
// 3. ROUTES API JSON (api/index.php)
// ============================================================================
if ($chemin === '/api/cities') {
    $_GET['endpoint'] = 'cities';
    require AMAN_ROOT . '/api/index.php';
    exit;
}
if ($chemin === '/api/categories') {
    $_GET['endpoint'] = 'categories';
    require AMAN_ROOT . '/api/index.php';
    exit;
}
if ($chemin === '/api/geocode') {
    $_GET['endpoint'] = 'geocode';
    require AMAN_ROOT . '/api/index.php';
    exit;
}
if ($chemin === '/api/quota') {
    $_GET['endpoint'] = 'quota';
    require AMAN_ROOT . '/api/index.php';
    exit;
}
if ($chemin === '/api/incidents') {
    $_GET['endpoint'] = 'incidents';
    require AMAN_ROOT . '/api/index.php';
    exit;
}
if ($chemin === '/admin/api/carte') {
    $_GET['endpoint'] = 'admin_markers';
    require AMAN_ROOT . '/api/index.php';
    exit;
}
if (preg_match('#^/api/incidents/(\d+)/confirmations$#', $chemin, $m)) {
    $_GET['endpoint']  = 'confirmations';
    $_GET['report_id'] = (int) $m[1];
    require AMAN_ROOT . '/api/index.php';
    exit;
}

// ============================================================================
// 4. ROUTES AUTHENTIFICATION (auth/)
// ============================================================================
if ($chemin === '/connexion' || $chemin === '/login' || $chemin === '/admin/connexion' || $chemin === '/admin/login') {
    require AMAN_ROOT . '/auth/connexion.php';
    exit;
}
if ($chemin === '/inscription' || $chemin === '/register') {
    require AMAN_ROOT . '/auth/inscription.php';
    exit;
}
if ($chemin === '/mot-de-passe-oublie' || $chemin === '/forgot-password') {
    require AMAN_ROOT . '/auth/mot-de-passe-oublie.php';
    exit;
}
if ($chemin === '/deconnexion' || $chemin === '/logout' || $chemin === '/admin/deconnexion') {
    require AMAN_ROOT . '/auth/deconnexion.php';
    exit;
}

// ============================================================================
// 5. ROUTES APPLICATION CITOYENNE (index.php & citoyen/)
// ============================================================================
if ($chemin === '/' || $chemin === '/welcome') {
    require AMAN_ROOT . '/index.php';
    exit;
}
if ($chemin === '/accueil' || $chemin === '/app') {
    require AMAN_ROOT . '/citoyen/accueil.php';
    exit;
}
if ($chemin === '/carte' || $chemin === '/app/map') {
    require AMAN_ROOT . '/citoyen/carte.php';
    exit;
}
if (preg_match('#^(?:/app)?/incidents/(\d+)$#', $chemin, $m)) {
    $_GET['id'] = (int) $m[1];
    require AMAN_ROOT . '/citoyen/incident.php';
    exit;
}
if (preg_match('#^/(?:api/)?incidents/(\d+)/(?:confirmer|confirm)$#', $chemin, $m)) {
    $_GET['id']     = (int) $m[1];
    $_GET['action'] = 'confirm';
    require AMAN_ROOT . '/citoyen/incident.php';
    exit;
}
if (preg_match('#^/(?:api/)?incidents/(\d+)/(?:signaler-probleme|flags)$#', $chemin, $m)) {
    $_GET['id']     = (int) $m[1];
    $_GET['action'] = 'flag';
    require AMAN_ROOT . '/citoyen/incident.php';
    exit;
}

if ($chemin === '/signaler' || $chemin === '/app/report/create' || $chemin === '/signalements') {
    require AMAN_ROOT . '/citoyen/signaler.php';
    exit;
}
if ($chemin === '/report/camera' || $chemin === '/app/report/camera') {
    $_GET['sub'] = 'camera';
    require AMAN_ROOT . '/citoyen/signaler.php';
    exit;
}
if ($chemin === '/report/preview' || $chemin === '/app/report/photo-preview') {
    $_GET['sub'] = 'preview';
    require AMAN_ROOT . '/citoyen/signaler.php';
    exit;
}
if ($chemin === '/report/photos' || $chemin === '/app/report/photos') {
    $_GET['sub'] = 'photos';
    require AMAN_ROOT . '/citoyen/signaler.php';
    exit;
}
if (preg_match('#^/signalements/(\d+)/envoye$#', $chemin, $m)) {
    $_GET['sub'] = 'success';
    $_GET['id']  = (int) $m[1];
    require AMAN_ROOT . '/citoyen/signaler.php';
    exit;
}

if ($chemin === '/mes-signalements' || $chemin === '/app/my-reports') {
    require AMAN_ROOT . '/citoyen/mes-signalements.php';
    exit;
}
if (preg_match('#^/mes-signalements/(\d+)/suivi$#', $chemin, $m) || preg_match('#^/app/my-reports/(\d+)$#', $chemin, $m)) {
    $_GET['id'] = (int) $m[1];
    require AMAN_ROOT . '/citoyen/suivi.php';
    exit;
}

if ($chemin === '/sos' || $chemin === '/app/sos') {
    require AMAN_ROOT . '/citoyen/sos.php';
    exit;
}
if ($chemin === '/meteo' || $chemin === '/app/weather') {
    require AMAN_ROOT . '/citoyen/meteo.php';
    exit;
}
if ($chemin === '/seismes' || $chemin === '/app/earthquakes') {
    require AMAN_ROOT . '/citoyen/seismes.php';
    exit;
}

if ($chemin === '/alertes' || $chemin === '/app/alerts') {
    require AMAN_ROOT . '/citoyen/alertes.php';
    exit;
}
if ($chemin === '/alertes/tout-lire') {
    $_GET['action'] = 'read-all';
    require AMAN_ROOT . '/citoyen/alertes.php';
    exit;
}
if (preg_match('#^/alertes/(\d+)/(lire|basculer)$#', $chemin, $m)) {
    $_GET['id']     = (int) $m[1];
    $_GET['action'] = ($m[2] === 'lire') ? 'read' : 'toggle';
    require AMAN_ROOT . '/citoyen/alertes.php';
    exit;
}

if ($chemin === '/profil' || $chemin === '/app/profile') {
    require AMAN_ROOT . '/citoyen/profil.php';
    exit;
}
if ($chemin === '/parametres' || $chemin === '/app/settings' || str_starts_with($chemin, '/parametres/')) {
    $_GET['view'] = 'settings';
    require AMAN_ROOT . '/citoyen/parametres.php';
    exit;
}
if ($chemin === '/conditions') {
    $_GET['view'] = 'terms';
    require AMAN_ROOT . '/citoyen/parametres.php';
    exit;
}
if ($chemin === '/confidentialite') {
    $_GET['view'] = 'privacy';
    require AMAN_ROOT . '/citoyen/parametres.php';
    exit;
}

// ============================================================================
// 6. ROUTES ADMINISTRATION (admin/ — 1 fichier dédié par rubrique !)
// ============================================================================
if ($chemin === '/admin' || $chemin === '/admin/dashboard') {
    require AMAN_ROOT . '/admin/dashboard.php';
    exit;
}

if ($chemin === '/admin/signalements' || $chemin === '/admin/reports') {
    $_GET['action'] = 'index';
    require AMAN_ROOT . '/admin/signalements.php';
    exit;
}
if ($chemin === '/admin/signalements/ia-nuit') {
    $_GET['action'] = 'ai-night';
    require AMAN_ROOT . '/admin/signalements.php';
    exit;
}
if ($chemin === '/admin/signalements/ia-verifier-nouveaux') {
    $_GET['action'] = 'ai-check';
    require AMAN_ROOT . '/admin/signalements.php';
    exit;
}
if ($chemin === '/admin/signalements/ia-analyser') {
    $_GET['action'] = 'ai-batch';
    require AMAN_ROOT . '/admin/signalements.php';
    exit;
}
if ($chemin === '/admin/signalements/ia-reinitialiser') {
    $_GET['action'] = 'ai-reset';
    require AMAN_ROOT . '/admin/signalements.php';
    exit;
}

if (preg_match('#^/admin/(?:signalements|reports)/(\d+)$#', $chemin, $m)) {
    $_GET['action'] = 'show';
    $_GET['id']     = (int) $m[1];
    require AMAN_ROOT . '/admin/signalement-detail.php';
    exit;
}
if (preg_match('#^/admin/signalements/(\d+)/fiche-officielle$#', $chemin, $m)) {
    $_GET['action'] = 'print';
    $_GET['id']     = (int) $m[1];
    require AMAN_ROOT . '/admin/signalement-detail.php';
    exit;
}
if (preg_match('#^/admin/signalements/(\d+)/(moderer|modifier|ia|classer-signalements)$#', $chemin, $m)) {
    $_GET['id']     = (int) $m[1];
    $mapAct         = ['moderer' => 'moderate', 'modifier' => 'update', 'ia' => 'ai-single', 'classer-signalements' => 'dismiss-flags'];
    $_GET['action'] = $mapAct[$m[2]];
    require AMAN_ROOT . '/admin/signalement-detail.php';
    exit;
}

if ($chemin === '/admin/problemes' || preg_match('#^/admin/problemes/(\d+)/statut$#', $chemin, $m)) {
    if (!empty($m[1])) {
        $_GET['id'] = (int) $m[1];
    }
    require AMAN_ROOT . '/admin/reclamations.php';
    exit;
}

if ($chemin === '/admin/utilisateurs' || $chemin === '/admin/users' || preg_match('#^/admin/(?:utilisateurs|users)/(\d+)(?:/(role|statut|quota|premium))?$#', $chemin, $m)) {
    if (!empty($m[1])) {
        $_GET['id'] = (int) $m[1];
    }
    require AMAN_ROOT . '/admin/utilisateurs.php';
    exit;
}

if ($chemin === '/admin/categories' || preg_match('#^/admin/categories/(\d+)/supprimer$#', $chemin, $m)) {
    if (!empty($m[1])) {
        $_GET['id'] = (int) $m[1];
    }
    require AMAN_ROOT . '/admin/categories.php';
    exit;
}

if ($chemin === '/admin/villes' || $chemin === '/admin/cities' || $chemin === '/admin/villes/couverture' || preg_match('#^/admin/villes/(\d+)/basculer$#', $chemin, $m)) {
    if (!empty($m[1])) {
        $_GET['id'] = (int) $m[1];
    }
    require AMAN_ROOT . '/admin/villes.php';
    exit;
}

if ($chemin === '/admin/statistiques' || $chemin === '/admin/statistics') {
    require AMAN_ROOT . '/admin/statistiques.php';
    exit;
}

if ($chemin === '/admin/carte' || $chemin === '/admin/map') {
    require AMAN_ROOT . '/admin/carte.php';
    exit;
}

if ($chemin === '/admin/alertes' || $chemin === '/admin/alerts' || preg_match('#^/admin/alertes/(\d+)/annuler$#', $chemin, $m)) {
    if (!empty($m[1])) {
        $_GET['id'] = (int) $m[1];
    }
    require AMAN_ROOT . '/admin/alertes.php';
    exit;
}

if ($chemin === '/admin/exports') {
    require AMAN_ROOT . '/admin/exports.php';
    exit;
}
if ($chemin === '/admin/exports/telecharger') {
    $_GET['download'] = '1';
    require AMAN_ROOT . '/admin/exports.php';
    exit;
}

if ($chemin === '/admin/parametres' || $chemin === '/admin/settings' || str_starts_with($chemin, '/admin/parametres/')) {
    require AMAN_ROOT . '/admin/parametres.php';
    exit;
}

if ($chemin === '/admin/journal' || $chemin === '/admin/activity' || $chemin === '/admin/emails') {
    require AMAN_ROOT . '/admin/journal.php';
    exit;
}

// Repli vers l'accueil citoyen
require AMAN_ROOT . '/citoyen/accueil.php';
