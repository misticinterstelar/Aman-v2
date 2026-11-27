<?php
/*
 * ============================================================================
 * FICHIER : admin/parametres.php
 * RÔLE    : Paramètres Généraux, SMTP, Validation auto IA & Numéros SOS
 * ============================================================================
 */
require_once dirname(__DIR__) . '/config/database.php';

$adminActuel = exigerStaff($pdo);

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    $actPost = $_POST['admin_action'] ?? '';

    if ($actPost === 'settings_general') {
        $cles = ['site_name', 'site_tagline', 'photo_quota_free', 'photo_quota_premium', 'photo_quota_window_hours', 'photo_max_size_kb', 'map_provider', 'weather_cache_minutes', 'earthquake_min_magnitude', 'earthquake_days'];
        foreach ($cles as $cle) {
            if (isset($_POST[$cle])) {
                definirParametre($pdo, $cle, trim((string) $_POST[$cle]));
            }
        }
        ecrireDansJournal('Mise à jour des paramètres généraux de la plateforme');
        definirFlash('success', 'Paramètres généraux enregistrés.');
        rediriger('/admin/parametres?tab=general');
    }

    if ($actPost === 'settings_gemini') {
        definirParametre($pdo, 'ai_night_enabled', !empty($_POST['ai_night_enabled']) ? '1' : '0');
        if (isset($_POST['ai_check_interval_seconds'])) {
            definirParametre($pdo, 'ai_check_interval_seconds', (string) max(0, (int) $_POST['ai_check_interval_seconds']));
        }
        if (!empty($_POST['gemini_api_key'])) {
            definirParametre($pdo, 'gemini_api_key', trim((string) $_POST['gemini_api_key']));
        }
        definirFlash('success', 'Configuration de la validation automatique IA enregistrée.');
        rediriger('/admin/parametres?tab=gemini');
    }

    if ($actPost === 'settings_smtp') {
        foreach (['smtp_host', 'smtp_port', 'smtp_username', 'smtp_from_address'] as $kSmtp) {
            if (isset($_POST[$kSmtp])) {
                definirParametre($pdo, $kSmtp, trim((string) $_POST[$kSmtp]));
            }
        }
        definirFlash('success', 'Paramètres SMTP enregistrés.');
        rediriger('/admin/parametres?tab=smtp');
    }

    if ($actPost === 'contact_store') {
        $nomSos = trim((string) ($_POST['name'] ?? ''));
        $telSos = trim((string) ($_POST['phone'] ?? ''));
        if ($nomSos !== '' && $telSos !== '') {
            $pdo->prepare("INSERT INTO emergency_contacts (name, phone, description, icon, is_verified, is_active, sort_order) VALUES (?, ?, ?, ?, 1, 1, 10)")
                ->execute([$nomSos, $telSos, trim((string) ($_POST['description'] ?? '')), $_POST['icon'] ?? 'phone']);
            definirFlash('success', 'Numéro SOS ajouté.');
        }
        rediriger('/admin/parametres?tab=sos');
    }
}

$ongletActif = $_GET['tab'] ?? 'general';
if (!in_array($ongletActif, ['general', 'smtp', 'gemini', 'sos'], true)) {
    $ongletActif = 'general';
}
$contacts     = $pdo->query("SELECT * FROM emergency_contacts ORDER BY sort_order ASC, id ASC")->fetchAll();
$aiActif      = obtenirParametre($pdo, 'ai_night_enabled', '1') === '1';
$aiDelai      = (int) obtenirParametre($pdo, 'ai_check_interval_seconds', '300');
$optionsDelai = [0 => 'Immédiat (0s)', 30 => '30 sec', 60 => '1 min', 120 => '2 min', 300 => '5 min', 600 => '10 min', 900 => '15 min', 1800 => '30 min', 3600 => '1 heure'];

$titreAdmin     = 'Paramètres';
$sousTitreAdmin = "Configuration générale, serveur SMTP, validation automatique et numéros d'urgence";
$sectionAdmin   = 'settings';
require_once AMAN_ROOT . '/includes/header_admin.php';
?>
<div class="tabs mb-16" role="tablist">
    <a href="/admin/parametres?tab=general" class="tab <?php echo ($ongletActif === 'general') ? 'is-active' : ''; ?>"><?php echo afficherIcone('sliders-horizontal', 15); ?> <span>Général &amp; Quotas</span></a>
    <a href="/admin/parametres?tab=smtp" class="tab <?php echo ($ongletActif === 'smtp') ? 'is-active' : ''; ?>"><?php echo afficherIcone('mail', 15); ?> <span>Serveur SMTP</span></a>
    <a href="/admin/parametres?tab=gemini" class="tab <?php echo ($ongletActif === 'gemini') ? 'is-active' : ''; ?>"><?php echo afficherIcone('shield-check', 15); ?> <span>Validation automatique</span></a>
    <a href="/admin/parametres?tab=sos" class="tab <?php echo ($ongletActif === 'sos') ? 'is-active' : ''; ?>"><?php echo afficherIcone('phone', 15); ?> <span>Numéros SOS (<?php echo count($contacts); ?>)</span></a>
</div>

<?php if ($ongletActif === 'general') { ?>
    <form method="POST" action="/admin/parametres" class="stack-16">
        <input type="hidden" name="admin_action" value="settings_general">
        <div class="grid-2">
            <section class="card stack-12">
                <h2 class="t-card-title">Identité de la plateforme</h2>
                <div class="field"><label class="field-label">Nom de l'application</label><input type="text" name="site_name" value="<?php echo htmlspecialchars(obtenirParametre($pdo, 'site_name', 'AMAN Maroc')); ?>" class="input"></div>
                <div class="field"><label class="field-label">Slogan</label><input type="text" name="site_tagline" value="<?php echo htmlspecialchars(obtenirParametre($pdo, 'site_tagline', '')); ?>" class="input"></div>
            </section>
            <section class="card stack-12">
                <h2 class="t-card-title">Quotas de photos</h2>
                <div class="grid-2">
                    <div class="field"><label class="field-label">Quota standard</label><input type="number" name="photo_quota_free" value="<?php echo (int) obtenirParametre($pdo, 'photo_quota_free', '5'); ?>" class="input"></div>
                    <div class="field"><label class="field-label">Quota étendu</label><input type="number" name="photo_quota_premium" value="<?php echo (int) obtenirParametre($pdo, 'photo_quota_premium', '20'); ?>" class="input"></div>
                </div>
                <div class="field"><label class="field-label">Fenêtre glissante (heures)</label><input type="number" name="photo_quota_window_hours" value="<?php echo (int) obtenirParametre($pdo, 'photo_quota_window_hours', '48'); ?>" class="input"></div>
            </section>
        </div>
        <button type="submit" class="btn btn-primary"><?php echo afficherIcone('check', 16); ?> <span>Enregistrer les paramètres généraux</span></button>
    </form>

<?php } elseif ($ongletActif === 'gemini') {
    $cleActuelle = trim(obtenirParametre($pdo, 'gemini_api_key', ''));
    $masqueCle   = ($cleActuelle !== '') ? (substr($cleActuelle, 0, 8) . '••••••••••••') : 'Non configurée (Analyse visuelle locale active)';
?>
    <form method="POST" action="/admin/parametres?tab=gemini" class="card stack-16" style="max-width:740px;">
        <input type="hidden" name="admin_action" value="settings_gemini">
        <div class="row-between wrap gap-8">
            <h2 class="t-section" style="margin:0;">Validation automatique IA (Texte + Vision Photo)</h2>
            <span class="badge <?php echo ($cleActuelle !== '') ? 'badge-success-strong' : 'badge-info'; ?>">
                <?php echo ($cleActuelle !== '') ? 'Google Gemini Vision Actif' : 'Vision Locale Anti-Schéma Active'; ?>
            </span>
        </div>
        <p class="t-secondary small">
            Le moteur vérifie à la fois le texte et l'authenticité visuelle des photos (rejet automatique des captures d'écran PC, schémas de cours, graphiques, documents ou images hors-sujet).
        </p>
        <label class="check-row">
            <input type="checkbox" name="ai_night_enabled" value="1" <?php echo $aiActif ? 'checked' : ''; ?>>
            <span class="t-body"><strong>Activer la validation automatique</strong> des nouveaux signalements en attente</span>
        </label>
        <div class="field">
            <label class="field-label">Délai d'attente avant vérification automatique (Mode test / Production)</label>
            <select name="ai_check_interval_seconds" class="select">
                <?php foreach ($optionsDelai as $secV => $secL) { ?>
                    <option value="<?php echo $secV; ?>" <?php echo ($aiDelai === $secV) ? 'selected' : ''; ?>><?php echo htmlspecialchars($secL); ?></option>
                <?php } ?>
            </select>
        </div>
        <div class="field">
            <label class="field-label">Clé API Google Gemini Vision — État actuel : <code><?php echo htmlspecialchars($masqueCle); ?></code></label>
            <input type="password" name="gemini_api_key" class="input" placeholder="Collez une clé AIzaSy... (Google AI Studio) pour activer Gemini Vision 100% sémantique">
        </div>
        <button type="submit" class="btn btn-primary"><?php echo afficherIcone('check', 16); ?> <span>Enregistrer la configuration IA</span></button>
    </form>

<?php } elseif ($ongletActif === 'smtp') { ?>
    <form method="POST" action="/admin/parametres?tab=smtp" class="card stack-16" style="max-width:720px;">
        <input type="hidden" name="admin_action" value="settings_smtp">
        <h2 class="t-section">Configuration du serveur SMTP</h2>
        <div class="grid-2">
            <div class="field"><label class="field-label">Hôte SMTP</label><input type="text" name="smtp_host" value="<?php echo htmlspecialchars(obtenirParametre($pdo, 'smtp_host', 'smtp.gmail.com')); ?>" class="input"></div>
            <div class="field"><label class="field-label">Port</label><input type="text" name="smtp_port" value="<?php echo htmlspecialchars(obtenirParametre($pdo, 'smtp_port', '587')); ?>" class="input"></div>
        </div>
        <div class="field"><label class="field-label">Adresse expéditeur</label><input type="email" name="smtp_from_address" value="<?php echo htmlspecialchars(obtenirParametre($pdo, 'smtp_from_address', 'noreply@aman.ma')); ?>" class="input"></div>
        <button type="submit" class="btn btn-primary"><?php echo afficherIcone('check', 16); ?> <span>Enregistrer SMTP</span></button>
    </form>

<?php } else { ?>
    <div class="admin-grid-3">
        <section class="card stack-12">
            <h2 class="t-section">Ajouter un numéro SOS</h2>
            <form method="POST" action="/admin/parametres?tab=sos" class="stack-12">
                <input type="hidden" name="admin_action" value="contact_store">
                <div class="field"><label class="field-label">Service d'urgence</label><input type="text" name="name" required class="input" placeholder="Ex. Police Secours"></div>
                <div class="field"><label class="field-label">Numéro d'appel</label><input type="text" name="phone" required class="input" placeholder="Ex. 19"></div>
                <div class="field"><label class="field-label">Description</label><input type="text" name="description" class="input"></div>
                <button type="submit" class="btn btn-primary btn-block"><?php echo afficherIcone('plus', 16); ?> <span>Ajouter</span></button>
            </form>
        </section>
        <section class="card" style="grid-column:span 2">
            <h2 class="t-section mb-12">Numéros officiels actifs</h2>
            <div class="table-wrap" style="border:0">
                <table class="data-table">
                    <thead><tr><th>Service</th><th>Numéro</th><th>Description</th></tr></thead>
                    <tbody>
                        <?php foreach ($contacts as $c) { ?>
                            <tr>
                                <td><strong><?php echo htmlspecialchars($c['name']); ?></strong></td>
                                <td><span class="badge badge-danger"><?php echo htmlspecialchars($c['phone']); ?></span></td>
                                <td class="t-secondary"><?php echo htmlspecialchars($c['description'] ?: ''); ?></td>
                            </tr>
                        <?php } ?>
                    </tbody>
                </table>
            </div>
        </section>
    </div>
<?php } ?>
<?php require_once AMAN_ROOT . '/includes/footer_admin.php'; ?>
