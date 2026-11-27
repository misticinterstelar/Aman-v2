<?php
/*
 * ============================================================================
 * FICHIER : auth/connexion.php
 * RÔLE    : Authentification par e-mail et mot de passe (/connexion & /admin/connexion)
 * ============================================================================
 */
require_once dirname(__DIR__) . '/config/database.php';

$uriAuth      = parse_url($_SERVER['REQUEST_URI'] ?? '/connexion', PHP_URL_PATH) ?: '/connexion';
$estModeAdmin = (str_contains($uriAuth, '/admin/connexion') || str_contains($uriAuth, '/admin/login') || ($_GET['mode'] ?? '') === 'admin');
$erreurAuth   = '';

// Si déjà connecté avec le bon rôle et accès GET, rediriger vers l'espace correspondant
$dejaConnecte = obtenirUtilisateurConnecte($pdo);
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'GET' && $dejaConnecte) {
    if ($estModeAdmin && in_array($dejaConnecte['role'], ['admin', 'moderator'], true)) {
        rediriger('/admin');
    } elseif (!$estModeAdmin) {
        rediriger('/accueil');
    }
}

// Traitement du formulaire POST ($_SERVER['REQUEST_METHOD'] === 'POST')
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    $emailSaisi = trim((string) ($_POST['email'] ?? ''));
    $mdpSaisi   = (string) ($_POST['password'] ?? '');

    if ($emailSaisi === '' || $mdpSaisi === '') {
        $erreurAuth = 'Veuillez renseigner votre adresse e-mail et votre mot de passe.';
    } else {
        $stLogin = $pdo->prepare("SELECT * FROM users WHERE LOWER(email) = LOWER(?) LIMIT 1");
        $stLogin->execute([$emailSaisi]);
        $compte = $stLogin->fetch();

        if (!$compte || !password_verify($mdpSaisi, $compte['password'])) {
            $erreurAuth = 'Identifiants incorrects. Vérifiez votre e-mail et votre mot de passe.';
        } elseif ($compte['status'] === 'suspended') {
            $erreurAuth = 'Ce compte est actuellement suspendu par la modération.';
        } elseif ($estModeAdmin && !in_array($compte['role'], ['admin', 'moderator'], true)) {
            $erreurAuth = 'Accès refusé : portail réservé aux administrateurs et modérateurs.';
        } else {
            session_regenerate_id(true);
            $_SESSION['user_id']   = (int) $compte['id'];
            $_SESSION['user_nom']  = $compte['name'];
            $_SESSION['user_role'] = $compte['role'];
            ecrireDansJournal("Connexion réussie : {$compte['email']} ({$compte['role']})");

            $urlCible = $_SESSION['url_apres_connexion'] ?? '';
            unset($_SESSION['url_apres_connexion']);
            if ($urlCible !== '' && (!$estModeAdmin || str_contains($urlCible, '/admin'))) {
                rediriger($urlCible);
            }
            rediriger($estModeAdmin ? '/admin' : '/accueil');
        }
    }
}

// Rendu 1 : Portail d'administration (/admin/connexion)
if ($estModeAdmin) {
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="<?php echo htmlspecialchars($_SESSION['csrf_token']); ?>">
    <meta name="theme-color" content="#081620">
    <title>Connexion Administration — AMAN Maroc</title>
    <link rel="icon" type="image/svg+xml" href="/icons/aman-icon.svg">
    <?php echo chargerAssetsVite('resources/js/admin.js'); ?>
</head>
<body class="admin-auth-page">
    <main class="card admin-auth-card">
        <div class="row-between mb-16">
            <span class="brand"><?php echo afficherLogo(); ?><span class="brand-name">AMAN MAROC</span></span>
            <span class="badge badge-primary">Administration</span>
        </div>

        <h1 class="t-page-mobile mb-2">Portail d'administration</h1>
        <p class="t-secondary mb-20">Veuillez saisir vos identifiants administrateur pour accéder au tableau de bord.</p>

        <?php if ($erreurAuth !== '') { ?>
            <div class="alert alert-danger mb-16" role="alert">
                <?php echo afficherIcone('circle-alert', 18); ?>
                <div><?php echo htmlspecialchars($erreurAuth); ?></div>
            </div>
        <?php } ?>

        <form method="POST" action="/admin/connexion" class="stack-16" data-loading-form>
            <div class="field">
                <label class="field-label" for="email">Adresse e-mail professionnelle</label>
                <div class="input-group">
                    <span class="input-icon"><?php echo afficherIcone('mail', 18); ?></span>
                    <input id="email" type="email" name="email" value="<?php echo htmlspecialchars($_POST['email'] ?? ''); ?>" placeholder="votre@domaine.ma" required autofocus autocomplete="off" class="input">
                </div>
            </div>

            <div class="field">
                <label class="field-label" for="password">Mot de passe</label>
                <div class="input-group">
                    <span class="input-icon"><?php echo afficherIcone('lock', 18); ?></span>
                    <input id="password" type="password" name="password" placeholder="••••••••" required autocomplete="new-password" class="input">
                    <button type="button" class="input-action" data-toggle-password="password" aria-label="Afficher le mot de passe"><?php echo afficherIcone('eye', 16); ?></button>
                </div>
            </div>

            <div class="row-between">
                <label class="check-row"><input type="checkbox" name="remember" value="1"><span class="t-body">Maintenir la session ouverte</span></label>
                <a href="/mot-de-passe-oublie" class="t-secondary" style="font-size:13px;text-decoration:underline;">Mot de passe oublié ?</a>
            </div>

            <button type="submit" class="btn btn-primary btn-lg btn-block">
                <?php echo afficherIcone('shield-check', 16); ?>
                <span>Se connecter</span>
            </button>
        </form>

        <div class="divider"></div>
        <div class="row-between t-secondary">
            <span>Interface citoyenne</span>
            <a href="/?welcome=1" class="btn btn-ghost btn-sm"><?php echo afficherIcone('external-link', 14); ?> <span>Application Citoyenne</span></a>
        </div>
    </main>
</body>
</html>
<?php
    exit;
}

// Rendu 2 : Connexion Citoyenne (/connexion)
$titrePage  = 'Connexion';
$masquerNav = true;
require_once AMAN_ROOT . '/includes/header_citoyen.php';
?>
<main class="auth">
    <div class="auth-inner">
        <div class="auth-head">
            <a href="/?welcome=1" class="brand"><?php echo afficherLogo(); ?><span class="brand-name"><?php echo htmlspecialchars($nomSite); ?></span></a>
            <h1>Connexion</h1>
            <p>Heureux de vous revoir.</p>
        </div>

        <?php if ($erreurAuth !== '') { ?>
            <div class="alert alert-danger mb-3" role="alert">
                <?php echo afficherIcone('circle-alert', 18); ?>
                <span><?php echo htmlspecialchars($erreurAuth); ?></span>
            </div>
        <?php } ?>

        <form method="POST" action="/connexion" data-loading novalidate>
            <div class="field">
                <label class="label" for="f-email">Adresse e-mail <span class="req">*</span></label>
                <div class="input-group">
                    <span class="icon-left"><?php echo afficherIcone('mail', 18); ?></span>
                    <input id="f-email" name="email" type="email" class="input" value="<?php echo htmlspecialchars($_POST['email'] ?? ''); ?>" placeholder="votre@email.com" required autofocus autocomplete="off">
                </div>
            </div>

            <div class="field">
                <label class="label" for="f-password">Mot de passe <span class="req">*</span></label>
                <div class="input-group">
                    <span class="icon-left"><?php echo afficherIcone('lock', 18); ?></span>
                    <input id="f-password" name="password" type="password" class="input" placeholder="••••••••" required autocomplete="new-password">
                    <button type="button" class="icon-right" data-toggle-password="f-password" aria-label="Afficher le mot de passe"><?php echo afficherIcone('eye', 18); ?></button>
                </div>
            </div>

            <div class="row-between mb-4">
                <label class="check"><input type="checkbox" name="remember" value="1"> Se souvenir de moi</label>
                <a href="/mot-de-passe-oublie" class="small">Mot de passe oublié ?</a>
            </div>

            <button type="submit" class="btn btn-primary btn-lg btn-block">Se connecter</button>
        </form>

        <div class="auth-sep">ou</div>
        <a href="/inscription" class="btn btn-secondary btn-lg btn-block">Créer un compte</a>

        <p class="auth-foot"><a href="/carte">Consulter la carte sans compte</a></p>
    </div>
</main>
<?php require_once AMAN_ROOT . '/includes/footer_citoyen.php'; ?>
