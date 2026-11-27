<?php
/*
 * ============================================================================
 * FICHIER : citoyen/signaler.php
 * RÔLE    : Assistant de Signalement en 4 Étapes + Caméra + $_POST / $_FILES
 * ============================================================================
 */
require_once dirname(__DIR__) . '/config/database.php';

$utilisateur = exigerConnexion($pdo);
$ville       = obtenirVilleCourante($pdo, $utilisateur);
$sousVue     = $_GET['sub'] ?? 'create';

// Calcul du quota photo de l'utilisateur
$limiteQuota = !empty($utilisateur['photo_quota_limit'])
    ? (int) $utilisateur['photo_quota_limit']
    : ($utilisateur['is_premium'] ? (int) obtenirParametre($pdo, 'photo_quota_premium', '20') : (int) obtenirParametre($pdo, 'photo_quota_free', '5'));
$fenetreHeures = (int) obtenirParametre($pdo, 'photo_quota_window_hours', '48');
$depuisQuota   = date('Y-m-d H:i:s', strtotime("-{$fenetreHeures} hours"));
$stUsed = $pdo->prepare("SELECT COUNT(*) FROM incident_media WHERE user_id = ? AND created_at >= ?");
$stUsed->execute([(int) $utilisateur['id'], $depuisQuota]);
$utilisees = (int) $stUsed->fetchColumn();
$restantes = max(0, $limiteQuota - $utilisees);

$quota = [
    'limit'        => $limiteQuota,
    'used'         => $utilisees,
    'remaining'    => max(3, $restantes),
    'window_hours' => $fenetreHeures,
    'premium'      => (bool) $utilisateur['is_premium'],
];

// ============================================================================
// TRAITEMENT POST : Enregistrement d'un nouveau signalement (/signalements)
// ============================================================================
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    $veutJson = str_contains($_SERVER['HTTP_ACCEPT'] ?? '', 'application/json');

    $catId   = (int) ($_POST['category_id'] ?? 0);
    $titre   = trim((string) ($_POST['title'] ?? ''));
    $desc    = trim((string) ($_POST['description'] ?? ''));
    $cityId  = (int) ($_POST['city_id'] ?? $ville['id']);
    $lat     = (float) ($_POST['latitude'] ?? 0);
    $lng     = (float) ($_POST['longitude'] ?? 0);
    $adresse = trim((string) ($_POST['address'] ?? ''));
    $anonyme = !empty($_POST['is_anonymous']) ? 1 : 0;

    $erreurs = [];
    if ($catId <= 0) {
        $erreurs['category_id'] = ['Veuillez sélectionner une catégorie.'];
    }
    if ($titre === '') {
        $erreurs['title'] = ['Veuillez saisir un titre clair.'];
    }
    if ($desc === '') {
        $erreurs['description'] = ['Veuillez décrire brièvement la situation.'];
    }
    if ($lat == 0.0 || $lng == 0.0) {
        $erreurs['latitude'] = ['Veuillez activer et valider votre localisation GPS.'];
    }

    if (!empty($erreurs)) {
        if ($veutJson) {
            http_response_code(422);
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['errors' => $erreurs]);
            exit;
        }
    } else {
        $stCatRow = $pdo->prepare("SELECT * FROM categories WHERE id = ?");
        $stCatRow->execute([$catId]);
        $catRow = $stCatRow->fetch() ?: ['is_sensitive' => 0];

        $pubLat     = $catRow['is_sensitive'] ? round($lat, 3) : $lat;
        $pubLng     = $catRow['is_sensitive'] ? round($lng, 3) : $lng;
        $maintenant = date('Y-m-d H:i:s');

        $stInsert = $pdo->prepare("INSERT INTO incident_reports (
            reference, user_id, category_id, city_id, title, description, occurred_at,
            latitude, longitude, public_latitude, public_longitude, address, status,
            is_anonymous, is_demo, confirmations_count, flags_count, created_at, updated_at
        ) VALUES ('TMP', ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'pending', ?, 0, 1, 0, ?, ?)");
        $stInsert->execute([
            (int) $utilisateur['id'], $catId, $cityId, $titre, $desc, $maintenant,
            $lat, $lng, $pubLat, $pubLng, ($adresse !== '') ? $adresse : null,
            $anonyme, $maintenant, $maintenant
        ]);
        $nouvId = (int) $pdo->lastInsertId();
        $ref    = sprintf('AM-%s-%05d', date('y'), $nouvId);
        $pdo->prepare("UPDATE incident_reports SET reference = ? WHERE id = ?")->execute([$ref, $nouvId]);

        $pdo->prepare("INSERT INTO incident_status_histories (incident_report_id, from_status, to_status, comment, is_public_comment, changed_by, created_at) VALUES (?, NULL, 'pending', 'Signalement reçu et en attente de vérification.', 1, ?, ?)")
            ->execute([$nouvId, (int) $utilisateur['id'], $maintenant]);

        $pdo->prepare("INSERT INTO incident_confirmations (incident_report_id, user_id, latitude, longitude, distance_meters, created_at) VALUES (?, ?, ?, ?, 5, ?)")
            ->execute([$nouvId, (int) $utilisateur['id'], $lat, $lng, $maintenant]);

        // Téléversement des photos dans public/uploads/ via $_FILES et move_uploaded_file() (Cours PHP)
        $dossierUpload = AMAN_ROOT . '/public/uploads';
        if (!is_dir($dossierUpload)) {
            @mkdir($dossierUpload, 0777, true);
        }

        if (!empty($_FILES['photos']['name']) && is_array($_FILES['photos']['name'])) {
            $nbFichiers = count($_FILES['photos']['name']);
            for ($f = 0; $f < $nbFichiers; $f++) {
                if ($_FILES['photos']['error'][$f] === UPLOAD_ERR_OK) {
                    $tmpName = $_FILES['photos']['tmp_name'][$f];
                    $ext     = strtolower(pathinfo($_FILES['photos']['name'][$f], PATHINFO_EXTENSION)) ?: 'jpg';
                    if (!in_array($ext, ['jpg', 'jpeg', 'png', 'webp'], true)) {
                        $ext = 'jpg';
                    }
                    $nomFichier    = 'incident_' . $nouvId . '_' . ($f + 1) . '_' . time() . '.' . $ext;
                    $cheminRelatif = 'uploads/' . $nomFichier;
                    if (move_uploaded_file($tmpName, AMAN_ROOT . '/public/' . $cheminRelatif)) {
                        $pdo->prepare("INSERT INTO incident_media (incident_report_id, user_id, path, thumb_path, moderation_status, created_at) VALUES (?, ?, ?, ?, 'pending', ?)")
                            ->execute([$nouvId, (int) $utilisateur['id'], $cheminRelatif, $cheminRelatif, $maintenant]);
                    }
                }
            }
        }

        ecrireDansJournal("Nouveau signalement citoyen créé : {$ref} ({$titre})");

        $metriquesPhoto = null;
        if (!empty($_POST['photo_metrics'])) {
            $decMet = json_decode((string) $_POST['photo_metrics'], true);
            if (is_array($decMet)) {
                $metriquesPhoto = $decMet;
            }
        }

        $delaiIa = (int) obtenirParametre($pdo, 'ai_check_interval_seconds', '300');
        if (($delaiIa <= 0 || ($metriquesPhoto !== null && !empty($metriquesPhoto['is_synthetic']))) && obtenirParametre($pdo, 'ai_night_enabled', '1') === '1') {
            $stRepCree = $pdo->prepare("SELECT * FROM incident_reports WHERE id = ?");
            $stRepCree->execute([$nouvId]);
            $repCree = $stRepCree->fetch();
            if ($repCree) {
                analyserSignalementIA($pdo, $repCree, $metriquesPhoto);
            }
        }

        $urlSucces = '/signalements/' . $nouvId . '/envoye';
        if ($veutJson) {
            http_response_code(201);
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['ok' => true, 'redirect' => AMAN_BASE . $urlSucces]);
            exit;
        }
        rediriger($urlSucces);
    }
}

// ============================================================================
// SOUS-VUE 1 : CAMÉRA EN DIRECT (/report/camera)
// ============================================================================
if ($sousVue === 'camera') {
    $titrePage  = 'Prendre une photo';
    $codePage   = 'report-camera';
    $classeBody = 'camera-mode';
    $masquerNav = true;
    require_once AMAN_ROOT . '/includes/header_citoyen.php';
?>
<main id="camera" class="camera" aria-label="Caméra">
    <div class="camera-top">
        <a href="/signaler?step=3" class="cam-btn" data-leave aria-label="Fermer la caméra"><?php echo afficherIcone('x', 18); ?></a>
        <span class="title">Prendre une photo</span>
        <div class="row">
            <button type="button" id="torch" class="cam-btn" disabled aria-label="Lampe torche" aria-pressed="false"><?php echo afficherIcone('flashlight-off', 18); ?></button>
            <button type="button" id="switch-camera" class="cam-btn" disabled aria-label="Changer de caméra"><?php echo afficherIcone('switch-camera', 18); ?></button>
        </div>
    </div>
    <div class="camera-view">
        <video id="camera-video" playsinline muted autoplay hidden aria-label="Aperçu de la caméra"></video>
        <div class="camera-guide" aria-hidden="true"></div>
        <div id="camera-state" class="camera-state" role="status" aria-live="polite"><span class="spinner"></span></div>
        <div id="camera-flash" class="camera-flash" aria-hidden="true"></div>
    </div>
    <div class="camera-bottom">
        <span class="cam-btn" style="visibility:hidden" aria-hidden="true"></span>
        <button type="button" id="shutter" class="shutter" disabled aria-label="Prendre la photo"></button>
        <span id="cam-counter" class="cam-counter">0 / <?php echo (int) $quota['remaining']; ?></span>
    </div>
    <input id="camera-file" type="file" accept="image/jpeg,image/png,image/webp" capture="environment" class="sr-only">
</main>
<script type="application/json" id="camera-quota"><?php echo json_encode($quota); ?></script>
<?php
    require_once AMAN_ROOT . '/includes/footer_citoyen.php';
    exit;
}

// ============================================================================
// SOUS-VUE 2 : APERÇU DE LA PHOTO (/report/preview)
// ============================================================================
if ($sousVue === 'preview') {
    $titrePage  = 'Aperçu de la photo';
    $codePage   = 'report-preview';
    $classeBody = 'camera-mode';
    $masquerNav = true;
    require_once AMAN_ROOT . '/includes/header_citoyen.php';
?>
<main class="preview" aria-label="Aperçu de la photo">
    <div class="camera-top">
        <span class="cam-btn" style="visibility:hidden"></span>
        <span class="title">Aperçu de la photo</span>
        <span class="cam-btn" style="visibility:hidden"></span>
    </div>
    <div class="preview-img">
        <img id="preview-img" alt="Photo capturée" hidden>
        <div id="preview-empty" class="camera-state" hidden>
            <?php echo afficherIcone('image', 36); ?>
            <h2>Aucune photo à afficher</h2>
            <p>La photo a peut-être déjà été utilisée ou supprimée.</p>
            <a href="/report/camera" class="btn btn-success btn-lg">Reprendre une photo</a>
        </div>
    </div>
    <div id="preview-actions" class="preview-actions">
        <button type="button" id="use-photo" class="btn btn-success btn-lg"><?php echo afficherIcone('check', 18); ?> Utiliser cette photo</button>
        <button type="button" id="retake" class="btn btn-secondary btn-lg"><?php echo afficherIcone('rotate-ccw', 18); ?> Reprendre</button>
        <button type="button" id="cancel-photo" class="btn btn-secondary btn-lg"><?php echo afficherIcone('x', 18); ?> Annuler</button>
    </div>
</main>
<?php
    require_once AMAN_ROOT . '/includes/footer_citoyen.php';
    exit;
}

// ============================================================================
// SOUS-VUE 3 : GESTION DES PHOTOS (/report/photos)
// ============================================================================
if ($sousVue === 'photos') {
    $titrePage = 'Photos du signalement';
    $codePage  = 'report-photos';
    require_once AMAN_ROOT . '/includes/header_citoyen.php';
?>
<header class="app-bar">
    <div class="app-bar-inner">
        <a href="/signaler?step=3" class="btn btn-ghost btn-icon" aria-label="Retour"><?php echo afficherIcone('arrow-left', 18); ?></a>
        <h1>Photos du signalement</h1>
    </div>
</header>
<main class="app-main">
    <div class="card mb-3" style="padding:12px">
        <div class="row-between mb-2">
            <span class="small" id="photos-quota-text">…</span>
            <?php if ($quota['premium']) { ?><span class="badge badge-primary"><?php echo afficherIcone('crown', 12); ?> Premium</span><?php } ?>
        </div>
        <div class="quota-bar"><span id="photos-quota-bar" style="width:0"></span></div>
        <p class="meta mt-2">Quota glissant : <?php echo (int) $quota['limit']; ?> photos par <?php echo (int) $quota['window_hours']; ?> h (<?php echo (int) $quota['used']; ?> déjà envoyée(s)).</p>
    </div>
    <div id="photos-empty" class="card mb-3" hidden style="padding:20px;text-align:center;">
        <p class="muted">Importez une photo depuis votre PC ou prenez une photo avec la caméra.</p>
    </div>
    <div id="photos-grid" class="photo-grid" aria-live="polite"></div>
    <input id="photos-pc-input" type="file" accept="image/jpeg,image/png,image/webp" multiple class="sr-only">
    <div class="quick-actions mt-4" style="grid-template-columns:repeat(auto-fit, minmax(180px, 1fr));gap:10px;">
        <label id="add-pc-photo" for="photos-pc-input" class="btn btn-primary btn-lg btn-block" style="cursor:pointer;margin:0;">
            <?php echo afficherIcone('upload', 18); ?> Importer depuis le PC
        </label>
        <a id="add-camera" href="/report/camera" class="btn btn-secondary btn-lg btn-block"><?php echo afficherIcone('camera', 18); ?> Prendre une photo</a>
    </div>
    <a href="/signaler?step=4" class="btn btn-success btn-lg btn-block mt-4">Continuer vers la confirmation <?php echo afficherIcone('arrow-right', 18); ?></a>
</main>
<script type="application/json" id="photos-quota"><?php echo json_encode($quota); ?></script>
<?php
    require_once AMAN_ROOT . '/includes/footer_citoyen.php';
    exit;
}

// ============================================================================
// SOUS-VUE 4 : CONFIRMATION D'ENVOI (/signalements/{id}/envoye)
// ============================================================================
if ($sousVue === 'success') {
    $idEnvoye = (int) ($_GET['id'] ?? 0);
    $stRep = $pdo->prepare("
        SELECT r.*, c.name AS category_name, ci.name AS city_name,
               (SELECT COUNT(*) FROM incident_media m WHERE m.incident_report_id = r.id) AS media_count
        FROM incident_reports r
        JOIN categories c ON c.id = r.category_id
        JOIN cities ci ON ci.id = r.city_id
        WHERE r.id = ?
    ");
    $stRep->execute([$idEnvoye]);
    $repEnvoye = $stRep->fetch();
    if (!$repEnvoye) {
        rediriger('/mes-signalements');
    }

    $titrePage = 'Signalement envoyé';
    $codePage  = 'report-success';
    require_once AMAN_ROOT . '/includes/header_citoyen.php';
?>
<main class="app-main">
    <div class="success-hero">
        <div class="ok"><?php echo afficherIcone('circle-check-big', 32); ?></div>
        <h1 class="page-title">Signalement envoyé</h1>
        <p class="muted">Merci ! Votre signalement <strong><?php echo htmlspecialchars($repEnvoye['reference']); ?></strong> a bien été reçu. Il sera publié après vérification par l'équipe de modération.</p>
    </div>
    <div class="card">
        <dl class="summary-list" style="margin:0">
            <div class="s-row"><dt>Catégorie</dt><dd><?php echo htmlspecialchars($repEnvoye['category_name']); ?></dd></div>
            <div class="s-row"><dt>Titre</dt><dd><?php echo htmlspecialchars($repEnvoye['title']); ?></dd></div>
            <div class="s-row"><dt>Ville</dt><dd><?php echo htmlspecialchars($repEnvoye['city_name']); ?></dd></div>
            <div class="s-row"><dt>Photos</dt><dd><?php echo (int) $repEnvoye['media_count']; ?></dd></div>
            <div class="s-row"><dt>Publication</dt><dd><?php echo $repEnvoye['is_anonymous'] ? 'Anonyme' : 'Standard (identité jamais affichée publiquement)'; ?></dd></div>
            <div class="s-row"><dt>Statut</dt><dd><?php echo afficherBadgeStatut($repEnvoye['status']); ?></dd></div>
        </dl>
    </div>
    <div class="stack mt-4">
        <a href="/mes-signalements/<?php echo (int) $repEnvoye['id']; ?>/suivi" class="btn btn-primary btn-lg btn-block"><?php echo afficherIcone('history', 18); ?> Suivre le signalement</a>
        <a href="/accueil" class="btn btn-secondary btn-lg btn-block">Retour à l'accueil</a>
    </div>
</main>
<?php
    require_once AMAN_ROOT . '/includes/footer_citoyen.php';
    exit;
}

// ============================================================================
// VUE PRINCIPALE : FORMULAIRE MULTI-ÉTAPES (/signaler)
// ============================================================================
$toutesCategories = $pdo->query("SELECT * FROM categories WHERE is_active = 1 ORDER BY sort_order ASC, id ASC")->fetchAll();
$parGroupe = [];
foreach ($toutesCategories as $cat) {
    $parGroupe[$cat['group']][] = $cat;
}

$villes = $pdo->query("SELECT id, name, latitude, longitude, default_zoom FROM cities WHERE is_active = 1 ORDER BY name ASC")->fetchAll();
foreach ($villes as &$vR) {
    $vR['id']           = (int) $vR['id'];
    $vR['latitude']     = (float) $vR['latitude'];
    $vR['longitude']    = (float) $vR['longitude'];
    $vR['default_zoom'] = (int) $vR['default_zoom'];
}
unset($vR);

$etapeInitiale = (int) ($_GET['step'] ?? 1);
$titrePage = 'Signaler un incident';
$codePage  = 'report-create';
require_once AMAN_ROOT . '/includes/header_citoyen.php';
?>
<header class="app-bar">
    <div class="app-bar-inner">
        <a href="/accueil" class="btn btn-ghost btn-icon" aria-label="Retour"><?php echo afficherIcone('arrow-left', 18); ?></a>
        <h1>Signaler un incident</h1>
        <button type="button" id="reset-draft" class="btn btn-ghost btn-icon" aria-label="Effacer le brouillon" data-tip="Effacer le brouillon">
            <?php echo afficherIcone('trash-2', 18); ?>
        </button>
    </div>
</header>

<main class="app-main report-page-main">
    <ol class="stepper" aria-label="Étapes du signalement" style="list-style:none;padding:0;margin:0 0 16px">
        <li class="step"><div class="bar"></div><span>Informations</span></li>
        <li class="step"><div class="bar"></div><span>Localisation</span></li>
        <li class="step"><div class="bar"></div><span>Photos</span></li>
        <li class="step"><div class="bar"></div><span>Confirmation</span></li>
    </ol>

    <form id="report-form" method="POST" action="/signalements" enctype="multipart/form-data" data-initial-step="<?php echo $etapeInitiale; ?>" novalidate>
        <section class="step-panel" aria-labelledby="s1">
            <h2 id="s1" class="section-title step-heading mb-3"><span class="step-num">1</span>Informations sur l'incident</h2>

            <div class="report-auto-date-pill mb-3">
                <span class="auto-date-ico"><?php echo afficherIcone('clock', 17); ?></span>
                <div class="grow" style="min-width:0;">
                    <div class="auto-date-title">Date et heure automatiques</div>
                    <div class="auto-date-val" id="live-report-datetime"><?php echo date('d M Y à H:i'); ?> · En direct</div>
                </div>
                <span class="auto-date-badge">Auto</span>
            </div>

            <fieldset class="field" style="border:0;padding:0;margin:0 0 16px">
                <legend class="label mb-2">Catégorie de l'incident <span class="req">*</span></legend>
                <div class="cat-select">
                    <?php foreach ($parGroupe as $grpCle => $itemsCat) { ?>
                        <div class="cat-group-title"><?php echo htmlspecialchars($GROUPES_CATEGORIES[$grpCle] ?? $grpCle); ?></div>
                        <?php foreach ($itemsCat as $cat) { ?>
                            <div class="cat-option">
                                <input type="radio" name="category_id" id="cat-<?php echo (int) $cat['id']; ?>" value="<?php echo (int) $cat['id']; ?>" data-label="<?php echo htmlspecialchars($cat['name']); ?>">
                                <label for="cat-<?php echo (int) $cat['id']; ?>">
                                    <span class="list-ico ico-<?php echo htmlspecialchars($cat['group']); ?>"><?php echo afficherIcone($cat['icon'], 16); ?></span>
                                    <span class="cat-option-text"><?php echo htmlspecialchars($cat['name']); ?></span>
                                </label>
                            </div>
                        <?php } ?>
                    <?php } ?>
                </div>
                <span class="error-text" data-error-for="category_id" hidden></span>
            </fieldset>

            <div class="field">
                <label class="label" for="r-title">Titre du signalement <span class="req">*</span></label>
                <input id="r-title" name="title" class="input" maxlength="150" placeholder="Ex. Nid-de-poule dangereux sur la chaussée" required>
                <span class="error-text" data-error-for="title" hidden></span>
            </div>

            <div class="field">
                <label class="label" for="r-desc">Description précise <span class="req">*</span></label>
                <textarea id="r-desc" name="description" class="textarea" maxlength="2000" rows="3" placeholder="Décrivez la situation de manière claire et factuelle." required></textarea>
                <span class="hint">Restez factuel. La date et l'heure sont enregistrées automatiquement à l'envoi.</span>
                <span class="error-text" data-error-for="description" hidden></span>
            </div>

            <div class="field">
                <label class="label" for="r-city">Ville <span class="req">*</span></label>
                <select id="r-city" name="city_id" class="select" required>
                    <?php foreach ($villes as $c) { ?>
                        <option value="<?php echo $c['id']; ?>" <?php echo ($c['id'] === (int) $ville['id']) ? 'selected' : ''; ?>>
                            <?php echo htmlspecialchars($c['name']); ?>
                        </option>
                    <?php } ?>
                </select>
                <span class="error-text" data-error-for="city_id" hidden></span>
            </div>

            <div class="form-actions">
                <button type="button" class="btn btn-primary btn-lg btn-block" data-next>
                    <span>Continuer (Localisation GPS)</span>
                    <?php echo afficherIcone('arrow-right', 18); ?>
                </button>
            </div>
        </section>

        <section class="step-panel" aria-labelledby="s2">
            <h2 id="s2" class="section-title step-heading mb-3"><span class="step-num">2</span>Localisation de l'incident (GPS ou Carte PC)</h2>

            <div id="gps-mandatory-card" class="gps-mandatory-card mb-3">
                <div class="gps-mandatory-top">
                    <span class="gps-mandatory-ico" id="gps-status-ico"><?php echo afficherIcone('locate-fixed', 20); ?></span>
                    <div class="grow" style="min-width:0;">
                        <div class="gps-mandatory-title" id="gps-status-title">Sélectionnez l'emplacement de l'incident</div>
                        <div class="gps-mandatory-sub" id="loc-label">Activez votre GPS ou cliquez directement sur la carte ci-dessous depuis votre PC.</div>
                    </div>
                </div>
                <div style="display:grid;grid-template-columns:repeat(auto-fit, minmax(200px, 1fr));gap:8px;margin-top:12px;">
                    <button type="button" id="use-location" class="btn btn-primary btn-lg btn-block">
                        <?php echo afficherIcone('locate-fixed', 18); ?>
                        <span id="use-location-text">Ma position GPS</span>
                    </button>
                    <button type="button" id="use-city-map" class="btn btn-secondary btn-lg btn-block">
                        <?php echo afficherIcone('map-pin', 18); ?>
                        <span>Positionner sur la carte (PC)</span>
                    </button>
                </div>
            </div>

            <span class="error-text mb-2" data-error-for="latitude" hidden></span>

            <div id="pick-map" class="pick-map" style="cursor:crosshair;" role="application" aria-label="Cliquez sur la carte pour placer le marqueur de l'incident"></div>

            <input type="hidden" name="latitude">
            <input type="hidden" name="longitude">

            <div class="field mt-3">
                <label class="label" for="r-address">Repère ou adresse <span class="opt">(facultatif)</span></label>
                <input id="r-address" name="address" class="input" maxlength="255" placeholder="Ex. Avenue Mohammed V, près de la poste">
            </div>

            <p class="meta">Astuce PC : cliquez n'importe où sur la carte ou faites glisser le marqueur vert pour ajuster l'endroit exact.</p>

            <div class="form-actions">
                <button type="button" class="btn btn-secondary btn-lg" data-prev><?php echo afficherIcone('arrow-left', 17); ?> Retour</button>
                <button type="button" class="btn btn-primary btn-lg" id="confirm-pos-btn" data-next>
                    <span>Confirmer la position</span>
                    <?php echo afficherIcone('arrow-right', 17); ?>
                </button>
            </div>
        </section>

        <section class="step-panel" aria-labelledby="s3">
            <h2 id="s3" class="section-title step-heading mb-3"><span class="step-num">3</span>Photos de l'incident (PC ou Caméra)</h2>
            <div class="card mb-3" style="padding:12px">
                <div class="row-between mb-2"><span class="small" id="quota-text">Chargement du quota…</span><?php echo afficherIcone('images', 16, 'muted'); ?></div>
                <div class="quota-bar"><span id="quota-bar" style="width:0"></span></div>
            </div>
            <div class="alert alert-warning mb-3" id="quota-full" hidden><?php echo afficherIcone('circle-pause', 18); ?> Nombre maximal de photos atteint pour ce signalement.</div>
            <div class="alert alert-info mb-3" id="quota-none" hidden><?php echo afficherIcone('info', 18); ?> Votre quota de photos est épuisé. Vous pouvez envoyer le signalement sans photo.</div>

            <input id="pc-photo-input" type="file" accept="image/jpeg,image/png,image/webp" multiple class="sr-only">

            <div class="photo-drop mb-3" id="photo-dropzone" style="cursor:pointer;">
                <?php echo afficherIcone('upload', 26); ?>
                <strong class="small">Cliquez ici ou glissez-déposez une photo depuis votre PC</strong>
                <span class="meta">Formats acceptés : JPG, PNG, WebP · Compression automatique &amp; métadonnées EXIF supprimées</span>
            </div>
            <div class="quick-actions mb-3" style="grid-template-columns:repeat(auto-fit, minmax(190px, 1fr));gap:10px;">
                <label id="open-pc-files" for="pc-photo-input" class="btn btn-primary btn-lg btn-block" data-photo-action style="cursor:pointer;margin:0;">
                    <?php echo afficherIcone('upload', 18); ?> Importer une photo (PC)
                </label>
                <a id="open-camera" href="/report/camera" class="btn btn-secondary btn-lg btn-block" data-photo-action>
                    <?php echo afficherIcone('camera', 18); ?> Prendre une photo (Caméra)
                </a>
            </div>
            <div id="photo-grid" class="photo-grid" aria-live="polite"></div>
            <a href="/report/photos" class="btn btn-secondary btn-block mt-2"><?php echo afficherIcone('images', 18); ?> Gérer les photos ajoutées</a>
            <span class="error-text" data-error-for="photos" hidden></span>
            <div class="form-actions">
                <button type="button" class="btn btn-secondary btn-lg" data-prev><?php echo afficherIcone('arrow-left', 17); ?> Retour</button>
                <button type="button" class="btn btn-primary btn-lg" data-next>Suivant <?php echo afficherIcone('arrow-right', 17); ?></button>
            </div>
        </section>

        <section class="step-panel" aria-labelledby="s4">
            <h2 id="s4" class="section-title step-heading mb-3"><span class="step-num">4</span>Vérifiez votre signalement</h2>
            <div class="card summary-card">
                <dl id="summary" class="summary-list" style="margin:0"></dl>
            </div>
            <div class="card mt-3 row-between" style="padding:14px;">
                <div style="padding-right:10px;">
                    <div class="p-label" style="font-weight:700;font-size:14px;">Publication anonyme</div>
                    <div class="small muted">Votre identité ne sera jamais visible publiquement.</div>
                </div>
                <label class="switch"><input type="checkbox" name="is_anonymous" value="1" <?php echo !empty($utilisateur['anonymous_by_default']) ? 'checked' : ''; ?> aria-label="Publication anonyme"><span></span></label>
            </div>
            <p class="meta mt-3">Votre signalement sera vérifié avant publication. La date et l'heure exactes sont certifiées automatiquement au moment de l'envoi.</p>
            <div class="form-actions form-actions-stack">
                <button type="submit" id="submit-report" class="btn btn-success btn-lg btn-block">
                    <?php echo afficherIcone('check', 18); ?>
                    <span>Envoyer le signalement</span>
                </button>
                <button type="button" class="btn btn-secondary btn-lg btn-block" data-prev>
                    <?php echo afficherIcone('arrow-left', 17); ?>
                    <span>Modifier les étapes précédentes</span>
                </button>
            </div>
        </section>
    </form>
</main>

<script type="application/json" id="map-config"><?php echo json_encode(obtenirConfigCarte()); ?></script>
<script type="application/json" id="report-cities"><?php echo json_encode($villes); ?></script>
<script type="application/json" id="report-quota"><?php echo json_encode($quota); ?></script>
<?php require_once AMAN_ROOT . '/includes/footer_citoyen.php'; ?>
