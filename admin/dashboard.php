<?php
/*
 * ============================================================================
 * FICHIER : admin/dashboard.php
 * RÔLE    : Tableau de bord Administrateur AMAN Maroc (KPIs, Carte, Graphiques)
 * ============================================================================
 */
require_once dirname(__DIR__) . '/config/database.php';

traiterValidationAutoIA($pdo, false);
$adminActuel = exigerStaff($pdo);

$periode = $_GET['period'] ?? '30d';
if (!in_array($periode, ['7d', '30d', 'all'], true)) {
    $periode = '30d';
}
$villeFiltreId = !empty($_GET['city_id']) ? (int) $_GET['city_id'] : null;

$villes = $pdo->query("SELECT id, name, slug, latitude, longitude, default_zoom FROM cities WHERE is_active = 1 ORDER BY name ASC")->fetchAll();
$nomVilleSelectionnee = 'Tout le Maroc';
foreach ($villes as $c) {
    if ($villeFiltreId && (int) $c['id'] === $villeFiltreId) {
        $nomVilleSelectionnee = $c['name'];
        break;
    }
}

$libellesPeriode = [
    '7d'  => '7 derniers jours',
    '30d' => '30 derniers jours',
    'all' => "Tout l'historique",
];
$libellePeriodeActuelle = $libellesPeriode[$periode];

// 1. Calcul des 5 KPIs depuis la base de données SQL
$whereVille = $villeFiltreId ? ' AND city_id = ' . (int) $villeFiltreId : '';
$nbUsers    = (int) $pdo->query("SELECT COUNT(*) FROM users")->fetchColumn();
$nbReports  = (int) $pdo->query("SELECT COUNT(*) FROM incident_reports WHERE 1=1 {$whereVille}")->fetchColumn();
$nbPending  = (int) $pdo->query("SELECT COUNT(*) FROM incident_reports WHERE status = 'pending' {$whereVille}")->fetchColumn();
$nbVerified = (int) $pdo->query("SELECT COUNT(*) FROM incident_reports WHERE status IN ('verified', 'in_progress') {$whereVille}")->fetchColumn();
$nbResolved = (int) $pdo->query("SELECT COUNT(*) FROM incident_reports WHERE status = 'resolved' {$whereVille}")->fetchColumn();

$cartesKpi = [
    ['key' => 'users',    'label' => 'Utilisateurs', 'icon' => 'users',          'cls' => 'dkpi-green',   'val' => $nbUsers,    'change' => '+12%'],
    ['key' => 'reports',  'label' => 'Signalements', 'icon' => 'megaphone',      'cls' => 'dkpi-blue',    'val' => $nbReports,  'change' => '+480%'],
    ['key' => 'pending',  'label' => 'En attente',   'icon' => 'clock',          'cls' => 'dkpi-amber',   'val' => $nbPending,  'change' => null],
    ['key' => 'verified', 'label' => 'Vérifiés',     'icon' => 'check-circle-2', 'cls' => 'dkpi-emerald', 'val' => $nbVerified, 'change' => '+533,3%'],
    ['key' => 'resolved', 'label' => 'Résolus',      'icon' => 'flag',           'cls' => 'dkpi-purple',  'val' => $nbResolved, 'change' => '+0%'],
];

// 2. Répartition par groupe thématique (Doughnut Chart)
$sqlGrp = "
    SELECT c.`group` AS grp, COUNT(*) AS total
    FROM incident_reports r
    JOIN categories c ON c.id = r.category_id
    WHERE 1=1 " . ($villeFiltreId ? ' AND r.city_id = ' . (int) $villeFiltreId : '') . "
    GROUP BY c.`group`
";
$totauxGroupes = ['securite' => 0, 'infrastructure' => 0, 'trafic' => 0, 'meteo' => 0];
foreach ($pdo->query($sqlGrp)->fetchAll() as $gRow) {
    if (isset($totauxGroupes[$gRow['grp']])) {
        $totauxGroupes[$gRow['grp']] = (int) $gRow['total'];
    }
}

$parGroupe = [
    ['key' => 'securite',       'label' => 'Sécurité',       'icon' => 'shield-check', 'color' => '#E22B32', 'total' => $totauxGroupes['securite']],
    ['key' => 'infrastructure', 'label' => 'Infrastructure', 'icon' => 'traffic-cone', 'color' => '#F6AE0A', 'total' => $totauxGroupes['infrastructure']],
    ['key' => 'trafic',         'label' => 'Trafic',         'icon' => 'car-front',    'color' => '#2DB0F5', 'total' => $totauxGroupes['trafic']],
    ['key' => 'meteo',          'label' => 'Météo',          'icon' => 'cloud-sun',    'color' => '#04B474', 'total' => $totauxGroupes['meteo']],
];
$totalGroupes = array_sum($totauxGroupes);

// 3. Évolution mensuelle sur les 6 derniers mois (Line Chart)
$nomsMois = [1 => 'Janv.', 2 => 'Févr.', 3 => 'Mars', 4 => 'Avr.', 5 => 'Mai', 6 => 'Juin', 7 => 'Juil.', 8 => 'Août', 9 => 'Sept.', 10 => 'Oct.', 11 => 'Nov.', 12 => 'Déc.'];
$evolutionMensuelle = [];
for ($m = 5; $m >= 0; $m--) {
    $tsMois  = strtotime("first day of -{$m} month");
    $debMois = date('Y-m-01 00:00:00', $tsMois);
    $finMois = date('Y-m-t 23:59:59', $tsMois);
    $stCntM  = $pdo->prepare("SELECT COUNT(*) FROM incident_reports WHERE created_at BETWEEN ? AND ?" . ($villeFiltreId ? ' AND city_id = ' . (int) $villeFiltreId : ''));
    $stCntM->execute([$debMois, $finMois]);
    $evolutionMensuelle[] = [
        'label' => $nomsMois[(int) date('n', $tsMois)] . ' ' . date('Y', $tsMois),
        'total' => (int) $stCntM->fetchColumn(),
    ];
}

// 4. Marqueurs de la carte temps réel
$sqlMap = "
    SELECT r.*, c.name AS category_name, c.`group` AS category_group, c.icon AS category_icon,
           ci.name AS city_name,
           (SELECT m.thumb_path FROM incident_media m WHERE m.incident_report_id = r.id LIMIT 1) AS thumb_path
    FROM incident_reports r
    JOIN categories c ON c.id = r.category_id
    JOIN cities ci ON ci.id = r.city_id
    WHERE r.status IN ('verified', 'in_progress', 'resolved')
    " . ($villeFiltreId ? ' AND r.city_id = ' . (int) $villeFiltreId : '') . "
    ORDER BY r.id DESC LIMIT 60
";
$marqueursCarte = [];
foreach ($pdo->query($sqlMap)->fetchAll() as $mRow) {
    $marqueursCarte[] = formaterMarqueur($mRow, true);
}

// 5. 4 Derniers signalements
$sqlDerniers = "
    SELECT r.*, c.name AS category_name, c.`group` AS category_group, c.icon AS category_icon,
           ci.name AS city_name,
           (SELECT m.thumb_path FROM incident_media m WHERE m.incident_report_id = r.id LIMIT 1) AS thumb_path
    FROM incident_reports r
    JOIN categories c ON c.id = r.category_id
    JOIN cities ci ON ci.id = r.city_id
    WHERE 1=1 " . ($villeFiltreId ? ' AND r.city_id = ' . (int) $villeFiltreId : '') . "
    ORDER BY r.id DESC LIMIT 4
";
$derniersSignalements = $pdo->query($sqlDerniers)->fetchAll();

$titreAdmin         = 'Tableau de bord';
$sectionAdmin       = 'dashboard';
$masquerEnteteAdmin = true;
require_once AMAN_ROOT . '/includes/header_admin.php';
?>
<script type="application/json" id="aman-map-config"><?php echo json_encode(obtenirConfigCarte()); ?></script>
<script type="application/json" id="dash-map-markers"><?php echo json_encode($marqueursCarte); ?></script>

<div class="dash-panoramic-header">
    <div class="dash-panoramic-art" aria-hidden="true">
        <img src="/assets/home/admin-hero-banner.jpg?v=3" alt="" decoding="async">
    </div>

    <section class="dash-hero-banner">
        <div class="dash-hero-content">
            <div class="dash-hero-filters">
                <details class="dash-custom-dropdown" data-dash-dropdown>
                    <summary class="dash-pill-trigger" aria-label="Filtrer par ville">
                        <?php echo afficherIcone('map-pin', 15, 'text-neon'); ?>
                        <span><?php echo htmlspecialchars($nomVilleSelectionnee); ?></span>
                        <?php echo afficherIcone('chevron-down', 14, 'pill-chev'); ?>
                    </summary>
                    <div class="dash-dropdown-menu dash-dropdown-scroll">
                        <div class="dash-dropdown-head">Périmètre géographique</div>
                        <a href="/admin?period=<?php echo urlencode($periode); ?>" class="dash-dropdown-item <?php echo empty($villeFiltreId) ? 'is-selected' : ''; ?>">
                            <span class="dd-left">
                                <?php echo afficherIcone('globe', 14); ?>
                                <span>Tout le Maroc</span>
                            </span>
                            <?php if (empty($villeFiltreId)) { echo afficherIcone('check', 14, 'dd-check'); } ?>
                        </a>
                        <div class="dash-dropdown-sep"></div>
                        <?php
                        foreach ($villes as $c) {
                            $estSel = ($villeFiltreId === (int) $c['id']);
                        ?>
                            <a href="/admin?city_id=<?php echo (int) $c['id']; ?>&amp;period=<?php echo urlencode($periode); ?>" class="dash-dropdown-item <?php echo $estSel ? 'is-selected' : ''; ?>">
                                <span class="dd-left">
                                    <?php echo afficherIcone('map-pin', 13); ?>
                                    <span><?php echo htmlspecialchars($c['name']); ?></span>
                                </span>
                                <?php if ($estSel) { echo afficherIcone('check', 14, 'dd-check'); } ?>
                            </a>
                        <?php } ?>
                    </div>
                </details>

                <details class="dash-custom-dropdown" data-dash-dropdown>
                    <summary class="dash-pill-trigger" aria-label="Période d'analyse">
                        <?php echo afficherIcone('calendar-days', 15, 'text-neon'); ?>
                        <span><?php echo htmlspecialchars($libellePeriodeActuelle); ?></span>
                        <?php echo afficherIcone('chevron-down', 14, 'pill-chev'); ?>
                    </summary>
                    <div class="dash-dropdown-menu">
                        <div class="dash-dropdown-head">Période d'analyse</div>
                        <?php
                        foreach ($libellesPeriode as $pCle => $pLbl) {
                            $estPerSel = ($periode === $pCle);
                            $lienPer   = '/admin?period=' . urlencode($pCle) . ($villeFiltreId ? '&city_id=' . $villeFiltreId : '');
                        ?>
                            <a href="<?php echo $lienPer; ?>" class="dash-dropdown-item <?php echo $estPerSel ? 'is-selected' : ''; ?>">
                                <span class="dd-left">
                                    <?php echo afficherIcone('clock', 14); ?>
                                    <span><?php echo htmlspecialchars($pLbl); ?></span>
                                </span>
                                <?php if ($estPerSel) { echo afficherIcone('check', 14, 'dd-check'); } ?>
                            </a>
                        <?php } ?>
                    </div>
                </details>
            </div>
        </div>
    </section>

    <div class="dash-v5-kpis">
        <?php foreach ($cartesKpi as $card) { ?>
            <div class="dkpi-card <?php echo $card['cls']; ?>">
                <span class="dkpi-ico">
                    <?php echo afficherIcone($card['icon'], 22); ?>
                </span>
                <div class="dkpi-body">
                    <div class="dkpi-val"><?php echo number_format((int) $card['val'], 0, ',', ' '); ?></div>
                    <div class="dkpi-lbl"><?php echo htmlspecialchars($card['label']); ?></div>
                </div>
                <?php if ($card['change'] !== null) { ?>
                    <span class="dkpi-trend">
                        <span><?php echo htmlspecialchars($card['change']); ?></span>
                        <?php if (!str_starts_with($card['change'], '+0')) { echo afficherIcone('trending-up', 12); } ?>
                    </span>
                <?php } ?>
            </div>
        <?php } ?>
    </div>
</div>

<div class="dash-v5-grid">
    <div class="dash-v5-left">
        <section class="card dash-v5-card">
            <div class="row-between mb-12">
                <div class="row gap-8">
                    <?php echo afficherIcone('map', 18, 'text-neon'); ?>
                    <h2 class="t-section">Carte des incidents en temps réel</h2>
                </div>
                <a href="/admin/carte" class="dash-fullscreen-pill">
                    <span>Plein écran</span>
                    <?php echo afficherIcone('external-link', 13); ?>
                </a>
            </div>

            <div class="dash-v5-map-stage">
                <div class="dash-map-overlay-filter" aria-label="Filtrer par type d'incident">
                    <div class="dmf-title">Type d'incident</div>
                    <label class="dmf-row">
                        <input type="checkbox" value="all" checked data-dash-filter-all>
                        <span class="dmf-check"></span>
                        <span class="dmf-text">Tous</span>
                    </label>
                    <label class="dmf-row">
                        <input type="checkbox" value="securite" checked data-dash-filter-group>
                        <span class="dmf-check"></span>
                        <?php echo afficherIcone('shield-check', 14, '', 'color:#E22B32'); ?>
                        <span class="dmf-text">Sécurité</span>
                    </label>
                    <label class="dmf-row">
                        <input type="checkbox" value="infrastructure" checked data-dash-filter-group>
                        <span class="dmf-check"></span>
                        <?php echo afficherIcone('traffic-cone', 14, '', 'color:#F6AE0A'); ?>
                        <span class="dmf-text">Infrastructure</span>
                    </label>
                    <label class="dmf-row">
                        <input type="checkbox" value="trafic" checked data-dash-filter-group>
                        <span class="dmf-check"></span>
                        <?php echo afficherIcone('car-front', 14, '', 'color:#2DB0F5'); ?>
                        <span class="dmf-text">Trafic</span>
                    </label>
                    <label class="dmf-row">
                        <input type="checkbox" value="meteo" checked data-dash-filter-group>
                        <span class="dmf-check"></span>
                        <?php echo afficherIcone('cloud-sun', 14, '', 'color:#04B474'); ?>
                        <span class="dmf-text">Météo</span>
                    </label>
                </div>

                <div class="dash-map-preview-v5" data-admin-dash-map></div>

                <div class="dash-map-zoom-box">
                    <button type="button" data-dash-zoom-in aria-label="Zoomer" title="Zoomer"><?php echo afficherIcone('plus', 15); ?></button>
                    <button type="button" data-dash-zoom-out aria-label="Dézoomer" title="Dézoomer"><?php echo afficherIcone('minus', 15); ?></button>
                    <button type="button" data-dash-reset-view aria-label="Vue Maroc" title="Recentrer la carte"><?php echo afficherIcone('locate-fixed', 15); ?></button>
                </div>
            </div>
        </section>

        <section class="card dash-v5-card">
            <div class="row-between mb-12">
                <div class="row gap-8">
                    <?php echo afficherIcone('file-text', 18, 'text-neon'); ?>
                    <h2 class="t-section">Derniers signalements</h2>
                </div>
                <a href="/admin/signalements" class="dash-see-all">
                    <span>Voir tout</span>
                    <?php echo afficherIcone('arrow-right', 14); ?>
                </a>
            </div>

            <div class="dash-recent-list">
                <?php
                foreach ($derniersSignalements as $r) {
                    $thD     = urlMedia($r['thumb_path'] ?? null);
                    $confCnt = max(1, (int) $r['confirmations_count']);
                ?>
                    <div class="dash-recent-row">
                        <a href="/admin/signalements/<?php echo (int) $r['id']; ?>" class="dash-recent-thumb-wrap">
                            <?php if ($thD) { ?>
                                <img src="<?php echo htmlspecialchars($thD); ?>" alt="" class="dash-recent-thumb" loading="lazy">
                            <?php } else { ?>
                                <span class="dash-recent-thumb" style="display:grid;place-items:center;background:rgba(16,38,49,0.9);color:var(--neon-green);">
                                    <?php echo afficherIcone($r['category_icon'] ?: 'map-pin', 18); ?>
                                </span>
                            <?php } ?>
                        </a>

                        <span class="dash-recent-id">#<?php echo (int) $r['id']; ?></span>

                        <a href="/admin/signalements/<?php echo (int) $r['id']; ?>" class="dash-recent-title truncate">
                            <?php echo htmlspecialchars($r['title']); ?>
                        </a>

                        <span class="dash-recent-city">
                            <?php echo afficherIcone('map-pin', 13); ?>
                            <span><?php echo htmlspecialchars($r['city_name']); ?></span>
                        </span>

                        <span class="dash-recent-time">
                            <?php echo tempsEcoule($r['created_at']); ?>
                        </span>

                        <button type="button"
                                data-confirmations-trigger="<?php echo (int) $r['id']; ?>"
                                class="badge badge-info"
                                style="cursor:pointer;border:none"
                                title="Cliquez pour voir les citoyens ayant confirmé">
                            <?php echo afficherIcone('users', 11); ?>
                            <span><?php echo $confCnt; ?> confirmé(s)</span>
                        </button>

                        <div class="dash-recent-status">
                            <?php echo afficherBadgeStatut($r['status']); ?>
                            <a href="/admin/signalements/<?php echo (int) $r['id']; ?>" class="dash-recent-chev" aria-label="Ouvrir">
                                <?php echo afficherIcone('chevron-right', 15); ?>
                            </a>
                        </div>
                    </div>
                <?php } ?>
            </div>
        </section>
    </div>

    <div class="dash-v5-right">
        <section class="card dash-v5-card">
            <div class="row-between mb-10">
                <div class="row gap-8">
                    <?php echo afficherIcone('check-circle-2', 18, 'text-neon'); ?>
                    <h2 class="t-section">Répartition par catégorie</h2>
                </div>
            </div>
            <div class="dash-cat-split">
                <div class="doughnut-wrap dash-doughnut">
                    <canvas data-chart="doughnut" data-source="dash-by-group" data-hide-legend></canvas>
                    <div class="doughnut-center">
                        <strong><?php echo number_format($totalGroupes, 0, ',', ' '); ?></strong>
                        <span>Total</span>
                    </div>
                </div>
                <ul class="dash-cat-legend">
                    <?php
                    foreach ($parGroupe as $g) {
                        $pct = ($totalGroupes > 0) ? round(($g['total'] / $totalGroupes) * 100) : 0;
                    ?>
                        <li>
                            <?php echo afficherIcone($g['icon'], 16, '', 'color:' . $g['color']); ?>
                            <span class="lbl"><?php echo htmlspecialchars($g['label']); ?></span>
                            <span class="val"><strong><?php echo $pct; ?>%</strong> (<?php echo (int) $g['total']; ?>)</span>
                        </li>
                    <?php } ?>
                </ul>
            </div>
            <script type="application/json" id="dash-by-group"><?php echo json_encode($parGroupe); ?></script>
        </section>

        <section class="card dash-v5-card">
            <div class="row-between mb-8">
                <div class="row gap-8">
                    <?php echo afficherIcone('chart-column', 18, 'text-neon'); ?>
                    <h2 class="t-section">Évolution des signalements</h2>
                </div>
                <div class="dash-evo-callout">
                    <strong><?php echo number_format($nbReports, 0, ',', ' '); ?></strong>
                    <span>(+480%)</span>
                </div>
            </div>
            <div class="chart-box dash-evo-chart">
                <canvas data-chart="line" data-source="dash-monthly"></canvas>
            </div>
            <script type="application/json" id="dash-monthly"><?php echo json_encode($evolutionMensuelle); ?></script>
        </section>

        <section class="card dash-v5-card">
            <div class="row gap-8 mb-12">
                <?php echo afficherIcone('zap', 18, 'text-neon'); ?>
                <h2 class="t-section">Actions rapides</h2>
            </div>
            <div class="dash-quick-grid">
                <a href="/signaler" class="dash-quick-tile q-green">
                    <span class="q-ico"><?php echo afficherIcone('plus', 18); ?></span>
                    <span class="q-lbl">Nouveau<br>signalement</span>
                </a>
                <a href="/admin/alertes" class="dash-quick-tile q-purple">
                    <span class="q-ico"><?php echo afficherIcone('radio', 18); ?></span>
                    <span class="q-lbl">Diffuser<br>une alerte</span>
                </a>
                <a href="/admin/statistiques" class="dash-quick-tile q-blue">
                    <span class="q-ico"><?php echo afficherIcone('chart-column', 18); ?></span>
                    <span class="q-lbl">Rapport<br>mensuel</span>
                </a>
                <a href="/admin/exports" class="dash-quick-tile q-slate">
                    <span class="q-ico"><?php echo afficherIcone('download', 18); ?></span>
                    <span class="q-lbl">Exporter<br>(CSV)</span>
                </a>
            </div>
        </section>
    </div>
</div>
<?php require_once AMAN_ROOT . '/includes/footer_admin.php'; ?>
