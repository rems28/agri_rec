<?php
session_start();
require_once "includes/db.php";

if (!isset($_SESSION["user_id"])) {
    header("Location: login.php");
    exit();
}

if($_SESSION['user_type'] != 'admin'){header("Location: index.php"); exit();}

$db = getDB();

// Fonction pour nettoyer les entrées
function clean_input($data)
{
    $data = trim($data);
    $data = stripslashes($data);
    $data = htmlspecialchars($data);
    return $data;
}

// Récupération des informations de l'utilisateur connecté
$user_stmt = $db->prepare("SELECT id, entity, telepac, siret, actif FROM users WHERE id = :user_id");
if (!$user_stmt) {
    die('Erreur : ' . $db->lastErrorMsg());
}
$user_stmt->bindValue(':user_id', $_SESSION['user_id'], SQLITE3_INTEGER);
$user_result = $user_stmt->execute();
$user_info = $user_result ? $user_result->fetchArray(SQLITE3_ASSOC) : [];

$entity  = $user_info['entity'] ?? '';
$telepac = $user_info['telepac'] ?? '';
$siret   = $user_info['siret'] ?? '';

// Traitement du formulaire
if ($_SERVER["REQUEST_METHOD"] === "POST") {
    if (isset($_POST["action"])) {
        switch ($_POST["action"]) {
            case "create":
                $username = clean_input($_POST["username"]);
                $entity = clean_input($_POST["entity"]);
                $telepac = clean_input($_POST["telepac"]);
                $siret = clean_input($_POST["siret"]);
                $password = password_hash($_POST["password"], PASSWORD_DEFAULT);
                $user_type = clean_input($_POST["user_type"]);
                $actif = intval($_POST["actif"]);
                
                $stmt = $db->prepare(
                    "INSERT INTO users (username, entity, telepac, siret, password, user_type, actif) VALUES (:username, :entity, :telepac, :siret, :password, :user_type, :actif)",
                );
                $stmt->bindValue(":username", $username, SQLITE3_TEXT);
                $stmt->bindValue(":entity", $entity, SQLITE3_TEXT);
                $stmt->bindValue(":telepac", $telepac, SQLITE3_TEXT);
                $stmt->bindValue(":siret", $siret, SQLITE3_TEXT);
                $stmt->bindValue(":password", $password, SQLITE3_TEXT);
                $stmt->bindValue(":user_type", $user_type, SQLITE3_TEXT);
                $stmt->bindValue(":actif", $actif, SQLITE3_INTEGER);
                $stmt->execute();
                break;

            case "update":
                $id = intval($_POST["id"]);
                $username = clean_input($_POST["username"]);
                $entity = clean_input($_POST["entity"]);
                $telepac = clean_input($_POST["telepac"]);
                $siret = clean_input($_POST["siret"]);
                $user_type = clean_input($_POST["user_type"]);
                $actif = intval($_POST["actif"]);

                if ($_POST["password"] !== '') {
                    $password = password_hash($_POST["password"], PASSWORD_DEFAULT);
                
                    $stmt = $db->prepare(
                        "UPDATE users SET username = :username, entity = :entity, telepac = :telepac, siret = :siret, password = :password, user_type = :user_type, actif = :actif WHERE id = :id",
                    );
                    $stmt->bindValue(":password", $password, SQLITE3_TEXT);
                } else {

                    $stmt = $db->prepare(
                        "UPDATE users SET username = :username, entity = :entity, telepac = :telepac, siret = :siret, user_type = :user_type, actif = :actif WHERE id = :id",
                    );
                }
                
                $stmt->bindValue(":id", $id, SQLITE3_INTEGER);
                $stmt->bindValue(":username", $username, SQLITE3_TEXT);
                $stmt->bindValue(":entity", $entity, SQLITE3_TEXT);
                $stmt->bindValue(":telepac", $telepac, SQLITE3_TEXT);
                $stmt->bindValue(":siret", $siret, SQLITE3_TEXT);
                $stmt->bindValue(":password", $password, SQLITE3_TEXT);
                $stmt->bindValue(":user_type", $user_type, SQLITE3_TEXT);
                $stmt->bindValue(":actif", $actif, SQLITE3_INTEGER);
                $stmt->execute();
                break;

            case "delete":
                $id = intval($_POST["id"]);

                $stmt = $db->prepare("DELETE FROM users WHERE id = :id");
                $stmt->bindValue(":id", $id, SQLITE3_INTEGER);
                $stmt->execute();
                break;
        }
    }
    header("Location: users.php");
}

// Récupération des users

$users_stmt = $db->prepare("
    SELECT u.*
    FROM users u
    WHERE u.telepac = (
          SELECT telepac
          FROM users
          WHERE id = :current_user_id
      )
    ORDER BY u.username
");
$users_stmt->bindValue(':current_user_id', (int) $user_info['id'], SQLITE3_INTEGER);

$users = $users_stmt->execute();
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
                        <input type="password" name="password" placeholder="••••••••" minlength="8" style="width:100%;">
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
                                        onclick="showUpdateForm(<?= htmlspecialchars(json_encode($user)); ?>)">Modifier</button>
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
            document.getElementById('update_actif').value = htmlSpecialCharsDecode(user.actif);
        }

        function hideUpdateForm() {
            document.getElementById('updateFormBackdrop').style.display = 'none';
        }

    </script>
</body>

</html>
