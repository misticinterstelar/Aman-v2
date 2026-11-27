<?php
/*
 * ============================================================================
 * FICHIER : database/seed.php
 * RÔLE    : Création automatique du schéma SQL et insertion des données de démo
 * ============================================================================
 */

function initialiserBaseDeDonnees(PDO $pdo, string $moteur): void
{
    $autoInc = ($moteur === 'mysql')
        ? 'INT AUTO_INCREMENT PRIMARY KEY'
        : 'INTEGER PRIMARY KEY AUTOINCREMENT';

    $pdo->exec("CREATE TABLE IF NOT EXISTS cities (
        id {$autoInc},
        name VARCHAR(100) NOT NULL,
        slug VARCHAR(100) NOT NULL UNIQUE,
        region VARCHAR(120) DEFAULT NULL,
        latitude DOUBLE NOT NULL,
        longitude DOUBLE NOT NULL,
        default_zoom INT DEFAULT 13,
        is_active INT DEFAULT 1
    )");

    $pdo->exec("CREATE TABLE IF NOT EXISTS categories (
        id {$autoInc},
        name VARCHAR(120) NOT NULL,
        slug VARCHAR(120) NOT NULL UNIQUE,
        `group` VARCHAR(40) NOT NULL,
        icon VARCHAR(60) NOT NULL,
        color VARCHAR(20) NOT NULL,
        description VARCHAR(255) DEFAULT NULL,
        is_sensitive INT DEFAULT 0,
        is_active INT DEFAULT 1,
        sort_order INT DEFAULT 0
    )");

    $pdo->exec("CREATE TABLE IF NOT EXISTS users (
        id {$autoInc},
        name VARCHAR(120) NOT NULL,
        email VARCHAR(150) NOT NULL UNIQUE,
        phone VARCHAR(40) DEFAULT NULL,
        password VARCHAR(255) NOT NULL,
        role VARCHAR(30) DEFAULT 'citizen',
        status VARCHAR(30) DEFAULT 'active',
        is_premium INT DEFAULT 0,
        photo_quota_limit INT DEFAULT NULL,
        preferred_city_id INT DEFAULT 1,
        report_updates INT DEFAULT 1,
        local_alerts INT DEFAULT 1,
        weather_alerts INT DEFAULT 1,
        earthquake_alerts INT DEFAULT 1,
        share_location INT DEFAULT 1,
        anonymous_by_default INT DEFAULT 0,
        created_at VARCHAR(30) NOT NULL
    )");

    $pdo->exec("CREATE TABLE IF NOT EXISTS incident_reports (
        id {$autoInc},
        reference VARCHAR(40) NOT NULL,
        user_id INT DEFAULT NULL,
        category_id INT NOT NULL,
        city_id INT NOT NULL,
        title VARCHAR(180) NOT NULL,
        description TEXT NOT NULL,
        occurred_at VARCHAR(30) DEFAULT NULL,
        latitude DOUBLE NOT NULL,
        longitude DOUBLE NOT NULL,
        public_latitude DOUBLE NOT NULL,
        public_longitude DOUBLE NOT NULL,
        address VARCHAR(255) DEFAULT NULL,
        status VARCHAR(30) DEFAULT 'pending',
        is_anonymous INT DEFAULT 0,
        is_demo INT DEFAULT 0,
        confirmations_count INT DEFAULT 1,
        flags_count INT DEFAULT 0,
        ai_score INT DEFAULT NULL,
        ai_decision VARCHAR(30) DEFAULT NULL,
        ai_summary TEXT DEFAULT NULL,
        ai_checked_at VARCHAR(30) DEFAULT NULL,
        verified_at VARCHAR(30) DEFAULT NULL,
        in_progress_at VARCHAR(30) DEFAULT NULL,
        resolved_at VARCHAR(30) DEFAULT NULL,
        rejected_at VARCHAR(30) DEFAULT NULL,
        reviewed_by INT DEFAULT NULL,
        created_at VARCHAR(30) NOT NULL,
        updated_at VARCHAR(30) NOT NULL
    )");

    $pdo->exec("CREATE TABLE IF NOT EXISTS incident_media (
        id {$autoInc},
        incident_report_id INT NOT NULL,
        user_id INT DEFAULT NULL,
        path VARCHAR(255) NOT NULL,
        thumb_path VARCHAR(255) NOT NULL,
        width INT DEFAULT 1200,
        height INT DEFAULT 800,
        moderation_status VARCHAR(30) DEFAULT 'approved',
        created_at VARCHAR(30) NOT NULL
    )");

    $pdo->exec("CREATE TABLE IF NOT EXISTS incident_status_histories (
        id {$autoInc},
        incident_report_id INT NOT NULL,
        from_status VARCHAR(30) DEFAULT NULL,
        to_status VARCHAR(30) NOT NULL,
        comment TEXT DEFAULT NULL,
        is_public_comment INT DEFAULT 1,
        changed_by INT DEFAULT NULL,
        created_at VARCHAR(30) NOT NULL
    )");

    $pdo->exec("CREATE TABLE IF NOT EXISTS incident_confirmations (
        id {$autoInc},
        incident_report_id INT NOT NULL,
        user_id INT DEFAULT NULL,
        latitude DOUBLE NOT NULL,
        longitude DOUBLE NOT NULL,
        distance_meters INT DEFAULT 25,
        created_at VARCHAR(30) NOT NULL
    )");

    $pdo->exec("CREATE TABLE IF NOT EXISTS report_flags (
        id {$autoInc},
        incident_report_id INT NOT NULL,
        user_id INT DEFAULT NULL,
        reason VARCHAR(60) NOT NULL,
        details TEXT DEFAULT NULL,
        status VARCHAR(30) DEFAULT 'open',
        reviewed_by INT DEFAULT NULL,
        reviewed_at VARCHAR(30) DEFAULT NULL,
        created_at VARCHAR(30) NOT NULL
    )");

    $pdo->exec("CREATE TABLE IF NOT EXISTS emergency_contacts (
        id {$autoInc},
        name VARCHAR(140) NOT NULL,
        phone VARCHAR(30) NOT NULL,
        description VARCHAR(255) DEFAULT NULL,
        icon VARCHAR(50) DEFAULT 'phone',
        is_verified INT DEFAULT 1,
        is_active INT DEFAULT 1,
        sort_order INT DEFAULT 0
    )");

    $pdo->exec("CREATE TABLE IF NOT EXISTS broadcast_alerts (
        id {$autoInc},
        title VARCHAR(180) NOT NULL,
        message TEXT NOT NULL,
        severity VARCHAR(30) DEFAULT 'vigilance',
        city_id INT DEFAULT NULL,
        category_id INT DEFAULT NULL,
        status VARCHAR(30) DEFAULT 'published',
        recipients_count INT DEFAULT 32,
        author_id INT DEFAULT 1,
        published_at VARCHAR(30) NOT NULL,
        expires_at VARCHAR(30) DEFAULT NULL
    )");

    $pdo->exec("CREATE TABLE IF NOT EXISTS notifications (
        id {$autoInc},
        user_id INT NOT NULL,
        title VARCHAR(180) NOT NULL,
        message TEXT NOT NULL,
        icon VARCHAR(50) DEFAULT 'bell',
        tone VARCHAR(30) DEFAULT 'info',
        url VARCHAR(255) DEFAULT NULL,
        source VARCHAR(60) DEFAULT 'AMAN Maroc',
        is_important INT DEFAULT 0,
        read_at VARCHAR(30) DEFAULT NULL,
        created_at VARCHAR(30) NOT NULL
    )");

    $pdo->exec("CREATE TABLE IF NOT EXISTS settings (
        `key` VARCHAR(100) PRIMARY KEY,
        `value` TEXT DEFAULT NULL
    )");

    $pdo->exec("CREATE TABLE IF NOT EXISTS activity_logs (
        id {$autoInc},
        user_id INT DEFAULT NULL,
        action VARCHAR(80) NOT NULL,
        description TEXT NOT NULL,
        ip_address VARCHAR(60) DEFAULT '127.0.0.1',
        created_at VARCHAR(30) NOT NULL
    )");

    $nbVilles = (int) $pdo->query("SELECT COUNT(*) FROM cities")->fetchColumn();
    if ($nbVilles > 0) {
        return;
    }

    // 1. Les 22 villes marocaines
    $villes = [
        ['Tanger', 'tanger', 'Tanger-Tétouan-Al Hoceïma', 35.7595, -5.8340],
        ['Tétouan', 'tetouan', 'Tanger-Tétouan-Al Hoceïma', 35.5785, -5.3684],
        ['Al Hoceïma', 'al-hoceima', 'Tanger-Tétouan-Al Hoceïma', 35.2517, -3.9372],
        ['Larache', 'larache', 'Tanger-Tétouan-Al Hoceïma', 35.1932, -6.1557],
        ['Casablanca', 'casablanca', 'Casablanca-Settat', 33.5731, -7.5898],
        ['El Jadida', 'el-jadida', 'Casablanca-Settat', 33.2316, -8.5007],
        ['Rabat', 'rabat', 'Rabat-Salé-Kénitra', 34.0209, -6.8416],
        ['Salé', 'sale', 'Rabat-Salé-Kénitra', 34.0531, -6.7985],
        ['Kénitra', 'kenitra', 'Rabat-Salé-Kénitra', 34.2610, -6.5802],
        ['Fès', 'fes', 'Fès-Meknès', 34.0331, -5.0003],
        ['Meknès', 'meknes', 'Fès-Meknès', 33.8935, -5.5473],
        ['Marrakech', 'marrakech', 'Marrakech-Safi', 31.6295, -7.9811],
        ['Safi', 'safi', 'Marrakech-Safi', 32.2994, -9.2372],
        ['Agadir', 'agadir', 'Souss-Massa', 30.4278, -9.5981],
        ['Oujda', 'oujda', "L'Oriental", 34.6814, -1.9086],
        ['Nador', 'nador', "L'Oriental", 35.1681, -2.9335],
        ['Béni Mellal', 'beni-mellal', 'Béni Mellal-Khénifra', 32.3373, -6.3498],
        ['Errachidia', 'errachidia', 'Drâa-Tafilalet', 31.9314, -4.4243],
        ['Ouarzazate', 'ouarzazate', 'Drâa-Tafilalet', 30.9189, -6.8934],
        ['Guelmim', 'guelmim', 'Guelmim-Oued Noun', 28.9870, -10.0574],
        ['Laâyoune', 'laayoune', 'Laâyoune-Sakia El Hamra', 27.1253, -13.1625],
        ['Dakhla', 'dakhla', 'Dakhla-Oued Ed-Dahab', 23.6848, -15.9580],
    ];
    $stVille = $pdo->prepare("INSERT INTO cities (name, slug, region, latitude, longitude, default_zoom, is_active) VALUES (?, ?, ?, ?, ?, 13, 1)");
    foreach ($villes as $v) {
        $stVille->execute($v);
    }

    // 2. Les 16 catégories d'incidents
    $categories = [
        ['Agression ou vol', 'agression-ou-vol', 'securite', 'shield-alert', '#E22B32', 1, 'Atteinte aux biens ou aux personnes'],
        ['Comportement suspect', 'comportement-suspect', 'securite', 'users', '#E22B32', 1, 'Activité inhabituelle pouvant présenter un risque'],
        ['Incendie', 'incendie', 'securite', 'flame', '#E22B32', 0, 'Feu, fumée importante'],
        ['Zone dangereuse', 'zone-dangereuse', 'securite', 'octagon-alert', '#E22B32', 0, 'Chantier non signalé, câble, trou ouvert'],
        ['Route endommagée', 'route-endommagee', 'infrastructure', 'construction', '#F6AE0A', 0, 'Nid-de-poule, chaussée dégradée'],
        ["Fuite d'eau", 'fuite-deau', 'infrastructure', 'droplets', '#F6AE0A', 0, 'Canalisation, bouche, débordement'],
        ["Panne d'électricité", 'panne-delectricite', 'infrastructure', 'zap', '#F6AE0A', 0, 'Coupure, poteau ou câble endommagé'],
        ['Éclairage public défaillant', 'eclairage-public-defaillant', 'infrastructure', 'lightbulb-off', '#F6AE0A', 0, 'Lampadaire éteint ou dangereux'],
        ['Dépôt de déchets', 'depot-de-dechets', 'infrastructure', 'trash-2', '#F6AE0A', 0, 'Décharge sauvage, bacs débordants'],
        ['Accident de la circulation', 'accident-de-la-circulation', 'trafic', 'car-front', '#2DB0F5', 0, 'Collision, véhicule accidenté'],
        ['Route bloquée', 'route-bloquee', 'trafic', 'traffic-cone', '#2DB0F5', 0, 'Obstacle, fermeture, déviation'],
        ['Feu de signalisation en panne', 'feu-de-signalisation-en-panne', 'trafic', 'octagon-alert', '#2DB0F5', 0, 'Signalisation défaillante'],
        ['Inondation', 'inondation', 'meteo', 'waves', '#04B474', 0, 'Rue ou quartier inondé'],
        ['Fortes pluies', 'fortes-pluies', 'meteo', 'cloud-rain', '#04B474', 0, 'Précipitations intenses, ruissellement'],
        ['Vent violent', 'vent-violent', 'meteo', 'wind', '#04B474', 0, 'Arbres ou objets tombés'],
        ['Séisme ressenti', 'seisme-ressenti', 'meteo', 'activity', '#04B474', 0, 'Secousse ressentie localement'],
    ];
    $stCat = $pdo->prepare("INSERT INTO categories (name, slug, `group`, icon, color, is_sensitive, description, is_active, sort_order) VALUES (?, ?, ?, ?, ?, ?, ?, 1, ?)");
    for ($i = 0; $i < count($categories); $i++) {
        $c = $categories[$i];
        $stCat->execute([$c[0], $c[1], $c[2], $c[3], $c[4], $c[5], $c[6], $i]);
    }

    // 3. Paramètres par défaut
    $parametresDefaut = [
        'site_name'                     => 'AMAN Maroc',
        'site_tagline'                  => 'La sécurité de nos villes, entre les mains des citoyens',
        'photo_quota_free'              => '5',
        'photo_quota_premium'           => '20',
        'photo_quota_window_hours'      => '48',
        'photo_max_size_kb'             => '5120',
        'map_provider'                  => 'osm',
        'weather_cache_minutes'         => '20',
        'earthquake_min_magnitude'      => '2.5',
        'earthquake_days'               => '30',
        'moderation_sensitive_rounding' => '3',
        'moderation_auto_hide_flags'    => '5',
        'premium_label'                 => 'Compte citoyen vérifié',
        'ai_night_enabled'              => '1',
        'ai_check_interval_seconds'     => '300',
        'coverage_all_morocco'          => '1',
    ];
    $stSet = $pdo->prepare("INSERT INTO settings (`key`, `value`) VALUES (?, ?)");
    foreach ($parametresDefaut as $cle => $val) {
        $stSet->execute([$cle, $val]);
    }

    // 4. Comptes utilisateurs (32 comptes)
    $hashDefaut = password_hash('Aman2026!', PASSWORD_DEFAULT);
    $maintenant = date('Y-m-d H:i:s');
    $stUser = $pdo->prepare("INSERT INTO users (name, email, phone, password, role, status, is_premium, preferred_city_id, created_at) VALUES (?, ?, ?, ?, ?, 'active', ?, ?, ?)");

    $comptesPrincipaux = [
        ['Admin AMAN', 'admin@aman.ma', '06 61 00 11 22', $hashDefaut, 'admin', 1, 1],
        ['Salma Benali', 'moderateur@aman.ma', '06 62 11 22 33', $hashDefaut, 'moderator', 1, 1],
        ['Imad El Amrani', 'citoyen@aman.ma', '06 63 44 55 66', $hashDefaut, 'citizen', 1, 1],
        ['Yassine Idrissi', 'yassine@aman.ma', '06 64 77 88 99', $hashDefaut, 'citizen', 0, 5],
    ];
    foreach ($comptesPrincipaux as $cp) {
        $stUser->execute([$cp[0], $cp[1], $cp[2], $cp[3], $cp[4], $cp[5], $cp[6], $maintenant]);
    }

    $prenomsCitoyens = [
        'Karim Tazi', 'Nadia Berrada', 'Othmane Alaoui', 'Fatima Zahra Bennani', 'Mehdi Chraibi',
        'Khadija El Fassi', 'Hamza Ouazzani', 'Sara Kettani', 'Amine Tahiri', 'Zineb Lahlou',
        'Rachid Mansouri', 'Meryem Bennis', 'Anass Bakkali', 'Hajar Filali', 'Soufiane Daoudi',
        'Imane Ziani', 'Youssef Saidi', 'Amal Benjelloun', 'Omar Cherkaoui', 'Sanaa Hajji',
        'Bilal Rifai', 'Samira Amrani', 'Tarik Naciri', 'Noura Sefrioui', 'Adil Bouzidi',
        'Loubna Skalli', 'Zakaria Mernissi', 'Kenza Belhaj'
    ];
    for ($u = 0; $u < count($prenomsCitoyens); $u++) {
        $stUser->execute([
            $prenomsCitoyens[$u],
            'citoyen' . ($u + 5) . '@aman.ma',
            '06 6' . ($u % 9) . ' ' . str_pad((string)(10 + $u), 2, '0', STR_PAD_LEFT) . ' 42 18',
            $hashDefaut,
            'citizen',
            ($u % 5 === 0) ? 1 : 0,
            ($u % 10) + 1,
            date('Y-m-d H:i:s', strtotime('-' . (5 + $u * 2) . ' days')),
        ]);
    }

    // 5. Contacts d'urgence SOS
    $contactsSos = [
        ['Police Secours (Sûreté Nationale)', '19', 'Urgences sécuritaires en zone urbaine · 24h/24', 'shield'],
        ['Protection Civile & Pompiers', '15', "Incendies, accidents et secours d'urgence · 24h/24", 'flame'],
        ['Secours & Ambulance (Mobile)', '150', "Numéro d'urgence mobile Protection Civile & Ambulance · 24h/24", 'ambulance'],
        ['Gendarmerie Royale', '177', 'Urgences hors périmètre urbain et routes nationales · 24h/24', 'shield-alert'],
        ['SAMU — Urgences Médicales', '141', 'Assistance et régulation médicale urgente · 24h/24', 'siren'],
        ['Autoroutes du Maroc (ADM SOS)', '5050', 'Assistance et dépannage sur le réseau autoroutier · 24h/24', 'life-buoy'],
    ];
    $stSos = $pdo->prepare("INSERT INTO emergency_contacts (name, phone, description, icon, is_verified, is_active, sort_order) VALUES (?, ?, ?, ?, 1, 1, ?)");
    for ($i = 0; $i < count($contactsSos); $i++) {
        $c = $contactsSos[$i];
        $stSos->execute([$c[0], $c[1], $c[2], $c[3], $i]);
    }

    // 6. Les 62 signalements de démonstration réalistes
    $photosDemo = [
        ['assets/home/full-pothole.jpg', 'assets/home/thumb-pothole.jpg'],
        ['assets/home/full-lighting.jpg', 'assets/home/thumb-lighting.jpg'],
        ['assets/home/full-pothole.jpg', 'assets/home/thumb-street.jpg'],
        ['assets/home/full-pothole.jpg', 'assets/home/thumb-road.jpg'],
    ];

    $modelesIncidents = [
        [5, 'Nid-de-poule dangereux sur la chaussée', 'Nid-de-poule profond sur la voie principale, risque pour les deux-roues.'],
        [8, 'Lampadaires publics éteints', "Plusieurs lampadaires en panne sur l'avenue, visibilité réduite la nuit."],
        [6, "Fuite d'eau importante sur le trottoir", "Écoulement continu d'eau potable près du carrefour."],
        [10, 'Collision légère — circulation ralentie', 'Deux véhicules immobilisés sur la voie de droite.'],
        [4, 'Regard ouvert non sécurisé', "Plaque d'égout déplacée présentant un danger pour les piétons."],
        [13, 'Accumulation des eaux pluviales', 'Chaussée partiellement inondée après les averses.'],
        [11, 'Voie partiellement bloquée par travaux', 'Rétrécissement de chaussée sans signalisation lumineuse.'],
        [3, 'Fumée signalée sur terrain vague', 'Départ de feu de broussailles à proximité des habitations.'],
        [9, 'Dépôt sauvage de déchets', 'Bacs saturés et encombrants sur la voie publique.'],
        [12, 'Feu tricolore hors service', 'Feu de signalisation éteint à une intersection fréquentée.'],
        [14, 'Ruissellement intense sur la pente', 'Fortes précipitations ralentissant le trafic urbain.'],
        [2, 'Signalement de sécurité nocturne', 'Zone faiblement éclairée signalée par les riverains.'],
    ];

    $villesCibles = [
        [1, 'Tanger', 35.7595, -5.8340, ['Malabata', 'Centre-ville', 'Béni Makada', 'Avenue Mohammed V', 'Marshan', 'Iberia']],
        [5, 'Casablanca', 33.5731, -7.5898, ['Maârif', 'Bourgogne', 'Sidi Maârouf', 'Hay Mohammadi']],
        [7, 'Rabat', 34.0209, -6.8416, ['Agdal', 'Hassan', 'Hay Riad']],
        [12, 'Marrakech', 31.6295, -7.9811, ['Guéliz', 'Hivernage', 'Daoudiate']],
        [10, 'Fès', 34.0331, -5.0003, ['Saïss', 'Narjiss', 'Fès Jdid']],
        [14, 'Agadir', 30.4278, -9.5981, ['Talborjt', 'Founty']],
        [15, 'Oujda', 34.6814, -1.9086, ['Centre-ville', 'Lazaret']],
        [2, 'Tétouan', 35.5785, -5.3684, ['Mhannech', 'Avenue des FAR']],
    ];

    $stRep = $pdo->prepare("INSERT INTO incident_reports (
        reference, user_id, category_id, city_id, title, description, occurred_at,
        latitude, longitude, public_latitude, public_longitude, address, status,
        is_anonymous, is_demo, confirmations_count, flags_count, ai_score, ai_decision, ai_summary,
        verified_at, resolved_at, rejected_at, reviewed_by, created_at, updated_at
    ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 0, ?, ?, ?, ?, ?, ?, ?, ?, 1, ?, ?)");
    $stMed  = $pdo->prepare("INSERT INTO incident_media (incident_report_id, user_id, path, thumb_path, moderation_status, created_at) VALUES (?, ?, ?, ?, ?, ?)");
    $stHist = $pdo->prepare("INSERT INTO incident_status_histories (incident_report_id, from_status, to_status, comment, is_public_comment, changed_by, created_at) VALUES (?, ?, ?, ?, 1, 1, ?)");
    $stConf = $pdo->prepare("INSERT INTO incident_confirmations (incident_report_id, user_id, latitude, longitude, distance_meters, created_at) VALUES (?, ?, ?, ?, ?, ?)");

    mt_srand(2026);
    for ($idx = 1; $idx <= 58; $idx++) {
        if ($idx <= 20) { $vc = $villesCibles[0]; }
        elseif ($idx <= 30) { $vc = $villesCibles[1]; }
        elseif ($idx <= 38) { $vc = $villesCibles[2]; }
        elseif ($idx <= 45) { $vc = $villesCibles[3]; }
        elseif ($idx <= 50) { $vc = $villesCibles[4]; }
        elseif ($idx <= 54) { $vc = $villesCibles[5]; }
        elseif ($idx <= 56) { $vc = $villesCibles[6]; }
        else { $vc = $villesCibles[7]; }

        $mod = $modelesIncidents[$idx % count($modelesIncidents)];
        $quartier = $vc[4][$idx % count($vc[4])];
        $lat = round($vc[2] + (mt_rand(-220, 220) / 10000), 5);
        $lng = round($vc[3] + (mt_rand(-250, 250) / 10000), 5);

        if ($idx <= 36) { $statut = 'verified'; }
        elseif ($idx <= 49) { $statut = 'resolved'; }
        elseif ($idx <= 54) { $statut = 'in_progress'; }
        else { $statut = 'rejected'; }

        if ($idx <= 12) { $joursAvant = mt_rand(150, 175); }
        elseif ($idx <= 17) { $joursAvant = mt_rand(120, 149); }
        elseif ($idx <= 21) { $joursAvant = mt_rand(90, 119); }
        elseif ($idx <= 27) { $joursAvant = mt_rand(60, 89); }
        elseif ($idx <= 34) { $joursAvant = mt_rand(30, 59); }
        else { $joursAvant = mt_rand(2, 28); }

        $dateCreation = date('Y-m-d H:i:s', strtotime("-{$joursAvant} days -" . mt_rand(1, 12) . " hours"));
        $ref = sprintf('AM-26-%05d', $idx);
        $auteurId = ($idx % 6 === 0) ? 3 : (($idx % 4) + 3);
        $nbConfirm = ($idx % 5 === 0) ? 4 : (($idx % 3 === 0) ? 2 : 1);
        $scoreIa = ($statut === 'rejected') ? 24 : mt_rand(81, 96);
        $decIa = ($statut === 'rejected') ? 'rejected' : 'verified';
        $resIa = ($statut === 'rejected')
            ? 'Image ou description non probante détectée par la vérification automatique.'
            : 'Cohérence visuelle et géographique confirmée par le moteur de vérification.';

        $verAt = ($statut !== 'rejected') ? $dateCreation : null;
        $resAt = ($statut === 'resolved') ? date('Y-m-d H:i:s', strtotime($dateCreation . ' +2 days')) : null;
        $rejAt = ($statut === 'rejected') ? $dateCreation : null;

        $stRep->execute([
            $ref, $auteurId, $mod[0], $vc[0], $mod[1], $mod[2], $dateCreation,
            $lat, $lng, $lat, $lng, $quartier . ', ' . $vc[1], $statut,
            ($idx % 5 === 0) ? 1 : 0, $nbConfirm, 0, $scoreIa, $decIa, $resIa,
            $verAt, $resAt, $rejAt, $dateCreation, $dateCreation
        ]);
        $repId = (int) $pdo->lastInsertId();

        $ph = $photosDemo[$idx % count($photosDemo)];
        $stMed->execute([$repId, $auteurId, $ph[0], $ph[1], ($statut === 'rejected') ? 'rejected' : 'approved', $dateCreation]);
        $stHist->execute([$repId, 'pending', $statut, ($statut === 'rejected') ? 'Informations insuffisantes.' : 'Signalement vérifié et publié.', $dateCreation]);

        for ($cf = 0; $cf < $nbConfirm; $cf++) {
            $stConf->execute([$repId, 3 + (($idx + $cf) % 10), $lat, $lng, 18 + ($cf * 35), $dateCreation]);
        }
    }

    $derniersQuatre = [
        [3, 5, 1, 'Arg arg arg', 'Signalement test soumis depuis Tanger.', 35.7612, -5.8315, 'Centre-ville, Tanger', 'rejected', 'assets/home/thumb-road.jpg', '-26 hours', 19, 'Description non exploitable (texte de test).'],
        [3, 8, 1, 'Ggxhhd', 'Test rapide de capture caméra.', 35.7568, -5.8290, 'Malabata, Tanger', 'rejected', 'assets/home/thumb-lighting.jpg', '-25 hours', 22, 'Intitulé non conforme aux critères de publication.'],
        [3, 5, 1, 'Hofra', 'Nid-de-poule profond constaté sur la chaussée à Tanger.', 35.7634, -5.8362, 'Avenue Mohammed V, Tanger', 'verified', 'assets/home/thumb-pothole.jpg', '-22 hours', 92, 'Nid-de-poule clairement visible sur la chaussée, géolocalisation cohérente.'],
        [3, 9, 1, 'Test test test', 'Vérification du cycle automatique.', 35.7580, -5.8401, 'Béni Makada, Tanger', 'rejected', 'assets/home/thumb-street.jpg', '-1 hour', 18, 'Signalement de démonstration / test détecté automatiquement.'],
    ];
    foreach ($derniersQuatre as $dq) {
        $dt = date('Y-m-d H:i:s', strtotime($dq[10]));
        $stRep->execute([
            'TMP', $dq[0], $dq[1], $dq[2], $dq[3], $dq[4], $dt,
            $dq[5], $dq[6], $dq[5], $dq[6], $dq[7], $dq[8],
            0, 1, 0, $dq[11], $dq[8], $dq[12],
            ($dq[8] === 'verified') ? $dt : null, null, ($dq[8] === 'rejected') ? $dt : null,
            $dt, $dt
        ]);
        $newId = (int) $pdo->lastInsertId();
        $pdo->prepare("UPDATE incident_reports SET reference = ? WHERE id = ?")->execute([sprintf('AM-26-%05d', $newId), $newId]);
        $stMed->execute([$newId, $dq[0], 'assets/home/full-pothole.jpg', $dq[9], ($dq[8] === 'verified') ? 'approved' : 'rejected', $dt]);
        $stHist->execute([$newId, 'pending', $dq[8], $dq[12], $dt]);
        $stConf->execute([$newId, 3, $dq[5], $dq[6], 15, $dt]);
    }

    // 7. Réclamations citoyennes, Alertes et Notifications
    $stFlag = $pdo->prepare("INSERT INTO report_flags (incident_report_id, user_id, reason, details, status, created_at) VALUES (?, ?, ?, ?, 'open', ?)");
    $stFlag->execute([61, 4, 'resolu', 'Les travaux de rebouchage ont débuté ce matin sur place.', date('Y-m-d H:i:s', strtotime('-3 hours'))]);
    $stFlag->execute([35, 5, 'doublon', 'Signalement similaire déjà publié sur le même boulevard.', date('Y-m-d H:i:s', strtotime('-9 hours'))]);
    $stFlag->execute([36, 6, 'inexact', 'Adresse légèrement décalée de 100 mètres vers le rond-point.', date('Y-m-d H:i:s', strtotime('-1 day'))]);
    $pdo->exec("UPDATE incident_reports SET flags_count = 1 WHERE id IN (35, 36, 61)");

    $pdo->prepare("INSERT INTO broadcast_alerts (title, message, severity, city_id, category_id, status, recipients_count, author_id, published_at) VALUES (?, ?, ?, ?, ?, 'published', 32, 1, ?)")
        ->execute(['Vigilance météo — Fortes averses sur le Nord', 'Des averses localement soutenues sont attendues sur Tanger-Tétouan.', 'vigilance', 1, 14, date('Y-m-d H:i:s', strtotime('-6 hours'))]);

    $stNotif = $pdo->prepare("INSERT INTO notifications (user_id, title, message, icon, tone, url, source, is_important, created_at) VALUES (?, ?, ?, ?, ?, ?, 'Modération AMAN', ?, ?)");
    $stNotif->execute([3, 'Votre signalement #61 (Hofra) a été vérifié', 'Il est désormais visible sur la carte publique de Tanger.', 'check-circle-2', 'success', '/mes-signalements/61/suivi', 0, date('Y-m-d H:i:s', strtotime('-20 hours'))]);
    $stNotif->execute([3, 'Vigilance météo — Tanger', 'Prudence recommandée lors de vos déplacements.', 'cloud-rain', 'warning', '/meteo', 1, date('Y-m-d H:i:s', strtotime('-5 hours'))]);

    ecrireDansJournal('Initialisation complète de la plateforme AMAN Maroc V2');
}
