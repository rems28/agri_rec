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
    error_log('AgriRec SQLite user:prepare error (intervenants.php:18): ' . $db->lastErrorMsg());
    http_response_code(500);
    exit('Une erreur interne est survenue. Veuillez réessayer plus tard.');}

$user_stmt->bindValue(':user_id', $_SESSION['user_id'], SQLITE3_INTEGER);
$user_result = $user_stmt->execute();
if(!$user_result) {
    error_log('AgriRec SQLite user:execute error (intervenants.php:25): ' . $db->lastErrorMsg());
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


// Traitement du formulaire
if ($_SERVER["REQUEST_METHOD"] === "POST") {
    if (isset($_POST["action"])) {
        switch ($_POST["action"]) {
            case "create":
                $nom = clean_input($_POST["nom"] ?? '' );
                $annee_culturale = (int)($_POST["annee_culturale"] ?? 0 );
                $ilot_ou_x = (float)($_POST["ilot_ou_x"] ?? 0 );
                $parcelle_ou_y = (float)($_POST["parcelle_ou_y"] ?? 0 );
                $surface = (float)($_POST["surface"] ?? 0 );
                $culture = clean_input($_POST["culture"] ?? '' );
                $parcelle_type = clean_input($_POST["parcelle_type"] ?? '' );
                $actif = (int)($_POST["actif"] ?? 0 );

                if(!$stmt = $db->prepare(
                    "INSERT INTO parcelles (date_creation, user_id_creation, nom, annee_culturale, ilot_ou_x, parcelle_ou_y, surface, culture, parcelle_type, actif) VALUES (CURRENT_DATE, :user_id, :nom, :annee_culturale, :ilot_ou_x, :parcelle_ou_y, :surface, :culture, :parcelle_type, :actif)",
                )) {
                    error_log('AgriRec SQLite create:prepare error (' . basename(__FILE__) . ':' . __LINE__ . ': ' . $db->lastErrorMsg());
                    http_response_code(500);
                    exit('Une erreur interne est survenue. Veuillez réessayer plus tard.');
                };
                $stmt->bindValue(":user_id", $user_info['id'], SQLITE3_INTEGER);
                $stmt->bindValue(":nom", $nom, SQLITE3_TEXT);
                $stmt->bindValue(":annee_culturale", $annee_culturale, SQLITE3_INTEGER);
                $stmt->bindValue(":ilot_ou_x", $ilot_ou_x, SQLITE3_FLOAT);
                $stmt->bindValue(":parcelle_ou_y", $parcelle_ou_y, SQLITE3_FLOAT);
                $stmt->bindValue(":surface", $surface, SQLITE3_FLOAT);
                $stmt->bindValue(":culture", $culture, SQLITE3_TEXT);
                $stmt->bindValue(":parcelle_type", $parcelle_type, SQLITE3_TEXT);
                $stmt->bindValue(":actif", $actif, SQLITE3_INTEGER);
                if(!$stmt->execute())  {
                    error_log('AgriRec SQLite create:execute error (' . basename(__FILE__) . ':' . __LINE__ . ': ' . $db->lastErrorMsg());
                    http_response_code(500);
                    exit('Une erreur interne est survenue. Veuillez réessayer plus tard.');
                };
                break;

            case "update":
                $id = (int)($_POST["id"] ?? 0 );
                $nom = clean_input($_POST["nom"] ?? '' );
                $annee_culturale = (int)($_POST["annee_culturale"] ?? 0 );
                $ilot_ou_x = (float)($_POST["ilot_ou_x"] ?? 0 );
                $parcelle_ou_y = (float)($_POST["parcelle_ou_y"] ?? 0 );
                $surface = (float)($_POST["surface"] ?? 0 );
                $culture = clean_input($_POST["culture"] ?? '' );
                $parcelle_type = clean_input($_POST["parcelle_type"] ?? '' );
                $actif = (int)($_POST["actif"] ?? 0 );

                if(!$stmt = $db->prepare(
                    "UPDATE parcelles SET date_modification = CURRENT_DATE, user_id_modification = :user_id, nom = :nom, annee_culturale = :annee_culturale, ilot_ou_x = :ilot_ou_x, parcelle_ou_y = :parcelle_ou_y, surface = :surface, culture = :culture, parcelle_type = :parcelle_type, actif = :actif 
                            WHERE id = :id AND user_id_creation IN (
                                SELECT id FROM users WHERE telepac = (SELECT telepac FROM users WHERE id = :user_id))"
                )) {
                    error_log('AgriRec SQLite update:prepare error (' . basename(__FILE__) . ':' . __LINE__ . ': ' . $db->lastErrorMsg());
                    http_response_code(500);
                    exit('Une erreur interne est survenue. Veuillez réessayer plus tard.');
                };
                $stmt->bindValue(":id", $id, SQLITE3_INTEGER);
                $stmt->bindValue(":user_id", $user_info['id'], SQLITE3_INTEGER);
                $stmt->bindValue(":nom", $nom, SQLITE3_TEXT);
                $stmt->bindValue(":annee_culturale", $annee_culturale, SQLITE3_INTEGER);
                $stmt->bindValue(":ilot_ou_x", $ilot_ou_x, SQLITE3_FLOAT);
                $stmt->bindValue(":parcelle_ou_y", $parcelle_ou_y, SQLITE3_FLOAT);
                $stmt->bindValue(":surface", $surface, SQLITE3_FLOAT);
                $stmt->bindValue(":culture", $culture, SQLITE3_TEXT);
                $stmt->bindValue(":parcelle_type", $parcelle_type, SQLITE3_TEXT);
                $stmt->bindValue(":actif", $actif, SQLITE3_INTEGER);
                if(!$stmt->execute()) {
                    error_log('AgriRec SQLite update:execute error (' . basename(__FILE__) . ':' . __LINE__ . ': ' . $db->lastErrorMsg());
                    http_response_code(500);
                    exit('Une erreur interne est survenue. Veuillez réessayer plus tard.');
                };
                break;

            case "delete":
                $id = (int)($_POST["id"] ?? 0 );

                if(!$stmt = $db->prepare("DELETE FROM parcelles
                                            WHERE id = :id
                                            AND user_id_creation IN (
                                                SELECT id FROM users
                                                WHERE telepac = (SELECT telepac FROM users WHERE id = :user_id))")) {
                    error_log('AgriRec SQLite delete:prepare error (' . basename(__FILE__) . ':' . __LINE__ . ': ' . $db->lastErrorMsg());
                    http_response_code(500);
                    exit('Une erreur interne est survenue. Veuillez réessayer plus tard.');
                };
                $stmt->bindValue(":id", $id, SQLITE3_INTEGER);
                $stmt->bindValue(":user_id", $user_info['id'], SQLITE3_INTEGER);
                if(!$stmt->execute())  {
                    error_log('AgriRec SQLite delete:execute error (' . basename(__FILE__) . ':' . __LINE__ . ': ' . $db->lastErrorMsg());
                    http_response_code(500);
                    exit('Une erreur interne est survenue. Veuillez réessayer plus tard.');
                };
                break;
        }
    }
    header("Location: parcelles.php");
    exit();
}

// Récupération des parcelles

if(!$parcelles_stmt = $db->prepare("
    SELECT p.*
    FROM parcelles p
    JOIN users u ON p.user_id_creation = u.id
    WHERE u.telepac = (
          SELECT telepac
          FROM users
          WHERE id = :current_user_id
      )
    ORDER BY p.annee_culturale DESC, p.nom
"))  {
                    error_log('AgriRec SQLite parcelle:prepare error (intervenants.php:145): ' . $db->lastErrorMsg());
                    http_response_code(500);
                    exit('Une erreur interne est survenue. Veuillez réessayer plus tard.');}

$parcelles_stmt->bindValue(':current_user_id', (int) $user_info['id'], SQLITE3_INTEGER);

if(!$parcelles = $parcelles_stmt->execute())  {
                    error_log('AgriRec SQLite parcelles:execute error (intervenants.php:162): ' . $db->lastErrorMsg());
                    http_response_code(500);
                    exit('Une erreur interne est survenue. Veuillez réessayer plus tard.');}
?>

<!DOCTYPE html>
<html lang="fr">

<head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <title>Gestion des parcelles - AgriRec</title>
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
                <li><a href="engrais.php">Engrais</a></li>
                <li><a href="phytosanitaires.php">Phyto</a></li>
                <li><a href="intervenants.php">Intervenants externes</a></li>
            </ul>
        </nav>
        <form id="logout" action="logout.php" method="post">
            <button class="danger">Déconnexion</button>
        </form>
    </header>

    <div class="container">
        <div style="margin-bottom: 2rem;">
            <h1>Gestion des parcelles / lieux de traitements</h1>
            <p style="color: var(--text-muted);">Répertoriez vos parcelles, leurs surfaces et les cultures en place.</p>
        </div>

        <section class="card">
            <h3>Ajouter une parcelle / un lieu</h3>
            <form method="post">
                <input type="hidden" name="action" value="create">
                <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 1rem; width: 100%;">
                    <div>
                        <label style="display:block; font-size: 0.8rem; font-weight: 600; margin-bottom: 0.25rem;">Nom de la parcelle / du lieu</label>
                        <input type="text" name="nom" placeholder="ex: La Grande Plaine" required style="width:100%;" autofocus>
                    </div>
                </div>
                <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 1rem; width: 100%;">
                    <div>
                        <label style="display:block; font-size: 0.8rem; font-weight: 600; margin-bottom: 0.25rem;">Année culturale</label>
                        <input type="text" name="annee_culturale" value="<?php echo date("Y") + 1; ?>" required style="width:100%;">
                    </div>
                </div>
                <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 1rem; width: 100%;">
                    <div>
                        <label style="display:block; font-size: 0.8rem; font-weight: 600; margin-bottom: 0.25rem;">N° ilot ou longitude GPS (Décimal)</label>
                        <input type="number" name="ilot_ou_x" step="0.000000000000001" placeholder="ex: 12 ou 1.213245" required style="width:100%;">
                    </div>
                    <div>
                        <label style="display:block; font-size: 0.8rem; font-weight: 600; margin-bottom: 0.25rem;">N° parcelle ou latitude GPS (Décimal)</label>
                        <input type="number" name="parcelle_ou_y" step="0.000000000000001" placeholder="ex: 1 ou 48.46897" required style="width:100%;">
                    </div>
                </div>
                <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 1rem; width: 100%; margin-top: 1rem;">
                    <div>
                        <label style="display:block; font-size: 0.8rem; font-weight: 600; margin-bottom: 0.25rem;">Surface (ha)</label>
                        <input type="number" name="surface" step="0.01" placeholder="ex: 5.42" style="width:100%;">
                    </div>
                    <div>
                        <label style="display:block; font-size: 0.8rem; font-weight: 600; margin-bottom: 0.25rem;">Culture</label>
                        <input type="text" id="culture" name="culture" placeholder="ex: Blé" style="width:100%;"
                            onkeyup="if(this.value.length>=2)this.setAttribute('list','listecultures');"
                            onkeydown="if(this.value.length<2||event.keyCode==8)this.removeAttribute('list');"
                            onblur="fillFromCulture('culture')" />
                        <datalist id="listecultures">
                            <?php
                            foreach ($listecultures as $nomculture) {
                                echo "<option value='" . htmlspecialchars($nomculture) . "'>" . htmlspecialchars($nomculture) . "</option>";
                            }
                            ?>
                        </datalist>
                    </div>
                    <div>
                        <label style="display:block; font-size: 0.8rem; font-weight: 600; margin-bottom: 0.25rem;">Parcelle ou lieu</label>
                        <select name="parcelle_type" style="width:100%;">
                            <option value="parcelle">parcelle</option>
                            <option value="lieu">lieu</option>
                        </select>
                    </div>
                    <div>
                        <label style="display:block; font-size: 0.8rem; font-weight: 600; margin-bottom: 0.25rem;">Actif</label>
                            <select name="actif" style="width:100%;">
                                <option value="1">Oui</option>
                                <option value="0">Non</option>
                            </select>
                    </div>
                </div>
                <div style="margin-top: 1.5rem; text-align: right; width: 100%;">
                    <input type="submit" value="Ajouter la parcelle">
                </div>
            </form>
        </section>

        <section>
            <h3>Liste des parcelles</h3>
            <div class="table-container">
                <table>
                    <thead>
                        <tr>
                            <th>Nom</th>
                            <th>Année culturale</th>
                            <th>N°Ilot ou longitude GPS (Décimal)</th>
                            <th>N°Parcelle ou latitude GPS (Décimal)</th>
                            <th>Surface (ha)</th>
                            <th>Culture</th>
                            <th>Type</th>
                            <th>Actif</th>
                            <th style="text-align: center;">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php while ($parcelle = $parcelles->fetchArray(SQLITE3_ASSOC)): ?>
                        <tr>
                            <td style="font-weight: 600;"><?= htmlspecialchars($parcelle["nom"]); ?></td>
                            <td><?= htmlspecialchars($parcelle["annee_culturale"]); ?></td>
                            <td><?= htmlspecialchars($parcelle["ilot_ou_x"]); ?></td>
                            <td><?= htmlspecialchars($parcelle["parcelle_ou_y"]); ?></td>
                            <td><?= htmlspecialchars($parcelle["surface"]); ?> ha</td>
                            <td><?= htmlspecialchars($parcelle["culture"]); ?></td>
                            <td><?= htmlspecialchars($parcelle["parcelle_type"]); ?></td>
                            <td><?= htmlspecialchars($parcelle["actif"]); ?></td>
                            <td style="text-align: right;">
                                <div style="display: flex; gap: 0.5rem; justify-content: flex-end;">
                                    <button class="secondary"
                                        onclick='showUpdateForm(<?= htmlspecialchars(json_encode($parcelle, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP), ENT_QUOTES, "UTF-8"); ?>)'>Modifier</button>
                                    <form method="post" style="display:inline;">
                                        <input type="hidden" name="action" value="delete">
                                        <input type="hidden" name="id" value="<?= htmlspecialchars($parcelle["id"]); ?>">
                                        <button type="submit" class="danger"
                                            onclick="return confirm('Êtes-vous sûr de vouloir supprimer cette parcelle ?');">Supprimer</button>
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
                <h3>Modifier la parcelle</h3>
                <form method="post">
                    <input type="hidden" name="action" value="update">
                    <input type="hidden" name="id" id="update_id">

                    <div style="width: 100%; margin-bottom: 1rem;">
                        <label style="display:block; font-size: 0.8rem; font-weight: 600; margin-bottom: 0.25rem;">Nom</label>
                        <input type="text" name="nom" id="update_nom" required style="width:100%;">
                    </div>

                    <div style="width: 100%; margin-bottom: 1rem;">
                        <label style="display:block; font-size: 0.8rem; font-weight: 600; margin-bottom: 0.25rem;">Année culturale</label>
                        <input type="text" name="annee_culturale" id="update_annee_culturale" required style="width:auto;">
                    </div>

                    <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 1rem; width: 100%; margin-bottom: 1rem;">
                        <div>
                            <label style="display:block; font-size: 0.8rem; font-weight: 600; margin-bottom: 0.25rem;">N°Ilot ou longitude GPS (Décimal)</label>
                            <input type="number" name="ilot_ou_x" id="update_ilot_ou_x" step="0.000000000000001" required style="width:auto;">
                        </div>
                        <div>
                            <label style="display:block; font-size: 0.8rem; font-weight: 600; margin-bottom: 0.25rem;">N°Parcelle ou latitude GPS (Décimal)</label>
                            <input type="number" name="parcelle_ou_y" id="update_parcelle_ou_y" step="0.000000000000001" required style="width:auto;">
                        </div>
                    </div>

                    <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 1rem; width: 100%; margin-bottom: 1rem;">
                        <div>
                            <label style="display:block; font-size: 0.8rem; font-weight: 600; margin-bottom: 0.25rem;">Surface</label>
                            <input type="number" name="surface" id="update_surface" step="0.01" style="width:auto;">
                        </div>
                        <div>
                            <label style="display:block; font-size: 0.8rem; font-weight: 600; margin-bottom: 0.25rem;">Culture</label>
                            <input type="text" name="culture" id="update_culture" style="width:auto;"
                            onkeyup="if(this.value.length>=2)this.setAttribute('list','listecultures');"
                            onkeydown="if(this.value.length<2||event.keyCode==8)this.removeAttribute('list');"
                            onblur="fillFromCulture('update_culture')">
                        </div>
                        <div>
                            <label style="display:block; font-size: 0.8rem; font-weight: 600; margin-bottom: 0.25rem;">Parcelle ou lieu</label>
                            <select name="parcelle_type" id="update_parcelle_type" style="width:100%;">
                                <option value="parcelle">parcelle</option>
                                <option value="lieu">lieu</option>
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
        function showUpdateForm(parcelle) {
            document.getElementById('updateFormBackdrop').style.display = 'flex';
            document.getElementById('update_id').value = parcelle.id;
            document.getElementById('update_nom').value = htmlSpecialCharsDecode(parcelle.nom);
            document.getElementById('update_annee_culturale').value = parcelle.annee_culturale;
            document.getElementById('update_ilot_ou_x').value = parcelle.ilot_ou_x;
            document.getElementById('update_parcelle_ou_y').value = parcelle.parcelle_ou_y;
            document.getElementById('update_surface').value = parcelle.surface;
            document.getElementById('update_culture').value = htmlSpecialCharsDecode(parcelle.culture);
            document.getElementById('update_parcelle_type').value = htmlSpecialCharsDecode(parcelle.parcelle_type);
            document.getElementById('update_actif').value = parcelle.actif;
        }

        function hideUpdateForm() {
            document.getElementById('updateFormBackdrop').style.display = 'none';
        }

        function fillFromCulture(nom) {
            const culture = document.getElementById(nom).value;
            const datalist = document.getElementById('listecultures');

            const produit = Array.from(datalist.options).find(
                option => option.value === culture
            );
            if (!produit) {
                return;
            }
        }

        // valider la saisie du type culture à la création ou à la mise à jour
        document.addEventListener('DOMContentLoaded', () => {
            
            const input1 = document.getElementById('culture');
            const input2 = document.getElementById('update_culture');

            // Valeurs autorisées, en minuscules pour une comparaison insensible à la casse
            const valeurs = new Map(
                Array.from(document.querySelectorAll('#listecultures option'),
                        o => [o.value.toLowerCase(), o.value])
            );

            function verifier(the_input) {
                const v = the_input.value.trim();
                if (v === '') {
                    the_input.setCustomValidity('');
                    return;
                }
                const canonique = valeurs.get(v.toLowerCase());
                if (canonique) {
                    the_input.value = canonique;          // "blé" devient "Blé"
                    the_input.setCustomValidity('');
                } else {
                    the_input.setCustomValidity('Choisissez une culture dans la liste');
                }
            }
           
            input1.addEventListener('input', () => input1.setCustomValidity('')); // pas d'erreur pendant la frappe
            input1.addEventListener('change', () => verifier(input1));
            input1.form?.addEventListener('submit', e => {
                verifier(input1);
                if (!input1.checkValidity()) { e.preventDefault(); input1.reportValidity(); }
            });

            input2.addEventListener('input', () => input2.setCustomValidity('')); // pas d'erreur pendant la frappe
            input2.addEventListener('change', () => verifier(input2));
            input2.form?.addEventListener('submit', e => {
                verifier(input2);
                if (!input2.checkValidity()) { e.preventDefault(); input2.reportValidity(); }
            });
        });
    </script>
</body>

</html>
