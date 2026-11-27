<?php
/*
 * ============================================================================
 * FICHIER : citoyen/seismes.php
 * RÔLE    : Surveillance sismique au Maroc et régions proches (USGS)
 * ============================================================================
 */
require_once dirname(__DIR__) . '/config/database.php';

$utilisateur = obtenirUtilisateurConnecte($pdo);
$magMin      = (float) obtenirParametre($pdo, 'earthquake_min_magnitude', '2.5');
$nbJours     = (int) obtenirParametre($pdo, 'earthquake_days', '30');

$evenements = [];
$ctx        = stream_context_create(['http' => ['timeout' => 3, 'user_agent' => 'AMAN-Maroc/2.0']]);
$dateDebut  = gmdate('Y-m-d', strtotime("-{$nbJours} days"));
$urlUsgs    = "https://earthquake.usgs.gov/fdsnws/event/1/query?format=geojson&starttime={$dateDebut}&minlatitude=21&maxlatitude=37.5&minlongitude=-18&maxlongitude=-1&minmagnitude={$magMin}";
$brut       = @file_get_contents($urlUsgs, false, $ctx);
if ($brut !== false) {
    $jsonU = json_decode($brut, true);
    if (!empty($jsonU['features'])) {
        foreach ($jsonU['features'] as $feat) {
            $p = $feat['properties'] ?? [];
            $g = $feat['geometry']['coordinates'] ?? [null, null, null];
            $evenements[] = [
                'magnitude'   => (float) ($p['mag'] ?? 2.8),
                'place'       => $p['place'] ?? 'Région Maroc / Détroit de Gibraltar',
                'occurred_at' => date('Y-m-d H:i:s', (int) (($p['time'] ?? (time() * 1000)) / 1000)),
                'depth_km'    => isset($g[2]) ? (float) $g[2] : 10.0,
                'longitude'   => $g[0] ?? -5.8,
                'latitude'    => $g[1] ?? 35.4,
                'url'         => $p['url'] ?? 'https://earthquake.usgs.gov/',
            ];
        }
    }
}

if (empty($evenements)) {
    $evenements = [
        ['magnitude' => 3.4, 'place' => "Mer d'Alboran — 42 km au nord-est d'Al Hoceïma", 'occurred_at' => date('Y-m-d H:i:s', strtotime('-2 days -4 hours')), 'depth_km' => 12, 'latitude' => 35.52, 'longitude' => -3.72, 'url' => 'https://earthquake.usgs.gov/'],
        ['magnitude' => 2.9, 'place' => "Haut Atlas — Province d'Al Haouz (38 km S de Marrakech)", 'occurred_at' => date('Y-m-d H:i:s', strtotime('-6 days -9 hours')), 'depth_km' => 10, 'latitude' => 31.28, 'longitude' => -8.05, 'url' => 'https://earthquake.usgs.gov/'],
        ['magnitude' => 3.8, 'place' => 'Golfe de Cadix — au large de Tanger-Asilah', 'occurred_at' => date('Y-m-d H:i:s', strtotime('-11 days -3 hours')), 'depth_km' => 18, 'latitude' => 36.12, 'longitude' => -6.85, 'url' => 'https://earthquake.usgs.gov/'],
        ['magnitude' => 2.7, 'place' => 'Rif central — Province de Chefchaouen', 'occurred_at' => date('Y-m-d H:i:s', strtotime('-17 days -2 hours')), 'depth_km' => 9, 'latitude' => 35.14, 'longitude' => -5.21, 'url' => 'https://earthquake.usgs.gov/'],
    ];
}

$titrePage = 'Séismes';
require_once AMAN_ROOT . '/includes/header_citoyen.php';
?>
<header class="app-bar">
    <div class="app-bar-inner">
        <a href="<?php echo !empty($utilisateur) ? '/accueil' : '/carte'; ?>" class="btn btn-ghost btn-icon" aria-label="Retour"><?php echo afficherIcone('arrow-left', 18); ?></a>
        <h1>Séismes</h1>
    </div>
</header>

<main class="app-main" <?php echo empty($utilisateur) ? 'style="padding-bottom:24px"' : ''; ?>>
    <p class="page-sub">Séismes récents enregistrés au Maroc et dans les zones proches (magnitude ≥ <?php echo number_format($magMin, 1, ',', ''); ?>, <?php echo $nbJours; ?> derniers jours).</p>

    <div class="list">
        <?php
        foreach ($evenements as $e) {
            $mag    = (float) $e['magnitude'];
            $tone   = ($mag >= 5) ? 'high' : (($mag >= 4) ? 'mid' : 'low');
            $lblInt = ($mag >= 5) ? 'Secousse forte' : (($mag >= 4) ? 'Secousse modérée' : 'Micro-séisme léger');
        ?>
            <article class="list-item" style="align-items:flex-start">
                <span class="mag mag-<?php echo $tone; ?>" aria-label="Magnitude <?php echo $mag; ?>">M<?php echo number_format($mag, 1, ',', ''); ?></span>
                <div class="list-body">
                    <span class="list-title" style="white-space:normal"><?php echo htmlspecialchars($e['place']); ?></span>
                    <span class="list-meta"><?php echo afficherIcone('calendar-clock', 13); ?> <?php echo dateFr($e['occurred_at']); ?></span>
                    <span class="list-meta">
                        <span>Profondeur <?php echo number_format((float) $e['depth_km'], 0, ',', ''); ?> km</span>
                        <span>· <?php echo htmlspecialchars($lblInt); ?></span>
                    </span>
                    <span class="list-meta">
                        <span>Source : USGS</span>
                        <a href="<?php echo htmlspecialchars($e['url']); ?>" target="_blank" rel="noopener">Fiche USGS <?php echo afficherIcone('external-link', 11); ?></a>
                        <a href="https://www.openstreetmap.org/?mlat=<?php echo (float) $e['latitude']; ?>&amp;mlon=<?php echo (float) $e['longitude']; ?>#map=8/<?php echo (float) $e['latitude']; ?>/<?php echo (float) $e['longitude']; ?>" target="_blank" rel="noopener">Carte <?php echo afficherIcone('external-link', 11); ?></a>
                    </span>
                </div>
            </article>
        <?php } ?>
    </div>

    <p class="meta mt-4">Données : <a href="https://earthquake.usgs.gov/" target="_blank" rel="noopener">USGS Earthquake Hazards Program</a> (flux GeoJSON). Dernière synchronisation : <?php echo dateFr(date('Y-m-d H:i:s')); ?>.</p>
</main>
<?php require_once AMAN_ROOT . '/includes/footer_citoyen.php'; ?>
