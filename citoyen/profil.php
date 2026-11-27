<?php
/*
 * ============================================================================
 * FICHIER : citoyen/profil.php
 * RÔLE    : Profil du citoyen connecté, statistiques et informations personnelles
 * ============================================================================
 */
require_once dirname(__DIR__) . '/config/database.php';

$utilisateur = exigerConnexion($pdo);
$uid         = (int) $utilisateur['id'];
$villes      = $pdo->query("SELECT id, name FROM cities WHERE is_active = 1 ORDER BY name ASC")->fetchAll();

// Traitement POST : Mise à jour des informations personnelles
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    $nouvNom   = trim((string) ($_POST['name'] ?? $utilisateur['name']));
    $nouvEmail = trim((string) ($_POST['email'] ?? $utilisateur['email']));
    $nouvTel   = trim((string) ($_POST['phone'] ?? ''));
    $nouvVille = !empty($_POST['preferred_city_id']) ? (int) $_POST['preferred_city_id'] : null;

    $pdo->prepare("UPDATE users SET name = ?, email = ?, phone = ?, preferred_city_id = ? WHERE id = ?")
        ->execute([$nouvNom, $nouvEmail, ($nouvTel !== '') ? $nouvTel : null, $nouvVille, $uid]);
    $_SESSION['user_nom'] = $nouvNom;
    definirFlash('success', 'Vos informations personnelles ont été enregistrées.');
    rediriger('/profil');
}

$stStats = $pdo->prepare("SELECT status, COUNT(*) AS nb FROM incident_reports WHERE user_id = ? GROUP BY status");
$stStats->execute([$uid]);
$statsProfil = ['total' => 0, 'pending' => 0, 'verified' => 0, 'rejected' => 0];
foreach ($stStats->fetchAll() as $sRow) {
    $nb = (int) $sRow['nb'];
    $statsProfil['total'] += $nb;
    if (in_array($sRow['status'], ['verified', 'in_progress', 'resolved'], true)) {
        $statsProfil['verified'] += $nb;
    } elseif ($sRow['status'] === 'pending') {
        $statsProfil['pending'] += $nb;
    } elseif ($sRow['status'] === 'rejected') {
        $statsProfil['rejected'] += $nb;
    }
}

$stRec = $pdo->prepare("
    SELECT r.*, c.`group` AS category_group, c.icon AS category_icon, ci.name AS city_name,
           (SELECT m.thumb_path FROM incident_media m WHERE m.incident_report_id = r.id LIMIT 1) AS thumb_path
    FROM incident_reports r
    JOIN categories c ON c.id = r.category_id
    JOIN cities ci ON ci.id = r.city_id
    WHERE r.user_id = ?
    ORDER BY r.id DESC
    LIMIT 4
");
$stRec->execute([$uid]);
$recentsProfil = $stRec->fetchAll();

$estStaff  = in_array($utilisateur['role'], ['admin', 'moderator'], true);
$titrePage = 'Mon profil';
require_once AMAN_ROOT . '/includes/header_citoyen.php';
?>
<header class="app-bar">
    <div class="app-bar-inner">
        <a href="/accueil" class="btn btn-ghost btn-icon" aria-label="Retour"><?php echo afficherIcone('arrow-left', 18); ?></a>
        <h1>Mon compte &amp; signalements</h1>
    </div>
</header>

<main class="app-main">
    <div class="profile-hero-card mb-3">
        <div class="avatar" aria-hidden="true"><?php echo htmlspecialchars($utilisateur['initials']); ?></div>
        <div class="profile-hero-info">
            <h2 class="profile-hero-name"><?php echo htmlspecialchars($utilisateur['name']); ?></h2>
            <div class="profile-hero-email"><?php echo htmlspecialchars($utilisateur['email']); ?></div>
            <div class="row wrap gap-4 mt-2">
                <span class="badge badge-primary"><?php echo afficherIcone('map-pin', 12); ?> <?php echo htmlspecialchars($utilisateur['city_name'] ?: 'Tanger'); ?></span>
                <?php if ($utilisateur['is_premium']) { ?><span class="badge badge-success"><?php echo afficherIcone('crown', 12); ?> Premium</span><?php } ?>
                <?php if ($estStaff) { ?><span class="badge badge-info"><?php echo htmlspecialchars($utilisateur['role_label']); ?></span><?php } ?>
            </div>
        </div>
    </div>

    <div class="stat-quad mb-4">
        <a href="/mes-signalements" class="stat-quad-item"><div class="v"><?php echo $statsProfil['total']; ?></div><div class="l">Total</div></a>
        <a href="/mes-signalements?tab=pending" class="stat-quad-item is-amber"><div class="v"><?php echo $statsProfil['pending']; ?></div><div class="l">En attente</div></a>
        <a href="/mes-signalements?tab=verified" class="stat-quad-item is-green"><div class="v"><?php echo $statsProfil['verified']; ?></div><div class="l">Vérifiés</div></a>
        <a href="/mes-signalements?tab=rejected" class="stat-quad-item is-red"><div class="v"><?php echo $statsProfil['rejected']; ?></div><div class="l">Rejetés</div></a>
    </div>

    <section class="card mb-4" aria-labelledby="h-my-list">
        <div class="row-between mb-3">
            <h3 id="h-my-list" class="card-title" style="display:inline-flex;align-items:center;gap:7px;">
                <?php echo afficherIcone('file-text', 16, 'text-neon'); ?>
                <span>Mes signalements (<?php echo $statsProfil['total']; ?>)</span>
            </h3>
            <a href="/mes-signalements" class="small text-primary" style="font-weight:700;">Voir tout →</a>
        </div>

        <?php if (!empty($recentsProfil)) { ?>
            <div class="stack-8">
                <?php
                foreach ($recentsProfil as $r) {
                    $thP = urlMedia($r['thumb_path'] ?? null);
                ?>
                    <a href="/mes-signalements/<?php echo (int) $r['id']; ?>/suivi" class="list-item" style="padding:9px 11px;">
                        <?php if ($thP) { ?>
                            <img class="list-thumb" src="<?php echo htmlspecialchars($thP); ?>" alt="" loading="lazy" width="54" height="54">
                        <?php } else { ?>
                            <span class="list-ico ico-<?php echo htmlspecialchars($r['category_group']); ?>"><?php echo afficherIcone($r['category_icon'], 18); ?></span>
                        <?php } ?>
                        <span class="list-body">
                            <span class="list-title"><?php echo htmlspecialchars($r['title']); ?></span>
                            <span class="list-meta">
                                <span><?php echo htmlspecialchars($r['reference']); ?></span>
                                <span>· <?php echo htmlspecialchars($r['city_name']); ?></span>
                                <span>· <?php echo tempsEcoule($r['created_at']); ?></span>
                            </span>
                        </span>
                        <?php echo afficherBadgeStatut($r['status']); ?>
                    </a>
                <?php } ?>
            </div>
            <a href="/mes-signalements" class="btn btn-soft btn-block mt-3">
                <?php echo afficherIcone('list', 15); ?>
                <span>Ouvrir toute la liste de mes signalements</span>
            </a>
        <?php } else { ?>
            <p class="small muted mb-2">Aucun signalement enregistré sur votre compte pour le moment.</p>
            <a href="/signaler" class="btn btn-primary btn-block"><?php echo afficherIcone('camera', 16); ?> Signaler un incident</a>
        <?php } ?>
    </section>

    <nav class="menu-list mb-4" aria-label="Menu rapide">
        <a href="/alertes" class="menu-item"><?php echo afficherIcone('bell', 18); ?><span class="grow">Alertes et notifications</span><?php echo afficherIcone('chevron-right', 16); ?></a>
        <a href="/meteo" class="menu-item"><?php echo afficherIcone('cloud-sun', 18); ?><span class="grow">Météo locale</span><?php echo afficherIcone('chevron-right', 16); ?></a>
        <a href="/seismes" class="menu-item"><?php echo afficherIcone('activity', 18); ?><span class="grow">Séismes au Maroc</span><?php echo afficherIcone('chevron-right', 16); ?></a>
        <a href="/sos" class="menu-item"><?php echo afficherIcone('siren', 18); ?><span class="grow">SOS et numéros d'urgence</span><?php echo afficherIcone('chevron-right', 16); ?></a>
        <a href="/parametres" class="menu-item"><?php echo afficherIcone('settings', 18); ?><span class="grow">Paramètres &amp; notifications</span><?php echo afficherIcone('chevron-right', 16); ?></a>
        <?php if ($estStaff) { ?>
            <a href="/admin" class="menu-item"><?php echo afficherIcone('layout-dashboard', 18); ?><span class="grow">Administration AMAN</span><?php echo afficherIcone('chevron-right', 16); ?></a>
        <?php } ?>
    </nav>

    <section class="card mb-4" aria-labelledby="h-info">
        <h3 id="h-info" class="card-title mb-3">Informations personnelles</h3>
        <form method="POST" action="/profil" data-loading novalidate>
            <input type="hidden" name="profile_action" value="update_profile">
            <div class="field">
                <label class="label" for="p-name">Nom complet</label>
                <input id="p-name" name="name" class="input" value="<?php echo htmlspecialchars($utilisateur['name']); ?>" required>
            </div>
            <div class="field">
                <label class="label" for="p-email">Adresse e-mail</label>
                <input id="p-email" name="email" type="email" class="input" value="<?php echo htmlspecialchars($utilisateur['email']); ?>" required>
            </div>
            <div class="field">
                <label class="label" for="p-phone">Téléphone <span class="opt">(facultatif)</span></label>
                <input id="p-phone" name="phone" type="tel" class="input" value="<?php echo htmlspecialchars($utilisateur['phone'] ?? ''); ?>">
                <span class="hint">Jamais affiché publiquement.</span>
            </div>
            <div class="field">
                <label class="label" for="p-city">Ville préférée</label>
                <select id="p-city" name="preferred_city_id" class="select">
                    <option value="">Aucune</option>
                    <?php foreach ($villes as $c) { ?>
                        <option value="<?php echo (int) $c['id']; ?>" <?php echo ((int) $utilisateur['preferred_city_id'] === (int) $c['id']) ? 'selected' : ''; ?>>
                            <?php echo htmlspecialchars($c['name']); ?>
                        </option>
                    <?php } ?>
                </select>
            </div>
            <button class="btn btn-primary btn-block">Enregistrer</button>
        </form>
    </section>

    <form method="POST" action="/deconnexion">
        <button class="btn btn-danger-soft btn-lg btn-block"><?php echo afficherIcone('log-out', 18); ?> Se déconnecter</button>
    </form>
</main>
<?php require_once AMAN_ROOT . '/includes/footer_citoyen.php'; ?>
