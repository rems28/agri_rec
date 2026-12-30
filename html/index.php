<?php
session_start();
require_once "includes/db.php";

// Vérifier si le fichier de base de données existe
if (!file_exists(DB_PATH)) {
    header("Location: install.php");
    exit();
}

// Vérifier si l'utilisateur est authentifié
if (!isset($_SESSION["user_id"])) {
    header("Location: login.php");
    exit();
}

$db = getDB();

// Récupération des informations de l'utilisateur connecté
$user_stmt = $db->prepare("SELECT id, username, user_type, totp_secret FROM users WHERE id = :user_id");
if (!$user_stmt) {
    error_log('AgriRec SQLite prepare error (' . basename(__FILE__) . ':' . __LINE__ . ': ' . $db->lastErrorMsg());
    http_response_code(500);
    exit('Une erreur interne est survenue. Veuillez réessayer plus tard.');
}

$user_stmt->bindValue(':user_id', $_SESSION['user_id'], SQLITE3_INTEGER);
$user_result = $user_stmt->execute();
if (!$user_result) {
    error_log('AgriRec SQLite result error (' . basename(__FILE__) . ':' . __LINE__ . ': ' . $db->lastErrorMsg());
    http_response_code(500);
    exit('Une erreur interne est survenue. Veuillez réessayer plus tard.');
}
$user_info = $user_result->fetchArray(SQLITE3_ASSOC) ?: [] ;

if (!is_array($user_info) || empty($user_info)) {
    destroyCurrentSession();
    header("Location: login.php");
    exit();
}

// Si l'utilisateur est authentifié et la base de données existe, afficher le contenu principal

if ($user_info["user_type"] === 'admin' || $user_info["user_type"] === 'utilisateur'){
?>

<!DOCTYPE html>
<html lang="fr">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Tableau de bord - AgriRec</title>
    <link rel="stylesheet" href="includes/style.css">
</head>

<body class="cute-background">
    <header>
        <div class="logo-area">
            <a href="index.php" style="display: flex; align-items: center; gap: 0.5rem; color: inherit;">
                <img src="assets/logo.png" alt="AgriRec Logo">
                <h2 style="margin:0; font-size: 1.25rem;">AgriRec</h2>
            </a>
        </div>
        <nav>
            <ul>
                <?php if ($user_info["user_type"] === 'admin' ){ ?><li><a href="users.php">Gestion des utilisateurs</a></li><?php if (empty($user_info["totp_secret"])) {?><li><a href="enable_totp.php">2FA avec KeepassXC</a></li> <?php }; };?>
                <?php if ($user_info["user_type"] === 'utilisateur' ){ if (empty($user_info["totp_secret"])) {?><li><a href="enable_totp.php">2FA avec KeepassXC</a></li> <?php }; }; ?>
            </ul>
        </nav>
        <form id="logout" action="logout.php" method="post">
            <button class="danger">Déconnexion</button>
        </form>
    </header>

    <div class="container">

        <div class="dashboard-grid">
            <a autofocus href="parcelles.php" class="nav-card">
                <h3>Gestion des parcelles PAC</h3>
                <p>Créez et listez vos parcelles</p>
                <div style="margin-top: 1rem; font-weight: 600;">Accéder &rarr;</div>
            </a>

            <a href="intervenants.php" class="nav-card">
                <h3>Gestion des intervenants externes</h3>
                <p>Créez et listez les intervenants externes</p>
                <div style="margin-top: 1rem; font-weight: 600;">Accéder &rarr;</div>
            </a>

            <a href="engrais.php" class="nav-card">
                <h3>Catalogue d'engrais</h3>
                <p>Créez et listez les engrais de votre ferme</p>
                <div style="margin-top: 1rem; font-weight: 600;">Accéder &rarr;</div>
            </a>

            <a href="phytosanitaires.php" class="nav-card">
                <h3>Catalogue phytosanitaire</h3>
                <p>Créez et listez les phytos de votre ferme</p>
                <div style="margin-top: 1rem; font-weight: 600;">Accéder &rarr;</div>
            </a>
        </div>
        <div class="dashboard-grid">
            <a href="interventions_engrais.php" class="nav-card">
                <h3>Intervention d'engrais</h3>
                <p>Saisir les apports sur vos parcelles</p>
                <div style="margin-top: 1rem; font-weight: 600;">Accéder &rarr;</div>
            </a>

            <a href="interventions_phyto.php" class="nav-card">
                <h3>Intervention phyto</h3>
                <p>Saisir les traitements phytosanitaires</p>
                <div style="margin-top: 1rem; font-weight: 600;">Accéder &rarr;</div>
            </a>

            <a href="interventions_traitement_semences.php" class="nav-card">
                <h3>Intervention de traitement de semences fermières</h3>
                <p>Saisir les traitements sur semences fermières</p>
                <div style="margin-top: 1rem; font-weight: 600;">Accéder &rarr;</div>
            </a>
            <a href="interventions_semences_traitees.php" class="nav-card">
                <h3>Intervention de semis de semences traitées</h3>
                <p>Saisir les semis de semences traitées</p>
                <div style="margin-top: 1rem; font-weight: 600;">Accéder &rarr;</div>
            </a>
        </div>
        <div class="dashboard-grid">
            <a href="rapport-engrais.php" class="nav-card">
                <h3>Registre engrais</h3>
                <p>Historique et bilans des fertilisations</p>
                <div style="margin-top: 1rem; font-weight: 600;">Accéder &rarr;</div>
            </a>

            <a href="rapport-phyto.php" class="nav-card">
                <h3>Registre phyto</h3>
                <p>Historique et bilans phytosanitaires</p>
                <div style="margin-top: 1rem; font-weight: 600;">Accéder &rarr;</div>
            </a>
            <a href="stock-phyto.php" class="nav-card">
                <h3>Produits phytosanitaires utilisés</h3>
                <p>Total par produits et par année</p>
                <div style="margin-top: 1rem; font-weight: 600;">Accéder &rarr;</div>
            </a>
            <a href="rapport-traitement_semences.php" class="nav-card">
                <h3>Bilan des traitements de semences fermières</h3>
                <p>Par culture, par parcelle et par année</p>
                <div style="margin-top: 1rem; font-weight: 600;">Accéder &rarr;</div>
            </a>
            <a href="rapport-semences_traitees.php" class="nav-card">
                <h3>Bilan des semis de semences traitées</h3>
                <p>Par culture, par parcelle et par année</p>
                <div style="margin-top: 1rem; font-weight: 600;">Accéder &rarr;</div>
            </a>
        </div>
    </div>
</body>

</html>
<?php } else {?>

<!DOCTYPE html>
<html lang="fr">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Tableau de bord - AgriRec</title>
    <link rel="stylesheet" href="includes/style.css">
</head>

<body class="cute-background">
    <header>
        <div class="logo-area">
            <a href="index.php" style="display: flex; align-items: center; gap: 0.5rem; color: inherit;">
                <img src="assets/logo.png" alt="AgriRec Logo">
                <h2 style="margin:0; font-size: 1.25rem;">AgriRec</h2>
            </a>
        </div>
        <form id="logout" action="logout.php" method="post">
            <button class="danger">Déconnexion</button>
        </form>
    </header>

    <div class="container">
        <div class="dashboard-grid">
            <a href="rapport-engrais.php" class="nav-card">
                <h3>Registre engrais</h3>
                <p>Historique et bilans des fertilisations</p>
                <div style="margin-top: 1rem; font-weight: 600;">Accéder &rarr;</div>
            </a>

            <a href="rapport-phyto.php" class="nav-card">
                <h3>Registre phyto</h3>
                <p>Historique et bilans phytosanitaires</p>
                <div style="margin-top: 1rem; font-weight: 600;">Accéder &rarr;</div>
            </a>
            <a href="stock-phyto.php" class="nav-card">
                <h3>Produits phytosanitaires utilisés</h3>
                <p>Total par produits et par année</p>
                <div style="margin-top: 1rem; font-weight: 600;">Accéder &rarr;</div>
            </a>
            <a href="rapport-traitement_semences.php" class="nav-card">
                <h3>Bilan des traitements de semences fermières</h3>
                <p>Par culture, par parcelle et par année</p>
                <div style="margin-top: 1rem; font-weight: 600;">Accéder &rarr;</div>
            </a>
            <a href="rapport-semences_traitees.php" class="nav-card">
                <h3>Bilan des semis de semences traitées</h3>
                <p>Par culture, par parcelle et par année</p>
                <div style="margin-top: 1rem; font-weight: 600;">Accéder &rarr;</div>
            </a>
        </div>
    </div>
</body>

</html>
<?php };?>