<?php
/*
 * ============================================================================
 * FICHIER : admin/journal.php
 * RÔLE    : Journal d'activité Audit SQL + Lecture de storage/journal.txt
 * ============================================================================
 */
require_once dirname(__DIR__) . '/config/database.php';

$adminActuel = exigerStaff($pdo);

$logs = $pdo->query("
    SELECT l.*, u.name AS user_name, u.role AS user_role
    FROM activity_logs l
    LEFT JOIN users u ON u.id = l.user_id
    ORDER BY l.id DESC LIMIT 60
")->fetchAll();

// Lecture du fichier storage/journal.txt via file_get_contents() (Cours PHP)
$cheminJournal     = AMAN_ROOT . '/storage/journal.txt';
$contenuJournalTxt = is_file($cheminJournal) ? (string) file_get_contents($cheminJournal) : '';

$titreAdmin     = "Journal d'activité (Audit)";
$sousTitreAdmin = "Historique immuable en lecture seule des actions administratives et fichier storage/journal.txt";
$sectionAdmin   = 'activity';
require_once AMAN_ROOT . '/includes/header_admin.php';
?>
<div class="table-wrap mb-16">
    <table class="data-table">
        <thead>
            <tr>
                <th>Horodatage</th>
                <th>Acteur</th>
                <th>Code action</th>
                <th>Description</th>
                <th>Adresse IP</th>
            </tr>
        </thead>
        <tbody>
            <?php foreach ($logs as $log) { ?>
                <tr>
                    <td class="t-secondary"><?php echo htmlspecialchars($log['created_at']); ?></td>
                    <td>
                        <?php if (!empty($log['user_name'])) { ?>
                            <strong><?php echo htmlspecialchars($log['user_name']); ?></strong>
                            <span class="t-meta">(<?php echo htmlspecialchars($log['user_role']); ?>)</span>
                        <?php } else { ?>
                            <span class="t-muted">Système</span>
                        <?php } ?>
                    </td>
                    <td><code class="badge badge-neutral"><?php echo htmlspecialchars($log['action']); ?></code></td>
                    <td><?php echo htmlspecialchars($log['description']); ?></td>
                    <td class="t-meta"><code><?php echo htmlspecialchars($log['ip_address'] ?: '127.0.0.1'); ?></code></td>
                </tr>
            <?php } ?>
        </tbody>
    </table>
</div>

<section class="card stack-8">
    <h2 class="t-section">Contenu du fichier <code>storage/journal.txt</code> (<code>fopen / fwrite / file_get_contents</code>)</h2>
    <pre style="margin:0;padding:12px;border-radius:8px;background:#071520;color:#90AAA5;font-size:12px;max-height:220px;overflow:auto;"><?php echo htmlspecialchars($contenuJournalTxt); ?></pre>
</section>
<?php require_once AMAN_ROOT . '/includes/footer_admin.php'; ?>
