<?php
/*
 * ============================================================================
 * FICHIER : config/database.php
 * RÔLE    : Configuration générale, Sessions PHP et Connexion PDO (MySQL/SQLite)
 * ============================================================================
 */

if (!defined('AMAN_ROOT')) {
    define('AMAN_ROOT', dirname(__DIR__));
}

// Préfixe d'URL automatique (ex: '/aman-v2' sous XAMPP htdocs, ou '' à la racine)
if (!defined('AMAN_BASE')) {
    $baseDetectee = '';
    if (PHP_SAPI !== 'cli-server' && !empty($_SERVER['DOCUMENT_ROOT'])) {
        $racineProjet = str_replace('\\', '/', realpath(AMAN_ROOT) ?: AMAN_ROOT);
        $racineDoc    = rtrim(str_replace('\\', '/', realpath($_SERVER['DOCUMENT_ROOT']) ?: $_SERVER['DOCUMENT_ROOT']), '/');
        if ($racineDoc !== '' && stripos($racineProjet, $racineDoc) === 0) {
            $sousDossier = substr($racineProjet, strlen($racineDoc));
            if ($sousDossier !== '' && $sousDossier !== '/') {
                $baseDetectee = '/' . trim($sousDossier, '/');
            }
        }
    }
    define('AMAN_BASE', $baseDetectee);
}

// 1. Fuseau horaire officiel du Maroc (Cours PHP : Manipuler les dates)
date_default_timezone_set('Africa/Casablanca');

// 2. Dossier local pour stocker proprement les sessions PHP
$dossierSessions = AMAN_ROOT . '/storage/sessions';
if (!is_dir($dossierSessions)) {
    @mkdir($dossierSessions, 0777, true);
}
if (session_status() === PHP_SESSION_NONE && !headers_sent()) {
    if (is_dir($dossierSessions)) {
        session_save_path($dossierSessions);
    }
    session_start();
}

// 3. Jeton CSRF stocké dans $_SESSION
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(24));
}

// 4. Tableaux associatifs globaux de référence (Cours PHP : Tableaux associatifs)
$GROUPES_CATEGORIES = [
    'securite'       => 'Sécurité',
    'infrastructure' => 'Infrastructure',
    'trafic'         => 'Trafic',
    'meteo'          => 'Météo',
];

$LIBELLES_STATUTS = [
    'pending'     => 'En attente',
    'verified'    => 'Vérifié',
    'in_progress' => 'En cours',
    'resolved'    => 'Résolu',
    'rejected'    => 'Rejeté',
    'hidden'      => 'Masqué',
    'duplicate'   => 'Doublon',
];

$MOTIFS_SIGNALEMENT_PROBLEME = [
    'inexact'              => 'Informations inexactes ou obsolètes',
    'doublon'              => 'Incident déjà signalé (doublon)',
    'resolu'               => 'Incident déjà résolu sur le terrain',
    'inapproprie'          => 'Contenu inapproprié ou abusif',
    'donnees_personnelles' => 'Présence de données personnelles visibles',
];

// 5. Connexion PDO à MySQL (XAMPP) avec bascule automatique sur SQLite local
$hoteMysql = '127.0.0.1';
$portMysql = '3306';
$nomBase   = 'aman_v2_db';
$userMysql = 'root';
$passMysql = '';
$moteurDb  = 'mysql';

try {
    $pdoInit = new PDO(
        "mysql:host={$hoteMysql};port={$portMysql};charset=utf8mb4",
        $userMysql,
        $passMysql,
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_TIMEOUT => 2]
    );
    $pdoInit->exec("CREATE DATABASE IF NOT EXISTS `{$nomBase}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");

    $pdo = new PDO(
        "mysql:host={$hoteMysql};port={$portMysql};dbname={$nomBase};charset=utf8mb4",
        $userMysql,
        $passMysql,
        [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        ]
    );
} catch (Throwable $erreurMysql) {
    $moteurDb = 'sqlite';
    $fichierSqlite = AMAN_ROOT . '/storage/aman_v2_db.sqlite';
    $pdo = new PDO('sqlite:' . $fichierSqlite, null, null, [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    ]);
    $pdo->exec('PRAGMA foreign_keys = ON');
}

// 6. Chargement des fonctions utilitaires et initialisation des tables si besoin
require_once AMAN_ROOT . '/config/fonctions.php';
if (AMAN_BASE !== '' && !headers_sent()) {
    ob_start('adapterUrlsSousDossier');
}
require_once AMAN_ROOT . '/database/seed.php';
initialiserBaseDeDonnees($pdo, $moteurDb);
