<?php
/*
 * ============================================================================
 * FICHIER : admin/alertes.php
 * RÔLE    : Diffusion d'alertes officielles Broadcast (/admin/alertes)
 * ============================================================================
 */
require_once dirname(__DIR__) . '/config/database.php';

$adminActuel = exigerStaff($pdo);
$idItem      = (int) ($_GET['id'] ?? 0);

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    $actPost = $_POST['admin_action'] ?? ($_GET['post_action'] ?? '');

    if ($actPost === 'alert_store') {
        $tAl = trim((string) ($_POST['title'] ?? ''));
        $mAl = trim((string) ($_POST['message'] ?? ''));
        if ($tAl !== '' && $mAl !== '') {
            $sev    = $_POST['severity'] ?? 'vigilance';
            $cid    = !empty($_POST['city_id']) ? (int) $_POST['city_id'] : null;
            $cat    = !empty($_POST['category_id']) ? (int) $_POST['category_id'] : null;
            $exp    = !empty($_POST['expires_at']) ? str_replace('T', ' ', $_POST['expires_at']) . ':00' : null;
            $now    = date('Y-m-d H:i:s');
            $nbDest = (int) $pdo->query("SELECT COUNT(*) FROM users")->fetchColumn();

            $pdo->prepare("INSERT INTO broadcast_alerts (title, message, severity, city_id, category_id, status, recipients_count, author_id, published_at, expires_at) VALUES (?, ?, ?, ?, ?, 'published', ?, ?, ?, ?)")
                ->execute([$tAl, $mAl, $sev, $cid, $cat, $nbDest, (int) $adminActuel['id'], $now, $exp]);

            $pdo->prepare("INSERT INTO notifications (user_id, title, message, icon, tone, url, source, is_important, created_at) VALUES (3, ?, ?, 'bell', ?, '/alertes', 'Alerte Officielle AMAN', 1, ?)")
                ->execute([$tAl, $mAl, ($sev === 'urgent') ? 'danger' : 'warning', $now]);

            ecrireDansJournal("Diffusion d'alerte Broadcast : {$tAl}");
            definirFlash('success', "Alerte diffusée à {$nbDest} citoyens.");
        }
        rediriger('/admin/alertes');
    }

    if ($actPost === 'alert_cancel' && $idItem > 0) {
        $pdo->prepare("UPDATE broadcast_alerts SET status = 'cancelled' WHERE id = ?")->execute([$idItem]);
        definirFlash('info', 'Diffusion annulée.');
        rediriger('/admin/alertes');
    }
}

$villes  = $pdo->query("SELECT id, name FROM cities WHERE is_active = 1 ORDER BY name ASC")->fetchAll();
$cats    = $pdo->query("SELECT id, name FROM categories WHERE is_active = 1 ORDER BY sort_order ASC")->fetchAll();
$alertes = $pdo->query("
    SELECT a.*, ci.name AS city_name, c.name AS category_name, u.name AS author_name
    FROM broadcast_alerts a
    LEFT JOIN cities ci ON ci.id = a.city_id
    LEFT JOIN categories c ON c.id = a.category_id
    LEFT JOIN users u ON u.id = a.author_id
    ORDER BY a.id DESC
")->fetchAll();

$titreAdmin     = "Diffusion d'alertes (Broadcast)";
$sousTitreAdmin = "Envoi d'alertes officielles aux citoyens par ville, catégorie et niveau de gravité";
$sectionAdmin   = 'alerts';
require_once AMAN_ROOT . '/includes/header_admin.php';
?>
<div class="admin-grid-3">
    <section class="card stack-16">
        <div>
            <h2 class="t-section">Nouvelle alerte officielle</h2>
            <p class="t-secondary">L'alerte sera diffusée dans l'application citoyenne.</p>
        </div>
        <form method="POST" action="/admin/alertes" class="stack-12" data-broadcast-form>
            <input type="hidden" name="admin_action" value="alert_store">
            <div class="field"><label class="field-label">Titre de l'alerte</label><input type="text" name="title" required class="input" placeholder="Ex. Vigilance fortes pluies — Tanger"></div>
            <div class="field">
                <label class="field-label">Niveau de gravité</label>
                <select name="severity" class="select">
                    <option value="info">Information</option>
                    <option value="vigilance" selected>Vigilance</option>
                    <option value="urgent">Urgent / Critique</option>
                </select>
            </div>
            <div class="grid-2">
                <div class="field">
                    <label class="field-label">Ville cible</label>
                    <select name="city_id" class="select">
                        <option value="">Toutes les villes</option>
                        <?php foreach ($villes as $v) { ?><option value="<?php echo (int) $v['id']; ?>"><?php echo htmlspecialchars($v['name']); ?></option><?php } ?>
                    </select>
                </div>
                <div class="field">
                    <label class="field-label">Catégorie (optionnel)</label>
                    <select name="category_id" class="select">
                        <option value="">Toutes catégories</option>
                        <?php foreach ($cats as $cat) { ?><option value="<?php echo (int) $cat['id']; ?>"><?php echo htmlspecialchars($cat['name']); ?></option><?php } ?>
                    </select>
                </div>
            </div>
            <div class="field"><label class="field-label">Message de l'alerte</label><textarea name="message" rows="4" required class="textarea" placeholder="Rédigez des consignes claires, factuelles et concises..."></textarea></div>
            <div class="card card-muted stack-8">
                <div class="row-between"><span class="t-meta">Aperçu citoyen</span><span class="badge badge-warning" data-preview-severity>Vigilance</span></div>
                <div class="t-card-title" data-preview-title>Titre de l'alerte</div>
                <p class="t-secondary" data-preview-message>Votre message apparaîtra ici tel que reçu par les citoyens.</p>
                <div class="t-meta" data-preview-scope>Toutes les villes · Toutes catégories</div>
            </div>
            <button type="submit" class="btn btn-primary btn-block"><?php echo afficherIcone('megaphone', 16); ?> <span>Publier et diffuser l'alerte</span></button>
        </form>
    </section>

    <section class="card" style="grid-column: span 2">
        <h2 class="t-section mb-12">Historique des alertes diffusées</h2>
        <div class="table-wrap" style="border:0">
            <table class="data-table">
                <thead>
                    <tr>
                        <th>Alerte</th>
                        <th>Gravité</th>
                        <th>Périmètre</th>
                        <th>Destinataires</th>
                        <th>Publiée le</th>
                        <th>Statut</th>
                        <th class="text-right">Action</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($alertes as $al) { ?>
                        <tr>
                            <td class="cell-title">
                                <div class="t-card-title"><?php echo htmlspecialchars($al['title']); ?></div>
                                <div class="t-secondary"><?php echo htmlspecialchars($al['message']); ?></div>
                            </td>
                            <td><span class="badge <?php echo ($al['severity'] === 'urgent') ? 'badge-danger' : (($al['severity'] === 'vigilance') ? 'badge-warning' : 'badge-info'); ?>"><?php echo htmlspecialchars(ucfirst($al['severity'])); ?></span></td>
                            <td class="t-secondary"><?php echo htmlspecialchars($al['city_name'] ?: 'National'); ?></td>
                            <td><?php echo (int) $al['recipients_count']; ?></td>
                            <td class="t-secondary"><?php echo dateFr($al['published_at']); ?></td>
                            <td><span class="badge <?php echo ($al['status'] === 'cancelled') ? 'badge-neutral' : 'badge-success'; ?>"><?php echo ($al['status'] === 'cancelled') ? 'Annulée' : 'Active'; ?></span></td>
                            <td class="text-right">
                                <?php if ($al['status'] === 'published') { ?>
                                    <form method="POST" action="/admin/alertes/<?php echo (int) $al['id']; ?>/annuler" style="display:inline">
                                        <input type="hidden" name="admin_action" value="alert_cancel">
                                        <button type="submit" class="btn btn-secondary btn-sm text-danger">Annuler</button>
                                    </form>
                                <?php } else { ?>—<?php } ?>
                            </td>
                        </tr>
                    <?php } ?>
                </tbody>
            </table>
        </div>
    </section>
</div>
<?php require_once AMAN_ROOT . '/includes/footer_admin.php'; ?>
