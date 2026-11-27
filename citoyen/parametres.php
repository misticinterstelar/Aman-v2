<?php
/*
 * ============================================================================
 * FICHIER : citoyen/parametres.php
 * RÔLE    : Préférences de notifications, confidentialité, mot de passe & mentions légales
 * ============================================================================
 */
require_once dirname(__DIR__) . '/config/database.php';

$vueLegale = $_GET['view'] ?? 'settings';

// Pages publiques Conditions d'utilisation & Politique de confidentialité
if ($vueLegale === 'terms' || $vueLegale === 'privacy') {
    $estTerms  = ($vueLegale === 'terms');
    $titrePage = $estTerms ? "Conditions d'utilisation" : 'Politique de confidentialité';
    require_once AMAN_ROOT . '/includes/header_citoyen.php';
?>
<header class="app-bar">
    <div class="app-bar-inner">
        <a href="/accueil" class="btn btn-ghost btn-icon" aria-label="Retour"><?php echo afficherIcone('arrow-left', 18); ?></a>
        <h1><?php echo htmlspecialchars($titrePage); ?></h1>
    </div>
</header>
<main class="app-main">
    <div class="card stack-12">
        <h2 class="card-title"><?php echo htmlspecialchars($titrePage); ?> — AMAN Maroc</h2>
        <?php if ($estTerms) { ?>
            <p class="small">AMAN Maroc est une plateforme citoyenne permettant de signaler de manière factuelle et géolocalisée les incidents urbains, routiers et météorologiques au Maroc.</p>
            <p class="small">Chaque utilisateur s'engage à ne transmettre que des informations véridiques constatées sur place, sans atteinte à la vie privée d'autrui. Tout signalement abusif est rejeté par la modération.</p>
        <?php } else { ?>
            <p class="small">Conformément à la loi 09-08 relative à la protection des personnes physiques à l'égard du traitement des données à caractère personnel au Maroc, vos coordonnées personnelles (nom, e-mail, téléphone) ne sont jamais publiées publiquement.</p>
            <p class="small">Les photographies capturées sont automatiquement nettoyées de leurs métadonnées EXIF personnelles avant archivage.</p>
        <?php } ?>
    </div>
</main>
<?php
    require_once AMAN_ROOT . '/includes/footer_citoyen.php';
    exit;
}

$utilisateur = exigerConnexion($pdo);
$uid         = (int) $utilisateur['id'];

// Traitement POST (Préférences ou Changement de mot de passe)
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    $formAction = $_POST['profile_action'] ?? '';

    if ($formAction === 'preferences') {
        $sec = $_POST['section'] ?? 'notifications';
        if ($sec === 'notifications') {
            $pdo->prepare("UPDATE users SET report_updates = ?, local_alerts = ?, weather_alerts = ?, earthquake_alerts = ? WHERE id = ?")
                ->execute([
                    !empty($_POST['report_updates']) ? 1 : 0,
                    !empty($_POST['local_alerts']) ? 1 : 0,
                    !empty($_POST['weather_alerts']) ? 1 : 0,
                    !empty($_POST['earthquake_alerts']) ? 1 : 0,
                    $uid
                ]);
        } else {
            $pdo->prepare("UPDATE users SET share_location = ?, anonymous_by_default = ? WHERE id = ?")
                ->execute([
                    !empty($_POST['share_location']) ? 1 : 0,
                    !empty($_POST['anonymous_by_default']) ? 1 : 0,
                    $uid
                ]);
        }
        definirFlash('success', 'Préférences mises à jour.');
        rediriger('/parametres');
    } elseif ($formAction === 'password') {
        $actuel = (string) ($_POST['current_password'] ?? '');
        $nouv   = (string) ($_POST['password'] ?? '');
        $conf   = (string) ($_POST['password_confirmation'] ?? '');

        if (!password_verify($actuel, $utilisateur['password'])) {
            definirFlash('danger', 'Le mot de passe actuel est incorrect.');
        } elseif (!verifierMotDePasse($nouv) || $nouv !== $conf) {
            definirFlash('danger', 'Le nouveau mot de passe doit contenir au moins 8 caractères et correspondre à la confirmation.');
        } else {
            $pdo->prepare("UPDATE users SET password = ? WHERE id = ?")->execute([password_hash($nouv, PASSWORD_DEFAULT), $uid]);
            definirFlash('success', 'Votre mot de passe a été modifié avec succès.');
        }
        rediriger('/parametres#security');
    }
}

$titrePage = 'Paramètres';
$codePage  = 'settings';
require_once AMAN_ROOT . '/includes/header_citoyen.php';
?>
<header class="app-bar">
    <div class="app-bar-inner">
        <a href="/profil" class="btn btn-ghost btn-icon" aria-label="Retour"><?php echo afficherIcone('arrow-left', 18); ?></a>
        <h1>Paramètres</h1>
    </div>
</header>

<main class="app-main">
    <section class="mb-4" aria-labelledby="h-general">
        <h2 id="h-general" class="section-title mb-2">Préférences générales</h2>
        <div class="menu-list">
            <div class="pref-row">
                <div><div class="p-label">Langue</div><div class="p-hint">Français / English / العربية</div></div>
                <span class="badge">FR · EN · AR</span>
            </div>
            <a href="/profil" class="pref-row" style="text-decoration:none;color:inherit">
                <div><div class="p-label">Ville préférée</div><div class="p-hint"><?php echo htmlspecialchars($utilisateur['city_name'] ?: 'Tanger'); ?></div></div>
                <?php echo afficherIcone('chevron-right', 16); ?>
            </a>
        </div>
    </section>

    <section class="mb-4" id="notifications" aria-labelledby="h-notif">
        <h2 id="h-notif" class="section-title mb-2">Notifications</h2>
        <form method="POST" action="/parametres" class="menu-list">
            <input type="hidden" name="profile_action" value="preferences">
            <input type="hidden" name="section" value="notifications">
            <?php
            $champsNotif = [
                'report_updates'    => ['Suivi de mes signalements', 'Vérification, traitement, résolution'],
                'local_alerts'      => ['Alertes de ma ville', "Diffusions officielles de l'administration AMAN"],
                'weather_alerts'    => ['Météo', 'Informations météorologiques importantes'],
                'earthquake_alerts' => ['Séismes', 'Événements significatifs à proximité'],
            ];
            foreach ($champsNotif as $champ => $metaC) {
            ?>
                <div class="pref-row">
                    <div>
                        <div class="p-label"><?php echo htmlspecialchars($metaC[0]); ?></div>
                        <div class="p-hint"><?php echo htmlspecialchars($metaC[1]); ?></div>
                    </div>
                    <label class="switch">
                        <input type="checkbox" name="<?php echo $champ; ?>" value="1" <?php echo !empty($utilisateur[$champ]) ? 'checked' : ''; ?> onchange="this.form.requestSubmit()">
                        <span></span>
                    </label>
                </div>
            <?php } ?>
        </form>
    </section>

    <section class="mb-4" id="privacy" aria-labelledby="h-privacy">
        <h2 id="h-privacy" class="section-title mb-2">Localisation et confidentialité</h2>
        <form method="POST" action="/parametres" class="menu-list">
            <input type="hidden" name="profile_action" value="preferences">
            <input type="hidden" name="section" value="privacy">
            <div class="pref-row">
                <div><div class="p-label">Proposer ma position</div><div class="p-hint">La position est demandée uniquement à chaque utilisation.</div></div>
                <label class="switch"><input type="checkbox" name="share_location" value="1" <?php echo !empty($utilisateur['share_location']) ? 'checked' : ''; ?> onchange="this.form.requestSubmit()"><span></span></label>
            </div>
            <div class="pref-row">
                <div><div class="p-label">Anonyme par défaut</div><div class="p-hint">Pré-cocher la publication anonyme pour mes signalements.</div></div>
                <label class="switch"><input type="checkbox" name="anonymous_by_default" value="1" <?php echo !empty($utilisateur['anonymous_by_default']) ? 'checked' : ''; ?> onchange="this.form.requestSubmit()"><span></span></label>
            </div>
        </form>
    </section>

    <section class="mb-4" id="security" aria-labelledby="h-sec">
        <h2 id="h-sec" class="section-title mb-2">Changer le mot de passe</h2>
        <form method="POST" action="/parametres" class="card" data-loading novalidate>
            <input type="hidden" name="profile_action" value="password">
            <div class="field">
                <label class="label" for="cur-pwd">Mot de passe actuel</label>
                <input id="cur-pwd" name="current_password" type="password" class="input" required>
            </div>
            <div class="field">
                <label class="label" for="new-pwd">Nouveau mot de passe</label>
                <input id="new-pwd" name="password" type="password" class="input" required>
            </div>
            <div class="field">
                <label class="label" for="conf-pwd">Confirmer le nouveau mot de passe</label>
                <input id="conf-pwd" name="password_confirmation" type="password" class="input" required>
            </div>
            <button class="btn btn-primary btn-block">Mettre à jour</button>
        </form>
    </section>

    <section class="mb-4" aria-labelledby="h-about">
        <h2 id="h-about" class="section-title mb-2">À propos d'AMAN</h2>
        <div class="card small">
            <p>AMAN est une plateforme citoyenne de signalement d'incidents et d'information locale au Maroc. Les signalements sont vérifiés avant publication.</p>
            <p class="mt-2"><a href="/conditions">Conditions d'utilisation</a> · <a href="/confidentialite">Confidentialité</a></p>
        </div>
    </section>
</main>
<?php require_once AMAN_ROOT . '/includes/footer_citoyen.php'; ?>
