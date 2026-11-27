<?php
/*
 * ============================================================================
 * FICHIER : citoyen/accueil.php
 * RÔLE    : Tableau de bord Citoyen AMAN Maroc
 * ============================================================================
 */
require_once dirname(__DIR__) . '/config/database.php';

traiterValidationAutoIA($pdo, false);

$utilisateur   = exigerConnexion($pdo);
$estModerateur = in_array($utilisateur['role'], ['admin', 'moderator'], true);
$ville         = obtenirVilleCourante($pdo, $utilisateur);
$villeId       = (int) $ville['id'];

$villes = $pdo->query("SELECT id, name, latitude, longitude, default_zoom FROM cities WHERE is_active = 1 ORDER BY name ASC")->fetchAll();

// 1. Compteurs publics par groupe thématique pour la ville sélectionnée
$stCompteurs = $pdo->prepare("
    SELECT c.`group` AS grp, COUNT(*) AS total
    FROM incident_reports r
    JOIN categories c ON c.id = r.category_id
    WHERE r.status IN ('verified', 'in_progress', 'resolved') AND r.city_id = ?
    GROUP BY c.`group`
");
$stCompteurs->execute([$villeId]);
$compteurs = ['securite' => 0, 'infrastructure' => 0, 'trafic' => 0, 'meteo' => 0];
foreach ($stCompteurs->fetchAll() as $ligneCpt) {
    $g = $ligneCpt['grp'];
    if (isset($compteurs[$g])) {
        $compteurs[$g] = (int) $ligneCpt['total'];
    }
}
$totalVerifiesVille = array_sum($compteurs);

// 2. Liste privée « Mes signalements » (3 derniers du compte connecté)
$stMes = $pdo->prepare("
    SELECT r.*, c.name AS category_name, c.`group` AS category_group, c.icon AS category_icon,
           ci.name AS city_name,
           (SELECT m.thumb_path FROM incident_media m WHERE m.incident_report_id = r.id LIMIT 1) AS thumb_path,
           (SELECT h.comment FROM incident_status_histories h WHERE h.incident_report_id = r.id AND h.to_status = 'rejected' ORDER BY h.id DESC LIMIT 1) AS reject_reason
    FROM incident_reports r
    JOIN categories c ON c.id = r.category_id
    JOIN cities ci ON ci.id = r.city_id
    WHERE r.user_id = ?
    ORDER BY r.id DESC
    LIMIT 3
");
$stMes->execute([(int) $utilisateur['id']]);
$mesSignalements = $stMes->fetchAll();

$stMesCount = $pdo->prepare("SELECT COUNT(*) FROM incident_reports WHERE user_id = ?");
$stMesCount->execute([(int) $utilisateur['id']]);
$nbMesSignalements = (int) $stMesCount->fetchColumn();

// 3. Signalements publics récents vérifiés de la ville
$stRecents = $pdo->prepare("
    SELECT r.*, c.name AS category_name, c.`group` AS category_group, c.icon AS category_icon,
           ci.name AS city_name,
           (SELECT m.thumb_path FROM incident_media m WHERE m.incident_report_id = r.id AND m.moderation_status != 'rejected' LIMIT 1) AS thumb_path
    FROM incident_reports r
    JOIN categories c ON c.id = r.category_id
    JOIN cities ci ON ci.id = r.city_id
    WHERE r.status IN ('verified', 'in_progress', 'resolved') AND r.city_id = ?
    ORDER BY r.id DESC
    LIMIT 4
");
$stRecents->execute([$villeId]);
$recentsPublics = $stRecents->fetchAll();

// 4. Marqueurs JSON pour la carte interactive « Incidents autour de vous »
$stMarkers = $pdo->prepare("
    SELECT r.*, c.name AS category_name, c.`group` AS category_group, c.icon AS category_icon,
           ci.name AS city_name,
           (SELECT m.thumb_path FROM incident_media m WHERE m.incident_report_id = r.id AND m.moderation_status != 'rejected' LIMIT 1) AS thumb_path
    FROM incident_reports r
    JOIN categories c ON c.id = r.category_id
    JOIN cities ci ON ci.id = r.city_id
    WHERE r.status IN ('verified', 'in_progress', 'resolved') AND r.city_id = ?
    ORDER BY r.id DESC
    LIMIT 40
");
$stMarkers->execute([$villeId]);
$homeMarkers = [];
foreach ($stMarkers->fetchAll() as $rowM) {
    $homeMarkers[] = formaterMarqueur($rowM, false);
}

// 5. Notifications non lues
$stNotifCnt = $pdo->prepare("SELECT COUNT(*) FROM notifications WHERE user_id = ? AND read_at IS NULL");
$stNotifCnt->execute([(int) $utilisateur['id']]);
$nbNonLues = (int) $stNotifCnt->fetchColumn();

$stDerniereNotif = $pdo->prepare("SELECT * FROM notifications WHERE user_id = ? AND read_at IS NULL ORDER BY id DESC LIMIT 1");
$stDerniereNotif->execute([(int) $utilisateur['id']]);
$derniereNotif = $stDerniereNotif->fetch();

$heureActuelle = (int) date('H');
$estSoir       = ($heureActuelle >= 18 || $heureActuelle < 5);

$titrePage = 'Accueil';
$codePage  = 'home';
require_once AMAN_ROOT . '/includes/header_citoyen.php';
?>
<style>
    html, body { overflow-x: hidden; }
    .home-v5-shell { width: 100% !important; max-width: 100% !important; margin: 0 !important; }
    .home-hero-v5 { overflow: hidden; }
    .home-hero-art { overflow: hidden; border-radius: inherit; }
    .home-brand-v5, .home-top-actions { flex-shrink: 0; }
    @media (min-width: 960px) {
        .home-v5-shell { max-width: 1440px !important; margin: 0 auto !important; padding: 18px 24px 48px !important; }
        .home-hero-v5 { padding: 20px 24px 28px; }
        .home-topbar-v5 { max-width: 100%; box-sizing: border-box; gap: 10px; }
        .home-top-actions { gap: 6px; }
        .home-desktop-city { height: 34px; padding: 0 10px; }
        .home-lang-pill { height: 34px; padding: 0 9px; gap: 5px; }
        .home-circle-btn { width: 34px; height: 34px; }
        .home-avatar-btn { height: 34px; padding: 0 11px 0 9px; }
    }
    @media (min-width: 960px) and (max-width: 1319px) {
        .home-topbar-v5 { flex-wrap: wrap; row-gap: 10px; }
        .home-top-actions { margin-left: auto; }
        .home-desktop-nav { order: 3; width: 100%; justify-content: center; flex-wrap: wrap; border-radius: 14px; }
    }
    @media (min-width: 1320px) {
        .home-topbar-v5 { flex-wrap: nowrap; }
        .home-desktop-nav { gap: 2px; padding: 3px 4px; flex: 0 1 auto; min-width: 0; overflow-x: auto; scrollbar-width: none; }
        .home-desktop-nav::-webkit-scrollbar { display: none; }
        .home-desktop-nav .d-nav-link { padding: 5px 9px; font-size: 12px; }
    }
    @media (max-width: 420px) {
        .home-topbar-v5 { gap: 6px; }
        .home-top-actions { gap: 5px; }
        .home-lang-pill { padding: 0 8px; gap: 4px; }
        .home-cta-report, .home-cta-sos { font-size: 13px; padding: 0 10px; }
    }
</style>
<div class="home-v5-shell">
    <header class="home-hero-v5">
        <div class="home-hero-art" aria-hidden="true">
            <img src="/assets/home/hero-morocco.jpg" alt="" class="home-hero-bg-img" decoding="async">
            <svg class="home-hero-star" viewBox="0 0 140 140" fill="none" xmlns="http://www.w3.org/2000/svg">
                <path d="M70 10L84.5 54.5H131L93.5 81.8L107.8 126.5L70 99L32.2 126.5L46.5 81.8L9 54.5H55.5L70 10Z"
                      stroke="#169E68" stroke-opacity="0.18" stroke-width="5.5" fill="none"/>
            </svg>
        </div>

        <div class="home-hero-inner">
            <div class="home-topbar-v5">
                <a href="/accueil" class="home-brand-v5" aria-label="AMAN Maroc">
                    <?php echo afficherLogo(); ?>
                    <span class="home-brand-stack">
                        <span>AMAN</span>
                        <span>MAROC</span>
                    </span>
                </a>

                <nav class="home-desktop-nav" aria-label="Navigation principale">
                    <a href="/accueil" class="d-nav-link is-active" data-i18n="nav_home">Accueil</a>
                    <a href="/carte" class="d-nav-link" data-i18n="nav_map_full">Carte interactive</a>
                    <a href="/signaler" class="d-nav-link" data-i18n="cta_report">Signaler un incident</a>
                    <a href="/mes-signalements" class="d-nav-link" data-i18n="nav_my_reports">Mes signalements</a>
                    <a href="/meteo" class="d-nav-link" data-i18n="cat_meteo">Météo</a>
                    <a href="/seismes" class="d-nav-link" data-i18n="nav_earthquakes">Séismes</a>
                    <?php if ($estModerateur) { ?>
                        <a href="/admin" class="d-nav-link d-nav-admin" data-i18n="nav_admin">Administration</a>
                    <?php } ?>
                </nav>

                <div class="home-top-actions">
                    <form method="GET" action="/accueil" class="home-desktop-city">
                        <?php echo afficherIcone('map-pin', 14, 'text-neon'); ?>
                        <label for="desktop-city-select" class="sr-only">Ville active</label>
                        <select id="desktop-city-select" name="city" data-autosubmit>
                            <?php foreach ($villes as $c) { ?>
                                <option value="<?php echo (int) $c['id']; ?>" <?php echo ((int) $c['id'] === $villeId) ? 'selected' : ''; ?>>
                                    <?php echo htmlspecialchars($c['name']); ?>
                                </option>
                            <?php } ?>
                        </select>
                    </form>

                    <div class="home-lang-pill" role="group" aria-label="Langue de l'interface">
                        <button type="button" class="lang-opt is-active" data-lang-btn="fr">FR</button>
                        <span class="lang-sep" aria-hidden="true">|</span>
                        <button type="button" class="lang-opt" data-lang-btn="en">EN</button>
                        <span class="lang-sep" aria-hidden="true">|</span>
                        <button type="button" class="lang-opt" data-lang-btn="ar">عربي</button>
                    </div>

                    <a href="/alertes" class="home-circle-btn" aria-label="Alertes">
                        <?php echo afficherIcone('bell', 18); ?>
                        <?php if ($nbNonLues > 0) { ?>
                            <span class="home-unread-badge"><?php echo ($nbNonLues > 9) ? '9+' : $nbNonLues; ?></span>
                        <?php } ?>
                    </a>

                    <a href="/profil" class="home-avatar-btn" aria-label="Mon profil">
                        <?php echo afficherIcone('user', 19); ?>
                        <span class="home-avatar-name"><?php echo htmlspecialchars($utilisateur['first_name']); ?></span>
                    </a>
                </div>
            </div>

            <div class="home-greeting-v5">
                <div class="home-mobile-city-row">
                    <form method="GET" action="/accueil" class="home-mobile-city-pill">
                        <?php echo afficherIcone('map-pin', 13, 'text-neon'); ?>
                        <label for="mobile-city-select" class="sr-only">Ville active</label>
                        <select id="mobile-city-select" name="city" data-autosubmit>
                            <?php foreach ($villes as $c) { ?>
                                <option value="<?php echo (int) $c['id']; ?>" <?php echo ((int) $c['id'] === $villeId) ? 'selected' : ''; ?>>
                                    <?php echo htmlspecialchars($c['name']); ?>
                                </option>
                            <?php } ?>
                        </select>
                    </form>

                    <a href="/mes-signalements" class="home-my-reports-chip">
                        <?php echo afficherIcone('file-text', 13); ?>
                        <span>Mes signalements (<?php echo $nbMesSignalements; ?>)</span>
                    </a>
                </div>

                <?php
                $salutationAffichee = afficherMessage($utilisateur['first_name'], $heureActuelle);
                $motSalutation      = $estSoir ? 'Bonsoir' : 'Bonjour';
                ?>
                <h1 class="home-hello" aria-label="<?php echo $salutationAffichee; ?>">
                    <span><span data-i18n="<?php echo $estSoir ? 'hello_evening' : 'hello'; ?>"><?php echo $motSalutation; ?></span>, <?php echo htmlspecialchars($utilisateur['first_name']); ?></span>
                    <img src="/assets/home/wave-hand.png" alt="" width="26" height="26" class="wave-hand-svg" decoding="async">
                </h1>
                <p class="home-subtext" data-i18n="subtitle">
                    Signalez un incident en direct et suivez le traitement de vos dossiers.
                </p>
            </div>

            <div class="home-cta-row">
                <a href="/signaler" class="home-cta-report">
                    <?php echo afficherIcone('camera', 20); ?>
                    <span data-i18n="cta_report">Signaler un incident</span>
                </a>
                <a href="/sos" class="home-cta-sos">
                    <span class="sos-phone-ico" aria-hidden="true">
                        <svg viewBox="0 0 28 28" width="22" height="22" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                            <path d="M22 19.9v2.6a1.8 1.8 0 0 1-2 1.8 17.8 17.8 0 0 1-7.8-2.8 17.5 17.5 0 0 1-5.4-5.4A17.8 17.8 0 0 1 4 8.2a1.8 1.8 0 0 1 1.8-2h2.6a1.8 1.8 0 0 1 1.8 1.5c.1.9.3 1.7.6 2.5a1.8 1.8 0 0 1-.4 1.9l-1.1 1.1a14.4 14.4 0 0 0 5.4 5.4l1.1-1.1a1.8 1.8 0 0 1 1.9-.4c.8.3 1.6.5 2.5.6A1.8 1.8 0 0 1 22 19.9z" stroke="#27E792"/>
                            <text x="13.5" y="10.5" fill="#27E792" stroke="none" font-size="6.5" font-weight="800" font-family="Inter, sans-serif">SOS</text>
                        </svg>
                    </span>
                    <span data-i18n="cta_sos">SOS Urgence</span>
                </a>
            </div>
        </div>
    </header>

    <main class="home-body-v5">
        <?php
        if (!empty($derniereNotif)) {
            $nTone = $derniereNotif['tone'] ?: 'info';
        ?>
            <div class="home-live-notif home-live-notif-<?php echo htmlspecialchars($nTone); ?>">
                <span class="home-live-notif-ico">
                    <?php echo afficherIcone($derniereNotif['icon'] ?: 'bell', 18); ?>
                </span>
                <div class="home-live-notif-body">
                    <div class="home-live-notif-title"><?php echo htmlspecialchars($derniereNotif['title']); ?></div>
                    <?php if (!empty($derniereNotif['message'])) { ?>
                        <div class="home-live-notif-msg"><?php echo htmlspecialchars($derniereNotif['message']); ?></div>
                    <?php } ?>
                </div>
                <form method="POST" action="/alertes/<?php echo (int) $derniereNotif['id']; ?>/lire" style="margin:0;flex-shrink:0;">
                    <button type="submit" class="btn btn-sm <?php echo ($nTone === 'danger') ? 'btn-danger' : 'btn-primary'; ?>">Voir</button>
                </form>
            </div>
        <?php } ?>

        <div data-pwa-install-banner class="pwa-compact-banner">
            <div class="pwa-compact-left">
                <span class="pwa-compact-ico">
                    <?php echo afficherIcone('smartphone', 18); ?>
                </span>
                <div>
                    <div class="pwa-compact-title">Installer l'app AMAN Maroc</div>
                    <div class="pwa-compact-sub">Accès direct depuis votre iPhone ou Android</div>
                </div>
            </div>
            <button type="button" data-pwa-install-btn class="pwa-compact-btn">
                <?php echo afficherIcone('download', 14); ?>
                <span>Installer</span>
            </button>
        </div>

        <section class="home-cats-v5" aria-label="Catégories d'incidents">
            <a href="/carte?group=securite" class="home-cat-v5 cat-v5-securite" data-cat-filter="securite">
                <span class="cat-v5-ico"><?php echo afficherIcone('shield-check', 24); ?></span>
                <span class="cat-v5-text">
                    <span class="cat-v5-label" data-i18n="cat_securite">Sécurité</span>
                    <span class="cat-v5-sub" data-i18n="cat_securite_sub">Zones à risque &amp; alertes</span>
                </span>
                <span class="cat-v5-count"><?php echo (int) $compteurs['securite']; ?></span>
            </a>

            <a href="/carte?group=infrastructure" class="home-cat-v5 cat-v5-infrastructure" data-cat-filter="infrastructure">
                <span class="cat-v5-ico"><?php echo afficherIcone('traffic-cone', 24); ?></span>
                <span class="cat-v5-text">
                    <span class="cat-v5-label" data-i18n="cat_infrastructure">Voirie</span>
                    <span class="cat-v5-sub" data-i18n="cat_infrastructure_sub">Routes, éclairage &amp; eau</span>
                </span>
                <span class="cat-v5-count"><?php echo (int) $compteurs['infrastructure']; ?></span>
            </a>

            <a href="/carte?group=trafic" class="home-cat-v5 cat-v5-trafic" data-cat-filter="trafic">
                <span class="cat-v5-ico"><?php echo afficherIcone('car-front', 24); ?></span>
                <span class="cat-v5-text">
                    <span class="cat-v5-label" data-i18n="cat_trafic">Trafic</span>
                    <span class="cat-v5-sub" data-i18n="cat_trafic_sub">Accidents &amp; circulation</span>
                </span>
                <span class="cat-v5-count"><?php echo (int) $compteurs['trafic']; ?></span>
            </a>

            <a href="/meteo" class="home-cat-v5 cat-v5-meteo" data-cat-filter="meteo">
                <span class="cat-v5-ico"><?php echo afficherIcone('cloud-sun', 24); ?></span>
                <span class="cat-v5-text">
                    <span class="cat-v5-label" data-i18n="cat_meteo">Météo</span>
                    <span class="cat-v5-sub" data-i18n="cat_meteo_sub">Vigilance &amp; intempéries</span>
                </span>
                <span class="cat-v5-count"><?php echo (int) $compteurs['meteo']; ?></span>
            </a>
        </section>

        <section class="home-panel-v5 home-my-reports-panel" aria-labelledby="h-mine">
            <div class="home-panel-head">
                <h2 id="h-mine" class="home-panel-title">
                    <?php echo afficherIcone('file-text', 18, 'text-neon'); ?>
                    <span>Mes signalements</span>
                    <span class="home-count-chip"><?php echo $nbMesSignalements; ?></span>
                </h2>
                <a href="/mes-signalements" class="home-see-all">
                    <span>Voir tout</span>
                    <?php echo afficherIcone('arrow-right', 14); ?>
                </a>
            </div>

            <?php if (!empty($mesSignalements)) { ?>
                <div class="home-recent-list">
                    <?php
                    foreach ($mesSignalements as $mr) {
                        $stInfoMr = infosStatut($mr['status']);
                        $thumbMr  = urlMedia($mr['thumb_path'] ?? null);
                    ?>
                        <a href="/mes-signalements/<?php echo (int) $mr['id']; ?>/suivi" class="home-recent-item <?php echo ($mr['status'] === 'rejected') ? 'is-rejected-card' : ''; ?>">
                            <?php if ($thumbMr) { ?>
                                <img class="home-recent-thumb" src="<?php echo htmlspecialchars($thumbMr); ?>" alt="Photo de votre signalement" loading="lazy" width="76" height="64">
                            <?php } else { ?>
                                <span class="home-recent-thumb home-recent-fallback ico-<?php echo htmlspecialchars($mr['category_group']); ?>">
                                    <?php echo afficherIcone($mr['category_icon'] ?: 'map-pin', 22); ?>
                                </span>
                            <?php } ?>

                            <div class="home-recent-info">
                                <div class="home-recent-top-line">
                                    <div class="home-recent-title"><?php echo htmlspecialchars($mr['title']); ?></div>
                                    <span class="home-status-pill status-pill-<?php echo htmlspecialchars($mr['status']); ?>">
                                        <?php echo htmlspecialchars($stInfoMr['label']); ?>
                                    </span>
                                </div>
                                <div class="home-recent-meta">
                                    <?php echo afficherIcone('map-pin', 12); ?>
                                    <span><?php echo htmlspecialchars($mr['city_name']) . ' · ' . htmlspecialchars($mr['reference']) . ' · ' . tempsEcoule($mr['created_at']); ?></span>
                                </div>
                                <?php if ($mr['status'] === 'rejected' && !empty($mr['reject_reason'])) { ?>
                                    <div class="home-reject-note">
                                        <?php echo afficherIcone('x-circle', 12); ?>
                                        <span><?php echo htmlspecialchars($mr['reject_reason']); ?></span>
                                    </div>
                                <?php } ?>
                            </div>
                        </a>
                    <?php } ?>
                </div>
            <?php } else { ?>
                <div class="home-empty-inline">
                    <span>Vous n'avez encore envoyé aucun signalement avec ce compte.</span>
                    <a href="/signaler" class="btn btn-primary btn-sm">Signaler maintenant</a>
                </div>
            <?php } ?>
        </section>

        <div class="home-desktop-grid">
            <section class="home-panel-v5 home-map-panel" aria-labelledby="h-around">
                <div class="home-panel-head">
                    <h2 id="h-around" class="home-panel-title">
                        <?php echo afficherIcone('map-pin', 18, 'text-neon'); ?>
                        <span data-i18n="around_title">Incidents autour de vous</span>
                    </h2>

                    <div class="home-head-controls">
                        <label for="home-radius-select" class="sr-only">Rayon</label>
                        <select id="home-radius-select" class="home-radius-pill" data-home-radius>
                            <option value="2">Rayon : 2 km</option>
                            <option value="5" selected>Rayon : 5 km</option>
                            <option value="10">Rayon : 10 km</option>
                            <option value="25">Rayon : 25 km</option>
                        </select>
                    </div>
                </div>

                <div class="density-legend" aria-label="Niveaux de densité des signalements">
                    <div class="density-legend-items">
                        <span class="density-legend-item">
                            <span class="density-dot density-dot-low"></span>
                            <span data-i18n="density_low">1–2 Normal</span>
                        </span>
                        <span class="density-legend-item">
                            <span class="density-dot density-dot-medium"></span>
                            <span data-i18n="density_medium">3–4 Modéré</span>
                        </span>
                        <span class="density-legend-item">
                            <span class="density-dot density-dot-high"></span>
                            <span data-i18n="density_high">5+ Zone critique</span>
                        </span>
                    </div>
                </div>

                <div class="home-map-wrap">
                    <div id="home-around-map"
                         class="home-around-map"
                         data-lat="<?php echo (float) $ville['latitude']; ?>"
                         data-lng="<?php echo (float) $ville['longitude']; ?>"
                         data-zoom="<?php echo (int) $ville['default_zoom']; ?>"
                         data-city-id="<?php echo $villeId; ?>"
                         data-city-name="<?php echo htmlspecialchars($ville['name']); ?>"
                         role="region"
                         aria-label="Carte des incidents autour de <?php echo htmlspecialchars($ville['name']); ?>"></div>

                    <div class="home-map-ctrls">
                        <button type="button" class="home-map-ctrl-btn is-heat-active" data-home-heat title="Afficher / masquer la chaleur des zones critiques" aria-label="Carte thermique de densité" aria-pressed="true">
                            <?php echo afficherIcone('flame', 16); ?>
                        </button>
                        <button type="button" class="home-map-ctrl-btn" data-home-locate title="Centrer sur ma position" aria-label="Centrer sur ma position">
                            <?php echo afficherIcone('locate-fixed', 16); ?>
                        </button>
                        <button type="button" class="home-map-ctrl-btn" data-home-zoom-in title="Zoomer" aria-label="Zoomer">
                            <?php echo afficherIcone('plus', 16); ?>
                        </button>
                        <button type="button" class="home-map-ctrl-btn" data-home-zoom-out title="Dézoomer" aria-label="Dézoomer">
                            <?php echo afficherIcone('minus', 16); ?>
                        </button>
                    </div>

                    <div class="home-map-bottom-bar">
                        <div class="home-map-count-pill">
                            <?php echo afficherIcone('map-pin', 14, 'text-neon'); ?>
                            <span><strong data-home-verified-count><?php echo $totalVerifiesVille ?: count($homeMarkers); ?></strong> <span data-i18n="verified_incidents">vérifiés</span></span>
                        </div>

                        <a href="/carte" class="home-map-full-btn">
                            <?php echo afficherIcone('map', 14); ?>
                            <span data-i18n="see_full_map">Carte complète</span>
                            <?php echo afficherIcone('arrow-right', 14); ?>
                        </a>
                    </div>
                </div>
            </section>

            <section class="home-panel-v5 home-recent-panel" aria-labelledby="h-recent">
                <div class="home-panel-head mb-3">
                    <h2 id="h-recent" class="home-panel-title">
                        <?php echo afficherIcone('clock', 18, 'text-neon'); ?>
                        <span data-i18n="recent_title">Signalements publics récents</span>
                    </h2>
                    <a href="/carte" class="home-see-all">
                        <span data-i18n="see_all">Voir tout</span>
                        <?php echo afficherIcone('arrow-right', 14); ?>
                    </a>
                </div>

                <div class="home-recent-list">
                    <?php if (!empty($recentsPublics)) { ?>
                        <?php
                        foreach ($recentsPublics as $r) {
                            $stInfoR = infosStatut($r['status']);
                            $thumbR  = urlMedia($r['thumb_path'] ?? null);
                            $locText = !empty($r['address']) ? $r['address'] : $r['city_name'];
                        ?>
                            <a href="/incidents/<?php echo (int) $r['id']; ?>" class="home-recent-item">
                                <?php if ($thumbR) { ?>
                                    <img class="home-recent-thumb" src="<?php echo htmlspecialchars($thumbR); ?>" alt="" loading="lazy" width="76" height="64">
                                <?php } else { ?>
                                    <span class="home-recent-thumb home-recent-fallback ico-<?php echo htmlspecialchars($r['category_group']); ?>">
                                        <?php echo afficherIcone($r['category_icon'] ?: 'map-pin', 22); ?>
                                    </span>
                                <?php } ?>

                                <div class="home-recent-info">
                                    <div class="home-recent-top-line">
                                        <div class="home-recent-title"><?php echo htmlspecialchars($r['title']); ?></div>
                                        <span class="home-status-pill status-pill-<?php echo htmlspecialchars($r['status']); ?>">
                                            <?php echo htmlspecialchars($stInfoR['label']); ?>
                                        </span>
                                    </div>
                                    <div class="home-recent-meta">
                                        <?php echo afficherIcone('map-pin', 12); ?>
                                        <span><?php echo htmlspecialchars($locText); ?></span>
                                    </div>
                                    <div class="home-recent-meta">
                                        <?php echo afficherIcone('clock', 12); ?>
                                        <span><?php echo tempsEcoule($r['created_at']); ?></span>
                                        <span class="home-confirm-pill" data-confirmations-trigger="<?php echo (int) $r['id']; ?>" style="cursor:pointer" title="Cliquez pour voir qui a confirmé cet incident">
                                            <?php echo afficherIcone('users', 11); ?>
                                            <span><?php echo max(1, (int) $r['confirmations_count']); ?> confirmé(s)</span>
                                        </span>
                                    </div>
                                </div>
                            </a>
                        <?php } ?>
                    <?php } else { ?>
                        <div class="card card-muted" style="padding:18px;text-align:center;">
                            <p class="small muted">Aucun incident vérifié n'a encore été publié dans cette ville.</p>
                        </div>
                    <?php } ?>
                </div>

                <div class="home-desktop-quicklinks">
                    <a href="/mes-signalements" class="d-quick-card">
                        <?php echo afficherIcone('file-text', 18, 'text-neon'); ?>
                        <div>
                            <div class="d-quick-title" data-i18n="nav_my_reports">Mes signalements</div>
                            <div class="d-quick-sub" data-i18n="quick_track_sub">Suivre l'état de mes dossiers</div>
                        </div>
                        <?php echo afficherIcone('chevron-right', 16, 'muted'); ?>
                    </a>
                    <a href="/seismes" class="d-quick-card">
                        <?php echo afficherIcone('activity', 18, 'text-warning'); ?>
                        <div>
                            <div class="d-quick-title" data-i18n="nav_earthquakes">Séismes au Maroc</div>
                            <div class="d-quick-sub" data-i18n="quick_quake_sub">Données sismiques USGS</div>
                        </div>
                        <?php echo afficherIcone('chevron-right', 16, 'muted'); ?>
                    </a>
                </div>
            </section>
        </div>
    </main>
</div>

<script type="application/json" id="home-map-config"><?php echo json_encode(obtenirConfigCarte()); ?></script>
<script type="application/json" id="home-map-markers"><?php echo json_encode($homeMarkers); ?></script>
<?php require_once AMAN_ROOT . '/includes/footer_citoyen.php'; ?>
