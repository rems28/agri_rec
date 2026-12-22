<?php
session_start();
require_once "includes/functions.php";

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    header('Allow: POST');
    exit('Méthode non autorisée.');
}

// Optionnel mais recommandé : vérifier un jeton CSRF en POST
// if (!hash_equals($_SESSION['csrf_token'] ?? '', $_POST['csrf_token'] ?? '')) {
//     http_response_code(403);
//     exit('Jeton CSRF invalide.');
// }

if (isset($_SESSION['user_id'])) {
    destroyCurrentSession();
}

header('Location: login.php');
exit();