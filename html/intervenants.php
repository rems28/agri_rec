<?php
session_start();
require_once "includes/db.php";

// Vérifier si le fichier de base de données existe
if (!file_exists(DB_PATH)) {
    header("Location: install.php");
    exit();}

if (!isset($_SESSION["user_id"])) {
    destroyCurrentSession();    
    header("Location: login.php");
    exit();}

$db = getDB();

// Récupération des informations de l'utilisateur connecté
$user_stmt = $db->prepare("SELECT id, username, user_type FROM users WHERE id = :user_id");
if (!$user_stmt) {
    error_log('AgriRec SQLite user:prepare error (' . basename(__FILE__) . ':' . __LINE__ . ': ' . $db->lastErrorMsg());
    http_response_code(500);
    exit('Une erreur interne est survenue. Veuillez réessayer plus tard.');
}

$user_stmt->bindValue(':user_id', $_SESSION['user_id'], SQLITE3_INTEGER);
$user_result = $user_stmt->execute();
if (!$user_result) {
    error_log('AgriRec SQLite user:execute error (' . basename(__FILE__) . ':' . __LINE__ . ': ' . $db->lastErrorMsg());
    http_response_code(500);
    exit('Une erreur interne est survenue. Veuillez réessayer plus tard.');
}

$user_info = $user_result->fetchArray(SQLITE3_ASSOC) ?: [];

if (!is_array($user_info) || empty($user_info)) {
    destroyCurrentSession();
    header("Location: login.php");
    exit();}

if (!in_array($user_info['user_type'] ?? '', ['admin', 'utilisateur'], true)) {
    header("Location: index.php");
    exit();}

// Traitement du formulaire
if ($_SERVER["REQUEST_METHOD"] === "POST") {
    if (isset($_POST["action"])) {
        switch ($_POST["action"]) {
            case "create":
                $nom = clean_input($_POST["nom"] ?? '' );
                $siret = clean_input($_POST["siret"] ?? 0 );
                $actif = (int)($_POST["actif"] ?? 0 );

                if (!$stmt = $db->prepare(
                    "INSERT INTO intervenants (date_creation, user_id_creation, nom, siret, actif) VALUES (CURRENT_DATE, :user_id, :nom, :siret, :actif)",
                )) {
                    error_log('AgriRec SQLite create:prepare error (' . basename(__FILE__) . ':' . __LINE__ . ': ' . $db->lastErrorMsg());
                    http_response_code(500);
                    exit('Une erreur interne est survenue. Veuillez réessayer plus tard.');
                };
                $stmt->bindValue(":user_id", $user_info['id'], SQLITE3_INTEGER);
                $stmt->bindValue(":nom", $nom, SQLITE3_TEXT);
                $stmt->bindValue(":siret", $siret, SQLITE3_TEXT);
                $stmt->bindValue(":actif", $actif, SQLITE3_INTEGER);
                if(!$stmt->execute()) {
                    error_log('AgriRec SQLite create:execute error (' . basename(__FILE__) . ':' . __LINE__ . ': ' . $db->lastErrorMsg());
                    http_response_code(500);
                    exit('Une erreur interne est survenue. Veuillez réessayer plus tard.');
                };
                break;

            case "update":
                $id = (int)($_POST["id"] ?? 0 );
                $nom = clean_input($_POST["nom"] ?? '' );
                $siret = clean_input($_POST["siret"] ?? 0 );
                $actif = (int)($_POST["actif"] ?? 0 );

                if(!$stmt = $db->prepare(
                    "UPDATE intervenants SET date_modification = CURRENT_DATE, user_id_modification = :user_id, nom = :nom, siret = :siret, actif = :actif WHERE id = :id",
                )) {
                    error_log('AgriRec SQLite update:prepare error (' . basename(__FILE__) . ':' . __LINE__ . ': ' . $db->lastErrorMsg());
                    http_response_code(500);
                    exit('Une erreur interne est survenue. Veuillez réessayer plus tard.');
                };
                $stmt->bindValue(":id", $id, SQLITE3_INTEGER);
                $stmt->bindValue(":user_id", $user_info['id'], SQLITE3_INTEGER);
                $stmt->bindValue(":nom", $nom, SQLITE3_TEXT);
                $stmt->bindValue(":siret", $siret, SQLITE3_TEXT);
                $stmt->bindValue(":actif", $actif, SQLITE3_INTEGER);
                $result = ($stmt->execute());
                if (!$result) {
                    error_log('AgriRec SQLite update:execute error (' . basename(__FILE__) . ':' . __LINE__ . ': ' . $db->lastErrorMsg());
                    http_response_code(500);
                    exit('Une erreur interne est survenue. Veuillez réessayer plus tard.');
                };
                break;

            case "delete":
                $id = (int)($_POST["id"] ?? 0 );

                if (!$stmt = $db->prepare("DELETE FROM intervenants WHERE id = :id")) {
                    error_log('AgriRec SQLite delete:prepare error (' . basename(__FILE__) . ':' . __LINE__ . ': ' . $db->lastErrorMsg());
                    http_response_code(500);
                    exit('Une erreur interne est survenue. Veuillez réessayer plus tard.');
                };
                $stmt->bindValue(":id", $id, SQLITE3_INTEGER);
                if(!$stmt->execute()) {
                    error_log('AgriRec SQLite delete:execute error (' . basename(__FILE__) . ':' . __LINE__ . ': ' . $db->lastErrorMsg());
                    http_response_code(500);
                    exit('Une erreur interne est survenue. Veuillez réessayer plus tard.');
                };
                break;
        }
    }
    header("Location: intervenants.php");
    exit();
}

// Récupération des intervenants
if (!$intervenants = $db->query("SELECT * FROM intervenants ORDER BY nom")) {
    error_log('AgriRec SQLite intervenant:query error (' . basename(__FILE__) . ':' . __LINE__ . ': ' . $db->lastErrorMsg());
    http_response_code(500);
    exit('Une erreur interne est survenue. Veuillez réessayer plus tard.');
                };
?>

<!DOCTYPE html>
<html lang="fr">

<head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <title>Gestion des intervenants externes</title>
    <link rel="stylesheet" href="includes/style.css" />
</head>

<body>
    <header>
        <div class="logo-area">
            <a href="index.php" style="display: flex; align-items: center; gap: 0.5rem; color: inherit;">
                <img src="assets/logo.png" alt="AgriRec Logo">
                <h2 style="margin:0; font-size: 1.25rem;">AgriRec Bienvenue <?= htmlspecialchars($user_info['username'])?></h2>
            </a>
        </div>
        <nav>
            <ul>
                <li><a href="index.php">Tableau de bord</a></li>
                <li><a href="parcelles.php">Parcelles</a></li>
                <li><a href="engrais.php">Engrais</a></li>
                <li><a href="phytosanitaires.php">Phyto</a></li>
            </ul>
        </nav>
        <form id="logout" action="logout.php" method="post">
            <button class="danger">Déconnexion</button>
        </form>
    </header>

    <div class="container">
        <div style="margin-bottom: 2rem;">
            <h1>Gestion des intervenants externes</h1>
            <p style="color: var(--text-muted);">Répertoriez vos intervenants externes.</p>
        </div>

        <section class="card">
            <h3>Ajouter un intervenant</h3>
            <form method="post">
                <input type="hidden" name="action" value="create">
                <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 1rem; width: 100%;">
                    <div>
                        <label style="display:block; font-size: 0.8rem; font-weight: 600; margin-bottom: 0.25rem;">Nom de l'intervenant</label>
                        <input type="text" name="nom" placeholder="ex: Durand SARL" required style="width:100%;" autofocus>
                    </div>
                    <div>
                        <label style="display:block; font-size: 0.8rem; font-weight: 600; margin-bottom: 0.25rem;">SIRET (14 chiffres)</label>
                        <input type="text" name="siret" placeholder="xxx xxx xxx xxx xxx" pattern="[0-9]{14}" required style="width:100%;">
                    </div>
                    <div>
                        <label style="display:block; font-size: 0.8rem; font-weight: 600; margin-bottom: 0.25rem;">Actif</label>
                            <select name="actif" required style="width:100%;">
                                <option value="1">Oui</option>
                                <option value="0">Non</option>
                            </select>
                    </div>
                </div>
                <div style="margin-top: 1.5rem; text-align: right; width: 100%;">
                    <input type="submit" value="Ajouter l'intervenant">
                </div>
            </form>
        </section>

        <section>
            <h3>Liste des intervenants externes</h3>
            <div class="table-container">
                <table>
                    <thead>
                        <tr>
                            <th>Nom</th>
                            <th>N° Siret</th>
                            <th>Actif</th>
                            <th style="text-align: center;">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php while ($intervenant = $intervenants->fetchArray(SQLITE3_ASSOC)): ?>
                        <tr>
                            <td style="font-weight: 600;"><?= htmlspecialchars($intervenant["nom"]); ?></td>
                            <td><?= htmlspecialchars($intervenant["siret"]); ?></td>
                            <td><?= htmlspecialchars($intervenant["actif"]); ?></td>
                            <td style="text-align: right;">
                                <div style="display: flex; gap: 0.5rem; justify-content: flex-end;">
                                    <button class="secondary"
                                        onclick='showUpdateForm(<?= htmlspecialchars(json_encode($intervenant, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP), ENT_QUOTES, "UTF-8"); ?>)'>Modifier</button>
                                    <form method="post" style="display:inline;">
                                        <input type="hidden" name="action" value="delete">
                                        <input type="hidden" name="id" value="<?= htmlspecialchars($intervenant["id"]); ?>">
                                        <button type="submit" class="danger"
                                            onclick="return confirm('Êtes-vous sûr de vouloir supprimer cet intervenant ?');">Supprimer</button>
                                    </form>
                                </div>
                            </td>
                        </tr>
                        <?php
endwhile; ?>
                    </tbody>
                </table>
            </div>
        </section>

        <!-- Modal pour la modification -->
        <div id="updateFormBackdrop"
            style="display:none; position: fixed; inset: 0; background: rgba(0,0,0,0.5); z-index: 1000; align-items: center; justify-content: center;">
            <div class="card" style="width: 100%; max-width: 600px; margin: 2rem;">
                <h3>Modifier l'intervenant</h3>
                <form method="post">
                    <input type="hidden" name="action" value="update">
                    <input type="hidden" name="id" id="update_id">

                    <div style="width: 100%; margin-bottom: 1rem;">
                        <label style="display:block; font-size: 0.8rem; font-weight: 600; margin-bottom: 0.25rem;">Nom</label>
                        <input type="text" name="nom" id="update_nom" required style="width:100%;">
                    </div>

                    <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 1rem; width: 100%; margin-bottom: 1rem;">
                        <div>
                            <label style="display:block; font-size: 0.8rem; font-weight: 600; margin-bottom: 0.25rem;">SIRET</label>
                            <input type="text" name="siret" id="update_siret" pattern="[0-9]{14}" required style="width:100%;">
                        </div>
                    </div>
                    <div>
                        <label style="display:block; font-size: 0.8rem; font-weight: 600; margin-bottom: 0.25rem;">Actif</label>
                            <select name="actif" id="update_actif" required style="width:100%;">
                                <option value="1">Oui</option>
                                <option value="0">Non</option>
                            </select>
                    </div>

                    <div style="display: flex; justify-content: flex-end; gap: 1rem; width: 100%;">
                        <button type="button" class="secondary" onclick="hideUpdateForm()">Annuler</button>
                        <input type="submit" value="Mettre à jour">
                    </div>
                </form>
            </div>
        </div>
    </div>

    <script src="includes/functions.js"></script>
    <script>
        function showUpdateForm(intervenants) {
            document.getElementById('updateFormBackdrop').style.display = 'flex';
            document.getElementById('update_id').value = intervenants.id;
            document.getElementById('update_nom').value = htmlSpecialCharsDecode(intervenants.nom);
            document.getElementById('update_siret').value = htmlSpecialCharsDecode(intervenants.siret);
            document.getElementById('update_actif').value = (intervenants.actif);

        }

        function hideUpdateForm() {
            document.getElementById('updateFormBackdrop').style.display = 'none';
        }
    </script>
</body>

</html>
