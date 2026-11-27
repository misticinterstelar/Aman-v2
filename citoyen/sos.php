<?php
/*
 * ============================================================================
 * FICHIER : citoyen/sos.php
 * RÔLE    : Numéros d'urgence nationaux 24h/24 & Position GPS d'urgence
 * ============================================================================
 */
require_once dirname(__DIR__) . '/config/database.php';

$utilisateur = obtenirUtilisateurConnecte($pdo);
$contacts    = $pdo->query("SELECT * FROM emergency_contacts WHERE is_active = 1 ORDER BY sort_order ASC, id ASC")->fetchAll();

$titrePage = 'SOS — Urgences Maroc';
$codePage  = 'sos';
require_once AMAN_ROOT . '/includes/header_citoyen.php';
?>
<header class="app-bar">
    <div class="app-bar-inner">
        <a href="<?php echo !empty($utilisateur) ? '/accueil' : '/?welcome=1'; ?>" class="btn btn-ghost btn-icon" aria-label="Retour"><?php echo afficherIcone('arrow-left', 18); ?></a>
        <h1>SOS Urgence</h1>
    </div>
</header>

<main class="app-main" <?php echo empty($utilisateur) ? 'style="padding-bottom:28px"' : ''; ?>>
    <div class="sos-hero">
        <div class="sos-badge sos-badge-pulse"><?php echo afficherIcone('siren', 30); ?></div>
        <h2 class="section-title" style="font-size:19px;">Assistance d'urgence 24h/24</h2>
        <p class="small muted mt-1" style="max-width:340px;margin-inline:auto;">
            Touchez un numéro ci-dessous pour lancer immédiatement l'appel téléphonique depuis votre appareil.
        </p>
    </div>

    <?php if (!empty($contacts)) { ?>
        <section class="section" aria-label="Appel d'urgence immédiat">
            <div class="section-head">
                <h2>Appel direct en 1 touche</h2>
                <span class="meta">Gratuit · 24h/24</span>
            </div>
            <div class="sos-quick-grid">
                <?php
                for ($i = 0; $i < min(4, count($contacts)); $i++) {
                    $qc        = $contacts[$i];
                    $cleanDial = preg_replace('/[^0-9+]/', '', $qc['phone']);
                ?>
                    <a href="tel:<?php echo htmlspecialchars($cleanDial); ?>" class="sos-quick-tile">
                        <div class="sos-quick-top">
                            <span class="sos-quick-ico"><?php echo afficherIcone($qc['icon'], 20); ?></span>
                            <span class="sos-quick-num"><?php echo htmlspecialchars($qc['phone']); ?></span>
                        </div>
                        <div class="sos-quick-name"><?php echo htmlspecialchars($qc['name']); ?></div>
                        <span class="sos-quick-call-pill">
                            <?php echo afficherIcone('phone', 13); ?>
                            <span>Appeler maintenant</span>
                        </span>
                    </a>
                <?php } ?>
            </div>
        </section>
    <?php } ?>

    <section class="section" aria-labelledby="h-contacts">
        <div class="section-head">
            <h2 id="h-contacts">Tous les services d'urgence</h2>
        </div>
        <div class="list">
            <?php
            foreach ($contacts as $c) {
                $dial = preg_replace('/[^0-9+]/', '', $c['phone']);
            ?>
                <div class="sos-contact-card">
                    <div class="sos-contact-top">
                        <span class="c-ico"><?php echo afficherIcone($c['icon'], 20); ?></span>
                        <div class="grow" style="min-width:0;">
                            <div class="sos-contact-title"><?php echo htmlspecialchars($c['name']); ?></div>
                            <?php if (!empty($c['description'])) { ?>
                                <div class="sos-contact-desc"><?php echo htmlspecialchars($c['description']); ?></div>
                            <?php } ?>
                            <div class="meta mt-1">
                                <?php echo afficherIcone('shield-check', 11); ?>
                                Numéro officiel vérifié
                            </div>
                        </div>
                    </div>
                    <a href="tel:<?php echo htmlspecialchars($dial); ?>" class="btn btn-danger sos-call-btn">
                        <?php echo afficherIcone('phone', 16); ?>
                        <span>Appeler le <strong><?php echo htmlspecialchars($c['phone']); ?></strong></span>
                    </a>
                </div>
            <?php } ?>
        </div>
    </section>

    <section class="card mt-4" aria-labelledby="h-pos">
        <div class="row-between mb-2">
            <h2 id="h-pos" class="card-title" style="display:flex;align-items:center;gap:8px;">
                <?php echo afficherIcone('map-pin', 18, 'text-neon'); ?>
                <span>Ma position GPS d'urgence</span>
            </h2>
        </div>
        <p class="small muted mb-3">
            Affichez vos coordonnées exactes pour les dicter aux secours ou les envoyer à un proche en 1 clic.
        </p>

        <div id="sos-position" class="sos-gps-box mb-3" aria-live="polite">
            <span class="muted">Appuyez sur le bouton ci-dessous pour détecter votre position GPS actuelle.</span>
        </div>

        <button type="button" id="sos-locate" class="btn btn-primary btn-block">
            <?php echo afficherIcone('locate-fixed', 18); ?>
            <span>Détecter ma position exacte</span>
        </button>

        <div id="sos-share-actions" class="sos-share-grid mt-3" hidden>
            <a href="#" id="sos-whatsapp" target="_blank" rel="noopener" class="btn btn-secondary">
                <?php echo afficherIcone('share-2', 16); ?>
                <span>WhatsApp SOS</span>
            </a>
            <a href="#" id="sos-maps" target="_blank" rel="noopener" class="btn btn-secondary">
                <?php echo afficherIcone('external-link', 16); ?>
                <span>Google Maps</span>
            </a>
            <button type="button" id="sos-copy" class="btn btn-secondary">
                <?php echo afficherIcone('copy', 16); ?>
                <span>Copier</span>
            </button>
            <button type="button" id="sos-share" class="btn btn-secondary">
                <?php echo afficherIcone('smartphone', 16); ?>
                <span>Partager SMS</span>
            </a>
        </div>
    </section>

    <?php if (!empty($utilisateur)) { ?>
        <div class="card mt-3" style="display:flex;align-items:center;justify-content:space-between;gap:12px;flex-wrap:wrap;">
            <div style="min-width:0;flex:1;">
                <div style="font-weight:700;font-size:14px;">Témoin d'un accident ou danger ?</div>
                <div class="small muted">Envoyez une photo en direct pour alerter les citoyens autour de vous.</div>
            </div>
            <a href="/signaler" class="btn btn-primary btn-sm">
                <?php echo afficherIcone('camera', 15); ?>
                <span>Signaler</span>
            </a>
        </div>
    <?php } ?>

    <div class="alert alert-danger mt-4" role="note">
        <?php echo afficherIcone('triangle-alert', 18); ?>
        <span><strong>En cas d'urgence vitale, appelez d'abord le 19, le 15 ou le 150.</strong> AMAN vous permet d'appeler directement les secours et de transmettre votre position GPS exacte.</span>
    </div>
</main>
<?php require_once AMAN_ROOT . '/includes/footer_citoyen.php'; ?>
