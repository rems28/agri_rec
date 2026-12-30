<?php
session_start();
require_once "includes/db.php";

// Vérifier si le fichier de base de données existe
if (!file_exists(DB_PATH)) {
    header("Location: install.php");
    exit();}

if (!isset($_SESSION["user_id"])) {
    header("Location: login.php");
    exit();
}

$db = getDB();



// Récupération des informations de l'utilisateur connecté
$user_stmt = $db->prepare("SELECT id, username, user_type FROM users WHERE id = :user_id");
if (!$user_stmt) {
    error_log('AgriRec SQLite user:prepare error (' . basename(__FILE__) . ':' . __LINE__ . ': ' . $db->lastErrorMsg());
    http_response_code(500);
    exit('Une erreur interne est survenue. Veuillez réessayer plus tard.');}

$user_stmt->bindValue(':user_id', $_SESSION['user_id'], SQLITE3_INTEGER);
if(!$user_result = $user_stmt->execute()) {
    error_log('AgriRec SQLite user:execute error (' . basename(__FILE__) . ':' . __LINE__ . ': ' . $db->lastErrorMsg());
    http_response_code(500);
    exit('Une erreur interne est survenue. Veuillez réessayer plus tard.');}
$user_info = $user_result->fetchArray(SQLITE3_ASSOC) ?: [];

if (!is_array($user_info) || empty($user_info)) {
    destroyCurrentSession();
    header("Location: login.php");
    exit();}

if (!in_array($user_info['user_type'] ?? '', ['admin', 'utilisateur'], true)) {
    header("Location: index.php");
    exit();}

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    if (isset($_POST["action"])) {
        switch ($_POST["action"]) {
            case "create":
                $parcelle_id = (int)($_POST["parcelle_id"] ?? 0 );
                $engrais_id = (int)($_POST["engrais_id"] ?? 0 );
                $date = clean_input($_POST["date"] ?? '' );
                if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
                    http_response_code(400);
                    exit('Le format de date est invalide.');
                }
                $quantite = (float)($_POST["quantite"] ?? 0 );

                if(!$stmt = $db->prepare("INSERT INTO interventions_engrais (date_creation, user_id_creation, parcelle_id, engrais_id, date, quantite) VALUES (CURRENT_DATE, :user_id, :parcelle_id, :engrais_id, :date, :quantite)",)) {
                    error_log('AgriRec SQLite create:prepare error (' . basename(__FILE__) . ':' . __LINE__ . ': ' . $db->lastErrorMsg());
                    http_response_code(500);
                    exit('Une erreur interne est survenue. Veuillez réessayer plus tard.');
                };
                $stmt->bindValue(":user_id", $user_info['id'], SQLITE3_INTEGER);
                $stmt->bindValue(":parcelle_id", $parcelle_id, SQLITE3_INTEGER);
                $stmt->bindValue(":engrais_id", $engrais_id, SQLITE3_INTEGER);
                $stmt->bindValue(":date", $date, SQLITE3_TEXT);
                $stmt->bindValue(":quantite", $quantite, SQLITE3_FLOAT);
                if(!$stmt->execute()) {
                    error_log('AgriRec SQLite create:execute error (' . basename(__FILE__) . ':' . __LINE__ . ': ' . $db->lastErrorMsg());
                    http_response_code(500);
                    exit('Une erreur interne est survenue. Veuillez réessayer plus tard.');
                };
                break;

            case "update":
                $id = (int)($_POST["id"] ?? 0 );
                $parcelle_id = (int)($_POST["parcelle_id"] ?? 0 );
                $engrais_id = (int)($_POST["engrais_id"] ?? 0 );
                $date = clean_input($_POST["date"] ?? '' );
                if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
                    http_response_code(400);
                    exit('Le format de date est invalide.');
                }
                $quantite = (float)($_POST["quantite"] ?? 0 );

                if(!$stmt = $db->prepare(
                    "UPDATE interventions_engrais SET date_modification = CURRENT_DATE, user_id_modification = :user_id, parcelle_id = :parcelle_id, engrais_id = :engrais_id, date = :date, quantite = :quantite
                     WHERE id = :id 
                    AND user_id_creation IN (
                        SELECT id FROM users WHERE telepac = (SELECT telepac FROM users WHERE id = :user_id))")) {
                        error_log('AgriRec SQLite update:prepare error (' . basename(__FILE__) . ':' . __LINE__ . ': ' . $db->lastErrorMsg());
                        http_response_code(500);
                        exit('Une erreur interne est survenue. Veuillez réessayer plus tard.');
                    };
                $stmt->bindValue(":id", $id, SQLITE3_INTEGER);
                $stmt->bindValue(":user_id", $user_info['id'], SQLITE3_INTEGER);
                $stmt->bindValue(":parcelle_id", $parcelle_id, SQLITE3_INTEGER);
                $stmt->bindValue(":engrais_id", $engrais_id, SQLITE3_INTEGER);
                $stmt->bindValue(":date", $date, SQLITE3_TEXT);
                $stmt->bindValue(":quantite", $quantite, SQLITE3_FLOAT);
                
                if(!$stmt->execute()) {
                    error_log('AgriRec SQLite update:execute error (' . basename(__FILE__) . ':' . __LINE__ . ': ' . $db->lastErrorMsg());
                    http_response_code(500);
                    exit('Une erreur interne est survenue. Veuillez réessayer plus tard.');
                };
                break;

            case "delete":
                $id = (int)($_POST["id"] ?? 0 );

                if (!$stmt = $db->prepare("DELETE FROM interventions_engrais WHERE id = :id
                                            AND user_id_creation IN (
                                                SELECT id FROM users
                                                WHERE telepac = (SELECT telepac FROM users WHERE id = :user_id))")) {
                    error_log('AgriRec SQLite delete:prepare error (' . basename(__FILE__) . ':' . __LINE__ . ': ' . $db->lastErrorMsg());
                    http_response_code(500);
                    exit('Une erreur interne est survenue. Veuillez réessayer plus tard.');
                };
                $stmt->bindValue(":id", $id, SQLITE3_INTEGER);
                $stmt->bindValue(":user_id", $user_info['id'], SQLITE3_INTEGER);
                if(!$stmt->execute()) {
                    error_log('AgriRec SQLite delete:execute error (' . basename(__FILE__) . ':' . __LINE__ . ': ' . $db->lastErrorMsg());
                    http_response_code(500);
                    exit('Une erreur interne est survenue. Veuillez réessayer plus tard.');
                };
                break;
        }
    }
    header("Location: interventions_engrais.php");
    exit();
}

if(!$parcelles_stmt = $db->prepare("
    SELECT p.*
    FROM parcelles p
    JOIN users u ON p.user_id_creation = u.id
    WHERE p.parcelle_type = 'parcelle'
      AND p.actif ='1'
      AND u.telepac = (
          SELECT telepac
          FROM users
          WHERE id = :current_user_id
      )
    ORDER BY p.annee_culturale DESC, p.nom
")) { 
    error_log('AgriRec SQLite parcelle:prepare error (' . basename(__FILE__) . ':' . __LINE__ . ': ' . $db->lastErrorMsg());
    http_response_code(500);
    exit('Une erreur interne est survenue. Veuillez réessayer plus tard.'); }

$parcelles_stmt->bindValue(':current_user_id', (int) $user_info['id'], SQLITE3_INTEGER);

if(!$parcelles = $parcelles_stmt->execute()) { 
    error_log('AgriRec SQLite parcelles:execute error (' . basename(__FILE__) . ':' . __LINE__ . ': ' . $db->lastErrorMsg());
    http_response_code(500);
    exit('Une erreur interne est survenue. Veuillez réessayer plus tard.'); }

if(!$engrais = $db->query("SELECT * FROM engrais WHERE actif = '1' ORDER BY nom")) { 
    error_log('AgriRec SQLite engrais:query error (' . basename(__FILE__) . ':' . __LINE__ . ': ' . $db->lastErrorMsg());
    http_response_code(500);
    exit('Une erreur interne est survenue. Veuillez réessayer plus tard.');
 };

if(!$interventions_stmt = $db->prepare("SELECT ie.*, p.nom AS parcelle_nom, p.annee_culturale AS parcelle_annee_culturale, p.culture AS parcelle_culture, p.ilot_ou_x AS parcelle_ilot_ou_x, p.parcelle_ou_y AS parcelle_parcelle_ou_y, e.nom as engrais_nom, e.unite as engrais_unite, p.parcelle_type
                             FROM interventions_engrais ie
                             JOIN parcelles p ON ie.parcelle_id = p.id
                             JOIN users u ON p.user_id_creation =u.id
                             JOIN engrais e ON ie.engrais_id = e.id
                             WHERE p.parcelle_type = 'parcelle'
                                AND u.telepac = (
                                    SELECT telepac
                                    FROM users
                                    WHERE id = :current_user_id
                                )
                             ORDER BY ie.date DESC, p.nom"))
     {
    error_log('AgriRec SQLite interventions:prepare error (' . basename(__FILE__) . ':' . __LINE__ . ': ' . $db->lastErrorMsg());
    http_response_code(500);
    exit('Une erreur interne est survenue. Veuillez réessayer plus tard.');}

$interventions_stmt->bindValue(':current_user_id', (int) $user_info['id'], SQLITE3_INTEGER);
if(!$interventions = $interventions_stmt->execute()) { 
    error_log('AgriRec SQLite interventions:execute error (' . basename(__FILE__) . ':' . __LINE__ . ': ' . $db->lastErrorMsg());
    http_response_code(500);
    exit('Une erreur interne est survenue. Veuillez réessayer plus tard.'); }
?>

<!DOCTYPE html>
<html lang="fr">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Interventions Engrais - AgriRec</title>
    <link rel="stylesheet" href="includes/style.css">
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
                <li><a href="engrais.php">Catalogue Engrais</a></li>
                <li><a href="rapport-engrais.php">Rapports</a></li>
            </ul>
        </nav>
        <form id="logout" action="logout.php" method="post">
            <button class="danger">Déconnexion</button>
        </form>
    </header>

    <div class="container">
        <div style="margin-bottom: 2rem;">
            <h1>Interventions d'engrais</h1>
            <p style="color: var(--text-muted);">Enregistrez les apports de fertilisants effectués sur vos parcelles.
            </p>
        </div>

        <section class="card">
            <h3>Saisir une nouvelle intervention</h3>
            <form method="post">
                <input type="hidden" name="action" value="create">
                <div
                    style="display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 1rem; width: 100%;">
                    <div>
                        <label
                            style="display:block; font-size: 0.8rem; font-weight: 600; margin-bottom: 0.25rem;">Parcelle</label>
                        <select name="parcelle_id" required style="width:100%;" autofocus>
                            <option value="" disabled selected>Choisir une parcelle</option>
                            <?php
$parcelles->reset();
while ($parcelle = $parcelles->fetchArray(SQLITE3_ASSOC)): ?>
                            <option value="<?= htmlspecialchars($parcelle["id"]); ?>">
                                <?= htmlspecialchars($parcelle["nom"]); ?> (<?= htmlspecialchars($parcelle["surface"]); ?> ha <?= htmlspecialchars($parcelle["culture"]); ?> <?= htmlspecialchars($parcelle["annee_culturale"]); ?>)
                            </option>
                            <?php endwhile; ?>
                        </select>
                    </div>
                    <div>
                        <label
                            style="display:block; font-size: 0.8rem; font-weight: 600; margin-bottom: 0.25rem;">Engrais
                            utilisé</label>
                        <select name="engrais_id" required style="width:100%;">
                            <option value="" disabled selected>Choisir un engrais</option>
                            <?php
$engrais->reset();
while ($eng = $engrais->fetchArray(SQLITE3_ASSOC)): ?>
                            <option value="<?= htmlspecialchars($eng["id"]); ?>">
                                <?= htmlspecialchars($eng["nom"]); ?> (<?= htmlspecialchars($eng["unite"]); ?>)
                            </option>
                            <?php endwhile; ?>
                        </select>
                    </div>
                </div>

                <div
                    style="display: grid; grid-template-columns: repeat(auto-fit, minmax(150px, 1fr)); gap: 1rem; width: 100%; margin-top: 1rem;">
                    <div>
                        <label style="display:block; font-size: 0.8rem; font-weight: 600; margin-bottom: 0.25rem;">Date
                            d'application</label>
                        <input type="date" name="date" value="<?php echo date('Y-m-d'); ?>" required
                            style="width:100%;">
                    </div>
                    <div>
                        <label
                            style="display:block; font-size: 0.8rem; font-weight: 600; margin-bottom: 0.25rem;">Quantité
                            totale</label>
                        <input type="number" name="quantite" step="0.01" placeholder="ex: 150" required
                            style="width:100%;">
                    </div>
                </div>

                <div style="margin-top: 1.5rem; text-align: right; width: 100%;">
                    <input type="submit" value="Enregistrer l'intervention">
                </div>
            </form>
        </section>

        <section>
            <h3>Historique des interventions</h3>
            <div class="table-container">
                <table>
                    <thead>
                        <tr>
                            <th>Campagne</th>
                            <th>Nom Parcelle</th>
                            <th>Culture</th>
                            <th>N°Ilot PAC ou longitude GPS (Décimal)</th>
                            <th>N°Parcelle PAC ou latitude GPS (Décimal)</th>
                            <th>Date</th>
                            <th>Engrais</th>
                            <th>Quantité</th>
                            <th style="text-align: center;">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php
$interventions->reset();
while ($intervention = $interventions->fetchArray(SQLITE3_ASSOC)): ?>
                        <tr>
                            <td><span style="font-weight: 600; color: var(--primary-color);">
                                    <?= htmlspecialchars($intervention["parcelle_annee_culturale"]); ?>
                                </span></td>
                            <td>
                                <?= htmlspecialchars($intervention["parcelle_nom"]); ?>
                            </td>
                            <td>
                                <?= htmlspecialchars($intervention["parcelle_culture"]); ?>
                            </td>
                            <td>
                                <?= htmlspecialchars($intervention["parcelle_ilot_ou_x"]); ?>
                            </td>
                            <td>
                                <?= htmlspecialchars($intervention["parcelle_parcelle_ou_y"]); ?>
                            </td>
                            <td>
                                <?php echo date('d/m/Y', strtotime($intervention["date"])); ?>
                            </td>
                            <td>
                                <?= htmlspecialchars($intervention["engrais_nom"]); ?>
                            </td>
                            <td>
                                <?= htmlspecialchars($intervention["quantite"]); ?>
                                <?= htmlspecialchars($intervention["engrais_unite"]); ?>
                            </td>
                            <td style="text-align: right;">
                                <div style="display: flex; gap: 0.5rem; justify-content: flex-end;">
                                    <button class="secondary"
                                        onclick="showUpdateForm(<?= htmlspecialchars(json_encode($intervention, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP), ENT_QUOTES, 'UTF-8'); ?>)">Modifier</button>
                                    <form method="post" style="display:inline;">
                                        <input type="hidden" name="action" value="delete">
                                        <input type="hidden" name="id" value="<?= htmlspecialchars($intervention["id"]); ?>">
                                        <button type="submit" class="danger"
                                            onclick="return confirm('Supprimer cette intervention ?');">Supprimer</button>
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

        <!-- Modal de modification -->
        <div id="updateFormBackdrop"
            style="display:none; position: fixed; inset: 0; background: rgba(0,0,0,0.5); z-index: 1000; align-items: center; justify-content: center;">
            <div class="card" style="width: 100%; max-width: 700px; margin: 2rem;">
                <h3>Modifier l'intervention</h3>
                <form method="post">
                    <input type="hidden" name="action" value="update">
                    <input type="hidden" name="id" id="update_id">

                    <div
                        style="display: grid; grid-template-columns: 1fr 1fr; gap: 1rem; width: 100%; margin-bottom: 1rem;">
                        <div>
                            <label style="font-size: 0.8rem; font-weight: 600;">Parcelle</label>
                            <select name="parcelle_id" id="update_parcelle_id" required style="width:100%;">
                                <?php
$parcelles->reset();
while ($parcelle = $parcelles->fetchArray(SQLITE3_ASSOC)): ?>
                                <option value="<?= htmlspecialchars($parcelle["id"]); ?>">
                                    <?= htmlspecialchars($parcelle["nom"]); ?> (<?= htmlspecialchars($parcelle["surface"]); ?> ha <?= htmlspecialchars($parcelle["culture"]); ?> <?= htmlspecialchars($parcelle["annee_culturale"]); ?>)
                                </option>
                                <?php
endwhile; ?>
                            </select>
                        </div>
                        <div>
                            <label style="font-size: 0.8rem; font-weight: 600;">Engrais</label>
                            <select name="engrais_id" id="update_engrais_id" required style="width:100%;">
                                <?php
$engrais->reset();
while ($eng = $engrais->fetchArray(SQLITE3_ASSOC)): ?>
                                <option value="<?= htmlspecialchars($eng["id"]); ?>">
                                    <?= htmlspecialchars($eng["nom"]); ?> (<?= htmlspecialchars($eng["unite"]); ?>)
                                </option>
                                <?php
endwhile; ?>
                            </select>
                        </div>
                    </div>

                    <div style="display: grid; grid-template-columns: repeat(3, 1fr); gap: 1rem; width: 100%; margin-bottom: 1.5rem;">
                        <div>
                            <label style="font-size: 0.8rem; font-weight: 600;">Date</label>
                            <input type="date" name="date" id="update_date" required style="width:100%;">
                        </div>
                        <div>
                            <label style="font-size: 0.8rem; font-weight: 600;">Quantité</label>
                            <input type="number" name="quantite" id="update_quantite" step="0.01" required
                                style="width:100%;">
                        </div>
                    </div>

                    <div style="display: flex; justify-content: flex-end; gap: 1rem; width: 100%;">
                        <button type="button" class="secondary" onclick="hideUpdateForm()">Annuler</button>
                        <input type="submit" value="Enregistrer les modifications">
                    </div>
                </form>
            </div>
        </div>
    </div>

    <script>
        function showUpdateForm(intervention) {
            document.getElementById('updateFormBackdrop').style.display = 'flex';
            document.getElementById('update_id').value = intervention.id;
            document.getElementById('update_parcelle_id').value = intervention.parcelle_id;
            document.getElementById('update_engrais_id').value = intervention.engrais_id;
            document.getElementById('update_date').value = intervention.date;
            document.getElementById('update_quantite').value = intervention.quantite;
        }

        function hideUpdateForm() {
            document.getElementById('updateFormBackdrop').style.display = 'none';
        }
    </script>
</body>

</html>
