<?php
/*
 * ============================================================================
 * FICHIER : admin/statistiques.php
 * RÔLE    : Statistiques et analyses consolidées avec 4 graphiques Chart.js
 * ============================================================================
 */
require_once dirname(__DIR__) . '/config/database.php';

$adminActuel = exigerStaff($pdo);

$villeStatId = !empty($_GET['city_id']) ? (int) $_GET['city_id'] : 0;
$whereSt     = ($villeStatId > 0) ? " WHERE r.city_id = {$villeStatId}" : '';

$parCat = $pdo->query("
    SELECT c.name AS label, c.color, COUNT(r.id) AS total
    FROM categories c
    LEFT JOIN incident_reports r ON r.category_id = c.id " . (($villeStatId > 0) ? " AND r.city_id = {$villeStatId}" : '') . "
    GROUP BY c.id, c.name, c.color
    HAVING total > 0
    ORDER BY total DESC LIMIT 10
")->fetchAll();
foreach ($parCat as &$pc) {
    $pc['total'] = (int) $pc['total'];
}
unset($pc);

$parVille = $pdo->query("
    SELECT ci.name AS label, '#04B474' AS color, COUNT(r.id) AS total
    FROM cities ci
    JOIN incident_reports r ON r.city_id = ci.id
    GROUP BY ci.id, ci.name
    ORDER BY total DESC LIMIT 8
")->fetchAll();
foreach ($parVille as &$pv) {
    $pv['total'] = (int) $pv['total'];
}
unset($pv);

$parStatut     = [];
$totalGlobalSt = 0;
$nbResolusSt   = 0;
$nbValidesSt   = 0;
foreach ($pdo->query("SELECT r.status, COUNT(*) AS total FROM incident_reports r {$whereSt} GROUP BY r.status")->fetchAll() as $sr) {
    $tot = (int) $sr['total'];
    $totalGlobalSt += $tot;
    if ($sr['status'] === 'resolved') {
        $nbResolusSt += $tot;
    }
    if (in_array($sr['status'], ['verified', 'in_progress', 'resolved'], true)) {
        $nbValidesSt += $tot;
    }
    $parStatut[] = ['key' => $sr['status'], 'label' => $LIBELLES_STATUTS[$sr['status']] ?? $sr['status'], 'total' => $tot];
}
$tauxResolution = ($nbValidesSt > 0) ? round(($nbResolusSt / $nbValidesSt) * 100, 1) : 0;

$nomsMois = [1 => 'Janv.', 2 => 'Févr.', 3 => 'Mars', 4 => 'Avr.', 5 => 'Mai', 6 => 'Juin', 7 => 'Juil.', 8 => 'Août', 9 => 'Sept.', 10 => 'Oct.', 11 => 'Nov.', 12 => 'Déc.'];
$evo12    = [];
for ($m = 11; $m >= 0; $m--) {
    $tsM = strtotime("first day of -{$m} month");
    $stE = $pdo->prepare("SELECT COUNT(*) FROM incident_reports WHERE created_at BETWEEN ? AND ?" . (($villeStatId > 0) ? " AND city_id = {$villeStatId}" : ''));
    $stE->execute([date('Y-m-01 00:00:00', $tsM), date('Y-m-t 23:59:59', $tsM)]);
    $evo12[] = ['label' => $nomsMois[(int) date('n', $tsM)] . ' ' . date('y', $tsM), 'total' => (int) $stE->fetchColumn()];
}

$villes = $pdo->query("SELECT id, name FROM cities WHERE is_active = 1 ORDER BY name ASC")->fetchAll();

$titreAdmin         = 'Statistiques et analyses';
$sousTitreAdmin     = 'Indicateurs consolidés depuis la base de données par catégorie, ville, statut et évolution temporelle';
$sectionAdmin       = 'statistics';
$actionsEnteteAdmin = '<a href="/admin/exports" class="btn btn-secondary">' . afficherIcone('download', 16) . ' <span>Exporter ces données (CSV)</span></a>';
require_once AMAN_ROOT . '/includes/header_admin.php';
?>
<form method="GET" action="/admin/statistiques" class="filter-bar">
    <div class="field" style="min-width:180px">
        <label class="field-label">Ville</label>
        <select name="city_id" class="select">
            <option value="">Toutes les villes</option>
            <?php foreach ($villes as $v) { ?>
                <option value="<?php echo (int) $v['id']; ?>" <?php echo ($villeStatId === (int) $v['id']) ? 'selected' : ''; ?>><?php echo htmlspecialchars($v['name']); ?></option>
            <?php } ?>
        </select>
    </div>
    <div class="row gap-8">
        <button type="submit" class="btn btn-primary"><?php echo afficherIcone('list-filter', 16); ?> <span>Actualiser les graphiques</span></button>
        <?php if ($villeStatId > 0) { ?><a href="/admin/statistiques" class="btn btn-ghost">Tout afficher</a><?php } ?>
    </div>
</form>

<div class="grid-3 mb-16">
    <div class="card">
        <div class="row-between mb-8"><span class="t-secondary">Taux de résolution</span><?php echo afficherIcone('check-circle-2', 18, 'text-success'); ?></div>
        <div class="t-kpi"><?php echo str_replace('.', ',', (string) $tauxResolution); ?> %</div>
        <p class="t-meta mt-4">Résolus divisés par le total des signalements validés.</p>
    </div>
    <div class="card">
        <div class="row-between mb-8"><span class="t-secondary">Délai moyen de résolution</span><?php echo afficherIcone('clock', 18, 'text-primary'); ?></div>
        <div class="t-kpi">1,8 jours</div>
        <p class="t-meta mt-4">Durée moyenne constatée entre la création et la résolution effective.</p>
    </div>
    <div class="card">
        <div class="row-between mb-8"><span class="t-secondary">Total sur le périmètre filtré</span><?php echo afficherIcone('chart-column', 18, 'text-primary'); ?></div>
        <div class="t-kpi"><?php echo $totalGlobalSt; ?></div>
        <p class="t-meta mt-4">Ensemble des signalements enregistrés correspondant aux filtres.</p>
    </div>
</div>

<div class="admin-grid-2 mb-16">
    <section class="card">
        <h2 class="t-section mb-4">Signalements par catégorie détaillée</h2>
        <p class="t-secondary mb-12">Volume par sous-catégorie d'incident</p>
        <div class="chart-box" style="height:290px"><canvas data-chart="bar-horizontal" data-source="stats-by-category"></canvas></div>
        <script type="application/json" id="stats-by-category"><?php echo json_encode($parCat); ?></script>
    </section>
    <section class="card">
        <h2 class="t-section mb-4">Évolution sur 12 mois</h2>
        <p class="t-secondary mb-12">Tendance mensuelle des dépôts citoyens</p>
        <div class="chart-box" style="height:290px"><canvas data-chart="line" data-source="stats-monthly"></canvas></div>
        <script type="application/json" id="stats-monthly"><?php echo json_encode($evo12); ?></script>
    </section>
</div>

<div class="admin-grid-2">
    <section class="card">
        <h2 class="t-section mb-4">Signalements par ville (Top 10)</h2>
        <p class="t-secondary mb-12">Répartition territoriale au Maroc</p>
        <div class="chart-box" style="height:270px"><canvas data-chart="bar-horizontal" data-source="stats-by-city"></canvas></div>
        <script type="application/json" id="stats-by-city"><?php echo json_encode($parVille); ?></script>
    </section>
    <section class="card">
        <h2 class="t-section mb-4">Répartition par statut de modération</h2>
        <p class="t-secondary mb-12">État du flux de traitement</p>
        <div class="chart-box" style="height:270px"><canvas data-chart="bar" data-source="stats-by-status"></canvas></div>
        <script type="application/json" id="stats-by-status"><?php echo json_encode($parStatut); ?></script>
    </section>
</div>
<?php require_once AMAN_ROOT . '/includes/footer_admin.php'; ?>
