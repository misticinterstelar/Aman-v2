<?php
/*
 * ============================================================================
 * FICHIER : includes/header_citoyen.php
 * RÔLE    : En-tête HTML partagé de l'application citoyenne AMAN Maroc
 * ============================================================================
 */
require_once dirname(__DIR__) . '/config/database.php';

if (!headers_sent()) {
    header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
    header('Pragma: no-cache');
}

$nomSite      = obtenirParametre($pdo, 'site_name', 'AMAN Maroc');
$utilisateur  = obtenirUtilisateurConnecte($pdo);
$titreComplet = !empty($titrePage) ? htmlspecialchars($titrePage) . ' · ' . htmlspecialchars($nomSite) : htmlspecialchars($nomSite);
$attributPage = !empty($codePage) ? htmlspecialchars($codePage) : '';
$classeCorps  = trim('app ' . (!empty($classeBody) ? $classeBody : ''));

$flashType = isset($_SESSION['flash_type']) ? $_SESSION['flash_type'] : null;
$flashMsg  = isset($_SESSION['flash_msg']) ? $_SESSION['flash_msg'] : null;
unset($_SESSION['flash_type'], $_SESSION['flash_msg']);
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="csrf-token" content="<?php echo htmlspecialchars($_SESSION['csrf_token']); ?>">
    <meta name="theme-color" content="#081620">
    <meta name="description" content="AMAN Maroc — plateforme citoyenne de signalement et de sécurité au Maroc.">
    <meta name="apple-mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-status-bar-style" content="black-translucent">
    <meta name="apple-mobile-web-app-title" content="AMAN Maroc">
    <title><?php echo $titreComplet; ?></title>
    <link rel="manifest" href="/manifest.webmanifest?v=6">
    <link rel="icon" href="/icons/aman-192.png?v=6" type="image/png" sizes="192x192">
    <link rel="icon" href="/icons/aman-icon.svg?v=6" type="image/svg+xml">
    <link rel="apple-touch-icon" sizes="180x180" href="/icons/apple-touch-icon.png?v=6">
    <link rel="apple-touch-icon" sizes="192x192" href="/icons/aman-192.png?v=6">
    <link rel="apple-touch-icon" sizes="512x512" href="/icons/aman-512.png?v=6">
    <?php echo chargerAssetsVite('resources/js/app.js'); ?>
</head>
<body class="<?php echo htmlspecialchars($classeCorps); ?>"<?php echo ($attributPage !== '') ? ' data-page="' . $attributPage . '"' : ''; ?>>
    <a href="#contenu" class="sr-only">Aller au contenu</a>

    <?php if (!empty($flashMsg)) { ?>
        <div hidden data-flash="<?php echo htmlspecialchars($flashMsg); ?>" data-flash-type="<?php echo htmlspecialchars($flashType ?: 'success'); ?>"></div>
    <?php } ?>

    <div id="contenu">
