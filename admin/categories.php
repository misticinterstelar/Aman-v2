<?php
/*
 * ============================================================================
 * FICHIER : admin/categories.php
 * RÔLE    : Gestion des catégories d'incidents (/admin/categories)
 * ============================================================================
 */
require_once dirname(__DIR__) . '/config/database.php';

$adminActuel = exigerStaff($pdo);
$idItem      = (int) ($_GET['id'] ?? 0);

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    $actPost = $_POST['admin_action'] ?? ($_GET['post_action'] ?? '');

    if ($actPost === 'category_store') {
        $nomCat = trim((string) ($_POST['name'] ?? ''));
        if ($nomCat !== '') {
            $slug = strtolower(preg_replace('/[^a-z0-9]+/i', '-', $nomCat)) . '-' . rand(10, 99);
            $pdo->prepare("INSERT INTO categories (name, slug, `group`, icon, color, description, is_sensitive, is_active, sort_order) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)")
                ->execute([
                    $nomCat,
                    $slug,
                    $_POST['group'] ?? 'infrastructure',
                    $_POST['icon'] ?? 'map-pin',
                    $_POST['color'] ?? '#04B474',
                    trim((string) ($_POST['description'] ?? '')),
                    !empty($_POST['is_sensitive']) ? 1 : 0,
                    !empty($_POST['is_active']) ? 1 : 0,
                    (int) ($_POST['sort_order'] ?? 10)
                ]);
            ecrireDansJournal("Création de la catégorie : {$nomCat}");
            definirFlash('success', 'Nouvelle catégorie ajoutée.');
        }
        rediriger('/admin/categories');
    }

    if ($actPost === 'category_delete' && $idItem > 0) {
        $pdo->prepare("UPDATE categories SET is_active = CASE WHEN is_active = 1 THEN 0 ELSE 1 END WHERE id = ?")->execute([$idItem]);
        definirFlash('success', 'Statut de la catégorie modifié.');
        rediriger('/admin/categories');
    }
}

$cats = $pdo->query("SELECT c.*, (SELECT COUNT(*) FROM incident_reports r WHERE r.category_id = c.id) AS incident_reports_count FROM categories c ORDER BY c.sort_order ASC, c.id ASC")->fetchAll();
$iconesDispo = ['shield-alert', 'users', 'flame', 'octagon-alert', 'construction', 'droplets', 'zap', 'lightbulb-off', 'trash-2', 'car-front', 'traffic-cone', 'waves', 'cloud-rain', 'wind', 'activity', 'map-pin'];

$titreAdmin     = 'Gestion des catégories';
$sousTitreAdmin = 'Catégories de signalements, icônes Lucide, couleurs sémantiques et confidentialité des coordonnées';
$sectionAdmin   = 'categories';
require_once AMAN_ROOT . '/includes/header_admin.php';
?>
<div class="admin-grid-3">
    <section class="card stack-16">
        <div>
            <h2 class="t-section">Ajouter une catégorie</h2>
            <p class="t-secondary">Les catégories actives sont proposées aux citoyens lors d'un signalement.</p>
        </div>
        <form method="POST" action="/admin/categories" class="stack-12">
            <input type="hidden" name="admin_action" value="category_store">
            <div class="field">
                <label class="field-label">Nom de la catégorie</label>
                <input type="text" name="name" required class="input" placeholder="Ex. Route endommagée">
            </div>
            <div class="field">
                <label class="field-label">Groupe thématique</label>
                <select name="group" class="select">
                    <?php foreach ($GROUPES_CATEGORIES as $gk => $gl) { ?>
                        <option value="<?php echo $gk; ?>"><?php echo htmlspecialchars($gl); ?></option>
                    <?php } ?>
                </select>
            </div>
            <div class="grid-2">
                <div class="field">
                    <label class="field-label">Icône Lucide</label>
                    <select name="icon" class="select">
                        <?php foreach ($iconesDispo as $ic) { ?><option value="<?php echo $ic; ?>"><?php echo $ic; ?></option><?php } ?>
                    </select>
                </div>
                <div class="field">
                    <label class="field-label">Couleur (#hex)</label>
                    <input type="text" name="color" value="#04B474" required class="input">
                </div>
            </div>
            <div class="field">
                <label class="field-label">Description courte</label>
                <input type="text" name="description" class="input" placeholder="Ex. Nid-de-poule, chaussée dégradée...">
            </div>
            <label class="check-row"><input type="checkbox" name="is_sensitive" value="1"><span class="t-body">Catégorie sensible (coordonnées publiques arrondies)</span></label>
            <label class="check-row"><input type="checkbox" name="is_active" value="1" checked><span class="t-body">Catégorie active</span></label>
            <button type="submit" class="btn btn-primary btn-block"><?php echo afficherIcone('plus', 16); ?> <span>Ajouter la catégorie</span></button>
        </form>
    </section>

    <section class="card" style="grid-column: span 2">
        <div class="row-between mb-12"><h2 class="t-section">Catégories configurées (<?php echo count($cats); ?>)</h2></div>
        <div class="table-wrap" style="border:0">
            <table class="data-table">
                <thead>
                    <tr>
                        <th>Catégorie</th>
                        <th>Groupe</th>
                        <th>Icône</th>
                        <th>Couleur</th>
                        <th>Confidentialité</th>
                        <th>Signalements</th>
                        <th>Statut</th>
                        <th class="text-right">Action</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($cats as $cat) { ?>
                        <tr>
                            <td>
                                <div class="t-card-title"><?php echo htmlspecialchars($cat['name']); ?></div>
                                <?php if (!empty($cat['description'])) { ?><div class="t-meta"><?php echo htmlspecialchars($cat['description']); ?></div><?php } ?>
                            </td>
                            <td><?php echo htmlspecialchars($GROUPES_CATEGORIES[$cat['group']] ?? $cat['group']); ?></td>
                            <td><span class="row gap-8"><?php echo afficherIcone($cat['icon'], 16, '', 'color:' . $cat['color']); ?><code class="t-meta"><?php echo htmlspecialchars($cat['icon']); ?></code></span></td>
                            <td><span class="row gap-8"><span style="width:14px;height:14px;border-radius:4px;background:<?php echo htmlspecialchars($cat['color']); ?>;display:inline-block"></span><code class="t-meta"><?php echo htmlspecialchars($cat['color']); ?></code></span></td>
                            <td><?php echo $cat['is_sensitive'] ? '<span class="badge badge-warning">Sensible</span>' : '<span class="t-muted">Standard</span>'; ?></td>
                            <td><?php echo (int) $cat['incident_reports_count']; ?></td>
                            <td><?php echo $cat['is_active'] ? '<span class="badge badge-success">Active</span>' : '<span class="badge badge-neutral">Inactive</span>'; ?></td>
                            <td class="text-right">
                                <form method="POST" action="/admin/categories/<?php echo (int) $cat['id']; ?>/supprimer" style="display:inline;">
                                    <input type="hidden" name="admin_action" value="category_delete">
                                    <button type="submit" class="btn btn-icon" title="Activer / Désactiver"><?php echo afficherIcone('power', 15); ?></button>
                                </form>
                            </td>
                        </tr>
                    <?php } ?>
                </tbody>
            </table>
        </div>
    </section>
</div>
<?php require_once AMAN_ROOT . '/includes/footer_admin.php'; ?>
