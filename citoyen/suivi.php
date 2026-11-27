<?php
/*
 * ============================================================================
 * FICHIER : citoyen/suivi.php
 * RÔLE    : Timeline de suivi détaillé d'un dossier citoyen (/mes-signalements/{id}/suivi)
 * ============================================================================
 */
require_once dirname(__DIR__) . '/config/database.php';

traiterValidationAutoIA($pdo, false);
$utilisateur = exigerConnexion($pdo);

$idSuivi = (int) ($_GET['id'] ?? ($_GET['suivi_id'] ?? 0));
$stRep = $pdo->prepare("
    SELECT r.*, c.name AS category_name, c.`group` AS category_group, c.icon AS category_icon,
           ci.name AS city_name
    FROM incident_reports r
    JOIN categories c ON c.id = r.category_id
    JOIN cities ci ON ci.id = r.city_id
    WHERE r.id = ?
    LIMIT 1
");
$stRep->execute([$idSuivi]);
$report = $stRep->fetch();

if (!$report) {
    rediriger('/mes-signalements');
}

$stMed = $pdo->prepare("SELECT * FROM incident_media WHERE incident_report_id = ? ORDER BY id ASC");
$stMed->execute([$idSuivi]);
$medias = $stMed->fetchAll();

$stHist = $pdo->prepare("SELECT * FROM incident_status_histories WHERE incident_report_id = ? AND is_public_comment = 1 ORDER BY id ASC");
$stHist->execute([$idSuivi]);
$commentaires = $stHist->fetchAll();
$dernierCommentaire = !empty($commentaires) ? end($commentaires)['comment'] : '';

$statutCourant = $report['status'];
$etapes = [
    [
        'label'   => 'Signalement reçu',
        'done'    => true,
        'current' => ($statutCourant === 'pending'),
        'date'    => $report['created_at'],
    ],
    [
        'label'   => ($statutCourant === 'rejected') ? 'Décision de modération (Non retenu)' : 'Vérification par la modération',
        'done'    => ($statutCourant !== 'pending'),
        'current' => in_array($statutCourant, ['verified', 'rejected'], true),
        'date'    => $report['verified_at'] ?: $report['rejected_at'],
    ],
    [
        'label'   => 'Prise en charge par les services',
        'done'    => in_array($statutCourant, ['in_progress', 'resolved'], true),
        'current' => ($statutCourant === 'in_progress'),
        'date'    => $report['in_progress_at'],
    ],
    [
        'label'   => 'Incident résolu',
        'done'    => ($statutCourant === 'resolved'),
        'current' => ($statutCourant === 'resolved'),
        'date'    => $report['resolved_at'],
    ],
];

$titrePage = 'Suivi du signalement';
require_once AMAN_ROOT . '/includes/header_citoyen.php';
?>
<header class="app-bar">
    <div class="app-bar-inner">
        <a href="/mes-signalements" class="btn btn-ghost btn-icon" aria-label="Retour"><?php echo afficherIcone('arrow-left', 18); ?></a>
        <h1>Suivi de mon signalement</h1>
    </div>
</header>

<main class="app-main">
    <?php
    if (!empty($medias)) {
        $premPhoto = urlMedia($medias[0]['path']);
    ?>
        <div class="mb-3">
            <img class="gallery-hero" src="<?php echo htmlspecialchars($premPhoto); ?>" alt="Photo envoyée avec votre signalement" data-lightbox="<?php echo htmlspecialchars($premPhoto); ?>" tabindex="0">
        </div>
    <?php } ?>

    <div class="card">
        <div class="row" style="align-items:flex-start;gap:12px">
            <span class="list-ico ico-<?php echo htmlspecialchars($report['category_group']); ?>"><?php echo afficherIcone($report['category_icon'], 18); ?></span>
            <div class="grow">
                <div class="row-between wrap gap-8">
                    <span class="t-meta" style="font-weight:700;letter-spacing:.03em;"><?php echo htmlspecialchars($report['reference']); ?></span>
                    <?php echo afficherBadgeStatut($report['status']); ?>
                </div>
                <div class="list-title mt-1" style="white-space:normal;font-size:15.5px;line-height:1.35;"><?php echo htmlspecialchars($report['title']); ?></div>
                <div class="list-meta mt-2">
                    <span><?php echo afficherIcone('map-pin', 13); ?> <?php echo htmlspecialchars($report['address'] ? $report['address'] . ' · ' . $report['city_name'] : $report['city_name']); ?></span>
                    <span>· <?php echo dateFr($report['created_at']); ?></span>
                </div>
                <?php if (!empty($report['description'])) { ?>
                    <p class="small muted mt-2" style="white-space:pre-line;line-height:1.5;margin-bottom:0;"><?php echo htmlspecialchars($report['description']); ?></p>
                <?php } ?>
            </div>
        </div>
    </div>

    <?php if (in_array($statutCourant, ['rejected', 'hidden', 'duplicate'], true)) { ?>
        <div class="alert <?php echo ($statutCourant === 'rejected') ? 'alert-danger' : 'alert-info'; ?> mt-3">
            <?php echo afficherIcone(($statutCourant === 'rejected') ? 'x-circle' : 'info', 18); ?>
            <div>
                <strong style="display:block;margin-bottom:2px;">
                    <?php
                    switch ($statutCourant) {
                        case 'rejected':
                            echo 'Signalement rejeté — non publié publiquement';
                            break;
                        case 'hidden':
                            echo 'Signalement masqué temporairement';
                            break;
                        case 'duplicate':
                            echo 'Signalement fusionné (doublon)';
                            break;
                    }
                    ?>
                </strong>
                <span><?php echo htmlspecialchars($dernierCommentaire ?: "Ce signalement n'a pas été retenu par la modération."); ?></span>
            </div>
        </div>
    <?php } ?>

    <section class="card mt-3" aria-labelledby="tl-title">
        <h2 id="tl-title" class="card-title mb-4">Étapes du dossier</h2>
        <ol class="timeline">
            <?php foreach ($etapes as $step) { ?>
                <li class="<?php echo $step['done'] ? 'is-done' : ''; ?> <?php echo $step['current'] ? 'is-current' : ''; ?>">
                    <span class="t-dot"><?php echo afficherIcone($step['done'] ? 'check' : 'circle-dot', 14); ?></span>
                    <div class="t-title"><?php echo htmlspecialchars($step['label']); ?></div>
                    <div class="t-date">
                        <?php
                        if ($step['date'] && $step['done']) {
                            echo dateFr($step['date']);
                        } elseif ($step['done']) {
                            echo 'Étape validée';
                        } else {
                            echo 'En attente';
                        }
                        ?>
                    </div>
                </li>
            <?php } ?>
        </ol>
    </section>

    <section class="card mt-3" aria-labelledby="c-title">
        <h2 id="c-title" class="card-title mb-3">Historique &amp; motif de modération</h2>
        <?php if (!empty($commentaires)) { ?>
            <?php foreach ($commentaires as $cHist) { ?>
                <div class="mb-3" style="padding-bottom:10px;border-bottom:1px solid var(--border-subtle);">
                    <div class="row-between">
                        <span class="small" style="font-weight:700;color:var(--text-primary);"><?php echo htmlspecialchars($LIBELLES_STATUTS[$cHist['to_status']] ?? $cHist['to_status']); ?></span>
                        <span class="meta"><?php echo dateFr($cHist['created_at']); ?></span>
                    </div>
                    <p class="small muted mt-1" style="margin-bottom:0;"><?php echo htmlspecialchars($cHist['comment'] ?? ''); ?></p>
                </div>
            <?php } ?>
        <?php } else { ?>
            <p class="small muted" style="margin:0;">Aucun commentaire additionnel pour le moment.</p>
        <?php } ?>
    </section>

    <div class="stack mt-4">
        <a href="/incidents/<?php echo $idSuivi; ?>" class="btn btn-secondary btn-lg btn-block"><?php echo afficherIcone('eye', 18); ?> Voir la fiche complète</a>
        <a href="/mes-signalements" class="btn btn-ghost btn-block"><?php echo afficherIcone('arrow-left', 18); ?> Retour à mes signalements</a>
    </div>
</main>
<?php require_once AMAN_ROOT . '/includes/footer_citoyen.php'; ?>
