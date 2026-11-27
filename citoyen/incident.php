<?php
/*
 * ============================================================================
 * FICHIER : citoyen/incident.php
 * RÔLE    : Fiche détaillée d'un incident + Confirmation GPS (+1) + Réclamation
 * ============================================================================
 */
require_once dirname(__DIR__) . '/config/database.php';

$idIncident  = (int) ($_GET['id'] ?? 0);
$actionInc   = $_GET['action'] ?? 'show';
$utilisateur = obtenirUtilisateurConnecte($pdo);
$estStaff    = $utilisateur && in_array($utilisateur['role'], ['admin', 'moderator'], true);

$stInc = $pdo->prepare("
    SELECT r.*, c.name AS category_name, c.`group` AS category_group, c.icon AS category_icon,
           c.color AS category_color, c.is_sensitive,
           ci.name AS city_name, u.name AS author_name, u.email AS author_email, u.phone AS author_phone
    FROM incident_reports r
    JOIN categories c ON c.id = r.category_id
    JOIN cities ci ON ci.id = r.city_id
    LEFT JOIN users u ON u.id = r.user_id
    WHERE r.id = ?
    LIMIT 1
");
$stInc->execute([$idIncident]);
$report = $stInc->fetch();

if (!$report) {
    rediriger('/carte');
}

// 1. Action AJAX / POST : Confirmation participative (+1) dans la zone <= 500 m
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST' && $actionInc === 'confirm') {
    header('Content-Type: application/json; charset=utf-8');
    $corpsJson = json_decode((string) file_get_contents('php://input'), true) ?: $_POST;
    $uLat = isset($corpsJson['latitude']) ? (float) $corpsJson['latitude'] : (float) $report['latitude'];
    $uLng = isset($corpsJson['longitude']) ? (float) $corpsJson['longitude'] : (float) $report['longitude'];

    $distKm = calculerDistanceKm($uLat, $uLng, (float) $report['latitude'], (float) $report['longitude']);
    $distM  = (int) round($distKm * 1000);
    if ($distM > 500) {
        http_response_code(422);
        echo json_encode(['ok' => false, 'message' => "Hors zone ({$distM} m) : vous devez être à moins de 500 m pour confirmer."]);
        exit;
    }

    $uidConf    = $utilisateur ? (int) $utilisateur['id'] : 3;
    $maintenant = date('Y-m-d H:i:s');
    $pdo->prepare("INSERT INTO incident_confirmations (incident_report_id, user_id, latitude, longitude, distance_meters, created_at) VALUES (?, ?, ?, ?, ?, ?)")
        ->execute([$idIncident, $uidConf, $uLat, $uLng, $distM, $maintenant]);
    $pdo->prepare("UPDATE incident_reports SET confirmations_count = confirmations_count + 1 WHERE id = ?")
        ->execute([$idIncident]);

    $nouvTotal = (int) $report['confirmations_count'] + 1;
    $nomAff    = $utilisateur ? $utilisateur['first_name'] . '.' : 'Citoyen vérifié';
    echo json_encode([
        'ok'                  => true,
        'confirmations_count' => $nouvTotal,
        'distance_m'          => $distM,
        'message'             => 'Merci ! Votre confirmation sur place a bien été enregistrée.',
        'confirmer'           => [
            'name'         => ($estStaff && $utilisateur) ? $utilisateur['name'] : $nomAff,
            'distance_m'   => $distM,
            'confirmed_at' => date('d M à H:i'),
        ],
    ]);
    exit;
}

// 2. Action POST : Signaler un problème sur l'incident
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST' && $actionInc === 'flag') {
    $motif   = trim((string) ($_POST['reason'] ?? 'inexact'));
    $details = trim((string) ($_POST['details'] ?? ''));
    $uidFlag = $utilisateur ? (int) $utilisateur['id'] : 3;

    $pdo->prepare("INSERT INTO report_flags (incident_report_id, user_id, reason, details, status, created_at) VALUES (?, ?, ?, ?, 'open', ?)")
        ->execute([$idIncident, $uidFlag, $motif, $details, date('Y-m-d H:i:s')]);
    $pdo->prepare("UPDATE incident_reports SET flags_count = flags_count + 1 WHERE id = ?")
        ->execute([$idIncident]);
    ecrireDansJournal("Réclamation citoyenne déposée sur {$report['reference']} ({$motif})");
    definirFlash('success', 'Merci, votre signalement a été transmis à la modération.');
    rediriger('/incidents/' . $idIncident);
}

// 3. Médias et confirmations associés
$stMed = $pdo->prepare("SELECT * FROM incident_media WHERE incident_report_id = ? ORDER BY id ASC");
$stMed->execute([$idIncident]);
$medias = $stMed->fetchAll();

$stConfs = $pdo->prepare("
    SELECT ic.*, u.name AS user_name, u.email AS user_email, u.phone AS user_phone
    FROM incident_confirmations ic
    LEFT JOIN users u ON u.id = ic.user_id
    WHERE ic.incident_report_id = ?
    ORDER BY ic.id DESC
");
$stConfs->execute([$idIncident]);
$confirmations = $stConfs->fetchAll();

$estPublic = in_array($report['status'], ['verified', 'in_progress', 'resolved'], true);
$estAuteur = $utilisateur && ((int) $report['user_id'] === (int) $utilisateur['id']);
$stInfo    = infosStatut($report['status']);
$safeLat   = ($report['is_sensitive'] && !$estStaff) ? (float) $report['public_latitude'] : (float) $report['latitude'];
$safeLng   = ($report['is_sensitive'] && !$estStaff) ? (float) $report['public_longitude'] : (float) $report['longitude'];

$titrePage = $report['title'];
$codePage  = 'incident';
require_once AMAN_ROOT . '/includes/header_citoyen.php';
?>
<header class="app-bar">
    <div class="app-bar-inner">
        <a href="/carte" class="btn btn-ghost btn-icon" aria-label="Retour"><?php echo afficherIcone('arrow-left', 18); ?></a>
        <h1>Détails de l'incident</h1>
    </div>
</header>

<main class="app-main" <?php echo empty($utilisateur) ? 'style="padding-bottom:24px"' : ''; ?>>
    <?php if (!$estPublic) { ?>
        <div class="alert alert-warning mb-3">
            <?php echo afficherIcone('eye-off', 18); ?>
            <span>Ce signalement n'est pas public (<?php echo htmlspecialchars($stInfo['label']); ?>). Vous seul et l'équipe de modération pouvez le voir.</span>
        </div>
    <?php } ?>

    <?php
    if (!empty($medias)) {
        $premUrl = urlMedia($medias[0]['path']);
    ?>
        <img class="gallery-hero" src="<?php echo htmlspecialchars($premUrl); ?>" alt="Photo principale de l'incident" data-lightbox="<?php echo htmlspecialchars($premUrl); ?>" tabindex="0">
        <?php if (count($medias) > 1) { ?>
            <div class="gallery mt-2">
                <?php
                for ($mIdx = 1; $mIdx < count($medias); $mIdx++) {
                    $mFull  = urlMedia($medias[$mIdx]['path']);
                    $mThumb = urlMedia($medias[$mIdx]['thumb_path']);
                ?>
                    <button type="button" data-lightbox="<?php echo htmlspecialchars($mFull); ?>" aria-label="Agrandir la photo">
                        <img src="<?php echo htmlspecialchars($mThumb); ?>" alt="" loading="lazy">
                    </button>
                <?php } ?>
            </div>
        <?php } ?>
    <?php } ?>

    <div class="mt-4">
        <div class="row" style="flex-wrap:wrap;gap:8px">
            <?php echo afficherBadgeCategorie(['group' => $report['category_group'], 'icon' => $report['category_icon'], 'name' => $report['category_name']]); ?>
            <?php echo afficherBadgeStatut($report['status']); ?>
            <button type="button" class="badge badge-info" id="top-confirm-badge" data-confirmations-trigger="<?php echo $idIncident; ?>" style="cursor:pointer;border:none" title="Cliquez pour voir la liste des citoyens ayant confirmé">
                <?php echo afficherIcone('users', 12); ?>
                <strong id="top-confirm-count"><?php echo max(1, (int) $report['confirmations_count']); ?></strong>
                <span>confirmé(s)</span>
            </button>
        </div>

        <h2 class="page-title mt-2"><?php echo htmlspecialchars($report['title']); ?></h2>

        <dl class="kv mt-3">
            <dt><?php echo afficherIcone('map-pin', 15); ?> Lieu</dt>
            <dd><?php echo htmlspecialchars($report['address'] ?: $report['city_name']); ?></dd>

            <dt><?php echo afficherIcone('users', 15); ?> Confirmations</dt>
            <dd><strong id="kv-confirm-count" class="text-success"><?php echo max(1, (int) $report['confirmations_count']); ?></strong> citoyen(s) ont confirmé cet incident dans la même zone (≤ 500 m)</dd>

            <dt><?php echo afficherIcone('calendar-days', 15); ?> Date</dt>
            <dd><?php echo dateFr($report['occurred_at'] ?: $report['created_at']); ?></dd>

            <dt><?php echo afficherIcone('file-text', 15); ?> Référence</dt>
            <dd><?php echo htmlspecialchars($report['reference']); ?></dd>

            <dt><?php echo afficherIcone('user', 15); ?> Source</dt>
            <dd><?php echo $report['is_anonymous'] ? 'Signalement citoyen anonyme' : 'Signalement citoyen'; ?><?php echo !empty($report['verified_at']) ? ', vérifié le ' . date('d/m/Y', strtotime($report['verified_at'])) : ''; ?></dd>
        </dl>
    </div>

    <div class="card mt-4" id="crowd-confirm-card"
         data-confirm-url="/incidents/<?php echo $idIncident; ?>/confirmer"
         data-incident-lat="<?php echo $safeLat; ?>"
         data-incident-lng="<?php echo $safeLng; ?>"
         data-max-radius="500"
         data-already-confirmed="0">
        <div class="row-between wrap gap-8">
            <div class="row gap-8">
                <button type="button" class="badge badge-success-strong" id="crowd-confirm-badge" data-confirmations-trigger="<?php echo $idIncident; ?>" style="font-size:12.5px;height:26px;padding:0 11px;cursor:pointer;border:none">
                    <?php echo afficherIcone('users', 14); ?>
                    <strong id="crowd-confirm-count"><?php echo max(1, (int) $report['confirmations_count']); ?></strong>
                    <span>confirmé(s)</span>
                </button>
                <span class="badge badge-info">
                    <?php echo afficherIcone('locate-fixed', 12); ?>
                    <span>Zone ≤ 500 m</span>
                </span>
            </div>
            <span class="t-meta" id="crowd-distance-pill">Vérification GPS requise</span>
        </div>

        <p class="t-secondary mt-2" id="crowd-confirm-desc">
            Vous êtes sur place dans cette zone ? Confirmez la présence réelle de cet incident pour accélérer son traitement prioritaire.
        </p>

        <div id="crowd-confirm-feedback" class="alert mt-3" hidden></div>

        <div class="row wrap gap-8 mt-3">
            <button type="button" class="btn btn-primary btn-lg grow" id="btn-crowd-confirm">
                <?php echo afficherIcone('check-circle-2', 18); ?>
                <span>Je confirme cet incident (+1)</span>
            </button>
            <button type="button" class="btn btn-secondary btn-lg" id="btn-crowd-sim-zone" title="Simuler ma présence dans la zone (Mode démonstration)">
                <?php echo afficherIcone('locate-fixed', 16); ?>
                <span>Tester dans la zone</span>
            </button>
        </div>

        <div class="mt-4" style="border-top:1px solid var(--border-primary, #1C3540);padding-top:12px">
            <div class="row-between mb-2">
                <strong class="small" style="color:var(--text-primary)">Personnes ayant confirmé dans cette zone :</strong>
                <span class="t-meta">Vérification GPS ≤ 500 m</span>
            </div>
            <div id="crowd-confirmers-list" class="stack" style="gap:8px">
                <?php if (!empty($confirmations)) { ?>
                    <?php
                    foreach ($confirmations as $conf) {
                        $partsC  = preg_split('/\s+/', trim((string) ($conf['user_name'] ?? ''))) ?: [];
                        $lblAnon = !empty($partsC[0]) ? $partsC[0] . (isset($partsC[1]) ? ' ' . mb_strtoupper(mb_substr($partsC[1], 0, 1)) . '.' : '') : 'Citoyen vérifié';
                    ?>
                        <div class="card card-muted" style="padding:10px 12px">
                            <div class="row-between wrap gap-8">
                                <div class="row gap-8">
                                    <?php echo afficherIcone('user', 15, 'text-neon'); ?>
                                    <strong style="font-size:13.5px"><?php echo htmlspecialchars($estStaff ? ($conf['user_name'] ?: 'Citoyen vérifié') : $lblAnon); ?></strong>
                                </div>
                                <span class="badge badge-success">
                                    <?php echo afficherIcone('locate-fixed', 11); ?>
                                    <span>À <?php echo (int) $conf['distance_meters']; ?> m · <?php echo dateFr($conf['created_at']); ?></span>
                                </span>
                            </div>
                            <?php if ($estStaff) { ?>
                                <div class="row wrap mt-1" style="gap:14px;font-size:12px;color:var(--text-secondary)">
                                    <span><?php echo afficherIcone('mail', 12); ?> <?php echo htmlspecialchars($conf['user_email'] ?: '—'); ?></span>
                                    <span><?php echo afficherIcone('phone', 12); ?> <?php echo htmlspecialchars($conf['user_phone'] ?: '—'); ?></span>
                                </div>
                            <?php } ?>
                        </div>
                    <?php } ?>
                <?php } else { ?>
                    <p class="small muted" id="crowd-confirmers-empty">Soyez le premier à confirmer cet incident dans la zone.</p>
                <?php } ?>
            </div>
        </div>
    </div>

    <div class="card mt-4">
        <h3 class="card-title mb-2">Description</h3>
        <p style="white-space:pre-line"><?php echo htmlspecialchars($report['description']); ?></p>
    </div>

    <div class="mt-4">
        <div class="row-between mb-2">
            <h3 class="card-title">Localisation</h3>
            <?php if ($report['is_sensitive']) { ?><span class="meta">Position approximative (protection de la vie privée)</span><?php } ?>
        </div>
        <div id="incident-mini-map" class="mini-map"
             data-lat="<?php echo (float) $report['public_latitude']; ?>"
             data-lng="<?php echo (float) $report['public_longitude']; ?>"
             data-group="<?php echo htmlspecialchars($report['category_group']); ?>"
             data-status="<?php echo htmlspecialchars($report['status']); ?>"
             data-icon="<?php echo htmlspecialchars($report['category_icon']); ?>"
             data-approx="<?php echo (int) $report['is_sensitive']; ?>"
             role="img" aria-label="Carte de localisation de l'incident"></div>
    </div>

    <div class="stack mt-4">
        <?php if ($estAuteur) { ?>
            <a href="/mes-signalements/<?php echo $idIncident; ?>/suivi" class="btn btn-secondary btn-lg btn-block"><?php echo afficherIcone('history', 18); ?> Suivre mon signalement</a>
        <?php } ?>
        <button type="button" class="btn btn-secondary btn-lg btn-block" onclick="document.getElementById('flag-dialog').showModal()">
            <?php echo afficherIcone('flag', 18); ?> Signaler un problème
        </button>
    </div>
</main>

<dialog id="flag-dialog" class="modal" aria-labelledby="flag-title">
    <form method="POST" action="/incidents/<?php echo $idIncident; ?>/signaler-probleme" data-loading>
        <div class="modal-body">
            <h2 class="modal-title" id="flag-title"><?php echo afficherIcone('flag', 18); ?> Signaler un problème</h2>
            <p class="modal-text mb-3">Votre signalement sera examiné par l'équipe de modération.</p>
            <div class="field">
                <label class="label" for="flag-reason">Motif <span class="req">*</span></label>
                <select id="flag-reason" name="reason" class="select" required>
                    <option value="">Choisir un motif</option>
                    <?php foreach ($MOTIFS_SIGNALEMENT_PROBLEME as $cleM => $lblM) { ?>
                        <option value="<?php echo htmlspecialchars($cleM); ?>"><?php echo htmlspecialchars($lblM); ?></option>
                    <?php } ?>
                </select>
            </div>
            <div class="field">
                <label class="label" for="flag-details">Détails <span class="opt">(facultatif)</span></label>
                <textarea id="flag-details" name="details" class="textarea" maxlength="500" rows="3"></textarea>
            </div>
        </div>
        <div class="modal-actions">
            <button type="button" class="btn btn-secondary" onclick="this.closest('dialog').close()">Annuler</button>
            <button type="submit" class="btn btn-danger">Envoyer</button>
        </div>
    </form>
</dialog>

<script type="application/json" id="map-config"><?php echo json_encode(obtenirConfigCarte()); ?></script>
<?php require_once AMAN_ROOT . '/includes/footer_citoyen.php'; ?>
