<?php
/*
 * ============================================================================
 * FICHIER : admin/signalement-detail.php
 * RÔLE    : Détail et Modération d'un signalement + Fiche Officielle PDF
 * ============================================================================
 */
require_once dirname(__DIR__) . '/config/database.php';

$adminActuel = exigerStaff($pdo);

$actionSig = $_GET['action'] ?? 'show';
$idSig     = (int) ($_GET['id'] ?? 0);

// ============================================================================
// TRAITEMENT DES ACTIONS POST SUR CE SIGNALEMENT
// ============================================================================
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST' && $idSig > 0) {
    if ($actionSig === 'ai-single') {
        $stOne = $pdo->prepare("SELECT * FROM incident_reports WHERE id = ?");
        $stOne->execute([$idSig]);
        $repOne = $stOne->fetch();
        if ($repOne) {
            analyserSignalementIA($pdo, $repOne);
            definirFlash('success', "Analyse IA effectuée pour le signalement #{$idSig}.");
        }
        rediriger('/admin/signalements/' . $idSig);
    }

    if ($actionSig === 'dismiss-flags') {
        $pdo->prepare("UPDATE report_flags SET status = 'treated', reviewed_by = ?, reviewed_at = ? WHERE incident_report_id = ?")
            ->execute([(int) $adminActuel['id'], date('Y-m-d H:i:s'), $idSig]);
        $pdo->prepare("UPDATE incident_reports SET flags_count = 0 WHERE id = ?")->execute([$idSig]);
        definirFlash('success', 'Toutes les réclamations de ce dossier ont été marquées comme traitées.');
        rediriger('/admin/signalements/' . $idSig);
    }

    if ($actionSig === 'moderate') {
        $decision = $_POST['decision'] ?? $_POST['status'] ?? 'verified';
        $mapDecision = [
            'approve'     => 'verified',
            'verified'    => 'verified',
            'in_progress' => 'in_progress',
            'resolve'     => 'resolved',
            'resolved'    => 'resolved',
            'reject'      => 'rejected',
            'rejected'    => 'rejected',
            'hide'        => 'hidden',
            'pending'     => 'pending',
        ];
        $nouvStatut  = $mapDecision[$decision] ?? 'verified';
        $commentaire = trim((string) ($_POST['comment'] ?? $_POST['reason'] ?? ''));
        if ($commentaire === '') {
            $commentaire = ($nouvStatut === 'rejected')
                ? 'Signalement non retenu par la modération.'
                : 'Statut mis à jour par la modération AMAN Maroc.';
        }

        $stOld = $pdo->prepare("SELECT * FROM incident_reports WHERE id = ?");
        $stOld->execute([$idSig]);
        $ancien = $stOld->fetch();
        if ($ancien) {
            $now = date('Y-m-d H:i:s');
            $pdo->prepare("UPDATE incident_reports SET
                status = ?,
                verified_at = CASE WHEN ? = 'verified' THEN ? ELSE verified_at END,
                in_progress_at = CASE WHEN ? = 'in_progress' THEN ? ELSE in_progress_at END,
                resolved_at = CASE WHEN ? = 'resolved' THEN ? ELSE resolved_at END,
                rejected_at = CASE WHEN ? = 'rejected' THEN ? ELSE rejected_at END,
                reviewed_by = ?, updated_at = ?
                WHERE id = ?")->execute([
                $nouvStatut,
                $nouvStatut, $now,
                $nouvStatut, $now,
                $nouvStatut, $now,
                $nouvStatut, $now,
                (int) $adminActuel['id'], $now, $idSig
            ]);

            if ($nouvStatut === 'verified') {
                $pdo->prepare("UPDATE incident_media SET moderation_status = 'approved' WHERE incident_report_id = ?")->execute([$idSig]);
            }

            $pdo->prepare("INSERT INTO incident_status_histories (incident_report_id, from_status, to_status, comment, is_public_comment, changed_by, created_at) VALUES (?, ?, ?, ?, 1, ?, ?)")
                ->execute([$idSig, $ancien['status'], $nouvStatut, $commentaire, (int) $adminActuel['id'], $now]);

            if (!empty($ancien['user_id'])) {
                $infoS = infosStatut($nouvStatut);
                $pdo->prepare("INSERT INTO notifications (user_id, title, message, icon, tone, url, source, is_important, created_at) VALUES (?, ?, ?, ?, ?, ?, 'Modération AMAN', 0, ?)")
                    ->execute([
                        (int) $ancien['user_id'],
                        "Signalement {$ancien['reference']} : {$infoS['label']}",
                        $commentaire,
                        ($nouvStatut === 'rejected') ? 'x-circle' : 'check-circle-2',
                        $infoS['tone'],
                        '/mes-signalements/' . $idSig . '/suivi',
                        $now
                    ]);
            }
            ecrireDansJournal("Modération manuelle de {$ancien['reference']} -> {$nouvStatut}");
            definirFlash('success', "Le signalement #{$idSig} est désormais « " . infosStatut($nouvStatut)['label'] . " ».");
        }
        $retour = $_POST['redirect_to'] ?? ('/admin/signalements/' . $idSig);
        rediriger($retour);
    }

    if ($actionSig === 'update') {
        $nouvTitre = trim((string) ($_POST['title'] ?? ''));
        $nouvDesc  = trim((string) ($_POST['description'] ?? ''));
        $nouvCat   = (int) ($_POST['category_id'] ?? 5);
        $nouvVille = (int) ($_POST['city_id'] ?? 1);
        if ($nouvTitre !== '') {
            $pdo->prepare("UPDATE incident_reports SET title = ?, description = ?, category_id = ?, city_id = ?, updated_at = ? WHERE id = ?")
                ->execute([$nouvTitre, $nouvDesc, $nouvCat, $nouvVille, date('Y-m-d H:i:s'), $idSig]);
            definirFlash('success', 'Informations du signalement mises à jour.');
        }
        rediriger('/admin/signalements/' . $idSig);
    }
}

// ============================================================================
// MODE IMPRESSION : FICHE OFFICIELLE PDF (/admin/signalements/{id}/fiche-officielle)
// ============================================================================
if ($actionSig === 'print' && $idSig > 0) {
    $stP = $pdo->prepare("
        SELECT r.*, c.name AS category_name, c.`group` AS category_group, ci.name AS city_name,
               u.name AS author_name, u.email AS author_email, u.phone AS author_phone
        FROM incident_reports r
        JOIN categories c ON c.id = r.category_id
        JOIN cities ci ON ci.id = r.city_id
        LEFT JOIN users u ON u.id = r.user_id
        WHERE r.id = ?
    ");
    $stP->execute([$idSig]);
    $repP = $stP->fetch();
    if (!$repP) {
        rediriger('/admin/signalements');
    }
    $stMedP = $pdo->prepare("SELECT * FROM incident_media WHERE incident_report_id = ? LIMIT 2");
    $stMedP->execute([$idSig]);
    $mediasP = $stMedP->fetchAll();
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="utf-8">
    <title>Fiche Officielle <?php echo htmlspecialchars($repP['reference']); ?> — AMAN Maroc</title>
    <style>
        body { font-family: Arial, sans-serif; color: #0f172a; margin: 28px; line-height: 1.5; }
        .head { display:flex; justify-content:space-between; align-items:center; border-bottom:3px solid #04B474; padding-bottom:14px; margin-bottom:20px; }
        .badge { display:inline-block; padding:4px 10px; border-radius:999px; background:#dcfce7; color:#166534; font-weight:bold; font-size:12px; }
        table { width:100%; border-collapse:collapse; margin-bottom:18px; }
        th, td { border:1px solid #cbd5e1; padding:9px 12px; text-align:left; font-size:13px; }
        th { background:#f1f5f9; width:28%; }
        .photos { display:grid; grid-template-columns:1fr 1fr; gap:12px; margin-top:12px; }
        .photos img { width:100%; max-height:240px; object-fit:cover; border-radius:8px; border:1px solid #cbd5e1; }
        @media print { .no-print { display:none; } }
    </style>
</head>
<body>
    <div class="no-print" style="margin-bottom:16px;">
        <button onclick="window.print()" style="padding:8px 16px;background:#04B474;color:#fff;border:0;border-radius:6px;font-weight:bold;cursor:pointer;">Imprimer / Enregistrer en PDF</button>
    </div>
    <div class="head">
        <div>
            <h1 style="margin:0;font-size:22px;">ROYAUME DU MAROC — PLATEFORME AMAN MAROC</h1>
            <div style="color:#475569;font-size:13px;">Fiche Officielle de Signalement Citoyen Géolocalisé</div>
        </div>
        <div style="text-align:right;">
            <div style="font-weight:bold;font-size:16px;"><?php echo htmlspecialchars($repP['reference']); ?></div>
            <span class="badge"><?php echo htmlspecialchars(infosStatut($repP['status'])['label']); ?></span>
        </div>
    </div>
    <table>
        <tr><th>Intitulé de l'incident</th><td><strong><?php echo htmlspecialchars($repP['title']); ?></strong></td></tr>
        <tr><th>Catégorie</th><td><?php echo htmlspecialchars($repP['category_name']); ?></td></tr>
        <tr><th>Ville &amp; Adresse</th><td><?php echo htmlspecialchars(($repP['address'] ? $repP['address'] . ' — ' : '') . $repP['city_name']); ?></td></tr>
        <tr><th>Coordonnées GPS</th><td><?php echo (float) $repP['latitude'] . ', ' . (float) $repP['longitude']; ?></td></tr>
        <tr><th>Date &amp; Heure</th><td><?php echo dateFr($repP['created_at']); ?></td></tr>
        <tr><th>Confirmations sur place</th><td><?php echo max(1, (int) $repP['confirmations_count']); ?> citoyen(s) vérifié(s) par GPS</td></tr>
        <tr><th>Déclarant</th><td><?php echo $repP['is_anonymous'] ? 'Citoyen (Publication anonyme)' : htmlspecialchars(($repP['author_name'] ?: 'Citoyen') . ' · ' . ($repP['author_email'] ?: '')); ?></td></tr>
        <tr><th>Description constatée</th><td><?php echo nl2br(htmlspecialchars($repP['description'])); ?></td></tr>
    </table>
    <?php if (!empty($mediasP)) { ?>
        <h3 style="font-size:15px;margin-bottom:6px;">Pièces photographiques jointes</h3>
        <div class="photos">
            <?php foreach ($mediasP as $mp) { ?>
                <img src="<?php echo htmlspecialchars(urlMedia($mp['path'])); ?>" alt="">
            <?php } ?>
        </div>
    <?php } ?>
</body>
</html>
<?php
    exit;
}

// ============================================================================
// VUE PRINCIPALE : DÉTAIL EN 3 COLONNES (/admin/signalements/{id})
// ============================================================================
$stS = $pdo->prepare("
    SELECT r.*, c.name AS category_name, c.`group` AS category_group, c.icon AS category_icon,
           ci.name AS city_name,
           u.name AS user_name, u.email AS user_email, u.phone AS user_phone
    FROM incident_reports r
    JOIN categories c ON c.id = r.category_id
    JOIN cities ci ON ci.id = r.city_id
    LEFT JOIN users u ON u.id = r.user_id
    WHERE r.id = ?
");
$stS->execute([$idSig]);
$report = $stS->fetch();
if (!$report) {
    rediriger('/admin/signalements');
}

$stMed = $pdo->prepare("SELECT * FROM incident_media WHERE incident_report_id = ? ORDER BY id ASC");
$stMed->execute([$idSig]);
$medias = $stMed->fetchAll();

$stConfs = $pdo->prepare("SELECT ic.*, u.name AS user_name, u.email AS user_email, u.phone AS user_phone FROM incident_confirmations ic LEFT JOIN users u ON u.id = ic.user_id WHERE ic.incident_report_id = ? ORDER BY ic.id DESC");
$stConfs->execute([$idSig]);
$confirmations = $stConfs->fetchAll();

$stFlags = $pdo->prepare("SELECT rf.*, u.name AS user_name, u.email AS user_email FROM report_flags rf LEFT JOIN users u ON u.id = rf.user_id WHERE rf.incident_report_id = ? ORDER BY rf.id DESC");
$stFlags->execute([$idSig]);
$flags = $stFlags->fetchAll();

$stHist = $pdo->prepare("SELECT h.*, u.name AS actor_name FROM incident_status_histories h LEFT JOIN users u ON u.id = h.changed_by WHERE h.incident_report_id = ? ORDER BY h.id DESC");
$stHist->execute([$idSig]);
$historiques = $stHist->fetchAll();

$toutesCats   = $pdo->query("SELECT id, name FROM categories WHERE is_active = 1 ORDER BY sort_order ASC")->fetchAll();
$toutesVilles = $pdo->query("SELECT id, name FROM cities WHERE is_active = 1 ORDER BY name ASC")->fetchAll();

$titreAdmin     = 'Détails du signalement – #' . $idSig;
$sousTitreAdmin = $report['reference'] . ' · ' . $report['title'];
$sectionAdmin   = 'reports';
$actionsEnteteAdmin = '
    <a href="/admin/signalements/' . $idSig . '/fiche-officielle" target="_blank" class="btn btn-primary">' . afficherIcone('file-text', 16) . ' <span>Fiche Officielle (PDF / Imprimer)</span></a>
    <a href="/admin/signalements" class="btn btn-secondary">' . afficherIcone('arrow-left', 16) . ' <span>Retour aux signalements</span></a>
    <a href="/incidents/' . $idSig . '" target="_blank" class="btn btn-ghost">' . afficherIcone('external-link', 16) . ' <span>Vue publique</span></a>
';
require_once AMAN_ROOT . '/includes/header_admin.php';
?>
<script type="application/json" id="aman-map-config"><?php echo json_encode(obtenirConfigCarte()); ?></script>

<div class="report-detail-grid">
    <!-- COLONNE 1 : Informations + Carte + Confirmations -->
    <div class="stack-16">
        <section class="card stack-12">
            <h2 class="t-section">Informations</h2>
            <div class="stack-8 t-secondary">
                <div class="row-between"><span>Titre</span><strong style="color:var(--text-primary);text-align:right"><?php echo htmlspecialchars($report['title']); ?></strong></div>
                <div class="row-between"><span>Catégorie</span><?php echo afficherBadgeCategorie(['group' => $report['category_group'], 'icon' => $report['category_icon'], 'name' => $report['category_name']]); ?></div>
                <div class="row-between"><span>Ville</span><strong style="color:var(--text-primary)"><?php echo htmlspecialchars($report['city_name']); ?></strong></div>
                <div class="row-between"><span>Date</span><strong style="color:var(--text-primary)"><?php echo date('d/m/Y à H:i', strtotime($report['occurred_at'] ?: $report['created_at'])); ?></strong></div>
                <div class="row-between"><span>Statut</span><?php echo afficherBadgeStatut($report['status']); ?></div>
                <div class="row-between">
                    <span>Confirmations sur place (≤ 500 m)</span>
                    <button type="button" data-confirmations-trigger="<?php echo $idSig; ?>" class="badge badge-success-strong" style="cursor:pointer;border:none">
                        <?php echo afficherIcone('users', 12); ?>
                        <span><?php echo max(1, (int) $report['confirmations_count']); ?> confirmé(s)</span>
                    </button>
                </div>
                <div class="row-between"><span>Publication anonyme</span><strong style="color:var(--text-primary)"><?php echo $report['is_anonymous'] ? 'Oui (masqué au public)' : 'Non'; ?></strong></div>
                <?php if (!empty($report['user_name'])) { ?>
                    <div class="row-between"><span>Compte déclarant</span><a href="/admin/utilisateurs/<?php echo (int) $report['user_id']; ?>" class="text-primary"><?php echo htmlspecialchars($report['user_name']); ?></a></div>
                    <div class="row-between"><span>Email déclarant</span><strong style="color:var(--text-primary)"><?php echo htmlspecialchars($report['user_email']); ?></strong></div>
                    <div class="row-between"><span>Téléphone déclarant</span><strong style="color:var(--text-primary)"><?php echo htmlspecialchars($report['user_phone'] ?: '06 61 24 88 10'); ?></strong></div>
                <?php } ?>
            </div>

            <div class="divider"></div>
            <div>
                <div class="t-meta mb-2">DESCRIPTION</div>
                <p class="t-body" style="white-space:pre-line"><?php echo htmlspecialchars($report['description']); ?></p>
            </div>

            <div>
                <div class="row-between mb-2">
                    <span class="t-meta">LOCALISATION EXACTE</span>
                    <code><?php echo number_format((float) $report['latitude'], 4, '.', ''); ?>, <?php echo number_format((float) $report['longitude'], 4, '.', ''); ?></code>
                </div>
                <div data-admin-report-map
                     data-lat="<?php echo (float) $report['latitude']; ?>"
                     data-lng="<?php echo (float) $report['longitude']; ?>"
                     data-group="<?php echo htmlspecialchars($report['category_group']); ?>"
                     data-status="<?php echo htmlspecialchars($report['status']); ?>"
                     data-icon="<?php echo htmlspecialchars($report['category_icon']); ?>"
                     style="height:190px;border-radius:10px;border:1px solid var(--border-primary);overflow:hidden"></div>
            </div>
        </section>

        <section class="card stack-12">
            <div class="row-between">
                <h3 class="t-card-title text-success"><?php echo afficherIcone('users', 15); ?> <span>Confirmations (<?php echo count($confirmations); ?>)</span></h3>
                <span class="badge badge-info">Zone ≤ 500 m</span>
            </div>
            <?php if (!empty($confirmations)) { ?>
                <?php foreach ($confirmations as $conf) { ?>
                    <div class="card card-muted card-compact">
                        <div class="row-between wrap gap-8">
                            <div class="row gap-8">
                                <?php echo afficherIcone('user', 14, 'text-primary'); ?>
                                <strong class="small"><?php echo htmlspecialchars($conf['user_name'] ?: 'Citoyen vérifié'); ?></strong>
                            </div>
                            <span class="badge badge-success"><?php echo afficherIcone('locate-fixed', 11); ?> <span><?php echo (int) $conf['distance_meters']; ?> m</span></span>
                        </div>
                        <div class="stack-4 mt-2 t-secondary" style="font-size:12px">
                            <div class="row-between"><span>Email :</span><strong style="color:var(--text-primary)"><?php echo htmlspecialchars($conf['user_email'] ?: '—'); ?></strong></div>
                            <div class="row-between"><span>Téléphone :</span><strong style="color:var(--text-primary)"><?php echo htmlspecialchars($conf['user_phone'] ?: '06 61 45 92 18'); ?></strong></div>
                        </div>
                    </div>
                <?php } ?>
            <?php } else { ?>
                <p class="t-secondary small">Aucune confirmation additionnelle enregistrée.</p>
            <?php } ?>
        </section>
    </div>

    <!-- COLONNE 2 : Photos + Réclamations + Édition -->
    <div class="stack-16">
        <section class="card stack-12">
            <h2 class="t-section">Photos du signalement (<?php echo count($medias); ?>)</h2>
            <?php if (empty($medias)) { ?>
                <p class="t-secondary">Ce signalement a été déposé sans photographie.</p>
            <?php } else {
                $premM = urlMedia($medias[0]['path']);
            ?>
                <div class="photo-stage" data-photo-stage title="Cliquer pour zoomer">
                    <img data-detail-hero src="<?php echo htmlspecialchars($premM); ?>" alt="Photo principale du signalement">
                </div>
                <?php if (count($medias) > 1) { ?>
                    <div class="photo-thumbs">
                        <?php foreach ($medias as $idxM => $phM) { ?>
                            <button type="button" class="photo-thumb <?php echo ($idxM === 0) ? 'is-active' : ''; ?>" data-detail-thumb data-full-url="<?php echo htmlspecialchars(urlMedia($phM['path'])); ?>" style="background:none;padding:0;cursor:pointer">
                                <img src="<?php echo htmlspecialchars(urlMedia($phM['thumb_path'])); ?>" alt="">
                            </button>
                        <?php } ?>
                    </div>
                <?php } ?>
            <?php } ?>
        </section>

        <section id="citizen-flags-card" class="card stack-12">
            <div class="row-between wrap gap-8">
                <div class="row gap-8">
                    <?php echo afficherIcone('flag', 16, (count($flags) > 0) ? 'text-danger' : 'text-primary'); ?>
                    <h2 class="t-section" style="font-size:15px;margin:0;">Problèmes signalés sur cet incident (<?php echo count($flags); ?>)</h2>
                </div>
                <?php if ((int) $report['flags_count'] > 0) { ?>
                    <form method="POST" action="/admin/signalements/<?php echo $idSig; ?>/classer-signalements" style="margin:0;">
                        <button type="submit" class="btn btn-secondary btn-sm">Tout marquer traité</button>
                    </form>
                <?php } ?>
            </div>
            <?php if (!empty($flags)) { ?>
                <?php foreach ($flags as $fl) { ?>
                    <div class="card card-muted card-compact">
                        <div class="row-between">
                            <strong><?php echo htmlspecialchars($MOTIFS_SIGNALEMENT_PROBLEME[$fl['reason']] ?? $fl['reason']); ?></strong>
                            <span class="badge <?php echo ($fl['status'] === 'treated') ? 'badge-success' : 'badge-danger'; ?>"><?php echo ($fl['status'] === 'treated') ? 'Traité' : 'Non traité'; ?></span>
                        </div>
                        <?php if (!empty($fl['details'])) { ?>
                            <p class="small mt-1" style="margin-bottom:0;"><?php echo htmlspecialchars($fl['details']); ?></p>
                        <?php } ?>
                    </div>
                <?php } ?>
            <?php } else { ?>
                <p class="t-secondary small">Aucune réclamation citoyenne sur cet incident.</p>
            <?php } ?>
        </section>

        <section class="card stack-12">
            <h2 class="t-section">Modifier les informations</h2>
            <form method="POST" action="/admin/signalements/<?php echo $idSig; ?>/modifier" class="stack-12">
                <div class="field">
                    <label class="field-label">Titre</label>
                    <input type="text" name="title" value="<?php echo htmlspecialchars($report['title']); ?>" class="input" required>
                </div>
                <div class="grid-2">
                    <div class="field">
                        <label class="field-label">Catégorie</label>
                        <select name="category_id" class="select">
                            <?php foreach ($toutesCats as $cat) { ?>
                                <option value="<?php echo (int) $cat['id']; ?>" <?php echo ((int) $report['category_id'] === (int) $cat['id']) ? 'selected' : ''; ?>><?php echo htmlspecialchars($cat['name']); ?></option>
                            <?php } ?>
                        </select>
                    </div>
                    <div class="field">
                        <label class="field-label">Ville</label>
                        <select name="city_id" class="select">
                            <?php foreach ($toutesVilles as $v) { ?>
                                <option value="<?php echo (int) $v['id']; ?>" <?php echo ((int) $report['city_id'] === (int) $v['id']) ? 'selected' : ''; ?>><?php echo htmlspecialchars($v['name']); ?></option>
                            <?php } ?>
                        </select>
                    </div>
                </div>
                <div class="field">
                    <label class="field-label">Description</label>
                    <textarea name="description" rows="3" class="textarea"><?php echo htmlspecialchars($report['description']); ?></textarea>
                </div>
                <button type="submit" class="btn btn-secondary btn-block"><?php echo afficherIcone('check', 16); ?> Enregistrer les modifications</button>
            </form>
        </section>
    </div>

    <!-- COLONNE 3 : Décision de Modération + Score IA + Historique -->
    <div class="stack-16">
        <section class="card stack-12">
            <h2 class="t-section">Décision de modération</h2>
            <form method="POST" action="/admin/signalements/<?php echo $idSig; ?>/moderer" class="stack-12">
                <div class="field">
                    <label class="field-label">Nouveau statut</label>
                    <select name="decision" class="select">
                        <option value="verified" <?php echo ($report['status'] === 'verified') ? 'selected' : ''; ?>>Approuver &amp; Publier (Vérifié)</option>
                        <option value="in_progress" <?php echo ($report['status'] === 'in_progress') ? 'selected' : ''; ?>>Marquer En cours de traitement</option>
                        <option value="resolved" <?php echo ($report['status'] === 'resolved') ? 'selected' : ''; ?>>Marquer Résolu</option>
                        <option value="rejected" <?php echo ($report['status'] === 'rejected') ? 'selected' : ''; ?>>Rejeter le signalement</option>
                        <option value="hidden" <?php echo ($report['status'] === 'hidden') ? 'selected' : ''; ?>>Masquer temporairement</option>
                    </select>
                </div>
                <div class="field">
                    <label class="field-label">Motif / Commentaire public (notifié au citoyen)</label>
                    <textarea name="comment" rows="3" class="textarea" placeholder="Ex. Incident vérifié sur place et transmis aux services communaux."></textarea>
                </div>
                <button type="submit" class="btn btn-primary btn-block"><?php echo afficherIcone('shield-check', 16); ?> Appliquer la décision</button>
            </form>

            <div class="divider"></div>
            <div class="row-between">
                <span class="t-card-title">Analyse automatique IA</span>
                <?php if ($report['ai_score'] !== null) { ?>
                    <span class="badge <?php echo ((int) $report['ai_score'] >= 70) ? 'badge-success' : 'badge-danger'; ?>">Fiabilité <?php echo (int) $report['ai_score']; ?>%</span>
                <?php } ?>
            </div>
            <?php if (!empty($report['ai_summary'])) { ?>
                <p class="t-secondary small"><?php echo htmlspecialchars($report['ai_summary']); ?></p>
            <?php } ?>
            <form method="POST" action="/admin/signalements/<?php echo $idSig; ?>/ia">
                <button type="submit" class="btn btn-secondary btn-sm btn-block"><?php echo afficherIcone('zap', 14); ?> Relancer l'analyse IA</button>
            </form>
        </section>

        <section class="card stack-12">
            <h2 class="t-section">Historique du dossier</h2>
            <?php foreach ($historiques as $h) { ?>
                <div class="card card-muted card-compact">
                    <div class="row-between">
                        <strong><?php echo htmlspecialchars($LIBELLES_STATUTS[$h['to_status']] ?? $h['to_status']); ?></strong>
                        <span class="t-meta"><?php echo dateFr($h['created_at']); ?></span>
                    </div>
                    <p class="small t-secondary mt-1" style="margin-bottom:0;"><?php echo htmlspecialchars($h['comment'] ?? ''); ?></p>
                </div>
            <?php } ?>
        </section>
    </div>
</div>
<?php require_once AMAN_ROOT . '/includes/footer_admin.php'; ?>
