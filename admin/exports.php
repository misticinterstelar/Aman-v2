<?php
/*
 * ============================================================================
 * FICHIER : admin/exports.php
 * RÔLE    : Exports CSV UTF-8 Excel (/admin/exports & /admin/exports/telecharger)
 * ============================================================================
 */
require_once dirname(__DIR__) . '/config/database.php';

$adminActuel = exigerStaff($pdo);

// Téléchargement direct du fichier CSV (fopen('php://output', 'w') + fputcsv())
if (($_GET['download'] ?? '') === '1') {
    $sqlCsv = "
        SELECT r.*, c.name AS category_name, c.`group` AS category_group, ci.name AS city_name
        FROM incident_reports r
        JOIN categories c ON c.id = r.category_id
        JOIN cities ci ON ci.id = r.city_id
        WHERE 1=1
    ";
    $paramsCsv = [];
    if (!empty($_GET['city_id'])) {
        $sqlCsv .= " AND r.city_id = ?";
        $paramsCsv[] = (int) $_GET['city_id'];
    }
    if (!empty($_GET['category_id'])) {
        $sqlCsv .= " AND r.category_id = ?";
        $paramsCsv[] = (int) $_GET['category_id'];
    }
    if (!empty($_GET['status'])) {
        $sqlCsv .= " AND r.status = ?";
        $paramsCsv[] = $_GET['status'];
    }
    if (!empty($_GET['from'])) {
        $sqlCsv .= " AND r.created_at >= ?";
        $paramsCsv[] = $_GET['from'] . ' 00:00:00';
    }
    if (!empty($_GET['to'])) {
        $sqlCsv .= " AND r.created_at <= ?";
        $paramsCsv[] = $_GET['to'] . ' 23:59:59';
    }
    $sqlCsv .= " ORDER BY r.id DESC";

    $stCsv = $pdo->prepare($sqlCsv);
    $stCsv->execute($paramsCsv);
    $lignesCsv = $stCsv->fetchAll();

    ecrireDansJournal('Export CSV téléchargé (' . count($lignesCsv) . ' lignes)');
    header('Content-Type: text/csv; charset=UTF-8');
    header('Content-Disposition: attachment; filename="aman-maroc-signalements-' . date('Y-m-d') . '.csv"');
    echo "\xEF\xBB\xBF";
    $out = fopen('php://output', 'w');
    fputcsv($out, ['ID', 'Référence', 'Titre', 'Catégorie', 'Groupe', 'Ville', 'Statut', 'Date création', 'Latitude', 'Longitude', 'Confirmations'], ';');
    foreach ($lignesCsv as $row) {
        $exact = !empty($_GET['exact_location']);
        fputcsv($out, [
            $row['id'],
            $row['reference'],
            $row['title'],
            $row['category_name'],
            $GROUPES_CATEGORIES[$row['category_group']] ?? $row['category_group'],
            $row['city_name'],
            infosStatut($row['status'])['label'],
            $row['created_at'],
            $exact ? $row['latitude'] : $row['public_latitude'],
            $exact ? $row['longitude'] : $row['public_longitude'],
            $row['confirmations_count'],
        ], ';');
    }
    fclose($out);
    exit;
}

$villes = $pdo->query("SELECT id, name FROM cities WHERE is_active = 1 ORDER BY name ASC")->fetchAll();
$cats   = $pdo->query("SELECT id, name FROM categories WHERE is_active = 1 ORDER BY sort_order ASC")->fetchAll();

$sqlEst = "SELECT COUNT(*) FROM incident_reports WHERE 1=1";
$pEst   = [];
if (!empty($_GET['city_id'])) {
    $sqlEst .= " AND city_id = ?";
    $pEst[] = (int) $_GET['city_id'];
}
if (!empty($_GET['category_id'])) {
    $sqlEst .= " AND category_id = ?";
    $pEst[] = (int) $_GET['category_id'];
}
if (!empty($_GET['status'])) {
    $sqlEst .= " AND status = ?";
    $pEst[] = $_GET['status'];
}
$stEst = $pdo->prepare($sqlEst);
$stEst->execute($pEst);
$nbEstime = (int) $stEst->fetchColumn();

$titreAdmin     = 'Exports de données (CSV)';
$sousTitreAdmin = 'Génération de fichiers CSV UTF-8 compatibles Excel';
$sectionAdmin   = 'exports';
require_once AMAN_ROOT . '/includes/header_admin.php';
?>
<div class="admin-grid-2">
    <section class="card stack-16">
        <div>
            <h2 class="t-section">Paramètres de l'export CSV</h2>
            <p class="t-secondary">Sélectionnez vos critères pour prévisualiser le volume ou télécharger directement le fichier CSV.</p>
        </div>
        <form method="GET" action="/admin/exports" class="stack-12">
            <div class="grid-2">
                <div class="field">
                    <label class="field-label">Ville</label>
                    <select name="city_id" class="select">
                        <option value="">Toutes les villes</option>
                        <?php foreach ($villes as $v) { ?><option value="<?php echo (int) $v['id']; ?>" <?php echo ((int) ($_GET['city_id'] ?? 0) === (int) $v['id']) ? 'selected' : ''; ?>><?php echo htmlspecialchars($v['name']); ?></option><?php } ?>
                    </select>
                </div>
                <div class="field">
                    <label class="field-label">Catégorie</label>
                    <select name="category_id" class="select">
                        <option value="">Toutes les catégories</option>
                        <?php foreach ($cats as $cat) { ?><option value="<?php echo (int) $cat['id']; ?>" <?php echo ((int) ($_GET['category_id'] ?? 0) === (int) $cat['id']) ? 'selected' : ''; ?>><?php echo htmlspecialchars($cat['name']); ?></option><?php } ?>
                    </select>
                </div>
            </div>
            <div class="field">
                <label class="field-label">Statut</label>
                <select name="status" class="select">
                    <option value="">Tous les statuts</option>
                    <?php foreach ($LIBELLES_STATUTS as $sk => $sl) { ?><option value="<?php echo $sk; ?>" <?php echo (($_GET['status'] ?? '') === $sk) ? 'selected' : ''; ?>><?php echo htmlspecialchars($sl); ?></option><?php } ?>
                </select>
            </div>
            <div class="row gap-8">
                <button type="submit" class="btn btn-secondary"><?php echo afficherIcone('refresh-cw', 16); ?> <span>Actualiser l'estimation (<?php echo $nbEstime; ?>)</span></button>
                <a href="/admin/exports" class="btn btn-ghost">Réinitialiser</a>
            </div>
        </form>

        <div class="divider"></div>

        <form method="GET" action="/admin/exports/telecharger" class="stack-12">
            <?php
            foreach (['city_id', 'category_id', 'status'] as $kEx) {
                if (!empty($_GET[$kEx])) {
            ?>
                <input type="hidden" name="<?php echo $kEx; ?>" value="<?php echo htmlspecialchars((string) $_GET[$kEx]); ?>">
            <?php
                }
            }
            ?>
            <label class="check-row"><input type="checkbox" name="exact_location" value="1"><span class="t-body">Inclure les coordonnées GPS exactes (réservé aux administrateurs)</span></label>
            <button type="submit" class="btn btn-success btn-lg btn-block"><?php echo afficherIcone('download', 18); ?> <span>Télécharger le fichier CSV (<?php echo $nbEstime; ?> lignes)</span></button>
        </form>
    </section>

    <section class="card stack-16">
        <h2 class="t-section">Structure et sécurité de l'export</h2>
        <div class="card card-muted stack-8">
            <div class="row-between"><span class="t-secondary">Lignes correspondantes</span><strong class="t-kpi" style="font-size:20px"><?php echo $nbEstime; ?></strong></div>
            <div class="row-between"><span class="t-secondary">Encodage</span><strong>UTF-8 avec BOM (Microsoft Excel)</strong></div>
            <div class="row-between"><span class="t-secondary">Séparateur</span><strong>Point-virgule (<code>;</code>)</strong></div>
        </div>
        <p class="t-secondary">Colonnes exportées : <code>ID</code>, <code>Référence</code>, <code>Titre</code>, <code>Catégorie</code>, <code>Groupe</code>, <code>Ville</code>, <code>Statut</code>, <code>Date création</code>, <code>Latitude</code>, <code>Longitude</code>, <code>Confirmations</code>.</p>
    </section>
</div>
<?php require_once AMAN_ROOT . '/includes/footer_admin.php'; ?>
