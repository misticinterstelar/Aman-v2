<?php
/*
 * ============================================================================
 * FICHIER : auth/mot-de-passe-oublie.php
 * RÔLE    : Demande de réinitialisation du mot de passe
 * ============================================================================
 */
require_once dirname(__DIR__) . '/config/database.php';

$erreurAuth = '';
$succesAuth = '';

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    $emailReset = trim((string) ($_POST['email'] ?? ''));
    if ($emailReset === '' || !filter_var($emailReset, FILTER_VALIDATE_EMAIL)) {
        $erreurAuth = 'Veuillez saisir une adresse e-mail valide.';
    } else {
        $succesAuth = 'Si un compte est associé à cette adresse, un code de réinitialisation vous a été envoyé.';
        ecrireDansJournal("Demande de réinitialisation de mot de passe : {$emailReset}");
    }
}

$titrePage  = 'Mot de passe oublié';
$masquerNav = true;
require_once AMAN_ROOT . '/includes/header_citoyen.php';
?>
<main class="auth">
    <div class="auth-inner">
        <div class="auth-head">
            <a href="/?welcome=1" class="brand"><?php echo afficherLogo(); ?><span class="brand-name"><?php echo htmlspecialchars($nomSite); ?></span></a>
            <h1>Mot de passe oublié</h1>
            <p>Recevez un lien de réinitialisation sécurisé.</p>
        </div>

        <?php if ($erreurAuth !== '') { ?>
            <div class="alert alert-danger mb-3"><?php echo afficherIcone('circle-alert', 18); ?> <span><?php echo htmlspecialchars($erreurAuth); ?></span></div>
        <?php } ?>
        <?php if ($succesAuth !== '') { ?>
            <div class="alert alert-success mb-3"><?php echo afficherIcone('check-circle-2', 18); ?> <span><?php echo htmlspecialchars($succesAuth); ?></span></div>
        <?php } ?>

        <form method="POST" action="/mot-de-passe-oublie" data-loading novalidate>
            <div class="field">
                <label class="label" for="f-email">Adresse e-mail <span class="req">*</span></label>
                <div class="input-group">
                    <span class="icon-left"><?php echo afficherIcone('mail', 18); ?></span>
                    <input id="f-email" name="email" type="email" class="input" placeholder="votre@email.com" required autofocus>
                </div>
            </div>
            <button type="submit" class="btn btn-primary btn-lg btn-block">Envoyer le code</button>
        </form>

        <p class="auth-foot"><a href="/connexion">Retour à la connexion</a></p>
    </div>
</main>
<?php require_once AMAN_ROOT . '/includes/footer_citoyen.php'; ?>
