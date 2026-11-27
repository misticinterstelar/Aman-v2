<?php
/*
 * ============================================================================
 * FICHIER : citoyen/mes-signalements.php
 * RÔLE    : Liste des signalements envoyés par le citoyen connecté
 * ============================================================================
 */
require_once dirname(__DIR__) . '/config/database.php';

traiterValidationAutoIA($pdo, false);
$utilisateur = exigerConnexion($pdo);

$onglet = $_GET['tab'] ?? 'all';
$ongletsConfig = [
    'all'         => 'Tous',
    'pending'     => 'En attente',
    'verified'    => 'Vérifiés',
    'in_progress' => 'En cours',
    'resolved'    => 'Résolus',
    'rejected'    => 'Rejetés',
];
if (!isset($ongletsConfig[$onglet])) {
    $onglet = 'all';
}

$stTousMes = $pdo->prepare("SELECT status, COUNT(*) AS nb FROM incident_reports WHERE user_id = ? GROUP BY status");
$stTousMes->execute([(int) $utilisateur['id']]);
$compteursOnglets = ['all' => 0, 'pending' => 0, 'verified' => 0, 'in_progress' => 0, 'resolved' => 0, 'rejected' => 0];
foreach ($stTousMes->fetchAll() as $rowCnt) {
    $stCle = $rowCnt['status'];
    $nb    = (int) $rowCnt['nb'];
    $compteursOnglets['all'] += $nb;
    if (isset($compteursOnglets[$stCle])) {
        $compteursOnglets[$stCle] = $nb;
    }
}

$sqlListe = "
    SELECT r.*, c.name AS category_name, c.`group` AS category_group, c.icon AS category_icon,
           ci.name AS city_name,
           (SELECT m.thumb_path FROM incident_media m WHERE m.incident_report_id = r.id LIMIT 1) AS thumb_path,
           (SELECT COUNT(*) FROM incident_media m WHERE m.incident_report_id = r.id) AS media_count,
           (SELECT h.comment FROM incident_status_histories h WHERE h.incident_report_id = r.id AND h.to_status = 'rejected' ORDER BY h.id DESC LIMIT 1) AS reject_reason
    FROM incident_reports r
    JOIN categories c ON c.id = r.category_id
    JOIN cities ci ON ci.id = r.city_id
    WHERE r.user_id = ?
";
$paramsListe = [(int) $utilisateur['id']];
if ($onglet !== 'all') {
    $sqlListe .= " AND r.status = ?";
    $paramsListe[] = $onglet;
}
$sqlListe .= " ORDER BY r.id DESC";
$stListe = $pdo->prepare($sqlListe);
$stListe->execute($paramsListe);
$signalements = $stListe->fetchAll();

$titrePage = 'Mes signalements';
require_once AMAN_ROOT . '/includes/header_citoyen.php';
?>
<header class="app-bar">
    <div class="app-bar-inner">
        <a href="/accueil" class="btn btn-ghost btn-icon" aria-label="Retour"><?php echo afficherIcone('arrow-left', 18); ?></a>
        <h1>Mes signalements</h1>
    </div>
</header>

<main class="app-main">
    <div class="my-reports-header-card mb-3">
        <div>
            <div class="my-reports-header-title">Vos signalements envoyés</div>
            <div class="my-reports-header-sub">Retrouvez ici tous vos dossiers avec leur vraie photo et leur statut en direct.</div>
        </div>
        <a href="/signaler" class="btn btn-primary btn-sm">
            <?php echo afficherIcone('camera', 14); ?>
            <span>Nouveau</span>
        </a>
    </div>

    <nav class="tabs mb-4" aria-label="Filtrer par statut">
        <?php foreach ($ongletsConfig as $cleTab => $lblTab) { ?>
            <a href="<?php echo ($cleTab === 'all') ? '/mes-signalements' : '/mes-signalements?tab=' . urlencode($cleTab); ?>"
               class="tab <?php echo ($onglet === $cleTab) ? 'is-active' : ''; ?> <?php echo ($cleTab === 'rejected' && $compteursOnglets['rejected'] > 0 && $onglet !== 'rejected') ? 'tab-rejected-hint' : ''; ?>">
                <span><?php echo htmlspecialchars($lblTab); ?></span>
                <span class="count"><?php echo (int) ($compteursOnglets[$cleTab] ?? 0); ?></span>
            </a>
        <?php } ?>
    </nav>

    <div class="list">
        <?php if (!empty($signalements)) { ?>
            <?php
            foreach ($signalements as $r) {
                $thumbUrl = urlMedia($r['thumb_path'] ?? null);
            ?>
                <a href="/mes-signalements/<?php echo (int) $r['id']; ?>/suivi" class="my-report-card <?php echo ($r['status'] === 'rejected') ? 'is-rejected' : ''; ?>">
                    <div class="my-report-main">
                        <?php if ($thumbUrl) { ?>
                            <img class="my-report-thumb" src="<?php echo htmlspecialchars($thumbUrl); ?>" alt="Photo de votre signalement" loading="lazy" width="74" height="74">
                        <?php } else { ?>
                            <span class="my-report-thumb my-report-ico ico-<?php echo htmlspecialchars($r['category_group']); ?>">
                                <?php echo afficherIcone($r['category_icon'], 24); ?>
                            </span>
                        <?php } ?>

                        <div class="my-report-body">
                            <div class="my-report-top">
                                <span class="my-report-ref"><?php echo htmlspecialchars($r['reference']); ?></span>
                                <?php echo afficherBadgeStatut($r['status']); ?>
                            </div>

                            <div class="my-report-title"><?php echo htmlspecialchars($r['title']); ?></div>

                            <div class="my-report-meta">
                                <span><?php echo afficherIcone('map-pin', 12); ?> <?php echo htmlspecialchars($r['city_name']); ?></span>
                                <span>·</span>
                                <span><?php echo afficherIcone('clock', 12); ?> <?php echo dateFr($r['created_at']); ?></span>
                                <?php if ((int) $r['media_count'] > 0) { ?>
                                    <span>·</span>
                                    <span><?php echo afficherIcone('camera', 12); ?> <?php echo (int) $r['media_count']; ?> photo<?php echo ((int) $r['media_count'] > 1) ? 's' : ''; ?></span>
                                <?php } ?>
                            </div>
                        </div>
                    </div>

                    <?php if ($r['status'] === 'rejected') { ?>
                        <div class="my-report-reject-banner">
                            <?php echo afficherIcone('x-circle', 14); ?>
                            <span><?php echo htmlspecialchars($r['reject_reason'] ?: "Ce signalement n'a pas été retenu par la modération."); ?></span>
                        </div>
                    <?php } ?>
                </a>
            <?php } ?>
        <?php } else { ?>
            <div class="card" style="padding:24px;text-align:center;">
                <p class="muted mb-3"><?php echo ($onglet === 'all') ? "Vous n'avez encore envoyé aucun signalement." : 'Aucun signalement avec ce statut.'; ?></p>
                <a href="/signaler" class="btn btn-primary"><?php echo afficherIcone('camera', 16); ?> Signaler un incident</a>
            </div>
        <?php } ?>
    </div>
</main>
<?php require_once AMAN_ROOT . '/includes/footer_citoyen.php'; ?>
