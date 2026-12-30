<?php
session_start();
require_once "includes/db.php";

// Vérifier si le fichier de base de données existe
if (!file_exists(DB_PATH)) {
    header("Location: install.php");
    exit();}

if (!isset($_SESSION["user_id"])) {
    header("Location: login.php");
    exit();}

$db = getDB();

// Récupération des informations de l'utilisateur connecté
$user_stmt = $db->prepare("SELECT id, entity, telepac, siret, user_type, actif FROM users WHERE id = :user_id");
if (!$user_stmt) {
    error_log('AgriRec SQLite user:prepare error (' . basename(__FILE__) . ':' . __LINE__ . ': ' . $db->lastErrorMsg());
    http_response_code(500);
    exit('Une erreur interne est survenue. Veuillez réessayer plus tard.');}

$user_stmt->bindValue(':user_id', $_SESSION['user_id'], SQLITE3_INTEGER);
$user_result = $user_stmt->execute();
if(!$user_result) {
    error_log('AgriRec SQLite user:execute error (' . basename(__FILE__) . ':' . __LINE__ . ': ' . $db->lastErrorMsg());
    http_response_code(500);
    exit('Une erreur interne est survenue. Veuillez réessayer plus tard.');}
$user_info = $user_result->fetchArray(SQLITE3_ASSOC) ?: [];

$entity  = $user_info['entity'] ?? '';
$telepac = $user_info['telepac'] ?? '';
$siret   = $user_info['siret'] ?? '';

if (!is_array($user_info) || empty($user_info)) {
    destroyCurrentSession();
    header("Location: login.php");
    exit();}

if (!in_array($user_info['user_type'] ?? '', ['admin'], true)) {
    header("Location: index.php");
    exit();}


// Traitement du formulaire
if ($_SERVER["REQUEST_METHOD"] === "POST") {
    if (isset($_POST["action"])) {
        switch ($_POST["action"]) {
            case "create":
                $username = clean_input($_POST["username"] ?? '' );
                $entity = clean_input($_POST["entity"] ?? '' );
                $telepac = clean_input($_POST["telepac"] ?? '' );
                $siret = clean_input($_POST["siret"] ?? '' );
                if (!preg_match('/^\d{7}$/', $telepac) || !preg_match('/^\d{14}$/', $siret)) {
                    http_response_code(400);
                    exit('Le numéro PACAGE (7 chiffres) ou SIRET (14 chiffres) est invalide.');
                }
                $password_raw = (string) ($_POST["password"] ?? '');
                if (strlen($password_raw) < 8) {
                    http_response_code(400);
                    exit('Le mot de passe doit contenir au moins 8 caractères.');
                }
                $password = password_hash($password_raw, PASSWORD_DEFAULT);
                unset($password_raw);
                $user_type = clean_input($_POST["user_type"] ?? '' );
                $actif = (int)($_POST["actif"] ?? 0 );
                
                if(!$stmt = $db->prepare(
                    "INSERT INTO users (username, entity, telepac, siret, password, user_type, actif) 
                        VALUES (:username, :entity, :telepac, :siret, :password, :user_type, :actif)",
                )) {
                    error_log('AgriRec SQLite create:prepare error (' . basename(__FILE__) . ':' . __LINE__ . ': ' . $db->lastErrorMsg());
                    http_response_code(500);
                    exit('Une erreur interne est survenue. Veuillez réessayer plus tard.');
                };
                $stmt->bindValue(":username", $username, SQLITE3_TEXT);
                $stmt->bindValue(":entity", $entity, SQLITE3_TEXT);
                $stmt->bindValue(":telepac", $telepac, SQLITE3_TEXT);
                $stmt->bindValue(":siret", $siret, SQLITE3_TEXT);
                $stmt->bindValue(":password", $password, SQLITE3_TEXT);
                $stmt->bindValue(":user_type", $user_type, SQLITE3_TEXT);
                $stmt->bindValue(":actif", $actif, SQLITE3_INTEGER);
                if(!$stmt->execute()) {
                    error_log('AgriRec SQLite create:execute error (' . basename(__FILE__) . ':' . __LINE__ . ': ' . $db->lastErrorMsg());
                    http_response_code(500);
                    exit('Une erreur interne est survenue. Veuillez réessayer plus tard.');
                };
                break;

            case "update":
                $id = (int)($_POST["id"] ?? 0 );
                $username = clean_input($_POST["username"] ?? '' );
                $entity = clean_input($_POST["entity"] ?? '' );
                $telepac = clean_input($_POST["telepac"] ?? '' );
                $siret = clean_input($_POST["siret"] ?? '' );
                if (!preg_match('/^\d{7}$/', $telepac) || !preg_match('/^\d{14}$/', $siret)) {
                    http_response_code(400);
                    exit('Le numéro PACAGE (7 chiffres) ou SIRET (14 chiffres) est invalide.');
                }
                $user_type = clean_input($_POST["user_type"] ?? '' );
                $actif = (int)($_POST["actif"] ?? '' );

                $password_raw = (string) ($_POST["password"] ?? '');
                $update_password = ($password_raw !== '');
                if ($update_password && strlen($password_raw) < 8) {
                    http_response_code(400);
                    exit('Le mot de passe doit contenir au moins 8 caractères.');
                }

                $sql = $update_password
                    ? "UPDATE users SET username = :username, entity = :entity, telepac = :telepac, siret = :siret, password = :password, user_type = :user_type, actif = :actif
                    WHERE id = :id AND telepac = (SELECT telepac FROM users WHERE id = :current_user_id)"
                    : "UPDATE users SET username = :username, entity = :entity, telepac = :telepac, siret = :siret, user_type = :user_type, actif = :actif
                    WHERE id = :id AND telepac = (SELECT telepac FROM users WHERE id = :current_user_id)";

                if (!$stmt = $db->prepare($sql)) { 
                    error_log('AgriRec SQLite update:prepare error (' . basename(__FILE__) . ':' . __LINE__ . ': ' . $db->lastErrorMsg());
                    http_response_code(500);
                    exit('Une erreur interne est survenue. Veuillez réessayer plus tard.'); }
                $stmt->bindValue(":id", $id, SQLITE3_INTEGER);
                $stmt->bindValue(":current_user_id", (int) $user_info['id'], SQLITE3_INTEGER);
                $stmt->bindValue(":username", $username, SQLITE3_TEXT);
                $stmt->bindValue(":entity", $entity, SQLITE3_TEXT);
                $stmt->bindValue(":telepac", $telepac, SQLITE3_TEXT);
                $stmt->bindValue(":siret", $siret, SQLITE3_TEXT);
                if ($update_password) {
                    $stmt->bindValue(":password", password_hash($password_raw, PASSWORD_DEFAULT), SQLITE3_TEXT);
                    unset($password_raw);
                }
                $stmt->bindValue(":user_type", $user_type, SQLITE3_TEXT);
                $stmt->bindValue(":actif", $actif, SQLITE3_INTEGER);
                if(!$stmt->execute()) { error_log('AgriRec SQLite update:execute error (' . basename(__FILE__) . ':' . __LINE__ . ': ' . $db->lastErrorMsg());
                    http_response_code(500);
                    exit('Une erreur interne est survenue. Veuillez réessayer plus tard.'); };
                break;

            case "delete":
                $id = (int)($_POST["id"] ?? 0 );

                if(!$stmt = $db->prepare("DELETE FROM users WHERE id = :id
                                            AND id != :current_user_id
                                            AND telepac = (SELECT telepac FROM users WHERE id = :current_user_id))")) {
                    error_log('AgriRec SQLite delete:prepare error (' . basename(__FILE__) . ':' . __LINE__ . ': ' . $db->lastErrorMsg());
                    http_response_code(500);
                    exit('Une erreur interne est survenue. Veuillez réessayer plus tard.');
                };
                $stmt->bindValue(":id", $id, SQLITE3_INTEGER);
                $stmt->bindValue(':current_user_id', (int) $user_info['id'], SQLITE3_INTEGER);
                if(!$stmt->execute()) {
                    error_log('AgriRec SQLite delete:execute error (' . basename(__FILE__) . ':' . __LINE__ . ': ' . $db->lastErrorMsg());
                    http_response_code(500);
                    exit('Une erreur interne est survenue. Veuillez réessayer plus tard.');
                };
                break;
        }
    }
    header("Location: users.php");
    exit();
}

// Récupération des users

if(!$users_stmt = $db->prepare("
    SELECT u.id, u.username, u.entity, u.telepac, u.siret, u.user_type, u.actif
    FROM users u
    WHERE u.telepac = (
          SELECT telepac
          FROM users
          WHERE id = :current_user_id
      )
    ORDER BY u.username
")) {
    error_log('AgriRec SQLite user:prepare error (' . basename(__FILE__) . ':' . __LINE__ . ': ' . $db->lastErrorMsg());
    http_response_code(500);
    exit('Une erreur interne est survenue. Veuillez réessayer plus tard.');
};
$users_stmt->bindValue(':current_user_id', (int) $user_info['id'], SQLITE3_INTEGER);

if(!$users = $users_stmt->execute()) {
    error_log('AgriRec SQLite users:execute error (' . basename(__FILE__) . ':' . __LINE__ . ': ' . $db->lastErrorMsg());
    http_response_code(500);
    exit('Une erreur interne est survenue. Veuillez réessayer plus tard.');
};
?>

<!DOCTYPE html>
<html lang="fr">

<head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <title>Gestion des utilisateurs - AgriRec</title>
    <link rel="stylesheet" href="includes/style.css" />
</head>

<body>
    <header>
        <div class="logo-area">
            <a href="index.php" style="display: flex; align-items: center; gap: 0.5rem; color: inherit;">
                <img src="assets/logo.png" alt="AgriRec Logo">
                <h2 style="margin:0; font-size: 1.25rem;">AgriRec</h2>
            </a>
        </div>
        <nav>
            <ul>
                <li><a href="index.php">Tableau de bord</a></li>
            </ul>
        </nav>
        <form id="logout" action="logout.php" method="post">
            <button class="danger">Déconnexion</button>
        </form>
    </header>

    <div class="container">
        <div style="margin-bottom: 2rem;">
            <h1>Gestion des utilisateurs</h1>
            <p style="color: var(--text-muted);">Répertoriez les utilisateurs</p>
        </div>

        <section class="card">
            <h3>Ajouter un utilisateur</h3>
            <form method="post">
                <input type="hidden" name="action" value="create">
                <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 1rem; width: 100%;">
                    <div>
                        <label style="display:block; font-size: 0.8rem; font-weight: 600; margin-bottom: 0.25rem;">Nom de l'utilisateur</label>
                        <input type="text" name="username" placeholder="ex: jean-pierre" required style="width:100%;" autofocus>
                    </div>
                </div>
                <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 1rem; width: 100%;">
                    <div>
                        <label style="display:block; font-size: 0.8rem; font-weight: 600; margin-bottom: 0.25rem;">Nom de société</label>
                        <input type="text" name="entity" placeholder="EARL du terrier" value="<?= htmlspecialchars($user_info['entity']) ?>" required style="width:100%;">
                    </div>
                </div>
                <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 1rem; width: 100%;">
                    <div>
                        <label style="display:block; font-size: 0.8rem; font-weight: 600; margin-bottom: 0.25rem;">N° PACAGE (7 chiffres)</label>
                        <input type="text" name="telepac" step="1" placeholder="ex: 0123456" value="<?= htmlspecialchars($user_info['telepac']) ?>" pattern="[0-9]{7}" required style="width:100%;">
                    </div>
                    <div>
                        <label style="display:block; font-size: 0.8rem; font-weight: 600; margin-bottom: 0.25rem;">N° SIRET (14 chiffres)</label>
                        <input type="text" name="siret" step="1" placeholder="ex: XXX XXX XXX XXXXX" value="<?= htmlspecialchars($user_info['siret']) ?>" pattern="[0-9]{14}" required style="width:100%;">
                    </div>
                </div>
                <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 1rem; width: 100%; margin-top: 1rem;">
                    <div>
                        <label style="display:block; font-size: 0.8rem; font-weight: 600; margin-bottom: 0.25rem;">Mot de passe sécurisé (Minimum 8 caractères)</label>
                        <input type="password" name="password" placeholder="••••••••" required minlength="8" style="width:100%;">
                    </div>
                    <div>
                        <label style="display:block; font-size: 0.8rem; font-weight: 600; margin-bottom: 0.25rem;">Type d'utilisateur</label>
                        <select name="user_type" style="width:100%;">
                            <option value="admin">Administrateur</option>
                            <option value="utilisateur">Utilisateur</option>
                            <option value="invite">Invité</option>
                        </select>
                    </div>
                    <div>
                        <label style="display:block; font-size: 0.8rem; font-weight: 600; margin-bottom: 0.25rem;">Utilisateur actif</label>
                        <select name="actif" style="width:100%;">
                            <option value="1">Oui</option>
                            <option value="0">Non</option>
                            </select>
                    </div>
                </div>
                <div style="margin-top: 1.5rem; text-align: right; width: 100%;">
                    <input type="submit" value="Ajouter l'utilisateur">
                </div>
            </form>
        </section>

        <section>
            <h3>Liste des utilisateurs</h3>
            <div class="table-container">
                <table>
                    <thead>
                        <tr>
                            <th>Nom d'utilisateur</th>
                            <th>Société</th>
                            <th>N° PACAGE</th>
                            <th>N° SIRET</th>
                            <th>Type d'utilisateur</th>
                            <th>Actif</th>
                            <th style="text-align: center;">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php while ($user = $users->fetchArray(SQLITE3_ASSOC)): ?>
                        <tr>
                            <td style="font-weight: 600;"><?= htmlspecialchars($user["username"]); ?></td>
                            <td><?= htmlspecialchars($user["entity"]); ?></td>
                            <td><?= htmlspecialchars($user["telepac"]); ?></td>
                            <td><?= htmlspecialchars($user["siret"]); ?></td>
                            <td><?= htmlspecialchars($user["user_type"]); ?></td>
                            <td><?= htmlspecialchars($user["actif"]); ?></td>
                            <td style="text-align: right;">
                                <div style="display: flex; gap: 0.5rem; justify-content: flex-end;">
                                    <button class="secondary"
                                        onclick='showUpdateForm(<?= htmlspecialchars(json_encode($user, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP), ENT_QUOTES, "UTF-8"); ?>)'>Modifier</button>
                                    <form method="post" style="display:inline;">
                                        <input type="hidden" name="action" value="delete">
                                        <input type="hidden" name="id" value="<?= htmlspecialchars($user["id"]); ?>">
                                        <button type="submit" class="danger"
                                            onclick="return confirm('Êtes-vous sûr de vouloir supprimer cet utilisateur ?');">Supprimer</button>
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
                <h3>Modifier l'utilisateur'</h3>
                <form method="post">
                    <input type="hidden" name="action" value="update">
                    <input type="hidden" name="id" id="update_id">

                    <div style="width: 100%; margin-bottom: 1rem;">
                        <label style="display:block; font-size: 0.8rem; font-weight: 600; margin-bottom: 0.25rem;">Nom d'utilisateur</label>
                        <input type="text" name="username" id="update_username" placeholder="ex: jean-pierre" required style="width:100%;">
                    </div>

                    <div style="width: 100%; margin-bottom: 1rem;">
                        <label style="display:block; font-size: 0.8rem; font-weight: 600; margin-bottom: 0.25rem;">Nom de société</label>
                        <input type="text" name="entity" id="update_entity" placeholder="EARL du terrier" required style="width:auto;">
                    </div>

                    <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 1rem; width: 100%; margin-bottom: 1rem;">
                        <div>
                            <label style="display:block; font-size: 0.8rem; font-weight: 600; margin-bottom: 0.25rem;">N° PACAGE (7 chiffres)</label>
                            <input type="text" name="telepac" id="update_telepac" step="1" placeholder="ex: 0123456" pattern="[0-9]{7}" required style="width:auto;">
                        </div>
                        <div>
                            <label style="display:block; font-size: 0.8rem; font-weight: 600; margin-bottom: 0.25rem;">N° SIRET</label>
                            <input type="text" name="siret" id="update_siret" step="1" pattern="[0-9]{14}" placeholder="XXX XXX XXX XXXXX" required style="width:auto;">
                        </div>
                    </div>

                    <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 1rem; width: 100%; margin-bottom: 1rem;">
                        <div>
                            <label style="display:block; font-size: 0.8rem; font-weight: 600; margin-bottom: 0.25rem;">Mot de passe sécurisé (Minimum 8 caractères)</label>
                            <input type="password" name="password" placeholder="••••••••" id="update_password" minlength="8" style="width:auto;">
                        </div>

                        <div>
                            <label style="display:block; font-size: 0.8rem; font-weight: 600; margin-bottom: 0.25rem;">Type d'utilisateur</label>
                                <select name="user_type" id="update_user_type" style="width:100%;">
                                    <option value="admin">Administrateur</option>
                                    <option value="utilisateur">Utilisateur</option>
                                    <option value="invite">Invité</option>
                                </select>
                            </div>
                        <div>
                            <label style="display:block; font-size: 0.8rem; font-weight: 600; margin-bottom: 0.25rem;">Actif</label>
                                <select name="actif" id="update_actif" style="width:100%;">
                                    <option value="1">Oui</option>
                                    <option value="0">Non</option>
                                </select>
                        </div>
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
        function showUpdateForm(user) {
            document.getElementById('updateFormBackdrop').style.display = 'flex';
            document.getElementById('update_id').value = user.id;
            document.getElementById('update_username').value = htmlSpecialCharsDecode(user.username);
            document.getElementById('update_entity').value = user.entity;
            document.getElementById('update_telepac').value = user.telepac;
            document.getElementById('update_siret').value = user.siret;
            document.getElementById('update_password').value = '';
            document.getElementById('update_user_type').value = htmlSpecialCharsDecode(user.user_type);
            document.getElementById('update_actif').value = user.actif;
        }

        function hideUpdateForm() {
            document.getElementById('updateFormBackdrop').style.display = 'none';
        }

    </script>
</body>

</html>
