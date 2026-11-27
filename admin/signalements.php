<?php
/*
 * ============================================================================
 * FICHIER : admin/signalements.php
 * RÔLE    : Liste des signalements + Validation automatique IA + Délai IA
 * ============================================================================
 */
require_once dirname(__DIR__) . '/config/database.php';

$adminActuel = exigerStaff($pdo);
$actionSig   = $_GET['action'] ?? 'index';

// ============================================================================
// TRAITEMENT DES ACTIONS POST (Validation auto IA, Délai IA, Traitement lot)
// ============================================================================
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    if ($actionSig === 'ai-night') {
        if (isset($_POST['state'])) {
            definirParametre($pdo, 'ai_night_enabled', ($_POST['state'] === '1') ? '1' : '0');
            $_SESSION['ai_timer_reset'] = true;
            definirFlash('success', ($_POST['state'] === '1') ? 'Validation automatique IA activée.' : 'Validation automatique IA désactivée.');
        }
        if (isset($_POST['interval_seconds'])) {
            $sec = max(0, min(86400, (int) $_POST['interval_seconds']));
            definirParametre($pdo, 'ai_check_interval_seconds', (string) $sec);
            $_SESSION['ai_timer_reset'] = true;
            if ($sec <= 0) {
                traiterValidationAutoIA($pdo, true);
            }
            definirFlash('success', 'Délai de vérification IA mis à jour.');
        }
        rediriger('/admin/signalements');
    }

    if ($actionSig === 'ai-check') {
        $nb = traiterValidationAutoIA($pdo, true);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['ok' => true, 'processed' => $nb]);
        exit;
    }

    if ($actionSig === 'ai-batch') {
        $nb = traiterValidationAutoIA($pdo, true);
        definirFlash('success', "{$nb} signalement(s) analysé(s) automatiquement.");
        rediriger('/admin/signalements');
    }

    if ($actionSig === 'ai-reset') {
        $pdo->exec("UPDATE incident_reports SET status = 'pending', ai_score = NULL, ai_decision = NULL WHERE id >= 59");
        definirFlash('info', 'Les derniers signalements de test ont été remis en attente.');
        rediriger('/admin/signalements?status=pending');
    }
}

traiterValidationAutoIA($pdo, false);

$aiActif    = obtenirParametre($pdo, 'ai_night_enabled', '1') === '1';
$aiInterval = (int) obtenirParametre($pdo, 'ai_check_interval_seconds', '300');
unset($_SESSION['ai_timer_reset']);

$optionsDelai = [
    0    => 'Immédiat (0s)',
    30   => '30 sec',
    60   => '1 min',
    120  => '2 min',
    300  => '5 min',
    600  => '10 min',
    900  => '15 min',
    1800 => '30 min',
    3600 => '1 heure',
];
$initMM = str_pad((string) floor($aiInterval / 60), 2, '0', STR_PAD_LEFT);
$initSS = str_pad((string) ($aiInterval % 60), 2, '0', STR_PAD_LEFT);

$tabCounts = [
    'all'          => (int) $pdo->query("SELECT COUNT(*) FROM incident_reports")->fetchColumn(),
    'pending'      => (int) $pdo->query("SELECT COUNT(*) FROM incident_reports WHERE status = 'pending'")->fetchColumn(),
    'ai_decisions' => (int) $pdo->query("SELECT COUNT(*) FROM incident_reports WHERE ai_decision IS NOT NULL")->fetchColumn(),
    'verified'     => (int) $pdo->query("SELECT COUNT(*) FROM incident_reports WHERE status = 'verified'")->fetchColumn(),
    'in_progress'  => (int) $pdo->query("SELECT COUNT(*) FROM incident_reports WHERE status = 'in_progress'")->fetchColumn(),
    'resolved'     => (int) $pdo->query("SELECT COUNT(*) FROM incident_reports WHERE status = 'resolved'")->fetchColumn(),
    'rejected'     => (int) $pdo->query("SELECT COUNT(*) FROM incident_reports WHERE status = 'rejected'")->fetchColumn(),
    'flagged'      => (int) $pdo->query("SELECT COUNT(*) FROM report_flags WHERE status = 'open'")->fetchColumn(),
];

$filtreQ      = trim((string) ($_GET['q'] ?? ''));
$filtreCat    = (int) ($_GET['category_id'] ?? 0);
$filtreVille  = (int) ($_GET['city_id'] ?? 0);
$filtreStatut = trim((string) ($_GET['status'] ?? ''));
$filtreAiOnly = trim((string) ($_GET['ai_only'] ?? ''));
$filtreDu     = trim((string) ($_GET['from'] ?? ''));
$filtreAu     = trim((string) ($_GET['to'] ?? ''));

$sqlSigs = "
    SELECT r.*, c.name AS category_name, c.`group` AS category_group, c.icon AS category_icon,
           ci.name AS city_name, u.name AS user_name,
           (SELECT m.thumb_path FROM incident_media m WHERE m.incident_report_id = r.id LIMIT 1) AS thumb_path,
           (SELECT COUNT(*) FROM incident_media m WHERE m.incident_report_id = r.id) AS media_count
    FROM incident_reports r
    JOIN categories c ON c.id = r.category_id
    JOIN cities ci ON ci.id = r.city_id
    LEFT JOIN users u ON u.id = r.user_id
    WHERE 1=1
";
$paramsSigs = [];

if ($filtreQ !== '') {
    $sqlSigs .= " AND (r.title LIKE ? OR r.reference LIKE ? OR CAST(r.id AS CHAR) = ?)";
    $paramsSigs[] = '%' . $filtreQ . '%';
    $paramsSigs[] = '%' . $filtreQ . '%';
    $paramsSigs[] = ltrim($filtreQ, '#');
}
if ($filtreCat > 0) {
    $sqlSigs .= " AND r.category_id = ?";
    $paramsSigs[] = $filtreCat;
}
if ($filtreVille > 0) {
    $sqlSigs .= " AND r.city_id = ?";
    $paramsSigs[] = $filtreVille;
}
if ($filtreStatut !== '') {
    $sqlSigs .= " AND r.status = ?";
    $paramsSigs[] = $filtreStatut;
}
if ($filtreAiOnly !== '') {
    $sqlSigs .= " AND r.ai_decision IS NOT NULL";
    if ($filtreAiOnly === 'verified' || $filtreAiOnly === 'rejected') {
        $sqlSigs .= " AND r.ai_decision = ?";
        $paramsSigs[] = $filtreAiOnly;
    }
}
if ($filtreDu !== '') {
    $sqlSigs .= " AND r.created_at >= ?";
    $paramsSigs[] = $filtreDu . ' 00:00:00';
}
if ($filtreAu !== '') {
    $sqlSigs .= " AND r.created_at <= ?";
    $paramsSigs[] = $filtreAu . ' 23:59:59';
}

$sqlSigs .= " ORDER BY r.id DESC LIMIT 80";
$stSigs = $pdo->prepare($sqlSigs);
$stSigs->execute($paramsSigs);
$reports = $stSigs->fetchAll();

$categories = $pdo->query("SELECT id, name FROM categories WHERE is_active = 1 ORDER BY sort_order ASC")->fetchAll();
$villes     = $pdo->query("SELECT id, name FROM cities WHERE is_active = 1 ORDER BY name ASC")->fetchAll();

ob_start();
?>
<div style="display:flex;align-items:center;gap:8px;flex-wrap:wrap;">
    <div style="display:inline-flex;align-items:center;gap:6px;padding:4px 6px 4px 10px;border-radius:10px;background:rgba(9, 25, 36, 0.9);border:1px solid <?php echo $aiActif ? 'rgba(39, 231, 146, 0.35)' : 'rgba(148, 163, 184, 0.22)'; ?>;flex-wrap:wrap;">
        <span style="display:inline-flex;align-items:center;gap:6px;font-size:12px;font-weight:600;color:#cbd5e1;padding-right:4px;">
            <?php echo afficherIcone('shield-check', 15); ?>
            <span>Validation auto</span>
        </span>

        <form method="POST" action="/admin/signalements/ia-nuit" style="display:inline-flex;align-items:center;gap:2px;margin:0;padding:2px;border-radius:7px;background:rgba(4, 13, 20, 0.85);border:1px solid rgba(255,255,255,0.07);">
            <button type="submit" name="state" value="1" <?php echo $aiActif ? 'disabled' : ''; ?>
                    style="display:inline-flex;align-items:center;gap:5px;padding:4px 10px;border-radius:5px;border:none;font-size:12px;font-weight:700;cursor:<?php echo $aiActif ? 'default' : 'pointer'; ?>;<?php echo $aiActif ? 'background:rgba(16, 185, 129, 0.22);color:#27E792;box-shadow:inset 0 0 0 1px rgba(39, 231, 146, 0.45);' : 'background:transparent;color:#64748b;'; ?>">
                <span style="width:7px;height:7px;border-radius:999px;background:<?php echo $aiActif ? '#27E792' : '#475569'; ?>;"></span>
                <span>Active</span>
            </button>
            <button type="submit" name="state" value="0" <?php echo !$aiActif ? 'disabled' : ''; ?>
                    style="display:inline-flex;align-items:center;gap:5px;padding:4px 10px;border-radius:5px;border:none;font-size:12px;font-weight:700;cursor:<?php echo !$aiActif ? 'default' : 'pointer'; ?>;<?php echo !$aiActif ? 'background:rgba(244, 63, 94, 0.2);color:#fda4af;box-shadow:inset 0 0 0 1px rgba(244, 63, 94, 0.45);' : 'background:transparent;color:#64748b;'; ?>">
                <span style="width:7px;height:7px;border-radius:999px;background:<?php echo !$aiActif ? '#fb7185' : '#475569'; ?>;"></span>
                <span>Désactivée</span>
            </button>
        </form>

        <form method="POST" action="/admin/signalements/ia-nuit" style="display:inline-flex;align-items:center;gap:4px;margin:0;">
            <label for="ai-interval-select" style="font-size:11px;color:#94a3b8;font-weight:600;padding-left:2px;">Délai IA :</label>
            <select id="ai-interval-select" name="interval_seconds" onchange="this.form.submit()"
                    style="height:26px;padding:0 22px 0 8px;border-radius:6px;border:1px solid rgba(39, 231, 146, 0.3);background:rgba(4, 13, 20, 0.92);color:#e2e8f0;font-size:11.5px;font-weight:700;cursor:pointer;">
                <?php foreach ($optionsDelai as $secVal => $secLbl) { ?>
                    <option value="<?php echo $secVal; ?>" <?php echo ($aiInterval === $secVal) ? 'selected' : ''; ?>><?php echo htmlspecialchars($secLbl); ?></option>
                <?php } ?>
            </select>
        </form>

        <?php if ($aiActif) { ?>
            <button type="button" id="ai-cycle-btn"
                    data-check-url="/admin/signalements/ia-verifier-nouveaux"
                    data-interval="<?php echo $aiInterval; ?>"
                    style="display:inline-flex;align-items:center;gap:5px;padding:4px 9px;border-radius:6px;border:1px solid rgba(39, 231, 146, 0.28);background:rgba(16, 185, 129, 0.1);color:#a7f3d0;font-size:11.5px;font-weight:600;cursor:pointer;">
                <?php echo afficherIcone('clock', 13); ?>
                <span id="ai-cycle-label"><?php echo ($aiInterval <= 0) ? 'Vérif. Immédiat' : "Vérif. {$initMM}:{$initSS}"; ?></span>
            </button>
        <?php } ?>
    </div>

    <?php if ($tabCounts['pending'] > 0) { ?>
        <form method="POST" action="/admin/signalements/ia-analyser" style="margin:0;">
            <button type="submit" class="btn btn-secondary btn-sm"><?php echo afficherIcone('zap', 14); ?> <span>Traiter (<?php echo $tabCounts['pending']; ?>)</span></button>
        </form>
    <?php } ?>

    <form method="POST" action="/admin/signalements/ia-reinitialiser" style="margin:0;">
        <button type="submit" class="btn btn-ghost btn-sm"><?php echo afficherIcone('refresh-cw', 14); ?> <span>Réinitialiser test</span></button>
    </form>

    <a href="/admin/exports" class="btn btn-primary btn-sm"><?php echo afficherIcone('download', 15); ?> <span>Exporter CSV</span></a>
</div>
<?php
$actionsEnteteAdmin = ob_get_clean();

$titreAdmin     = 'Signalements';
$sousTitreAdmin = 'Gestion et suivi des signalements citoyens';
$sectionAdmin   = 'reports';
require_once AMAN_ROOT . '/includes/header_admin.php';
?>
<div class="tabs mb-12" role="tablist">
    <a href="/admin/signalements" class="tab <?php echo ($filtreStatut === '' && $filtreAiOnly === '') ? 'is-active' : ''; ?>"><span>Tous (<?php echo $tabCounts['all']; ?>)</span></a>
    <a href="/admin/signalements?status=pending" class="tab <?php echo ($filtreStatut === 'pending') ? 'is-active' : ''; ?>"><span>En attente (<?php echo $tabCounts['pending']; ?>)</span></a>
    <a href="/admin/signalements?ai_only=all" class="tab <?php echo ($filtreAiOnly !== '') ? 'is-active' : ''; ?>"><span>Validation auto (<?php echo $tabCounts['ai_decisions']; ?>)</span></a>
    <a href="/admin/signalements?status=verified" class="tab <?php echo ($filtreStatut === 'verified') ? 'is-active' : ''; ?>"><span>Vérifiés (<?php echo $tabCounts['verified']; ?>)</span></a>
    <a href="/admin/signalements?status=in_progress" class="tab <?php echo ($filtreStatut === 'in_progress') ? 'is-active' : ''; ?>"><span>En cours (<?php echo $tabCounts['in_progress']; ?>)</span></a>
    <a href="/admin/signalements?status=resolved" class="tab <?php echo ($filtreStatut === 'resolved') ? 'is-active' : ''; ?>"><span>Résolus (<?php echo $tabCounts['resolved']; ?>)</span></a>
    <a href="/admin/signalements?status=rejected" class="tab <?php echo ($filtreStatut === 'rejected') ? 'is-active' : ''; ?>"><span>Rejetés (<?php echo $tabCounts['rejected']; ?>)</span></a>
    <a href="/admin/problemes" class="tab"><span>Problèmes signalés (<?php echo $tabCounts['flagged']; ?>)</span></a>
</div>

<form method="GET" action="/admin/signalements" class="filter-bar">
    <div class="field" style="flex:1.4;min-width:210px">
        <label class="field-label" for="f-q">Rechercher un signalement</label>
        <div class="input-group">
            <span class="input-icon"><?php echo afficherIcone('search', 16); ?></span>
            <input id="f-q" type="text" name="q" value="<?php echo htmlspecialchars($filtreQ); ?>" class="input" placeholder="Rechercher un titre, un ID, une référence…">
        </div>
    </div>

    <div class="field" style="min-width:155px">
        <label class="field-label" for="f-cat">Catégorie</label>
        <select id="f-cat" name="category_id" class="select">
            <option value="">Toutes</option>
            <?php foreach ($categories as $cat) { ?>
                <option value="<?php echo (int) $cat['id']; ?>" <?php echo ($filtreCat === (int) $cat['id']) ? 'selected' : ''; ?>><?php echo htmlspecialchars($cat['name']); ?></option>
            <?php } ?>
        </select>
    </div>

    <div class="field" style="min-width:145px">
        <label class="field-label" for="f-city">Ville</label>
        <select id="f-city" name="city_id" class="select">
            <option value="">Toutes</option>
            <?php foreach ($villes as $v) { ?>
                <option value="<?php echo (int) $v['id']; ?>" <?php echo ($filtreVille === (int) $v['id']) ? 'selected' : ''; ?>><?php echo htmlspecialchars($v['name']); ?></option>
            <?php } ?>
        </select>
    </div>

    <div class="field" style="min-width:140px">
        <label class="field-label" for="f-status">Statut</label>
        <select id="f-status" name="status" class="select">
            <option value="">Tous</option>
            <?php foreach ($LIBELLES_STATUTS as $stCle => $stLbl) { ?>
                <option value="<?php echo htmlspecialchars($stCle); ?>" <?php echo ($filtreStatut === $stCle) ? 'selected' : ''; ?>><?php echo htmlspecialchars($stLbl); ?></option>
            <?php } ?>
        </select>
    </div>

    <div class="field" style="min-width:130px">
        <label class="field-label" for="f-from">Du</label>
        <input id="f-from" type="date" name="from" value="<?php echo htmlspecialchars($filtreDu); ?>" class="input">
    </div>

    <div class="field" style="min-width:130px">
        <label class="field-label" for="f-to">Au</label>
        <input id="f-to" type="date" name="to" value="<?php echo htmlspecialchars($filtreAu); ?>" class="input">
    </div>

    <div class="row gap-8">
        <button type="submit" class="btn btn-primary"><?php echo afficherIcone('list-filter', 16); ?> <span>Filtrer</span></button>
        <a href="/admin/signalements" class="btn btn-ghost">Réinitialiser</a>
    </div>
</form>

<div class="table-wrap">
    <table class="data-table">
        <thead>
            <tr>
                <th>#</th>
                <th>Titre</th>
                <th>Catégorie</th>
                <th>Ville</th>
                <th>Confirmations</th>
                <th>Date</th>
                <th>Statut</th>
                <th>Photos</th>
                <th class="text-right">Actions</th>
            </tr>
        </thead>
        <tbody>
            <?php
            foreach ($reports as $r) {
                $confCount = max(1, (int) $r['confirmations_count']);
                $thUrl     = urlMedia($r['thumb_path'] ?? null);
            ?>
                <tr>
                    <td class="cell-id">
                        <a href="/admin/signalements/<?php echo (int) $r['id']; ?>">#<?php echo (int) $r['id']; ?></a>
                        <?php if ((int) $r['flags_count'] > 0) { ?>
                            <span class="badge badge-danger"><?php echo afficherIcone('flag', 11); ?> <?php echo (int) $r['flags_count']; ?></span>
                        <?php } ?>
                    </td>
                    <td class="cell-title">
                        <a href="/admin/signalements/<?php echo (int) $r['id']; ?>" class="truncate" style="display:block"><?php echo htmlspecialchars($r['title']); ?></a>
                        <span class="t-meta">
                            <?php echo htmlspecialchars($r['reference']); ?>
                            <?php if (!empty($r['user_name'])) { ?> · <?php echo htmlspecialchars($r['user_name']); ?><?php } ?>
                            <?php if ($r['ai_score'] !== null) { ?>
                                · <span style="color:<?php echo ((int) $r['ai_score'] >= 78) ? '#27E792' : '#FF6B70'; ?>;font-weight:600;">Fiabilité <?php echo (int) $r['ai_score']; ?>%</span>
                            <?php } ?>
                        </span>
                    </td>
                    <td><?php echo afficherBadgeCategorie(['group' => $r['category_group'], 'icon' => $r['category_icon'], 'name' => $r['category_name']]); ?></td>
                    <td><?php echo htmlspecialchars($r['city_name']); ?></td>
                    <td>
                        <button type="button" data-confirmations-trigger="<?php echo (int) $r['id']; ?>" class="badge badge-info" style="cursor:pointer;border:none">
                            <?php echo afficherIcone('users', 11); ?>
                            <span><?php echo $confCount; ?> confirmé(s)</span>
                        </button>
                    </td>
                    <td class="t-secondary"><?php echo dateFr($r['created_at']); ?></td>
                    <td><?php echo afficherBadgeStatut($r['status']); ?></td>
                    <td>
                        <?php if ((int) $r['media_count'] > 0 && $thUrl) { ?>
                            <a href="/admin/signalements/<?php echo (int) $r['id']; ?>" class="photo-pill">
                                <img src="<?php echo htmlspecialchars($thUrl); ?>" alt="" loading="lazy">
                                <span><?php echo (int) $r['media_count']; ?></span>
                            </a>
                        <?php } else { ?>
                            <span class="t-muted">0</span>
                        <?php } ?>
                    </td>
                    <td>
                        <div class="table-actions" style="justify-content:flex-end">
                            <a href="/admin/signalements/<?php echo (int) $r['id']; ?>" class="btn btn-icon" title="Voir les détails"><?php echo afficherIcone('eye', 15); ?></a>
                            <?php if ($r['status'] !== 'verified') { ?>
                                <form method="POST" action="/admin/signalements/<?php echo (int) $r['id']; ?>/moderer" style="margin:0;">
                                    <input type="hidden" name="decision" value="verified">
                                    <input type="hidden" name="redirect_to" value="/admin/signalements">
                                    <button type="submit" class="btn btn-icon text-success" title="Approuver"><?php echo afficherIcone('check-circle-2', 15); ?></button>
                                </form>
                            <?php } ?>
                            <?php if ($r['status'] !== 'rejected') { ?>
                                <form method="POST" action="/admin/signalements/<?php echo (int) $r['id']; ?>/moderer" style="margin:0;">
                                    <input type="hidden" name="decision" value="rejected">
                                    <input type="hidden" name="redirect_to" value="/admin/signalements">
                                    <button type="submit" class="btn btn-icon text-danger" title="Rejeter"><?php echo afficherIcone('x-circle', 15); ?></button>
                                </form>
                            <?php } ?>
                        </div>
                    </td>
                </tr>
            <?php } ?>
        </tbody>
    </table>
</div>

<script>
(function () {
    const btn = document.getElementById('ai-cycle-btn');
    const lbl = document.getElementById('ai-cycle-label');
    if (!btn || !lbl) return;
    const totalSec = parseInt(btn.dataset.interval || '300', 10);
    const url = btn.dataset.checkUrl;
    let remaining = totalSec;

    async function runCheck() {
        lbl.textContent = 'Analyse IA…';
        try {
            const res = await fetch(url, { method: 'POST', headers: { Accept: 'application/json' } });
            const j = await res.json();
            if (j && j.processed > 0) {
                window.location.reload();
                return;
            }
        } catch (e) {}
        remaining = totalSec;
    }

    btn.addEventListener('click', runCheck);
    if (totalSec > 0) {
        setInterval(function () {
            remaining--;
            if (remaining <= 0) {
                runCheck();
            } else {
                const mm = String(Math.floor(remaining / 60)).padStart(2, '0');
                const ss = String(remaining % 60).padStart(2, '0');
                lbl.textContent = 'Vérif. ' + mm + ':' + ss;
            }
        }, 1000);
    }
})();
</script>
<?php require_once AMAN_ROOT . '/includes/footer_admin.php'; ?>
