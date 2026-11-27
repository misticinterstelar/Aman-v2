<?php
/*
 * ============================================================================
 * FICHIER : auth/inscription.php
 * RÔLE    : Création d'un compte citoyen (utilise verifierMotDePasse + strlen)
 * ============================================================================
 */
require_once dirname(__DIR__) . '/config/database.php';

$erreurAuth    = '';
$villesActives = $pdo->query("SELECT id, name FROM cities WHERE is_active = 1 ORDER BY name ASC")->fetchAll();

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    $nomComplet = trim((string) ($_POST['name'] ?? ''));
    $emailNouv  = trim((string) ($_POST['email'] ?? ''));
    $mdpNouv    = (string) ($_POST['password'] ?? '');
    $mdpConf    = (string) ($_POST['password_confirmation'] ?? '');
    $villePref  = !empty($_POST['preferred_city_id']) ? (int) $_POST['preferred_city_id'] : 1;
    $cguOk      = !empty($_POST['terms']);

    if ($nomComplet === '' || $emailNouv === '') {
        $erreurAuth = 'Veuillez remplir votre nom complet et votre adresse e-mail.';
    } elseif (!filter_var($emailNouv, FILTER_VALIDATE_EMAIL)) {
        $erreurAuth = 'Adresse e-mail invalide.';
    } elseif (!verifierMotDePasse($mdpNouv)) {
        $erreurAuth = 'Le mot de passe doit contenir au moins 8 caractères.';
    } elseif ($mdpNouv !== $mdpConf) {
        $erreurAuth = 'La confirmation du mot de passe ne correspond pas.';
    } elseif (!$cguOk) {
        $erreurAuth = "Veuillez accepter les conditions d'utilisation.";
    } else {
        $stVerif = $pdo->prepare("SELECT COUNT(*) FROM users WHERE LOWER(email) = LOWER(?)");
        $stVerif->execute([$emailNouv]);
        if ((int) $stVerif->fetchColumn() > 0) {
            $erreurAuth = 'Cette adresse e-mail est déjà enregistrée.';
        } else {
            $stIns = $pdo->prepare("INSERT INTO users (name, email, password, role, status, preferred_city_id, created_at) VALUES (?, ?, ?, 'citizen', 'active', ?, ?)");
            $stIns->execute([$nomComplet, $emailNouv, password_hash($mdpNouv, PASSWORD_DEFAULT), $villePref, date('Y-m-d H:i:s')]);
            $_SESSION['user_id']   = (int) $pdo->lastInsertId();
            $_SESSION['user_nom']  = $nomComplet;
            $_SESSION['user_role'] = 'citizen';
            ecrireDansJournal("Inscription d'un nouveau citoyen : {$emailNouv}");
            definirFlash('success', 'Bienvenue sur AMAN Maroc ! Votre compte a été créé.');
            rediriger('/accueil');
        }
    }
}

$titrePage  = 'Créer un compte';
$masquerNav = true;
require_once AMAN_ROOT . '/includes/header_citoyen.php';
?>
<main class="auth">
    <div class="auth-inner">
        <div class="auth-head">
            <a href="/?welcome=1" class="brand"><?php echo afficherLogo(); ?><span class="brand-name"><?php echo htmlspecialchars($nomSite); ?></span></a>
            <h1>Créer un compte</h1>
            <p>Rejoignez la communauté AMAN.</p>
        </div>

        <?php if ($erreurAuth !== '') { ?>
            <div class="alert alert-danger mb-3" role="alert">
                <?php echo afficherIcone('circle-alert', 18); ?>
                <span><?php echo htmlspecialchars($erreurAuth); ?></span>
            </div>
        <?php } ?>

        <form method="POST" action="/inscription" data-loading novalidate>
            <div class="field">
                <label class="label" for="f-name">Nom complet <span class="req">*</span></label>
                <div class="input-group">
                    <span class="icon-left"><?php echo afficherIcone('user', 18); ?></span>
                    <input id="f-name" name="name" type="text" class="input" value="<?php echo htmlspecialchars($_POST['name'] ?? ''); ?>" placeholder="Ex. Ahmed El Amrani" required autofocus>
                </div>
            </div>

            <div class="field">
                <label class="label" for="f-email">Adresse e-mail <span class="req">*</span></label>
                <div class="input-group">
                    <span class="icon-left"><?php echo afficherIcone('mail', 18); ?></span>
                    <input id="f-email" name="email" type="email" class="input" value="<?php echo htmlspecialchars($_POST['email'] ?? ''); ?>" placeholder="votre@email.com" required>
                </div>
            </div>

            <div class="field">
                <label class="label" for="f-pass">Mot de passe <span class="req">*</span></label>
                <div class="input-group">
                    <span class="icon-left"><?php echo afficherIcone('lock', 18); ?></span>
                    <input id="f-pass" name="password" type="password" class="input" placeholder="8 caractères minimum" required>
                    <button type="button" class="icon-right" data-toggle-password="f-pass" aria-label="Afficher le mot de passe"><?php echo afficherIcone('eye', 18); ?></button>
                </div>
                <span class="hint">Au moins 8 caractères (vérifié par <code>verifierMotDePasse()</code>).</span>
            </div>

            <div class="field">
                <label class="label" for="f-pass-conf">Confirmer le mot de passe <span class="req">*</span></label>
                <div class="input-group">
                    <span class="icon-left"><?php echo afficherIcone('lock', 18); ?></span>
                    <input id="f-pass-conf" name="password_confirmation" type="password" class="input" required>
                </div>
            </div>

            <div class="field">
                <label class="label" for="f-city">Ville préférée <span class="opt">(facultatif)</span></label>
                <select id="f-city" name="preferred_city_id" class="select">
                    <option value="">Choisir une ville</option>
                    <?php foreach ($villesActives as $v) { ?>
                        <option value="<?php echo (int) $v['id']; ?>" <?php echo ((int) ($_POST['preferred_city_id'] ?? 1) === (int) $v['id']) ? 'selected' : ''; ?>>
                            <?php echo htmlspecialchars($v['name']); ?>
                        </option>
                    <?php } ?>
                </select>
            </div>

            <div class="field">
                <label class="check">
                    <input type="checkbox" name="terms" value="1" checked required>
                    <span>J'accepte les <a href="/conditions">conditions d'utilisation</a> et la <a href="/confidentialite">politique de confidentialité</a>.</span>
                </label>
            </div>

            <button type="submit" class="btn btn-primary btn-lg btn-block">S'inscrire</button>
        </form>

        <p class="auth-foot">Déjà inscrit ? <a href="/connexion">Se connecter</a></p>
    </div>
</main>
<?php require_once AMAN_ROOT . '/includes/footer_citoyen.php'; ?>
