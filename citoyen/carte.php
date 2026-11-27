<?php
/*
 * ============================================================================
 * FICHIER : citoyen/carte.php
 * RÔLE    : Carte interactive plein écran des incidents vérifiés
 * ============================================================================
 */
require_once dirname(__DIR__) . '/config/database.php';

$utilisateur = obtenirUtilisateurConnecte($pdo);
$ville       = obtenirVilleCourante($pdo, $utilisateur);
$groupeActif = htmlspecialchars((string) ($_GET['group'] ?? ''));

$villes = $pdo->query("SELECT id, name, latitude, longitude, default_zoom FROM cities WHERE is_active = 1 ORDER BY name ASC")->fetchAll();
foreach ($villes as &$vRow) {
    $vRow['id']           = (int) $vRow['id'];
    $vRow['latitude']     = (float) $vRow['latitude'];
    $vRow['longitude']    = (float) $vRow['longitude'];
    $vRow['default_zoom'] = (int) $vRow['default_zoom'];
}
unset($vRow);

$titrePage = 'Carte des incidents';
$codePage  = 'map';
require_once AMAN_ROOT . '/includes/header_citoyen.php';
?>
<main class="map-page" <?php echo empty($utilisateur) ? 'style="bottom:0"' : ''; ?>>
    <div class="map-top">
        <div class="map-top-inner">
            <div class="map-search">
                <a href="<?php echo !empty($utilisateur) ? '/accueil' : '/?welcome=1'; ?>" class="btn btn-secondary btn-icon" style="width:40px;height:40px;flex-shrink:0;background:rgba(13,32,44,0.94);box-shadow:var(--shadow-pop)" aria-label="Retour à l'accueil" title="Retour à l'accueil">
                    <?php echo afficherIcone('arrow-left', 18); ?>
                </a>
                <form id="map-search" class="input-group" role="search" style="flex:1;position:relative">
                    <?php echo afficherIcone('search', 18, 'icon-left'); ?>
                    <label for="map-search-input" class="sr-only">Rechercher une ville ou un lieu</label>
                    <input id="map-search-input" class="input" type="search" placeholder="Rechercher une ville, un lieu…" autocomplete="off" enterkeyhint="search">
                    <ul id="map-suggestions" class="menu-list" hidden style="position:absolute;top:44px;left:0;right:0;list-style:none;margin:0;padding:0;z-index:700;box-shadow:var(--shadow-pop)"></ul>
                </form>
                <label for="map-city" class="sr-only">Ville</label>
                <select id="map-city" class="select" aria-label="Choisir une ville">
                    <?php foreach ($villes as $c) { ?>
                        <option value="<?php echo $c['id']; ?>" <?php echo ($c['id'] === (int) $ville['id']) ? 'selected' : ''; ?>>
                            <?php echo htmlspecialchars($c['name']); ?>
                        </option>
                    <?php } ?>
                </select>
            </div>

            <div class="map-chips" role="toolbar" aria-label="Filtrer par catégorie">
                <button type="button" class="tab <?php echo ($groupeActif === '') ? 'is-active' : ''; ?>" data-group-chip="" aria-pressed="<?php echo ($groupeActif === '') ? 'true' : 'false'; ?>" data-i18n="filter_all">Tous</button>
                <?php foreach ($GROUPES_CATEGORIES as $cleGrp => $lblGrp) { ?>
                    <button type="button" class="tab <?php echo ($groupeActif === $cleGrp) ? 'is-active' : ''; ?>" data-group-chip="<?php echo htmlspecialchars($cleGrp); ?>" aria-pressed="<?php echo ($groupeActif === $cleGrp) ? 'true' : 'false'; ?>">
                        <span class="dot" style="background:var(--c-g-<?php echo htmlspecialchars($cleGrp); ?>)"></span>
                        <span><?php echo htmlspecialchars($lblGrp); ?></span>
                    </button>
                <?php } ?>

                <label for="map-radius" class="sr-only">Rayon</label>
                <select id="map-radius" class="select radius-select" aria-label="Rayon de recherche">
                    <option value="0">Zone visible</option>
                    <option value="1">1 km</option>
                    <option value="3">3 km</option>
                    <option value="5">5 km</option>
                    <option value="10">10 km</option>
                    <option value="25">25 km</option>
                </select>
            </div>

            <div class="density-legend" style="margin-bottom:0;backdrop-filter:blur(6px);box-shadow:var(--shadow-card)" aria-label="Légende de densité des signalements">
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
        </div>
    </div>

    <div id="incident-map" class="map-canvas" data-city-id="<?php echo (int) $ville['id']; ?>" role="application" aria-label="Carte interactive des incidents vérifiés"></div>

    <div id="map-status" class="map-status" role="status" aria-live="polite">
        <span class="spinner" style="width:14px;height:14px"></span> Chargement…
    </div>

    <div class="map-fabs">
        <button type="button" id="map-heat-toggle" class="fab is-heat-active" aria-label="Afficher ou masquer la chaleur thermique" aria-pressed="true" data-tip="Chaleur &amp; Densité"><?php echo afficherIcone('flame', 18); ?></button>
        <button type="button" id="map-locate" class="fab" aria-label="Me localiser" data-tip="Me localiser"><?php echo afficherIcone('locate-fixed', 18); ?></button>
        <?php if (!empty($utilisateur)) { ?>
            <a href="/signaler" class="fab is-report" aria-label="Signaler un incident" data-tip="Signaler"><?php echo afficherIcone('file-plus-2', 18); ?></a>
        <?php } ?>
        <a href="/sos" class="fab is-sos" aria-label="SOS urgences" data-tip="SOS"><?php echo afficherIcone('siren', 18); ?></a>
    </div>

    <div id="map-sheet" class="map-sheet" hidden role="dialog" aria-label="Détails de l'incident"></div>
</main>

<script type="application/json" id="map-config"><?php echo json_encode(obtenirConfigCarte()); ?></script>
<script type="application/json" id="map-cities"><?php echo json_encode($villes); ?></script>
<?php require_once AMAN_ROOT . '/includes/footer_citoyen.php'; ?>
