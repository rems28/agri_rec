<?php
require_once "includes/security.php";

// La déconnexion se fait uniquement par POST avec jeton CSRF
// (un lien ou une image piégée ne peut pas déconnecter l'utilisateur).
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verify();
    logout_user();
    header('Location: login.php');
    exit();
}

header('Location: ' . (is_logged_in() ? 'index.php' : 'login.php'));
exit();
