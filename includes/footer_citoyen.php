    </div>

    <?php
    if (empty($masquerNav) && !empty($utilisateur)) {
        $stNonLues = $pdo->prepare("SELECT COUNT(*) FROM notifications WHERE user_id = ? AND read_at IS NULL");
        $stNonLues->execute([(int) $utilisateur['id']]);
        $nbNonLuesNav = (int) $stNonLues->fetchColumn();

        $uriActuelle = parse_url($_SERVER['REQUEST_URI'] ?? '/accueil', PHP_URL_PATH) ?: '/accueil';
        if (defined('AMAN_BASE') && AMAN_BASE !== '' && stripos($uriActuelle, AMAN_BASE) === 0) {
            $uriActuelle = substr($uriActuelle, strlen(AMAN_BASE)) ?: '/accueil';
        }
        $elementsNav = [
            ['/accueil',  'house',      'Accueil',  ($uriActuelle === '/accueil' || str_ends_with($uriActuelle, 'accueil.php'))],
            ['/carte',    'map',        'Carte',    str_contains($uriActuelle, 'carte')],
            ['/signaler', 'plus',       'Signaler', str_contains($uriActuelle, 'signaler') || str_contains($uriActuelle, 'report')],
            ['/alertes',  'bell',       'Alertes',  str_contains($uriActuelle, 'alertes')],
            ['/profil',   'user-round', 'Profil',   str_contains($uriActuelle, 'profil') || str_contains($uriActuelle, 'parametres') || str_contains($uriActuelle, 'signalements') || str_contains($uriActuelle, 'suivi')],
        ];
    ?>
    <style>.bottom-nav a.nav-report.is-active::before{display:none!important;}@media(max-width:959px){.bottom-nav ul{max-width:100%!important;}}</style>
    <nav class="bottom-nav" aria-label="Navigation principale">
        <ul>
            <?php
            foreach ($elementsNav as $itemNav) {
                $lienNav   = $itemNav[0];
                $icoNav    = $itemNav[1];
                $lblNav    = $itemNav[2];
                $estActif  = $itemNav[3];
                $estBoutonSignaler = ($lienNav === '/signaler');
            ?>
                <li>
                    <a href="<?php echo $lienNav; ?>" class="<?php echo $estActif ? 'is-active' : ''; ?> <?php echo $estBoutonSignaler ? 'nav-report' : ''; ?>"<?php echo $estActif ? ' aria-current="page"' : ''; ?>>
                        <?php if ($estBoutonSignaler) { ?>
                            <span class="nav-fab"><?php echo afficherIcone($icoNav, 24); ?></span>
                        <?php } else { ?>
                            <span class="nav-ico-wrap">
                                <?php echo afficherIcone($icoNav, 21); ?>
                                <?php if ($lienNav === '/alertes' && $nbNonLuesNav > 0) { ?>
                                    <span class="nav-badge-count"><?php echo ($nbNonLuesNav > 9) ? '9+' : $nbNonLuesNav; ?></span>
                                <?php } ?>
                            </span>
                        <?php } ?>
                        <span class="nav-lbl"><?php echo htmlspecialchars($lblNav); ?></span>
                    </a>
                </li>
            <?php } ?>
        </ul>
    </nav>
    <?php } ?>

    <div id="pwa-install-modal" hidden style="position:fixed;inset:0;z-index:9999;background:rgba(3, 10, 16, 0.82);backdrop-filter:blur(6px);display:none;align-items:flex-end;justify-content:center;padding:16px;">
        <div role="dialog" aria-modal="true" aria-labelledby="pwa-modal-title" style="width:100%;max-width:440px;background:linear-gradient(165deg, #0C2230 0%, #071520 100%);border:1px solid rgba(39, 231, 146, 0.38);border-radius:20px;padding:20px;box-shadow:0 20px 50px rgba(0,0,0,0.65);color:#F8FAFC;">
            <div style="display:flex;align-items:center;justify-content:space-between;gap:12px;margin-bottom:14px;">
                <div style="display:flex;align-items:center;gap:10px;">
                    <img src="/icons/aman-192.png" alt="AMAN Maroc" width="40" height="40" style="border-radius:10px;border:1px solid rgba(39,231,146,0.35);">
                    <div>
                        <h3 id="pwa-modal-title" style="margin:0;font-size:16px;font-weight:800;color:#FFFFFF;">Installer AMAN Maroc</h3>
                        <span style="font-size:12px;color:#27E792;font-weight:600;">Application citoyenne sur votre téléphone</span>
                    </div>
                </div>
                <button type="button" data-pwa-modal-close aria-label="Fermer" style="background:rgba(255,255,255,0.07);border:1px solid rgba(255,255,255,0.12);color:#CBD5E1;width:32px;height:32px;border-radius:8px;cursor:pointer;font-size:16px;line-height:1;">✕</button>
            </div>
            <div id="pwa-ios-steps" style="display:none;flex-direction:column;gap:10px;margin-bottom:16px;">
                <p style="margin:0;font-size:13px;color:#CBD5E1;">Sur <strong>iPhone / iPad</strong> : appuyez sur <strong>Partager</strong> puis <strong>« Sur l'écran d'accueil »</strong>.</p>
            </div>
            <div id="pwa-android-steps" style="display:none;flex-direction:column;gap:10px;margin-bottom:16px;">
                <p style="margin:0;font-size:13px;color:#CBD5E1;">Sur <strong>Android / Chrome</strong> : ouvrez le menu <strong>⋮</strong> puis choisissez <strong>« Installer l'application »</strong>.</p>
            </div>
            <button type="button" data-pwa-modal-close style="width:100%;padding:11px;border-radius:11px;background:#04B474;color:#04131B;font-weight:800;font-size:14px;border:none;cursor:pointer;">J'ai compris</button>
        </div>
    </div>

    <script>
        (function () {
            const isStandalone = window.matchMedia('(display-mode: standalone)').matches || window.navigator.standalone === true;
            const installBtns = document.querySelectorAll('[data-pwa-install-btn]');
            const installBanners = document.querySelectorAll('[data-pwa-install-banner]');
            if (isStandalone) {
                installBtns.forEach(function (b) { b.style.display = 'none'; });
                installBanners.forEach(function (b) { b.style.display = 'none'; });
                return;
            }
            let deferredPrompt = null;
            const modal = document.getElementById('pwa-install-modal');
            const iosSteps = document.getElementById('pwa-ios-steps');
            const androidSteps = document.getElementById('pwa-android-steps');
            const isIos = /iphone|ipad|ipod/i.test(window.navigator.userAgent);
            window.addEventListener('beforeinstallprompt', function (e) { e.preventDefault(); deferredPrompt = e; });
            function openModal() {
                if (!modal) return;
                if (isIos) { iosSteps.style.display = 'flex'; androidSteps.style.display = 'none'; }
                else { iosSteps.style.display = 'none'; androidSteps.style.display = 'flex'; }
                modal.hidden = false;
                modal.style.display = 'flex';
            }
            function closeModal() {
                if (!modal) return;
                modal.style.display = 'none';
                modal.hidden = true;
            }
            installBtns.forEach(function (btn) {
                btn.addEventListener('click', async function () {
                    if (deferredPrompt) { deferredPrompt.prompt(); await deferredPrompt.userChoice; deferredPrompt = null; return; }
                    openModal();
                });
            });
            document.querySelectorAll('[data-pwa-modal-close]').forEach(function (btn) { btn.addEventListener('click', closeModal); });
            if (modal) modal.addEventListener('click', function (e) { if (e.target === modal) closeModal(); });
        })();
    </script>
</body>
</html>
