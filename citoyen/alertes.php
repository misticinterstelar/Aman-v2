<?php
/*
 * ============================================================================
 * FICHIER : citoyen/alertes.php
 * RÔLE    : Notifications et alertes du compte citoyen
 * ============================================================================
 */
require_once dirname(__DIR__) . '/config/database.php';

$utilisateur = exigerConnexion($pdo);
$uid         = (int) $utilisateur['id'];

// Actions POST : tout lire, lire une notification ou basculer son état
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    $act = $_GET['action'] ?? '';
    $nid = (int) ($_GET['id'] ?? 0);
    $now = date('Y-m-d H:i:s');

    if ($act === 'read-all') {
        $pdo->prepare("UPDATE notifications SET read_at = ? WHERE user_id = ? AND read_at IS NULL")->execute([$now, $uid]);
        rediriger('/alertes');
    } elseif ($act === 'read' && $nid > 0) {
        $stN = $pdo->prepare("SELECT * FROM notifications WHERE id = ? AND user_id = ?");
        $stN->execute([$nid, $uid]);
        $nRow = $stN->fetch();
        $pdo->prepare("UPDATE notifications SET read_at = ? WHERE id = ? AND user_id = ?")->execute([$now, $nid, $uid]);
        rediriger((!empty($nRow['url']) ? $nRow['url'] : '/alertes'));
    } elseif ($act === 'toggle' && $nid > 0) {
        $stN = $pdo->prepare("SELECT read_at FROM notifications WHERE id = ? AND user_id = ?");
        $stN->execute([$nid, $uid]);
        $curRead = $stN->fetchColumn();
        $nouvVal = $curRead ? null : $now;
        $pdo->prepare("UPDATE notifications SET read_at = ? WHERE id = ? AND user_id = ?")->execute([$nouvVal, $nid, $uid]);
        rediriger('/alertes');
    }
}

$onglet   = $_GET['tab'] ?? 'all';
$stUnread = $pdo->prepare("SELECT COUNT(*) FROM notifications WHERE user_id = ? AND read_at IS NULL");
$stUnread->execute([$uid]);
$nbNonLues = (int) $stUnread->fetchColumn();

$stImp = $pdo->prepare("SELECT COUNT(*) FROM notifications WHERE user_id = ? AND is_important = 1");
$stImp->execute([$uid]);
$nbImportantes = (int) $stImp->fetchColumn();

$sqlN = "SELECT * FROM notifications WHERE user_id = ?";
if ($onglet === 'unread') {
    $sqlN .= " AND read_at IS NULL";
} elseif ($onglet === 'important') {
    $sqlN .= " AND is_important = 1";
}
$sqlN .= " ORDER BY id DESC";
$stList = $pdo->prepare($sqlN);
$stList->execute([$uid]);
$notifications = $stList->fetchAll();

$titrePage = 'Alertes et notifications';
require_once AMAN_ROOT . '/includes/header_citoyen.php';
?>
<header class="app-bar">
    <div class="app-bar-inner">
        <a href="/accueil" class="btn btn-ghost btn-icon" aria-label="Retour"><?php echo afficherIcone('arrow-left', 18); ?></a>
        <h1>Alertes &amp; notifications</h1>
    </div>
</header>

<main class="app-main">
    <div class="row-between wrap gap-8 mb-3">
        <nav class="tabs" aria-label="Filtrer les notifications">
            <a href="/alertes" class="tab <?php echo ($onglet === 'all') ? 'is-active' : ''; ?>">Toutes</a>
            <a href="/alertes?tab=unread" class="tab <?php echo ($onglet === 'unread') ? 'is-active' : ''; ?>">Non lues <span class="count"><?php echo $nbNonLues; ?></span></a>
            <a href="/alertes?tab=important" class="tab <?php echo ($onglet === 'important') ? 'is-active' : ''; ?>">Importantes <span class="count"><?php echo $nbImportantes; ?></span></a>
        </nav>

        <?php if ($nbNonLues > 0) { ?>
            <form method="POST" action="/alertes/tout-lire" style="margin:0;">
                <button class="btn btn-soft btn-sm"><?php echo afficherIcone('check', 14); ?> Tout lire</button>
            </form>
        <?php } ?>
    </div>

    <div class="list">
        <?php if (!empty($notifications)) { ?>
            <?php
            foreach ($notifications as $n) {
                $tone = $n['tone'] ?: 'info';
            ?>
                <article class="notif notif-tone-<?php echo htmlspecialchars($tone); ?> <?php echo !empty($n['read_at']) ? '' : 'is-unread'; ?>">
                    <span class="n-ico n-<?php echo htmlspecialchars($tone); ?>"><?php echo afficherIcone($n['icon'] ?: 'bell', 18); ?></span>
                    <div class="grow">
                        <div class="n-title"><?php echo htmlspecialchars($n['title']); ?></div>
                        <div class="n-text"><?php echo htmlspecialchars($n['message']); ?></div>
                        <div class="n-time">
                            <?php echo tempsEcoule($n['created_at']); ?>
                            <?php if (!empty($n['source'])) { ?> · <?php echo htmlspecialchars($n['source']); ?><?php } ?>
                            <?php if (!empty($n['is_important'])) { ?> · <span class="text-danger" style="font-weight:700;">Important</span><?php } ?>
                        </div>
                        <div class="row wrap gap-8 mt-2 notif-actions">
                            <?php if (!empty($n['url'])) { ?>
                                <form method="POST" action="/alertes/<?php echo (int) $n['id']; ?>/lire" style="margin:0;">
                                    <button class="btn <?php echo ($tone === 'danger') ? 'btn-danger-soft' : 'btn-soft'; ?> btn-sm">
                                        <?php echo afficherIcone('external-link', 13); ?>
                                        <span>Voir les détails</span>
                                    </button>
                                </form>
                            <?php } ?>
                            <form method="POST" action="/alertes/<?php echo (int) $n['id']; ?>/basculer" style="margin:0;">
                                <button class="btn btn-ghost btn-sm"><?php echo !empty($n['read_at']) ? 'Marquer non lue' : 'Marquer lue'; ?></button>
                            </form>
                        </div>
                    </div>
                    <?php if (empty($n['read_at'])) { ?><span class="unread-dot" aria-label="Non lue"></span><?php } ?>
                </article>
            <?php } ?>
        <?php } else { ?>
            <div class="card" style="padding:24px;text-align:center;">
                <p class="muted">Vous recevrez immédiatement ici les notifications d'approbation, de rejet ou d'alerte locale.</p>
            </div>
        <?php } ?>
    </div>

    <a href="/parametres#notifications" class="btn btn-secondary btn-block mt-4"><?php echo afficherIcone('sliders-horizontal', 16); ?> Préférences de notification</a>
</main>
<?php require_once AMAN_ROOT . '/includes/footer_citoyen.php'; ?>
