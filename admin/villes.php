<?php
/*
 * ============================================================================
 * FICHIER : admin/villes.php
 * RÔLE    : Gestion des villes marocaines & Couverture nationale (/admin/villes)
 * ============================================================================
 */
require_once dirname(__DIR__) . '/config/database.php';

$adminActuel = exigerStaff($pdo);
$idItem      = (int) ($_GET['id'] ?? 0);

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    $actPost = $_POST['admin_action'] ?? ($_GET['post_action'] ?? '');

    if ($actPost === 'city_coverage') {
        $valCov = (($_POST['coverage_all_morocco'] ?? '1') === '1') ? '1' : '0';
        definirParametre($pdo, 'coverage_all_morocco', $valCov);
        definirFlash('success', ($valCov === '1') ? 'Couverture activée sur tout le Maroc.' : 'Couverture limitée aux villes actives.');
        rediriger('/admin/villes');
    }

    if ($actPost === 'city_store') {
        $nomV = trim((string) ($_POST['name'] ?? ''));
        if ($nomV !== '') {
            $slugV = strtolower(preg_replace('/[^a-z0-9]+/i', '-', $nomV)) . '-' . rand(10, 99);
            $pdo->prepare("INSERT INTO cities (name, slug, region, latitude, longitude, default_zoom, is_active) VALUES (?, ?, ?, ?, ?, ?, ?)")
                ->execute([
                    $nomV,
                    $slugV,
                    trim((string) ($_POST['region'] ?? '')),
                    (float) ($_POST['latitude'] ?? 33.57),
                    (float) ($_POST['longitude'] ?? -7.58),
                    (int) ($_POST['default_zoom'] ?? 12),
                    !empty($_POST['is_active']) ? 1 : 0
                ]);
            ecrireDansJournal("Ajout de la ville : {$nomV}");
            definirFlash('success', "Ville « {$nomV} » ajoutée.");
        }
        rediriger('/admin/villes');
    }

    if ($actPost === 'city_toggle' && $idItem > 0) {
        $pdo->prepare("UPDATE cities SET is_active = CASE WHEN is_active = 1 THEN 0 ELSE 1 END WHERE id = ?")->execute([$idItem]);
        definirFlash('success', 'Statut de la ville mis à jour.');
        rediriger('/admin/villes');
    }
}

$couvertureMaroc = obtenirParametre($pdo, 'coverage_all_morocco', '1') === '1';
$villes = $pdo->query("SELECT ci.*, (SELECT COUNT(*) FROM incident_reports r WHERE r.city_id = ci.id) AS incident_reports_count FROM cities ci ORDER BY ci.name ASC")->fetchAll();

$titreAdmin     = 'Gestion des villes';
$sousTitreAdmin = 'Villes marocaines couvertes, coordonnées centrales, niveau de zoom et activation';
$sectionAdmin   = 'cities';
require_once AMAN_ROOT . '/includes/header_admin.php';
?>
<section class="card mb-16" style="border:1.5px solid <?php echo $couvertureMaroc ? 'rgba(4,180,116,0.45)' : 'rgba(246,174,10,0.45)'; ?>;">
    <div class="row-between wrap gap-16">
        <div class="row gap-12" style="align-items:flex-start">
            <span style="width:42px;height:42px;border-radius:12px;display:grid;place-items:center;flex-shrink:0;background:rgba(4,180,116,0.18);border:1px solid #04B474;color:#27E792">
                <?php echo afficherIcone($couvertureMaroc ? 'globe' : 'map-pin', 20); ?>
            </span>
            <div>
                <div class="row wrap gap-8">
                    <h2 class="t-section" style="margin:0">Couverture sur tout le territoire marocain (N'importe quel point GPS)</h2>
                    <span class="badge <?php echo $couvertureMaroc ? 'badge-success-strong' : 'badge-warning'; ?>">
                        <?php echo $couvertureMaroc ? 'ACTIVÉ — Tout le Maroc' : 'DÉSACTIVÉ — Villes configurées'; ?>
                    </span>
                </div>
                <p class="t-secondary mt-4" style="max-width:760px">
                    Les citoyens peuvent signaler un incident depuis n'importe quel point au Maroc (villes, communes rurales, autoroutes).
                </p>
            </div>
        </div>

        <form method="POST" action="/admin/villes/couverture" class="row gap-8">
            <input type="hidden" name="admin_action" value="city_coverage">
            <input type="hidden" name="coverage_all_morocco" value="<?php echo $couvertureMaroc ? '0' : '1'; ?>">
            <button type="submit" class="btn <?php echo $couvertureMaroc ? 'btn-secondary' : 'btn-primary'; ?>">
                <?php echo afficherIcone('power', 16); ?>
                <span><?php echo $couvertureMaroc ? 'Limiter aux villes' : 'Activer sur tout le Maroc'; ?></span>
            </button>
        </form>
    </div>
</section>

<div class="admin-grid-3">
    <section class="card stack-16">
        <div>
            <h2 class="t-section">Ajouter une ville</h2>
            <p class="t-secondary">Les coordonnées doivent se situer sur le territoire marocain.</p>
        </div>
        <form method="POST" action="/admin/villes" class="stack-12">
            <input type="hidden" name="admin_action" value="city_store">
            <div class="field"><label class="field-label">Nom de la ville</label><input type="text" name="name" required class="input" placeholder="Ex. Essaouira"></div>
            <div class="field"><label class="field-label">Région administrative</label><input type="text" name="region" class="input" placeholder="Ex. Marrakech-Safi"></div>
            <div class="grid-2">
                <div class="field"><label class="field-label">Latitude</label><input type="number" step="0.0001" name="latitude" required class="input" placeholder="31.5085"></div>
                <div class="field"><label class="field-label">Longitude</label><input type="number" step="0.0001" name="longitude" required class="input" placeholder="-9.7595"></div>
            </div>
            <div class="field"><label class="field-label">Zoom carte par défaut (5–18)</label><input type="number" name="default_zoom" value="13" min="5" max="18" class="input"></div>
            <label class="check-row"><input type="checkbox" name="is_active" value="1" checked><span class="t-body">Ville active dans les sélecteurs citoyens</span></label>
            <button type="submit" class="btn btn-primary btn-block"><?php echo afficherIcone('plus', 16); ?> <span>Ajouter la ville</span></button>
        </form>
    </section>

    <section class="card" style="grid-column: span 2">
        <div class="row-between mb-12"><h2 class="t-section">Villes configurées (<?php echo count($villes); ?>)</h2></div>
        <div class="table-wrap" style="border:0">
            <table class="data-table">
                <thead>
                    <tr>
                        <th>Ville</th>
                        <th>Région</th>
                        <th>Coordonnées centrales</th>
                        <th>Zoom</th>
                        <th>Signalements</th>
                        <th>Statut</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($villes as $city) { ?>
                        <tr>
                            <td><strong class="t-card-title"><?php echo htmlspecialchars($city['name']); ?></strong></td>
                            <td class="t-secondary"><?php echo htmlspecialchars($city['region'] ?: '—'); ?></td>
                            <td><code class="t-meta"><?php echo number_format((float) $city['latitude'], 4, '.', '') . ', ' . number_format((float) $city['longitude'], 4, '.', ''); ?></code></td>
                            <td><?php echo (int) $city['default_zoom']; ?></td>
                            <td><?php echo (int) $city['incident_reports_count']; ?></td>
                            <td>
                                <form method="POST" action="/admin/villes/<?php echo (int) $city['id']; ?>/basculer" style="display:inline">
                                    <input type="hidden" name="admin_action" value="city_toggle">
                                    <button type="submit" class="badge <?php echo $city['is_active'] ? 'badge-success' : 'badge-neutral'; ?>" style="cursor:pointer;border:none">
                                        <?php echo $city['is_active'] ? 'Active' : 'Inactive'; ?>
                                    </button>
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
