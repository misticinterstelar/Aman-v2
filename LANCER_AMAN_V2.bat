@echo off
chcp 65001 >nul
title AMAN MAROC V2 — Architecture PHP / MySQL / JavaScript Modulaire (Sans Framework)
echo =====================================================================
echo   AMAN MAROC V2 — Architecture PHP / MySQL / JS Modulaire
echo =====================================================================
echo   -> Page Welcome / Connexion : http://localhost:8080/
echo   -> Application Citoyenne    : http://localhost:8080/accueil
echo   -> Administration Complète  : http://localhost:8080/admin
echo =====================================================================
start http://localhost:8080/
"C:\xampp\php\php.exe" -S localhost:8080 -t "%~dp0public" "%~dp0storage\router.php"
pause
