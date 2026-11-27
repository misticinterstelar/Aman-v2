<?php
/*
 * ============================================================================
 * FICHIER : admin/utilisateurs.php
 * RÔLE    : Gestion des comptes utilisateurs, rôles, statuts et quotas photos
 * ============================================================================
 */
require_once dirname(__DIR__) . '/config/database.php';

$adminActuel = exigerStaff($pdo);
$idItem      = (int) ($_GET['id'] ?? 0);
$rolesLabels = ['citizen' => 'Citoyen', 'moderator' => 'Modérateur', 'admin' => 'Administrateur'];

// Actions POST : rôle, statut ou quota photo d'un utilisateur
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST' && $idItem > 0) {
    $actPost = $_POST['admin_action'] ?? ($_GET['post_action'] ?? '');

    if ($actPost === 'user_role') {
        $role = in_array($_POST['role'] ?? '', ['citizen', 'moderator', 'admin'], true) ? $_POST['role'] : 'citizen';
        $pdo->prepare("UPDATE users SET role = ? WHERE id = ?")->execute([$role, $idItem]);
        definirFlash('success', "Rôle de l'utilisateur #{$idItem} mis à jour.");
        rediriger('/admin/utilisateurs');
    }

    if ($actPost === 'user_status') {
        $stU = (($_POST['status'] ?? 'active') === 'suspended') ? 'suspended' : 'active';
        $pdo->prepare("UPDATE users SET status = ? WHERE id = ?")->execute([$stU, $idItem]);
        definirFlash('success', ($stU === 'suspended') ? 'Compte suspendu.' : 'Compte réactivé.');
        rediriger('/admin/utilisateurs');
    }

    if ($actPost === 'user_quota') {
        $lim = max(0, min(500, (int) ($_POST['photo_quota_limit'] ?? 5)));
        $pdo->prepare("UPDATE users SET photo_quota_limit = ? WHERE id = ?")->execute([$lim, $idItem]);
        definirFlash('success', "Limite de photos mise à jour ({$lim} photos).");
        rediriger('/admin/utilisateurs');
    }
}

// Fiche détaillée d'un utilisateur (/admin/utilisateurs/{id})
if ($idItem > 0) {
    $stU = $pdo->prepare("SELECT u.*, c.name AS city_name FROM users u LEFT JOIN cities c ON c.id = u.preferred_city_id WHERE u.id = ?");
    $stU->execute([$idItem]);
    $uFiche = $stU->fetch();
    if (!$uFiche) {
        rediriger('/admin/utilisateurs');
    }
    $stURep = $pdo->prepare("SELECT r.*, ci.name AS city_name FROM incident_reports r JOIN cities ci ON ci.id = r.city_id WHERE r.user_id = ? ORDER BY r.id DESC");
    $stURep->execute([$idItem]);
    $repsU = $stURep->fetchAll();

    $titreAdmin         = 'Fiche utilisateur — ' . $uFiche['name'];
    $sousTitreAdmin     = $uFiche['email'] . ' · ' . ($rolesLabels[$uFiche['role']] ?? 'Citoyen');
    $sectionAdmin       = 'users';
    $actionsEnteteAdmin = '<a href="/admin/utilisateurs" class="btn btn-secondary">' . afficherIcone('arrow-left', 16) . ' <span>Retour aux utilisateurs</span></a>';
    require_once AMAN_ROOT . '/includes/header_admin.php';
?>
    <div class="admin-grid-2">
        <section class="card stack-12">
            <h2 class="t-section">Informations du compte</h2>
            <div class="row-between"><span>Nom complet</span><strong><?php echo htmlspecialchars($uFiche['name']); ?></strong></div>
            <div class="row-between"><span>E-mail</span><strong><?php echo htmlspecialchars($uFiche['email']); ?></strong></div>
            <div class="row-between"><span>Téléphone</span><strong><?php echo htmlspecialchars($uFiche['phone'] ?: '—'); ?></strong></div>
            <div class="row-between"><span>Ville préférée</span><strong><?php echo htmlspecialchars($uFiche['city_name'] ?: 'Tanger'); ?></strong></div>
            <div class="row-between"><span>Rôle</span><span class="badge badge-info"><?php echo htmlspecialchars($rolesLabels[$uFiche['role']] ?? $uFiche['role']); ?></span></div>
            <div class="row-between"><span>Statut</span><span class="badge <?php echo ($uFiche['status'] === 'active') ? 'badge-success' : 'badge-danger'; ?>"><?php echo ($uFiche['status'] === 'active') ? 'Actif' : 'Suspendu'; ?></span></div>
        </section>
        <section class="card stack-12">
            <h2 class="t-section">Signalements déposés (<?php echo count($repsU); ?>)</h2>
            <?php foreach ($repsU as $ru) { ?>
                <div class="row-between card card-muted card-compact">
                    <a href="/admin/signalements/<?php echo (int) $ru['id']; ?>"><strong><?php echo htmlspecialchars($ru['reference'] . ' — ' . $ru['title']); ?></strong></a>
                    <?php echo afficherBadgeStatut($ru['status']); ?>
                </div>
            <?php } ?>
        </section>
    </div>
<?php
    require_once AMAN_ROOT . '/includes/footer_admin.php';
    exit;
}

// Liste complète des utilisateurs (/admin/utilisateurs)
$qU    = trim((string) ($_GET['q'] ?? ''));
$roleU = $_GET['role'] ?? '';
$statU = $_GET['status'] ?? '';

$sqlU = "
    SELECT u.*, c.name AS city_name,
           (SELECT COUNT(*) FROM incident_reports r WHERE r.user_id = u.id) AS incident_reports_count
    FROM users u
    LEFT JOIN cities c ON c.id = u.preferred_city_id
    WHERE 1=1
";
$pU = [];
if ($qU !== '') {
    $sqlU .= " AND (u.name LIKE ? OR u.email LIKE ?)";
    $pU[] = "%{$qU}%";
    $pU[] = "%{$qU}%";
}
if ($roleU !== '') {
    $sqlU .= " AND u.role = ?";
    $pU[] = $roleU;
}
if ($statU !== '') {
    $sqlU .= " AND u.status = ?";
    $pU[] = $statU;
}
$sqlU .= " ORDER BY u.id ASC";
$stUsers = $pdo->prepare($sqlU);
$stUsers->execute($pU);
$users = $stUsers->fetchAll();

$titreAdmin     = 'Gestion des utilisateurs';
$sousTitreAdmin = 'Comptes citoyens, modérateurs et administrateurs — rôles, suspensions et limite de photos par compte';
$sectionAdmin   = 'users';
require_once AMAN_ROOT . '/includes/header_admin.php';
?>
<form method="GET" action="/admin/utilisateurs" class="filter-bar">
    <div class="field" style="flex:1.5;min-width:220px">
        <label class="field-label">Recherche</label>
        <div class="input-group">
            <span class="input-icon"><?php echo afficherIcone('search', 16); ?></span>
            <input type="text" name="q" value="<?php echo htmlspecialchars($qU); ?>" class="input" placeholder="Nom complet ou adresse e-mail...">
        </div>
    </div>
    <div class="field" style="min-width:150px">
        <label class="field-label">Rôle</label>
        <select name="role" class="select">
            <option value="">Tous les rôles</option>
            <?php foreach ($rolesLabels as $rk => $rl) { ?>
                <option value="<?php echo $rk; ?>" <?php echo ($roleU === $rk) ? 'selected' : ''; ?>><?php echo htmlspecialchars($rl); ?></option>
            <?php } ?>
        </select>
    </div>
    <div class="field" style="min-width:150px">
        <label class="field-label">Statut</label>
        <select name="status" class="select">
            <option value="">Tous</option>
            <option value="active" <?php echo ($statU === 'active') ? 'selected' : ''; ?>>Actif</option>
            <option value="suspended" <?php echo ($statU === 'suspended') ? 'selected' : ''; ?>>Suspendu</option>
        </select>
    </div>
    <div class="row gap-8">
        <button type="submit" class="btn btn-primary"><?php echo afficherIcone('list-filter', 16); ?> <span>Filtrer</span></button>
        <a href="/admin/utilisateurs" class="btn btn-ghost">Réinitialiser</a>
    </div>
</form>

<div class="table-wrap">
    <table class="data-table">
        <thead>
            <tr>
                <th>#</th>
                <th>Nom</th>
                <th>E-mail</th>
                <th>Ville</th>
                <th>Rôle</th>
                <th>Statut</th>
                <th>Limite photos (/48h)</th>
                <th>Signalements</th>
                <th class="text-right">Actions</th>
            </tr>
        </thead>
        <tbody>
            <?php
            foreach ($users as $u) {
                $limEff = $u['photo_quota_limit'] ?? ($u['is_premium'] ? 20 : 5);
            ?>
                <tr>
                    <td class="cell-id">#<?php echo (int) $u['id']; ?></td>
                    <td><a href="/admin/utilisateurs/<?php echo (int) $u['id']; ?>" class="t-card-title text-primary"><?php echo htmlspecialchars($u['name']); ?></a></td>
                    <td class="t-secondary"><?php echo htmlspecialchars($u['email']); ?></td>
                    <td><?php echo htmlspecialchars($u['city_name'] ?: '—'); ?></td>
                    <td>
                        <form method="POST" action="/admin/utilisateurs/<?php echo (int) $u['id']; ?>/role" class="row gap-4">
                            <input type="hidden" name="admin_action" value="user_role">
                            <select name="role" class="select" style="height:30px;font-size:12px;padding:0 24px 0 8px" onchange="this.form.submit()">
                                <?php foreach ($rolesLabels as $rk => $rl) { ?>
                                    <option value="<?php echo $rk; ?>" <?php echo ($u['role'] === $rk) ? 'selected' : ''; ?>><?php echo htmlspecialchars($rl); ?></option>
                                <?php } ?>
                            </select>
                        </form>
                    </td>
                    <td>
                        <span class="badge <?php echo ($u['status'] === 'active') ? 'badge-success' : 'badge-danger'; ?>">
                            <?php echo ($u['status'] === 'active') ? 'Actif' : 'Suspendu'; ?>
                        </span>
                    </td>
                    <td>
                        <form method="POST" action="/admin/utilisateurs/<?php echo (int) $u['id']; ?>/quota" class="row gap-4" style="align-items:center;flex-wrap:nowrap;">
                            <input type="hidden" name="admin_action" value="user_quota">
                            <input type="number" name="photo_quota_limit" min="0" max="500" value="<?php echo (int) $limEff; ?>" class="input" style="width:66px;height:30px;font-size:12.5px;padding:0 6px;text-align:center;font-weight:700;">
                            <span class="t-meta" style="font-size:11.5px;">photos</span>
                            <button type="submit" class="btn btn-primary" style="height:30px;padding:0 10px;font-size:11.5px;">OK</button>
                        </form>
                    </td>
                    <td><?php echo (int) $u['incident_reports_count']; ?></td>
                    <td>
                        <div class="table-actions" style="justify-content:flex-end">
                            <a href="/admin/utilisateurs/<?php echo (int) $u['id']; ?>" class="btn btn-icon" title="Voir la fiche"><?php echo afficherIcone('eye', 15); ?></a>
                            <?php if ((int) $u['id'] !== (int) $adminActuel['id']) { ?>
                                <form method="POST" action="/admin/utilisateurs/<?php echo (int) $u['id']; ?>/statut" style="margin:0;">
                                    <input type="hidden" name="admin_action" value="user_status">
                                    <input type="hidden" name="status" value="<?php echo ($u['status'] === 'active') ? 'suspended' : 'active'; ?>">
                                    <button type="submit" class="btn btn-icon <?php echo ($u['status'] === 'active') ? 'text-danger' : 'text-success'; ?>">
                                        <?php echo afficherIcone(($u['status'] === 'active') ? 'ban' : 'user-check', 15); ?>
                                    </button>
                                </form>
                            <?php } ?>
                        </div>
                    </td>
                </tr>
            <?php } ?>
        </tbody>
    </table>
</div>
<?php require_once AMAN_ROOT . '/includes/footer_admin.php'; ?>
