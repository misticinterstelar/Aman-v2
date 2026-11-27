<?php
/*
 * ============================================================================
 * FICHIER : index.php
 * RÔLE    : Page d'accueil publique AMAN Maroc (simple, claire et connectée à la BD)
 * ============================================================================
 */
require_once __DIR__ . '/config/database.php';

$uriCourante = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
if (AMAN_BASE !== '' && stripos($uriCourante, AMAN_BASE) === 0) {
    $uriCourante = substr($uriCourante, strlen(AMAN_BASE)) ?: '/';
}
if ($uriCourante !== '/' && $uriCourante !== '/index.php') {
    require __DIR__ . '/storage/router.php';
    exit;
}

if (!empty($_SESSION['user_id']) && empty($_GET['welcome'])) {
    rediriger('/accueil');
}

// Données réelles issues de la base de données (PDO)
$nbVillesActives = (int) $pdo->query("SELECT COUNT(*) FROM cities WHERE is_active = 1")->fetchColumn();
$nbPublies       = (int) $pdo->query("SELECT COUNT(*) FROM incident_reports WHERE status IN ('verified', 'in_progress', 'resolved')")->fetchColumn();
$nbResolus       = (int) $pdo->query("SELECT COUNT(*) FROM incident_reports WHERE status = 'resolved'")->fetchColumn();

$derniersPublics = $pdo->query("
    SELECT r.id, r.title, r.status, r.created_at, r.confirmations_count,
           c.name AS category_name, c.`group` AS category_group, c.icon AS category_icon,
           ci.name AS city_name
    FROM incident_reports r
    JOIN categories c ON c.id = r.category_id
    JOIN cities ci ON ci.id = r.city_id
    WHERE r.status IN ('verified', 'in_progress', 'resolved')
    ORDER BY r.id DESC
    LIMIT 4
")->fetchAll();

$titrePage  = 'Accueil';
$codePage   = 'welcome';
$masquerNav = true;
require_once AMAN_ROOT . '/includes/header_citoyen.php';
?>
<style>
    .lp-page {
        min-height: 100vh;
        display: flex;
        flex-direction: column;
        background: #081620;
        color: #F1F5F9;
    }
    .lp-header {
        background: #0A1B26;
        border-bottom: 1px solid #1A313E;
    }
    .lp-container {
        width: 100%;
        max-width: 1080px;
        margin: 0 auto;
        padding: 0 20px;
    }
    .lp-nav {
        height: 66px;
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 16px;
    }
    .lp-brand {
        display: inline-flex;
        align-items: center;
        gap: 10px;
        color: #F8FAFC;
        text-decoration: none;
        font-weight: 700;
        font-size: 16px;
        letter-spacing: 0.01em;
    }
    .lp-brand:hover { text-decoration: none; }
    .lp-brand svg { width: 32px; height: 32px; }
    .lp-brand small {
        display: block;
        font-size: 11px;
        font-weight: 400;
        color: #8CA5B0;
    }
    .lp-links {
        display: flex;
        align-items: center;
        gap: 22px;
    }
    .lp-links a {
        color: #B4C8D0;
        font-size: 13.5px;
        font-weight: 500;
        text-decoration: none;
    }
    .lp-links a:hover { color: #FFFFFF; text-decoration: none; }
    .lp-nav-right {
        display: flex;
        align-items: center;
        gap: 10px;
    }
    .lp-main {
        flex: 1;
        display: flex;
        align-items: center;
        padding: 44px 0 40px;
    }
    .lp-grid {
        display: grid;
        grid-template-columns: 1.12fr 0.88fr;
        gap: 44px;
        align-items: center;
    }
    .lp-kicker {
        display: inline-block;
        font-size: 12px;
        font-weight: 600;
        color: #27E792;
        margin-bottom: 12px;
        letter-spacing: 0.02em;
    }
    .lp-title {
        font-size: clamp(28px, 3.6vw, 40px);
        font-weight: 700;
        line-height: 1.18;
        letter-spacing: -0.02em;
        color: #FFFFFF;
        margin: 0 0 16px;
    }
    .lp-lead {
        font-size: 15.5px;
        line-height: 1.65;
        color: #9FB5BF;
        max-width: 520px;
        margin: 0 0 26px;
    }
    .lp-actions {
        display: flex;
        flex-wrap: wrap;
        gap: 12px;
        margin-bottom: 16px;
    }
    .lp-btn-primary {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        gap: 8px;
        height: 46px;
        padding: 0 22px;
        border-radius: 8px;
        background: #04B474;
        color: #FFFFFF;
        font-size: 14.5px;
        font-weight: 600;
        text-decoration: none;
        border: 1px solid #04B474;
        transition: background-color 0.15s ease;
    }
    .lp-btn-primary:hover { background: #039A63; color: #FFFFFF; text-decoration: none; }
    .lp-btn-secondary {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        gap: 8px;
        height: 46px;
        padding: 0 22px;
        border-radius: 8px;
        background: #0F232E;
        color: #E2EEF2;
        font-size: 14.5px;
        font-weight: 600;
        text-decoration: none;
        border: 1px solid #243E4C;
        transition: background-color 0.15s ease, border-color 0.15s ease;
    }
    .lp-btn-secondary:hover { background: #152E3C; border-color: #315365; color: #FFFFFF; text-decoration: none; }
    .lp-guest-link {
        display: inline-flex;
        align-items: center;
        gap: 6px;
        font-size: 13.5px;
        color: #8BA4AF;
        text-decoration: none;
    }
    .lp-guest-link:hover { color: #27E792; text-decoration: none; }
    .lp-stats {
        display: grid;
        grid-template-columns: repeat(3, minmax(0, 1fr));
        gap: 16px;
        margin-top: 32px;
        padding-top: 22px;
        border-top: 1px solid #18303D;
        max-width: 480px;
    }
    .lp-stat strong {
        display: block;
        font-size: 22px;
        font-weight: 700;
        color: #FFFFFF;
        line-height: 1.2;
    }
    .lp-stat span {
        font-size: 12px;
        color: #87A0AC;
    }
    .lp-feed {
        background: #0D202B;
        border: 1px solid #1E3846;
        border-radius: 12px;
        overflow: hidden;
    }
    .lp-feed-head {
        display: flex;
        align-items: center;
        justify-content: space-between;
        padding: 15px 18px;
        border-bottom: 1px solid #19313E;
        background: #0B1B25;
    }
    .lp-feed-head h2 {
        font-size: 14px;
        font-weight: 600;
        color: #F1F5F9;
        margin: 0;
    }
    .lp-feed-head a {
        font-size: 12.5px;
        color: #27E792;
        font-weight: 500;
        text-decoration: none;
    }
    .lp-feed-list {
        display: flex;
        flex-direction: column;
    }
    .lp-feed-item {
        display: flex;
        align-items: flex-start;
        gap: 12px;
        padding: 14px 18px;
        border-bottom: 1px solid #162C38;
        text-decoration: none;
        color: inherit;
        transition: background-color 0.14s ease;
    }
    .lp-feed-item:last-child { border-bottom: 0; }
    .lp-feed-item:hover { background: #122936; text-decoration: none; }
    .lp-feed-ico {
        width: 34px;
        height: 34px;
        border-radius: 8px;
        display: grid;
        place-items: center;
        flex-shrink: 0;
        margin-top: 2px;
    }
    .lp-feed-body { flex: 1; min-width: 0; }
    .lp-feed-title {
        font-size: 13.5px;
        font-weight: 600;
        color: #F1F5F9;
        white-space: nowrap;
        overflow: hidden;
        text-overflow: ellipsis;
        margin-bottom: 3px;
    }
    .lp-feed-meta {
        font-size: 12px;
        color: #89A2AE;
        display: flex;
        flex-wrap: wrap;
        gap: 6px;
        align-items: center;
    }
    .lp-feed-foot {
        padding: 12px 18px;
        background: #0B1B25;
        border-top: 1px solid #19313E;
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 10px;
        font-size: 12.5px;
        color: #8CA5B0;
    }
    .lp-feed-foot a {
        color: #E2EEF2;
        font-weight: 600;
        text-decoration: none;
        display: inline-flex;
        align-items: center;
        gap: 5px;
    }
    .lp-feed-foot a:hover { color: #27E792; }
    .lp-cats-bar {
        margin-top: 38px;
        display: grid;
        grid-template-columns: repeat(4, minmax(0, 1fr));
        gap: 12px;
    }
    .lp-cat-link {
        display: flex;
        align-items: center;
        gap: 11px;
        padding: 13px 15px;
        background: #0C1E28;
        border: 1px solid #1A3240;
        border-radius: 10px;
        color: #E5F0F4;
        text-decoration: none;
        transition: border-color 0.15s ease, background-color 0.15s ease;
    }
    .lp-cat-link:hover {
        border-color: #2B5164;
        background: #102633;
        text-decoration: none;
        color: #FFFFFF;
    }
    .lp-cat-link strong {
        display: block;
        font-size: 13.5px;
        font-weight: 600;
        line-height: 1.25;
    }
    .lp-cat-link small {
        display: block;
        font-size: 11.5px;
        color: #849EA9;
    }
    .lp-footer {
        border-top: 1px solid #172C38;
        padding: 16px 0;
        font-size: 12.5px;
        color: #79929E;
    }
    .lp-footer-inner {
        display: flex;
        align-items: center;
        justify-content: space-between;
        flex-wrap: wrap;
        gap: 12px;
    }
    .lp-footer-links {
        display: flex;
        align-items: center;
        gap: 16px;
        flex-wrap: wrap;
    }
    .lp-footer-links a { color: #90A8B3; text-decoration: none; }
    .lp-footer-links a:hover { color: #FFFFFF; }
    @media (max-width: 860px) {
        .lp-links { display: none; }
        .lp-main { padding: 28px 0 32px; }
        .lp-grid { grid-template-columns: 1fr; gap: 28px; }
        .lp-cats-bar { grid-template-columns: repeat(2, minmax(0, 1fr)); margin-top: 26px; }
    }
    @media (max-width: 480px) {
        .lp-actions { flex-direction: column; }
        .lp-btn-primary, .lp-btn-secondary { width: 100%; }
        .lp-cats-bar { grid-template-columns: 1fr; }
    }
</style>

<div class="lp-page">
    <header class="lp-header">
        <div class="lp-container">
            <div class="lp-nav">
                <a href="/?welcome=1" class="lp-brand">
                    <?php echo afficherLogo(); ?>
                    <span>
                        <span data-i18n="brand_top">AMAN</span> <span data-i18n="brand_sub_title">Maroc</span>
                        <small>Signalement citoyen</small>
                    </span>
                </a>

                <nav class="lp-links" aria-label="Navigation">
                    <a href="/carte" data-i18n="nav_map_full">Carte interactive</a>
                    <a href="/meteo" data-i18n="cat_meteo">Météo</a>
                    <a href="/seismes" data-i18n="nav_earthquakes">Séismes</a>
                    <a href="/sos" data-i18n="cta_sos">SOS Urgence</a>
                </nav>

                <div class="lp-nav-right">
                    <div class="home-lang-pill" role="group" aria-label="Langue">
                        <button type="button" class="lang-opt is-active" data-lang-btn="fr">FR</button>
                        <span class="lang-sep" aria-hidden="true">|</span>
                        <button type="button" class="lang-opt" data-lang-btn="en">EN</button>
                        <span class="lang-sep" aria-hidden="true">|</span>
                        <button type="button" class="lang-opt" data-lang-btn="ar">عربي</button>
                    </div>
                </div>
            </div>
        </div>
    </header>

    <main class="lp-main">
        <div class="lp-container">
            <div class="lp-grid">
                <div>
                    <span class="lp-kicker">Plateforme citoyenne au Maroc</span>
                    <h1 class="lp-title">Signalez les incidents de votre ville simplement.</h1>
                    <p class="lp-lead">
                        Route endommagée, panne d'éclairage, fuite d'eau ou accident : publiez un signalement géolocalisé avec photo et suivez son traitement en temps réel.
                    </p>

                    <div class="lp-actions">
                        <a href="/inscription" class="lp-btn-primary">
                            <?php echo afficherIcone('user-plus', 17); ?>
                            <span data-i18n="w_btn_start">Créer un compte</span>
                        </a>
                        <a href="/connexion" class="lp-btn-secondary">
                            <?php echo afficherIcone('log-in', 17); ?>
                            <span data-i18n="w_btn_login">Se connecter</span>
                        </a>
                    </div>

                    <a href="/carte" class="lp-guest-link">
                        <?php echo afficherIcone('map', 15); ?>
                        <span data-i18n="w_public_map">Consulter la carte publique sans compte</span>
                        <?php echo afficherIcone('arrow-right', 14); ?>
                    </a>

                    <div class="lp-stats" aria-label="Chiffres clés">
                        <div class="lp-stat">
                            <strong><?php echo $nbPublies; ?></strong>
                            <span>Incidents vérifiés</span>
                        </div>
                        <div class="lp-stat">
                            <strong><?php echo $nbVillesActives; ?></strong>
                            <span>Villes couvertes</span>
                        </div>
                        <div class="lp-stat">
                            <strong><?php echo $nbResolus; ?></strong>
                            <span>Dossiers résolus</span>
                        </div>
                    </div>
                </div>

                <aside class="lp-feed" aria-labelledby="lp-feed-title">
                    <div class="lp-feed-head">
                        <h2 id="lp-feed-title" data-i18n="recent_title">Signalements publics récents</h2>
                        <a href="/carte" data-i18n="see_all">Voir la carte</a>
                    </div>

                    <div class="lp-feed-list">
                        <?php if (!empty($derniersPublics)) { ?>
                            <?php foreach ($derniersPublics as $inc) { ?>
                                <a href="/incidents/<?php echo (int) $inc['id']; ?>" class="lp-feed-item">
                                    <span class="lp-feed-ico ico-<?php echo htmlspecialchars($inc['category_group']); ?>">
                                        <?php echo afficherIcone($inc['category_icon'] ?: 'map-pin', 17); ?>
                                    </span>
                                    <div class="lp-feed-body">
                                        <div class="lp-feed-title"><?php echo htmlspecialchars($inc['title']); ?></div>
                                        <div class="lp-feed-meta">
                                            <span><?php echo htmlspecialchars($inc['city_name']); ?></span>
                                            <span>·</span>
                                            <span><?php echo htmlspecialchars($inc['category_name']); ?></span>
                                            <span>·</span>
                                            <span><?php echo tempsEcoule($inc['created_at']); ?></span>
                                        </div>
                                    </div>
                                    <?php echo afficherBadgeStatut($inc['status']); ?>
                                </a>
                            <?php } ?>
                        <?php } else { ?>
                            <div style="padding:20px;color:#89A2AE;font-size:13px;">Aucun incident publié pour le moment.</div>
                        <?php } ?>
                    </div>

                    <div class="lp-feed-foot">
                        <span>Urgence immédiate ? Police 19 · SAMU 15 · Pompiers 150</span>
                        <a href="/sos">SOS <?php echo afficherIcone('phone', 13); ?></a>
                    </div>
                </aside>
            </div>

            <section class="lp-cats-bar" aria-label="Rubriques">
                <a href="/carte?group=securite" class="lp-cat-link">
                    <span class="lp-feed-ico ico-securite"><?php echo afficherIcone('shield-check', 18); ?></span>
                    <span>
                        <strong data-i18n="cat_securite">Sécurité</strong>
                        <small>Zones à risque</small>
                    </span>
                </a>
                <a href="/carte?group=infrastructure" class="lp-cat-link">
                    <span class="lp-feed-ico ico-infrastructure"><?php echo afficherIcone('traffic-cone', 18); ?></span>
                    <span>
                        <strong data-i18n="cat_voirie">Voirie</strong>
                        <small>Routes, eau et éclairage</small>
                    </span>
                </a>
                <a href="/carte?group=trafic" class="lp-cat-link">
                    <span class="lp-feed-ico ico-trafic"><?php echo afficherIcone('car-front', 18); ?></span>
                    <span>
                        <strong data-i18n="cat_trafic">Trafic</strong>
                        <small>Accidents et circulation</small>
                    </span>
                </a>
                <a href="/meteo" class="lp-cat-link">
                    <span class="lp-feed-ico ico-meteo"><?php echo afficherIcone('cloud-sun', 18); ?></span>
                    <span>
                        <strong data-i18n="cat_meteo">Météo</strong>
                        <small>Prévisions et vigilance</small>
                    </span>
                </a>
            </section>
        </div>
    </main>

    <footer class="lp-footer">
        <div class="lp-container">
            <div class="lp-footer-inner">
                <span>© <?php echo date('Y'); ?> AMAN Maroc — Plateforme citoyenne de signalement</span>
                <div class="lp-footer-links">
                    <a href="/carte">Carte</a>
                    <a href="/sos">Numéros SOS</a>
                    <a href="/conditions">Conditions</a>
                    <a href="/confidentialite">Confidentialité</a>
                </div>
            </div>
        </div>
    </footer>
</div>
<?php require_once AMAN_ROOT . '/includes/footer_citoyen.php'; ?>
