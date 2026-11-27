<?php
/*
 * ============================================================================
 * FICHIER : admin/reclamations.php
 * RÔLE    : Traitement des problèmes signalés par les citoyens (/admin/problemes)
 * ============================================================================
 */
require_once dirname(__DIR__) . '/config/database.php';

$adminActuel = exigerStaff($pdo);
$idItem      = (int) ($_GET['id'] ?? 0);

// Action POST : Changer le statut d'une réclamation
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST' && $idItem > 0) {
    $nouvSt = (($_POST['decision'] ?? 'treated') === 'treated') ? 'treated' : 'open';
    $pdo->prepare("UPDATE report_flags SET status = ?, reviewed_by = ?, reviewed_at = ? WHERE id = ?")
        ->execute([$nouvSt, (int) $adminActuel['id'], date('Y-m-d H:i:s'), $idItem]);
    definirFlash('success', ($nouvSt === 'treated') ? 'Réclamation marquée comme traitée.' : 'Réclamation remise en attente.');
    rediriger('/admin/problemes');
}

$filtreSt  = $_GET['status'] ?? '';
$recherche = trim((string) ($_GET['q'] ?? ''));
$motifF    = $_GET['reason'] ?? '';

$nbAll     = (int) $pdo->query("SELECT COUNT(*) FROM report_flags")->fetchColumn();
$nbOpen    = (int) $pdo->query("SELECT COUNT(*) FROM report_flags WHERE status = 'open'")->fetchColumn();
$nbTreated = (int) $pdo->query("SELECT COUNT(*) FROM report_flags WHERE status = 'treated'")->fetchColumn();

$sqlF = "
    SELECT rf.*, u.name AS user_name, u.email AS user_email,
           r.title AS report_title, r.reference AS report_ref, ci.name AS city_name, c.name AS category_name
    FROM report_flags rf
    LEFT JOIN users u ON u.id = rf.user_id
    LEFT JOIN incident_reports r ON r.id = rf.incident_report_id
    LEFT JOIN cities ci ON ci.id = r.city_id
    LEFT JOIN categories c ON c.id = r.category_id
    WHERE 1=1
";
$pF = [];
if ($filtreSt !== '') {
    $sqlF .= " AND rf.status = ?";
    $pF[] = $filtreSt;
}
if ($motifF !== '') {
    $sqlF .= " AND rf.reason = ?";
    $pF[] = $motifF;
}
if ($recherche !== '') {
    $sqlF .= " AND (r.reference LIKE ? OR u.name LIKE ? OR rf.details LIKE ?)";
    $pF[] = "%{$recherche}%";
    $pF[] = "%{$recherche}%";
    $pF[] = "%{$recherche}%";
}
$sqlF .= " ORDER BY rf.id DESC";
$stFl = $pdo->prepare($sqlF);
$stFl->execute($pF);
$flags = $stFl->fetchAll();

$titreAdmin     = 'Problèmes signalés (Signaler un problème)';
$sousTitreAdmin = 'Réception et traitement des problèmes signalés par les citoyens sur les incidents';
$sectionAdmin   = 'flags';
$actionsEnteteAdmin = '<span class="badge ' . (($nbOpen > 0) ? 'badge-danger' : 'badge-success') . '" style="padding:6px 12px;font-size:12.5px;">' . afficherIcone('flag', 14) . " <span>{$nbOpen} non traité(s) · {$nbTreated} traité(s)</span></span>";
require_once AMAN_ROOT . '/includes/header_admin.php';
?>
<div class="tabs mb-12">
    <a href="/admin/problemes" class="tab <?php echo ($filtreSt === '') ? 'is-active' : ''; ?>"><span>Tous les rapports (<?php echo $nbAll; ?>)</span></a>
    <a href="/admin/problemes?status=open" class="tab <?php echo ($filtreSt === 'open') ? 'is-active' : ''; ?>"><span>Non traités (<?php echo $nbOpen; ?>)</span></a>
    <a href="/admin/problemes?status=treated" class="tab <?php echo ($filtreSt === 'treated') ? 'is-active' : ''; ?>"><span>Traités (<?php echo $nbTreated; ?>)</span></a>
</div>

<div class="table-wrap">
    <table class="data-table">
        <thead>
            <tr>
                <th>#</th>
                <th>Citoyen déclarant</th>
                <th>Incident concerné</th>
                <th>Motif &amp; Détails</th>
                <th>Date</th>
                <th>État</th>
                <th class="text-right">Traitement (Action)</th>
            </tr>
        </thead>
        <tbody>
            <?php
            foreach ($flags as $fl) {
                $estTraite = ($fl['status'] === 'treated');
            ?>
                <tr>
                    <td class="cell-id"><strong>#<?php echo (int) $fl['id']; ?></strong></td>
                    <td>
                        <strong><?php echo htmlspecialchars($fl['user_name'] ?: 'Citoyen'); ?></strong>
                        <div class="t-meta"><?php echo htmlspecialchars($fl['user_email'] ?: ''); ?></div>
                    </td>
                    <td class="cell-title">
                        <a href="/admin/signalements/<?php echo (int) $fl['incident_report_id']; ?>" style="font-weight:700;"><?php echo htmlspecialchars($fl['report_title'] ?: 'Incident'); ?></a>
                        <div class="t-meta"><?php echo htmlspecialchars(($fl['report_ref'] ?: '') . ' · ' . ($fl['city_name'] ?: '')); ?></div>
                    </td>
                    <td>
                        <span class="badge badge-warning"><?php echo afficherIcone('flag', 11); ?> <?php echo htmlspecialchars($MOTIFS_SIGNALEMENT_PROBLEME[$fl['reason']] ?? $fl['reason']); ?></span>
                        <?php if (!empty($fl['details'])) { ?><p class="small mt-1" style="margin:0;"><?php echo htmlspecialchars($fl['details']); ?></p><?php } ?>
                    </td>
                    <td class="t-secondary"><?php echo dateFr($fl['created_at']); ?></td>
                    <td>
                        <span class="badge <?php echo $estTraite ? 'badge-success-strong' : 'badge-danger'; ?>">
                            <?php echo $estTraite ? 'Traité' : 'Non traité'; ?>
                        </span>
                    </td>
                    <td>
                        <div class="table-actions" style="justify-content:flex-end;gap:6px;">
                            <form method="POST" action="/admin/problemes/<?php echo (int) $fl['id']; ?>/statut" style="margin:0;">
                                <input type="hidden" name="decision" value="treated">
                                <button type="submit" class="btn btn-primary btn-sm" <?php echo $estTraite ? 'disabled' : ''; ?>>Traité</button>
                            </form>
                            <form method="POST" action="/admin/problemes/<?php echo (int) $fl['id']; ?>/statut" style="margin:0;">
                                <input type="hidden" name="decision" value="untreated">
                                <button type="submit" class="btn btn-secondary btn-sm" <?php echo !$estTraite ? 'disabled' : ''; ?>>Non traité</button>
                            </form>
                        </div>
                    </td>
                </tr>
            <?php } ?>
        </tbody>
    </table>
</div>
<?php require_once AMAN_ROOT . '/includes/footer_admin.php'; ?>
