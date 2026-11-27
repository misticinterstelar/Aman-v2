<?php
/*
 * ============================================================================
 * FICHIER : auth/deconnexion.php
 * RÔLE    : Fermeture complète de la session utilisateur (session_destroy + cookie)
 * ============================================================================
 */
require_once dirname(__DIR__) . '/config/database.php';

$depuisAdmin = str_contains($_SERVER['HTTP_REFERER'] ?? '', '/admin')
    || str_contains($_SERVER['REQUEST_URI'] ?? '', '/admin/');

if (!empty($_SESSION['user_nom'])) {
    ecrireDansJournal('Déconnexion de ' . $_SESSION['user_nom']);
}

$_SESSION = [];
if (ini_get('session.use_cookies')) {
    $params = session_get_cookie_params();
    setcookie(
        session_name(),
        '',
        time() - 42000,
        $params['path'] ?: '/',
        $params['domain'] ?: '',
        (bool) $params['secure'],
        (bool) $params['httponly']
    );
}
session_destroy();

if ($depuisAdmin) {
    rediriger('/admin/connexion');
}
rediriger('/?welcome=1');
