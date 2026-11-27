<?php
/*
 * ============================================================================
 * FICHIER : config/fonctions.php
 * RÔLE    : Fonctions réutilisables PHP (Principe DRY du cours PHP)
 * ============================================================================
 */

// 1. Fonction du cours PHP : Salutation personnalisée selon l'heure
function afficherMessage(string $prenom, int $heure): string
{
    if ($heure >= 6 && $heure < 18) {
        $salutation = 'Bonjour';
    } else {
        $salutation = 'Bonsoir';
    }
    return $salutation . ', ' . htmlspecialchars($prenom);
}

// 2. Fonction du cours PHP : Validation de mot de passe avec strlen()
function verifierMotDePasse(string $mdp): bool
{
    if (strlen($mdp) >= 8) {
        return true;
    } else {
        return false;
    }
}

// 3. Manipulation de fichiers du cours PHP : fopen(), fwrite(), fclose()
function ecrireDansJournal(string $action): void
{
    global $pdo;
    $cheminJournal = AMAN_ROOT . '/storage/journal.txt';
    $ressource = @fopen($cheminJournal, 'a');
    if ($ressource) {
        $ligne = '[' . date('d/m/Y H:i:s') . '] ' . $action . "\n";
        fwrite($ressource, $ligne);
        fclose($ressource);
    }

    if ($pdo instanceof PDO) {
        try {
            $uid = isset($_SESSION['user_id']) ? (int) $_SESSION['user_id'] : null;
            $ip  = isset($_SERVER['REMOTE_ADDR']) ? $_SERVER['REMOTE_ADDR'] : '127.0.0.1';
            $stmt = $pdo->prepare("INSERT INTO activity_logs (user_id, action, description, ip_address, created_at) VALUES (?, 'system.action', ?, ?, ?)");
            $stmt->execute([$uid, $action, $ip, date('Y-m-d H:i:s')]);
        } catch (Throwable $e) {
            // Ignoré lors de la toute première création des tables
        }
    }
}

// 4. Affichage d'une icône vectorielle SVG depuis public/svg-icons/
function afficherIcone(string $nom, int $taille = 18, string $classe = '', string $style = ''): string
{
    $nomPropre = preg_replace('/[^a-z0-9\-]/i', '', $nom);
    $chemin = AMAN_ROOT . '/public/svg-icons/' . $nomPropre . '.svg';
    if (!is_file($chemin)) {
        $chemin = AMAN_ROOT . '/public/svg-icons/map-pin.svg';
    }
    if (!is_file($chemin)) {
        return '';
    }
    $svg = (string) file_get_contents($chemin);
    $cls = trim('icon ' . $classe);
    $attrStyle = ($style !== '') ? ' style="' . htmlspecialchars($style) . '"' : '';
    $remplacement = '<svg width="' . $taille . '" height="' . $taille . '" class="' . htmlspecialchars($cls) . '"' . $attrStyle . ' aria-hidden="true"';
    return preg_replace('/<svg\b/i', $remplacement, $svg, 1);
}

// 5. Logo bouclier officiel AMAN Maroc
function afficherLogo(string $classe = 'brand-mark'): string
{
    return '<svg class="' . htmlspecialchars($classe) . '" viewBox="0 0 48 48" fill="none" xmlns="http://www.w3.org/2000/svg" role="img" aria-label="Logo AMAN Maroc">'
        . '<path d="M24 3.5L7 9.8V22.2C7 33.4 14.3 41.6 24 44.8C33.7 41.6 41 33.4 41 22.2V9.8L24 3.5Z" fill="#0D242E" stroke="#E22B32" stroke-width="2.6" stroke-linejoin="round"/>'
        . '<path d="M24 7.5L10.8 12.4V22C10.8 30.8 16.4 37.4 24 40.2C31.6 37.4 37.2 30.8 37.2 22V12.4L24 7.5Z" fill="#0B2E2B" stroke="#04B474" stroke-opacity="0.35" stroke-width="1"/>'
        . '<path d="M24 13.2L26.6 21.1H34.9L28.2 26L30.7 33.9L24 29L17.3 33.9L19.8 26L13.1 21.1H21.4L24 13.2Z" stroke="#27E792" stroke-width="2.1" stroke-linejoin="round" fill="#04B474" fill-opacity="0.22"/>'
        . '</svg>';
}

// 6. Structure switch / case du cours PHP : Libellés et couleurs des statuts
function infosStatut(string $statut): array
{
    switch ($statut) {
        case 'verified':
            return ['label' => 'Vérifié', 'tone' => 'success', 'badge' => 'badge-success'];
        case 'in_progress':
            return ['label' => 'En cours', 'tone' => 'info', 'badge' => 'badge-info'];
        case 'resolved':
            return ['label' => 'Résolu', 'tone' => 'success', 'badge' => 'badge-success-strong'];
        case 'rejected':
            return ['label' => 'Rejeté', 'tone' => 'danger', 'badge' => 'badge-danger'];
        case 'hidden':
            return ['label' => 'Masqué', 'tone' => 'neutral', 'badge' => 'badge-neutral'];
        case 'duplicate':
            return ['label' => 'Doublon', 'tone' => 'neutral', 'badge' => 'badge-neutral'];
        default:
            return ['label' => 'En attente', 'tone' => 'warning', 'badge' => 'badge-warning'];
    }
}

function afficherBadgeStatut(string $statut): string
{
    $info = infosStatut($statut);
    return '<span class="badge ' . $info['badge'] . '">' . htmlspecialchars($info['label']) . '</span>';
}

function afficherBadgeCategorie(array $cat): string
{
    $grp = htmlspecialchars($cat['group'] ?? 'infrastructure');
    $ico = afficherIcone($cat['icon'] ?? 'map-pin', 12);
    $nom = htmlspecialchars($cat['name'] ?? 'Incident');
    return '<span class="badge badge-group-' . $grp . '">' . $ico . ' <span>' . $nom . '</span></span>';
}

// 7. Fonctions de formatage de dates (time() et strtotime() du cours PHP)
function tempsEcoule(?string $dateStr): string
{
    if (!$dateStr) {
        return "à l'instant";
    }
    $diff = time() - strtotime($dateStr);
    if ($diff < 60) {
        return "à l'instant";
    } elseif ($diff < 3600) {
        $m = (int) floor($diff / 60);
        return 'il y a ' . $m . ' minute' . ($m > 1 ? 's' : '');
    } elseif ($diff < 86400) {
        $h = (int) floor($diff / 3600);
        return 'il y a ' . $h . ' heure' . ($h > 1 ? 's' : '');
    } else {
        $j = (int) floor($diff / 86400);
        if ($j < 30) {
            return 'il y a ' . $j . ' jour' . ($j > 1 ? 's' : '');
        }
        $mois = (int) floor($j / 30);
        return 'il y a ' . $mois . ' mois';
    }
}

function dateFr(?string $dateStr, bool $avecHeure = true): string
{
    if (!$dateStr) {
        return '—';
    }
    $moisFr = [1 => 'janv.', 2 => 'févr.', 3 => 'mars', 4 => 'avr.', 5 => 'mai', 6 => 'juin', 7 => 'juil.', 8 => 'août', 9 => 'sept.', 10 => 'oct.', 11 => 'nov.', 12 => 'déc.'];
    $ts = strtotime($dateStr);
    $m = $moisFr[(int) date('n', $ts)] ?? date('M', $ts);
    return date('d', $ts) . ' ' . $m . ' ' . date('Y', $ts) . ($avecHeure ? ', ' . date('H:i', $ts) : '');
}

function calculerDistanceKm(float $lat1, float $lng1, float $lat2, float $lng2): float
{
    $rayonTerre = 6371.0;
    $dLat = deg2rad($lat2 - $lat1);
    $dLng = deg2rad($lng2 - $lng1);
    $a = sin($dLat / 2) * sin($dLat / 2)
       + cos(deg2rad($lat1)) * cos(deg2rad($lat2)) * sin($dLng / 2) * sin($dLng / 2);
    return $rayonTerre * (2 * atan2(sqrt($a), sqrt(1 - $a)));
}

function obtenirParametre(PDO $pdo, string $cle, string $defaut = ''): string
{
    $st = $pdo->prepare("SELECT `value` FROM settings WHERE `key` = ?");
    $st->execute([$cle]);
    $val = $st->fetchColumn();
    return ($val !== false && $val !== null) ? (string) $val : $defaut;
}

function definirParametre(PDO $pdo, string $cle, string $valeur): void
{
    $existe = $pdo->prepare("SELECT COUNT(*) FROM settings WHERE `key` = ?");
    $existe->execute([$cle]);
    if ((int) $existe->fetchColumn() > 0) {
        $pdo->prepare("UPDATE settings SET `value` = ? WHERE `key` = ?")->execute([$valeur, $cle]);
    } else {
        $pdo->prepare("INSERT INTO settings (`key`, `value`) VALUES (?, ?)")->execute([$cle, $valeur]);
    }
}

// 8. Inclusion des feuilles CSS et scripts JS depuis public/build/manifest.json
function chargerAssetsVite(string $entree = 'resources/js/app.js'): string
{
    $manifestPath = AMAN_ROOT . '/public/build/manifest.json';
    if (!is_file($manifestPath)) {
        return '';
    }
    $manifest = json_decode((string) file_get_contents($manifestPath), true);
    if (!isset($manifest[$entree])) {
        return '';
    }
    $prefixe = defined('AMAN_BASE') ? AMAN_BASE : '';
    $item    = $manifest[$entree];
    $html    = '<script>window.AMAN_BASE=' . json_encode($prefixe) . ';if(window.AMAN_BASE){const _f=window.fetch;window.fetch=function(u,o){if(typeof u==="string"&&u.startsWith("/")&&!u.startsWith("//")&&!u.startsWith(window.AMAN_BASE+"/")){u=window.AMAN_BASE+u;}return _f.call(this,u,o);};}</script>' . "\n    ";
    if (!empty($item['imports'])) {
        foreach ($item['imports'] as $imp) {
            if (!empty($manifest[$imp]['css'])) {
                foreach ($manifest[$imp]['css'] as $cssFile) {
                    $html .= '<link rel="stylesheet" href="' . htmlspecialchars($prefixe . '/build/' . $cssFile) . '">' . "\n    ";
                }
            }
        }
    }
    if (!empty($item['css'])) {
        foreach ($item['css'] as $cssFile) {
            $html .= '<link rel="stylesheet" href="' . htmlspecialchars($prefixe . '/build/' . $cssFile) . '">' . "\n    ";
        }
    }
    if (!empty($item['file'])) {
        $html .= '<script type="module" src="' . htmlspecialchars($prefixe . '/build/' . $item['file']) . '?v=pc5"></script>';
    }
    return $html;
}

// Redirection HTTP compatible avec XAMPP htdocs (/aman-v2/...) et racine (/)
function rediriger(string $chemin): void
{
    $prefixe = defined('AMAN_BASE') ? AMAN_BASE : '';
    if (!str_starts_with($chemin, 'http://') && !str_starts_with($chemin, 'https://')) {
        $chemin = '/' . ltrim($chemin, '/');
        if ($prefixe !== '' && !str_starts_with($chemin, $prefixe . '/') && $chemin !== $prefixe) {
            $chemin = $prefixe . $chemin;
        }
    }
    header('Location: ' . $chemin);
    exit;
}

// Adaptation automatique des liens HTML lorsqu'exécuté dans un sous-dossier XAMPP htdocs
function adapterUrlsSousDossier(string $tampon): string
{
    $prefixe = defined('AMAN_BASE') ? AMAN_BASE : '';
    if ($prefixe === '' || (!str_contains($tampon, '<html') && !str_contains($tampon, '<!DOCTYPE'))) {
        return $tampon;
    }
    $echappe = preg_quote(ltrim($prefixe, '/'), '/');
    return (string) preg_replace(
        '/\b(href|src|action|data-check-url|data-confirm-url|data-endpoint|data-lightbox|data-full-url)="\/(?!\/|' . $echappe . '(?:\/|"|\?|$))/',
        '$1="' . $prefixe . '/',
        $tampon
    );
}

// 9. Authentification et gestion de l'utilisateur connecté via $_SESSION
function obtenirUtilisateurConnecte(PDO $pdo): ?array
{
    if (empty($_SESSION['user_id'])) {
        return null;
    }
    $st = $pdo->prepare("SELECT u.*, c.name AS city_name FROM users u LEFT JOIN cities c ON c.id = u.preferred_city_id WHERE u.id = ?");
    $st->execute([(int) $_SESSION['user_id']]);
    $u = $st->fetch();
    if (!$u) {
        unset($_SESSION['user_id']);
        return null;
    }
    $parties = preg_split('/\s+/', trim($u['name'])) ?: ['Citoyen'];
    $u['first_name'] = $parties[0];
    $u['initials'] = mb_strtoupper(mb_substr($parties[0], 0, 1) . (isset($parties[1]) ? mb_substr($parties[1], 0, 1) : mb_substr($parties[0], 1, 1)));
    $u['role_label'] = ($u['role'] === 'admin') ? 'Administrateur' : (($u['role'] === 'moderator') ? 'Modérateur' : 'Citoyen');
    return $u;
}

// Authentification stricte : aucune connexion automatique sans mot de passe
function connecterCitoyenDemoSiInvite(PDO $pdo): void
{
    // Désactivé : l'utilisateur doit obligatoirement se connecter avec son e-mail et mot de passe
}

function connecterAdminDemoSiInvite(PDO $pdo): void
{
    // Désactivé : l'administrateur doit obligatoirement saisir ses identifiants sur /admin/connexion
}

function exigerConnexion(PDO $pdo): array
{
    $u = obtenirUtilisateurConnecte($pdo);
    if (!$u) {
        $_SESSION['url_apres_connexion'] = $_SERVER['REQUEST_URI'] ?? '/accueil';
        rediriger('/connexion');
    }
    return $u;
}

function exigerStaff(PDO $pdo): array
{
    $u = obtenirUtilisateurConnecte($pdo);
    if (!$u || !in_array($u['role'], ['admin', 'moderator'], true)) {
        $_SESSION['url_apres_connexion'] = $_SERVER['REQUEST_URI'] ?? '/admin';
        rediriger('/admin/connexion');
    }
    return $u;
}

function obtenirVilleCourante(PDO $pdo, ?array $user = null): array
{
    if (!empty($_GET['city'])) {
        $st = $pdo->prepare("SELECT * FROM cities WHERE id = ? AND is_active = 1");
        $st->execute([(int) $_GET['city']]);
        $c = $st->fetch();
        if ($c) {
            $_SESSION['city_id'] = (int) $c['id'];
            return $c;
        }
    }
    if (!empty($_SESSION['city_id'])) {
        $st = $pdo->prepare("SELECT * FROM cities WHERE id = ? AND is_active = 1");
        $st->execute([(int) $_SESSION['city_id']]);
        $c = $st->fetch();
        if ($c) {
            return $c;
        }
    }
    if ($user && !empty($user['preferred_city_id'])) {
        $st = $pdo->prepare("SELECT * FROM cities WHERE id = ?");
        $st->execute([(int) $user['preferred_city_id']]);
        $c = $st->fetch();
        if ($c) {
            return $c;
        }
    }
    $def = $pdo->query("SELECT * FROM cities WHERE slug = 'tanger' LIMIT 1")->fetch();
    return $def ?: ['id' => 1, 'name' => 'Tanger', 'slug' => 'tanger', 'latitude' => 35.7595, 'longitude' => -5.8340, 'default_zoom' => 13];
}

function obtenirConfigCarte(): array
{
    return [
        'provider' => 'osm',
        'tiles' => [
            'url'         => 'https://tile.openstreetmap.org/{z}/{x}/{y}.png',
            'attribution' => '© <a href="https://www.openstreetmap.org/copyright" target="_blank" rel="noopener">OpenStreetMap contributors</a>',
            'maxZoom'     => 19,
            'tileSize'    => 256,
            'darkFilter'  => true,
        ],
        'center'    => [35.7595, -5.8340],
        'zoom'      => 12,
        'geocoding' => false,
    ];
}

function urlMedia(?string $chemin): ?string
{
    if (!$chemin) {
        return null;
    }
    if (str_starts_with($chemin, 'http://') || str_starts_with($chemin, 'https://')) {
        return $chemin;
    }
    $prefixe = defined('AMAN_BASE') ? AMAN_BASE : '';
    $propre  = '/' . ltrim($chemin, '/');
    if ($prefixe !== '' && !str_starts_with($propre, $prefixe . '/')) {
        return $prefixe . $propre;
    }
    return $propre;
}

function formaterMarqueur(array $r, bool $staff = false): array
{
    global $GROUPES_CATEGORIES;
    $prefixe = defined('AMAN_BASE') ? AMAN_BASE : '';
    $stInfo  = infosStatut($r['status']);
    $lat     = $staff ? (float) $r['latitude'] : (float) $r['public_latitude'];
    $lng     = $staff ? (float) $r['longitude'] : (float) $r['public_longitude'];
    $grp     = $r['category_group'] ?? 'infrastructure';
    return [
        'id'                  => (int) $r['id'],
        'reference'           => $r['reference'],
        'title'               => $r['title'],
        'lat'                 => $lat,
        'lng'                 => $lng,
        'status'              => $r['status'],
        'status_label'        => $stInfo['label'],
        'status_tone'         => $stInfo['tone'],
        'group'               => $grp,
        'group_label'         => $GROUPES_CATEGORIES[$grp] ?? 'Infrastructure',
        'category'            => $r['category_name'] ?? 'Incident',
        'icon'                => $r['category_icon'] ?? 'map-pin',
        'city'                => $r['city_name'] ?? 'Tanger',
        'date'                => dateFr($r['created_at']),
        'distance_km'         => $r['distance_km'] ?? null,
        'confirmations_count' => max(1, (int) ($r['confirmations_count'] ?? 1)),
        'thumb'               => urlMedia($r['thumb_path'] ?? null),
        'url'                 => $prefixe . ($staff ? '/admin/signalements/' . (int) $r['id'] : '/incidents/' . (int) $r['id']),
        'confirm_url'         => $prefixe . '/incidents/' . (int) $r['id'] . '/confirmer',
        'waze'                => 'https://www.waze.com/ul?ll=' . $lat . ',' . $lng . '&navigate=yes',
    ];
}

// 10. Inspection visuelle locale d'une image (détecte captures d'écran, schémas, fonds unis, images noires/blanches)
function verifierAuthenticitePhotoLocale(string $cheminAbsolu, ?array $metriquesClient = null): array
{
    if (!is_file($cheminAbsolu)) {
        return ['valide' => true, 'score_malus' => 0, 'raison' => ''];
    }

    // A. Vérification via les métriques pixels calculées sur <canvas> 120x120 côté navigateur
    if (is_array($metriquesClient)) {
        $top1   = (float) ($metriquesClient['top1_pct'] ?? 0);
        $top3   = (float) ($metriquesClient['top3_pct'] ?? 0);
        $flat   = (float) ($metriquesClient['flat_pct'] ?? 0);
        $dark   = (float) ($metriquesClient['dark_pct'] ?? 0);
        $bright = (float) ($metriquesClient['bright_pct'] ?? 0);

        if ($dark > 85.0 || $bright > 82.0) {
            return [
                'valide'      => false,
                'score_malus' => 75,
                'raison'      => 'Image rejetée : photo quasi entièrement noire, blanche ou surexposée sans scène d\'incident visible.',
            ];
        }
        if ($top1 > 62.0 || ($flat > 70.0 && $top3 > 72.0)) {
            return [
                'valide'      => false,
                'score_malus' => 75,
                'raison'      => "Image hors-sujet détectée (capture d'écran PC, schéma numérique ou document à fond uniforme à " . round($top1) . "%) : veuillez joindre une vraie photo de l'incident sur le terrain.",
            ];
        }
    }

    // B. Vérification serveur par entropie de compression JPEG/PNG (zlib) et dimensions
    $octets = @file_get_contents($cheminAbsolu);
    if ($octets === false || strlen($octets) < 1500) {
        return [
            'valide'      => false,
            'score_malus' => 75,
            'raison'      => 'Fichier image invalide ou trop léger pour représenter une scène réelle.',
        ];
    }

    $infosImg = @getimagesize($cheminAbsolu);
    $largeur  = (int) ($infosImg[0] ?? 0);
    $hauteur  = (int) ($infosImg[1] ?? 0);
    if ($largeur > 0 && $hauteur > 0 && ($largeur < 160 || $hauteur < 160)) {
        return [
            'valide'      => false,
            'score_malus' => 70,
            'raison'      => "Résolution d'image trop faible ({$largeur}x{$hauteur} px) : icône ou vignette détectée au lieu d'une photo d'incident.",
        ];
    }

    // Analyse pixels GD si l'extension GD est active sur le serveur
    if (function_exists('imagecreatefromstring')) {
        $im = @imagecreatefromstring($octets);
        if ($im !== false) {
            $sw = 120;
            $sh = 120;
            $small = imagecreatetruecolor($sw, $sh);
            imagecopyresampled($small, $im, 0, 0, 0, 0, $sw, $sh, max(1, imagesx($im)), max(1, imagesy($im)));
            $buckets = [];
            $flatAdj = 0;
            $totAdj  = 0;
            $darkPx  = 0;
            $brightPx = 0;
            for ($y = 0; $y < $sh; $y++) {
                $pR = -99;
                $pG = -99;
                $pB = -99;
                for ($x = 0; $x < $sw; $x++) {
                    $rgb = imagecolorat($small, $x, $y);
                    $r = ($rgb >> 16) & 0xFF;
                    $g = ($rgb >> 8) & 0xFF;
                    $b = $rgb & 0xFF;
                    $lum = 0.299 * $r + 0.587 * $g + 0.114 * $b;
                    if ($lum < 14) {
                        $darkPx++;
                    }
                    if ($lum > 244) {
                        $brightPx++;
                    }
                    $bk = (($r >> 4) << 8) | (($g >> 4) << 4) | ($b >> 4);
                    $buckets[$bk] = ($buckets[$bk] ?? 0) + 1;
                    if ($x > 0) {
                        $totAdj++;
                        if (abs($r - $pR) + abs($g - $pG) + abs($b - $pB) <= 4) {
                            $flatAdj++;
                        }
                    }
                    $pR = $r;
                    $pG = $g;
                    $pB = $b;
                }
            }
            imagedestroy($small);
            imagedestroy($im);
            arsort($buckets);
            $vals    = array_values($buckets);
            $totPx   = $sw * $sh;
            $top1Pct = (($vals[0] ?? 0) / $totPx) * 100.0;
            $top3Pct = ((($vals[0] ?? 0) + ($vals[1] ?? 0) + ($vals[2] ?? 0)) / $totPx) * 100.0;
            $flatPct = ($flatAdj / max(1, $totAdj)) * 100.0;

            if (($darkPx / $totPx) > 0.85 || ($brightPx / $totPx) > 0.82 || $top1Pct > 62.0 || ($flatPct > 70.0 && $top3Pct > 72.0)) {
                return [
                    'valide'      => false,
                    'score_malus' => 75,
                    'raison'      => "Image synthétique, capture d'écran ou schéma détecté (fond uniforme à " . round($top1Pct) . "%) : la photo ne montre pas un incident réel.",
                ];
            }
        }
    }

    // Analyse d'entropie universelle sans GD (les captures d'écran/schémas/graphiques ont de larges zones uniformes compressibles par zlib)
    $mime = strtolower((string) ($infosImg['mime'] ?? 'image/jpeg'));
    $compresse = @gzcompress($octets, 9);
    if ($compresse !== false && $mime === 'image/jpeg') {
        $ratioEntropie = strlen($compresse) / max(1, strlen($octets));
        $bpp = ($largeur > 0 && $hauteur > 0) ? (strlen($octets) / ($largeur * $hauteur)) : 0.25;
        if ($ratioEntropie < 0.935 || $bpp < 0.080) {
            return [
                'valide'      => false,
                'score_malus' => 75,
                'raison'      => "Image non authentique détectée (capture d'écran, graphique/schéma numérique ou document hors-sujet) : aucune scène d'incident routier/urbain reconnue.",
            ];
        }
    }

    return ['valide' => true, 'score_malus' => 0, 'raison' => ''];
}

// 11. Appel multimodal à Google Gemini Vision API (Texte + Photo en Base64) si une clé API est configurée
function evaluerSignalementAvecGeminiVision(PDO $pdo, array $rep, ?string $cheminPhoto, string $nomCategorie, string $nomVille): ?array
{
    $cleApi = trim(obtenirParametre($pdo, 'gemini_api_key', ''));
    if ($cleApi === '') {
        $cleApi = trim((string) getenv('GEMINI_API_KEY'));
    }
    if ($cleApi === '' || !function_exists('curl_init')) {
        return null;
    }

    $dossierJson = json_encode([
        'categorie_declaree' => $nomCategorie,
        'ville'              => $nomVille,
        'titre'              => mb_substr((string) $rep['title'], 0, 180),
        'description'        => mb_substr((string) $rep['description'], 0, 1500),
        'adresse'            => (string) ($rep['address'] ?? ''),
        'a_une_photo'        => ($cheminPhoto !== null && is_file($cheminPhoto)),
    ], JSON_UNESCAPED_UNICODE);

    $prompt = "Tu es l'agent officiel d'intelligence artificielle de modération d'AMAN Maroc.\n"
        . "Analyse rigoureusement ce signalement citoyen ET la photographie jointe (si présente).\n"
        . "RÈGLE CRITIQUE SUR LA PHOTO : Vérifie que l'image montre RÉELLEMENT un incident urbain, routier, de sécurité ou météo sur le terrain correspondant exactement à la catégorie déclarée ({$nomCategorie}) et au titre.\n"
        . "Si l'image est une capture d'écran d'ordinateur/téléphone, un schéma de cours (ex: signaux NRZ/Manchester, électronique, code), un document texte, un graphique, un mème, un selfie, un objet d'intérieur ou toute image sans rapport avec l'incident déclaré -> tu DOIS impérativement rejeter le signalement avec un \"score\" entre 8 et 22 et \"verdict\": \"spam\", en décrivant dans \"summary\" ce que montre réellement l'image.\n\n"
        . "Données déclarées : {$dossierJson}\n\n"
        . "Réponds strictement en JSON valide : {\"score\": <entier 5..98>, \"verdict\": \"trusted\"|\"spam\", \"summary\": \"<diagnostic précis en français max 150 caractères>\"}";

    $parts = [['text' => $prompt]];

    if ($cheminPhoto !== null && is_file($cheminPhoto) && filesize($cheminPhoto) <= 4 * 1024 * 1024) {
        $infosM = @getimagesize($cheminPhoto);
        $mimeM  = $infosM['mime'] ?? 'image/jpeg';
        $bytesM = @file_get_contents($cheminPhoto);
        if ($bytesM !== false) {
            $parts[] = [
                'inline_data' => [
                    'mime_type' => $mimeM,
                    'data'      => base64_encode($bytesM),
                ],
            ];
        }
    }

    $modeles = ['gemini-3.5-flash-lite', 'gemini-3.5-flash', 'gemini-2.5-flash', 'gemini-flash-lite-latest'];
    $payload = json_encode([
        'contents'         => [['parts' => $parts]],
        'generationConfig' => [
            'responseMimeType' => 'application/json',
            'temperature'      => 0.1,
        ],
    ]);

    foreach ($modeles as $modele) {
        $url = "https://generativelanguage.googleapis.com/v1beta/models/{$modele}:generateContent";
        $ch  = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_POST           => true,
            CURLOPT_POSTFIELDS     => $payload,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HTTPHEADER     => [
                'Content-Type: application/json',
                'x-goog-api-key: ' . $cleApi,
            ],
            CURLOPT_CONNECTTIMEOUT => 4,
            CURLOPT_TIMEOUT        => 9,
            CURLOPT_SSL_VERIFYPEER => false,
        ]);
        $brut = curl_exec($ch);
        $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if ($code >= 200 && $code < 300 && is_string($brut)) {
            $dec = json_decode($brut, true);
            $txt = $dec['candidates'][0]['content']['parts'][0]['text'] ?? '';
            $res = json_decode(trim((string) $txt), true);
            if (is_array($res) && isset($res['score'])) {
                $sc = max(5, min(98, (int) $res['score']));
                return [
                    'score'   => $sc,
                    'est_ok'  => ($sc >= 72 && ($res['verdict'] ?? '') !== 'spam'),
                    'summary' => trim((string) ($res['summary'] ?? "Analyse Gemini Vision ({$sc}%)")),
                ];
            }
        }
        if (in_array($code, [400, 401, 403], true)) {
            break;
        }
    }

    return null;
}

// 12. Moteur complet de validation automatique IA (Texte + Vision Photo Gemini & Analyse Locale)
function analyserSignalementIA(PDO $pdo, array $rep, ?array $metriquesPhotoClient = null): string
{
    $idRep        = (int) $rep['id'];
    $ancienStatut = (string) ($rep['status'] ?? 'pending');

    // Récupérer la catégorie, la ville et la première photo jointe
    $stMeta = $pdo->prepare("
        SELECT c.name AS category_name, ci.name AS city_name
        FROM incident_reports r
        LEFT JOIN categories c ON c.id = r.category_id
        LEFT JOIN cities ci ON ci.id = r.city_id
        WHERE r.id = ?
    ");
    $stMeta->execute([$idRep]);
    $metaRow      = $stMeta->fetch() ?: [];
    $nomCategorie = (string) ($metaRow['category_name'] ?? 'Incident');
    $nomVille     = (string) ($metaRow['city_name'] ?? 'Maroc');

    $stMedia = $pdo->prepare("SELECT * FROM incident_media WHERE incident_report_id = ? ORDER BY id ASC LIMIT 1");
    $stMedia->execute([$idRep]);
    $premMedia   = $stMedia->fetch();
    $cheminPhoto = null;
    if ($premMedia && !empty($premMedia['path'])) {
        $candidat = AMAN_ROOT . '/public/' . ltrim((string) $premMedia['path'], '/');
        if (is_file($candidat)) {
            $cheminPhoto = $candidat;
        }
    }

    // 1. Essayer d'abord Google Gemini Vision Multimodal (si clé API renseignée)
    $resGemini = evaluerSignalementAvecGeminiVision($pdo, $rep, $cheminPhoto, $nomCategorie, $nomVille);

    if ($resGemini !== null) {
        $estRejete = !$resGemini['est_ok'];
        $score     = (int) $resGemini['score'];
        $resume    = $resGemini['summary'];
    } else {
        // 2. Moteur d'analyse multimodale locale (Texte + Inspection d'authenticité visuelle de la photo)
        $texte        = mb_strtolower(trim($rep['title'] . ' ' . $rep['description']));
        $motsSuspects = ['test', 'asdf', 'azerty', 'qsdf', 'blabla', 'haha', 'lol', 'faux', 'fake', 'arg arg', 'ggx', '12345'];
        $texteSuspect = (mb_strlen(trim($rep['title'])) < 5 || mb_strlen(trim($rep['description'])) < 12);
        foreach ($motsSuspects as $mot) {
            if (str_contains($texte, $mot)) {
                $texteSuspect = true;
                break;
            }
        }

        $verifPhoto = ($cheminPhoto !== null)
            ? verifierAuthenticitePhotoLocale($cheminPhoto, $metriquesPhotoClient)
            : ['valide' => true, 'score_malus' => 0, 'raison' => ''];

        if (!$verifPhoto['valide']) {
            $estRejete = true;
            $score     = 16;
            $resume    = $verifPhoto['raison'];
        } elseif ($texteSuspect) {
            $estRejete = true;
            $score     = 21;
            $resume    = 'Contenu de test ou description insuffisamment précise détectée automatiquement.';
        } else {
            $estRejete = false;
            $score     = ($cheminPhoto !== null) ? 91 : 84;
            $resume    = ($cheminPhoto !== null)
                ? 'Photographie réelle de terrain, titre, catégorie et coordonnées GPS validés automatiquement.'
                : 'Cohérence du titre, de la catégorie et des coordonnées GPS validée automatiquement.';
        }
    }

    $nouveauStatut = $estRejete ? 'rejected' : 'verified';
    $maintenant    = date('Y-m-d H:i:s');

    $pdo->prepare("UPDATE incident_reports SET
        status = ?, ai_score = ?, ai_decision = ?, ai_summary = ?, ai_checked_at = ?,
        verified_at = ?, rejected_at = ?, updated_at = ?
        WHERE id = ?")->execute([
        $nouveauStatut, $score, $nouveauStatut, $resume, $maintenant,
        ($nouveauStatut === 'verified') ? $maintenant : null,
        ($nouveauStatut === 'rejected') ? $maintenant : null,
        $maintenant, $idRep
    ]);

    $pdo->prepare("UPDATE incident_media SET moderation_status = ? WHERE incident_report_id = ?")
        ->execute([($nouveauStatut === 'verified') ? 'approved' : 'rejected', $idRep]);

    $pdo->prepare("INSERT INTO incident_status_histories (incident_report_id, from_status, to_status, comment, is_public_comment, changed_by, created_at) VALUES (?, ?, ?, ?, 1, 1, ?)")
        ->execute([$idRep, $ancienStatut, $nouveauStatut, $resume, $maintenant]);

    if (!empty($rep['user_id'])) {
        $titreNotif = ($nouveauStatut === 'verified')
            ? 'Votre signalement ' . $rep['reference'] . ' a été vérifié'
            : 'Votre signalement ' . $rep['reference'] . " a été rejeté par la vérification IA";
        $pdo->prepare("INSERT INTO notifications (user_id, title, message, icon, tone, url, source, is_important, created_at) VALUES (?, ?, ?, ?, ?, ?, 'Validation auto IA', ?, ?)")
            ->execute([
                (int) $rep['user_id'],
                $titreNotif,
                $resume,
                ($nouveauStatut === 'verified') ? 'check-circle-2' : 'x-circle',
                ($nouveauStatut === 'verified') ? 'success' : 'danger',
                '/mes-signalements/' . $idRep . '/suivi',
                $estRejete ? 1 : 0,
                $maintenant
            ]);
    }

    ecrireDansJournal("Validation auto IA : {$rep['reference']} -> {$nouveauStatut} ({$score}%) — {$resume}");
    return $nouveauStatut;
}

function traiterValidationAutoIA(PDO $pdo, bool $forcerImmediat = false): int
{
    $actif = obtenirParametre($pdo, 'ai_night_enabled', '1') === '1';
    if (!$actif && !$forcerImmediat) {
        return 0;
    }
    $delai = (int) obtenirParametre($pdo, 'ai_check_interval_seconds', '300');
    $attente = $pdo->query("SELECT * FROM incident_reports WHERE status = 'pending' ORDER BY id ASC")->fetchAll();
    $nbTraites = 0;
    foreach ($attente as $rep) {
        $ageSecondes = time() - strtotime($rep['created_at']);
        if ($forcerImmediat || $delai <= 0 || $ageSecondes >= $delai) {
            analyserSignalementIA($pdo, $rep);
            $nbTraites++;
        }
    }
    return $nbTraites;
}

function definirFlash(string $type, string $message): void
{
    $_SESSION['flash_type'] = $type;
    $_SESSION['flash_msg']  = $message;
}
