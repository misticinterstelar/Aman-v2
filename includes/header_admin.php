<?php
/*
 * ============================================================================
 * FICHIER : includes/header_admin.php
 * RÔLE    : En-tête + Sidebar Kasbah + Topbar de l'Administration AMAN Maroc
 * ============================================================================
 */
require_once dirname(__DIR__) . '/config/database.php';

if (!headers_sent()) {
    header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
    header('Pragma: no-cache');
}

$adminActuel     = exigerStaff($pdo);
$estAdminComplet = ($adminActuel['role'] === 'admin');

$nbEnAttenteSidebar     = (int) $pdo->query("SELECT COUNT(*) FROM incident_reports WHERE status = 'pending'")->fetchColumn();
$nbReclamationsOuvertes = (int) $pdo->query("SELECT COUNT(*) FROM report_flags WHERE status = 'open'")->fetchColumn();

$stNotifAdmin = $pdo->prepare("SELECT COUNT(*) FROM notifications WHERE user_id = ? AND read_at IS NULL");
$stNotifAdmin->execute([(int) $adminActuel['id']]);
$nbNotifAdmin   = (int) $stNotifAdmin->fetchColumn();
$compteurCloche = max(1, $nbNotifAdmin ?: ($nbEnAttenteSidebar ?: 4));

$sectionActive = $sectionAdmin ?? 'dashboard';

// Les 11 rubriques de la Sidebar (chacune correspond à un fichier dédié dans admin/)
$rubriquesAdmin = [
    ['/admin',              'house',        'Tableau de bord',     'dashboard',  false, null],
    ['/admin/signalements', 'file-text',    'Signalements',        'reports',    false, $nbEnAttenteSidebar ?: null],
    ['/admin/problemes',    'flag',         'Réclamations',        'flags',      false, $nbReclamationsOuvertes ?: null],
    ['/admin/utilisateurs', 'users',        'Utilisateurs',        'users',      true,  null],
    ['/admin/categories',   'layers',       'Catégories',          'categories', true,  null],
    ['/admin/villes',       'map-pin',      'Villes',              'cities',     true,  null],
    ['/admin/statistiques', 'chart-column', 'Statistiques',        'statistics', false, null],
    ['/admin/carte',        'map',          'Carte interactive',   'map',        false, null],
    ['/admin/alertes',      'bell',         'Alertes & Broadcast', 'alerts',     true,  null],
    ['/admin/exports',      'download',     'Exports (CSV)',       'exports',    true,  null],
    ['/admin/parametres',   'settings',     'Paramètres',          'settings',   true,  null],
];

$flashType = isset($_SESSION['flash_type']) ? $_SESSION['flash_type'] : null;
$flashMsg  = isset($_SESSION['flash_msg']) ? $_SESSION['flash_msg'] : null;
unset($_SESSION['flash_type'], $_SESSION['flash_msg']);
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="<?php echo htmlspecialchars($_SESSION['csrf_token']); ?>">
    <meta name="theme-color" content="#081620">
    <meta name="robots" content="noindex, nofollow">
    <title><?php echo htmlspecialchars($titreAdmin ?? 'Tableau de bord'); ?> · Administration AMAN Maroc</title>
    <link rel="icon" href="/icons/aman-192.png?v=6" type="image/png" sizes="192x192">
    <link rel="icon" href="/icons/aman-icon.svg?v=6" type="image/svg+xml">
    <link rel="apple-touch-icon" sizes="180x180" href="/icons/apple-touch-icon.png?v=6">
    <?php echo chargerAssetsVite('resources/js/admin.js'); ?>
</head>
<body class="admin" data-page="<?php echo htmlspecialchars($sectionActive); ?>">
    <?php if (!empty($flashMsg)) { ?>
        <div hidden data-flash="<?php echo htmlspecialchars($flashMsg); ?>" data-flash-type="<?php echo htmlspecialchars($flashType ?: 'success'); ?>"></div>
    <?php } ?>

    <div class="sidebar-backdrop" data-sidebar-backdrop hidden></div>

    <div class="admin-shell">
        <aside class="sidebar" id="sidebar" data-admin-sidebar aria-label="Navigation administration">
            <a href="/admin" class="brand" style="text-decoration:none">
                <?php echo afficherLogo(); ?>
                <span class="brand-name">AMAN Maroc<small>Plateforme de signalement<br>et de gestion des incidents</small></span>
            </a>

            <ul class="side-nav">
                <?php
                foreach ($rubriquesAdmin as $rub) {
                    $lienRub = $rub[0];
                    $icoRub  = $rub[1];
                    $lblRub  = $rub[2];
                    $cleRub  = $rub[3];
                    $admSeul = $rub[4];
                    $cptRub  = $rub[5];
                    if ($admSeul && !$estAdminComplet) {
                        continue;
                    }
                    $actif = ($sectionActive === $cleRub);
                ?>
                    <li>
                        <a href="<?php echo $lienRub; ?>" class="<?php echo $actif ? 'is-active' : ''; ?>"<?php echo $actif ? ' aria-current="page"' : ''; ?>>
                            <?php if ($icoRub === 'house') { ?>
                                <svg width="19" height="19" viewBox="0 0 24 24" fill="currentColor" class="icon" aria-hidden="true">
                                    <path d="M12 3.1L2.6 11.4c-.3.3-.1.8.3.8h2.1v7.8c0 .6.4 1 1 1h4.3v-6h3.4v6H18c.6 0 1-.4 1-1V12.2h2.1c.4 0 .6-.5.3-.8L12 3.1z"/>
                                </svg>
                            <?php } else { ?>
                                <?php echo afficherIcone($icoRub, 19); ?>
                            <?php } ?>
                            <span><?php echo htmlspecialchars($lblRub); ?></span>
                            <?php if ($cptRub) { ?>
                                <span class="count" aria-label="<?php echo (int) $cptRub; ?>"><?php echo ($cptRub > 99) ? '99+' : (int) $cptRub; ?></span>
                            <?php } ?>
                        </a>
                    </li>
                <?php } ?>
            </ul>

            <div class="sidebar-scenic-foot">
                <a href="/admin/journal" class="sidebar-mode-pill" title="Journal d'activité & Mode Admin">
                    <svg width="17" height="17" viewBox="0 0 24 24" fill="#FBBF24" stroke="#F59E0B" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" class="mode-crown"><path d="M2 5l3.2 11.5h13.6L22 5l-5.5 5.8L12 4.2 7.5 10.8 2 5zm3.2 14.5h13.6"/></svg>
                    <span>Mode Admin</span>
                </a>
            </div>
        </aside>

        <div class="main-col" style="min-width:0">
            <header class="topbar">
                <button type="button" class="btn btn-ghost btn-icon menu-toggle" aria-label="Ouvrir le menu" aria-controls="sidebar" data-sidebar-toggle>
                    <?php echo afficherIcone('menu', 18); ?>
                </button>

                <div class="topbar-actions" style="margin-left:auto;">
                    <a href="/admin/signalements?status=pending" class="icon-link" aria-label="Signalements en attente" title="Signalements à vérifier">
                        <?php echo afficherIcone('bell', 18); ?>
                        <span class="count"><?php echo ($compteurCloche > 9) ? '9+' : $compteurCloche; ?></span>
                    </a>

                    <details class="account">
                        <summary aria-label="Menu du compte">
                            <span class="sidebar-avatar"><?php echo htmlspecialchars($adminActuel['initials']); ?></span>
                            <span class="who"><?php echo htmlspecialchars($adminActuel['name']); ?><span><?php echo htmlspecialchars($adminActuel['role_label']); ?></span></span>
                            <?php echo afficherIcone('chevron-down', 15, 'muted'); ?>
                        </summary>
                        <div class="dropdown">
                            <a href="/accueil"><?php echo afficherIcone('smartphone', 16); ?> Application citoyenne</a>
                            <a href="/admin/journal"><?php echo afficherIcone('scroll-text', 16); ?> Journal d'activité</a>
                            <a href="/profil"><?php echo afficherIcone('user', 16); ?> Mon profil</a>
                            <form method="POST" action="/deconnexion">
                                <button type="submit"><?php echo afficherIcone('log-out', 16); ?> Se déconnecter</button>
                            </form>
                        </div>
                    </details>
                </div>
            </header>

            <main class="content" id="contenu">
                <?php if (empty($masquerEnteteAdmin)) { ?>
                    <div class="page-head">
                        <div>
                            <h1><?php echo htmlspecialchars($titreAdmin ?? ''); ?></h1>
                            <?php if (!empty($sousTitreAdmin)) { ?>
                                <p><?php echo htmlspecialchars($sousTitreAdmin); ?></p>
                            <?php } ?>
                        </div>
                        <?php if (!empty($actionsEnteteAdmin)) { ?>
                            <div class="page-head-actions">
                                <?php echo $actionsEnteteAdmin; ?>
                            </div>
                        <?php } ?>
                    </div>
                <?php } ?>
