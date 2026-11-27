<?php
/*
 * ============================================================================
 * FICHIER : admin/carte.php
 * RÔLE    : Carte interactive Administrateur plein écran + Heatmap (/admin/carte)
 * ============================================================================
 */
require_once dirname(__DIR__) . '/config/database.php';

$adminActuel = exigerStaff($pdo);

$villes = $pdo->query("SELECT id, name, latitude, longitude, default_zoom FROM cities WHERE is_active = 1 ORDER BY name ASC")->fetchAll();
foreach ($villes as &$vM) {
    $vM['id']           = (int) $vM['id'];
    $vM['latitude']     = (float) $vM['latitude'];
    $vM['longitude']    = (float) $vM['longitude'];
    $vM['default_zoom'] = (int) $vM['default_zoom'];
}
unset($vM);
$cats = $pdo->query("SELECT id, name FROM categories WHERE is_active = 1 ORDER BY sort_order ASC")->fetchAll();

$titreAdmin     = 'Carte administrateur';
$sousTitreAdmin = 'Analyse géographique complète, regroupement de marqueurs et carte thermique (heatmap)';
$sectionAdmin   = 'map';
$actionsEnteteAdmin = '
    <div class="row gap-8">
        <span class="badge badge-info" data-admin-map-count>Chargement...</span>
        <div class="chips" style="padding:0">
            <button type="button" class="chip is-active" data-map-layer-mode="both">' . afficherIcone('layers', 14) . ' <span>Marqueurs + Carte thermique</span></button>
            <button type="button" class="chip" data-map-layer-mode="clusters">' . afficherIcone('map-pin', 14) . ' <span>Marqueurs seuls</span></button>
            <button type="button" class="chip" data-map-layer-mode="heatmap">' . afficherIcone('flame', 14) . ' <span>Carte thermique seule</span></button>
        </div>
    </div>
';
require_once AMAN_ROOT . '/includes/header_admin.php';
?>
<script type="application/json" id="aman-map-config"><?php echo json_encode(obtenirConfigCarte()); ?></script>
<script type="application/json" id="aman-cities-data"><?php echo json_encode($villes); ?></script>

<form data-admin-map-filters class="filter-bar">
    <div class="field" style="min-width:150px">
        <label class="field-label">Ville</label>
        <select name="city_id" class="select">
            <option value="">Tout le Maroc</option>
            <?php foreach ($villes as $v) { ?><option value="<?php echo $v['id']; ?>"><?php echo htmlspecialchars($v['name']); ?></option><?php } ?>
        </select>
    </div>
    <div class="field" style="min-width:150px">
        <label class="field-label">Groupe</label>
        <select name="group" class="select">
            <option value="">Tous les groupes</option>
            <?php foreach ($GROUPES_CATEGORIES as $gk => $gl) { ?><option value="<?php echo $gk; ?>"><?php echo htmlspecialchars($gl); ?></option><?php } ?>
        </select>
    </div>
    <div class="field" style="min-width:165px">
        <label class="field-label">Catégorie</label>
        <select name="category_id" class="select">
            <option value="">Toutes</option>
            <?php foreach ($cats as $cat) { ?><option value="<?php echo (int) $cat['id']; ?>"><?php echo htmlspecialchars($cat['name']); ?></option><?php } ?>
        </select>
    </div>
    <div class="field" style="min-width:150px">
        <label class="field-label">Statut</label>
        <select name="status" class="select">
            <option value="">Tous (incl. en attente)</option>
            <?php foreach ($LIBELLES_STATUTS as $sk => $sl) { ?><option value="<?php echo $sk; ?>"><?php echo htmlspecialchars($sl); ?></option><?php } ?>
        </select>
    </div>
    <button type="submit" class="btn btn-primary"><?php echo afficherIcone('list-filter', 16); ?> <span>Actualiser</span></button>
</form>

<div class="admin-map-wrap">
    <div class="admin-map-canvas" data-admin-map data-endpoint="/admin/api/carte"></div>
</div>
<?php require_once AMAN_ROOT . '/includes/footer_admin.php'; ?>
