<?php
require_once "includes/security.php";
require_once "includes/db.php";

if (!isset($_SESSION["user_id"])) {
    header("Location: login.php");
    exit();
}

$db = getDB();

// Fonction pour nettoyer les entrées
function clean_input($data)
{
    $data = trim($data);
    $data = stripslashes($data);
    $data = htmlspecialchars($data);
    return $data;
}

// Traitement du formulaire (CSRF vérifié, validation des formats)
handle_post("parcelles.php", function () use ($db) {
    $action = $_POST["action"] ?? "";

    if ($action === "create" || $action === "update") {
        $nom = clean_input(post_text("nom", "Le nom de la parcelle"));
        $annee_max = (int) date("Y") + 2;
        $annee_culturale = require_int($_POST["annee_culturale"] ?? "", "L'année culturale", 2000, $annee_max);
        $ilot = require_int($_POST["ilot"] ?? "", "Le n° d'îlot", 1, 99999);
        $parcelle = require_int($_POST["parcelle"] ?? "", "Le n° de parcelle", 1, 99999);
        $surface = require_decimal($_POST["surface"] ?? "", "La surface (ha)", 0, 10000, true);
        $culture = clean_input(post_text("culture", "La culture"));

        if ($action === "create") {
            $stmt = $db->prepare(
                "INSERT INTO parcelles (nom, annee_culturale, ilot, parcelle, surface, culture) VALUES (:nom, :annee_culturale, :ilot, :parcelle, :surface, :culture)",
            );
        } else {
            $id = require_existing_id($db, "parcelles", $_POST["id"] ?? "", "La parcelle");
            $stmt = $db->prepare(
                "UPDATE parcelles SET nom = :nom, annee_culturale = :annee_culturale, ilot = :ilot, parcelle = :parcelle, surface = :surface, culture = :culture WHERE id = :id",
            );
            $stmt->bindValue(":id", $id, SQLITE3_INTEGER);
        }
        $stmt->bindValue(":nom", $nom, SQLITE3_TEXT);
        $stmt->bindValue(":annee_culturale", $annee_culturale, SQLITE3_INTEGER);
        $stmt->bindValue(":ilot", $ilot, SQLITE3_INTEGER);
        $stmt->bindValue(":parcelle", $parcelle, SQLITE3_INTEGER);
        $stmt->bindValue(":surface", $surface, SQLITE3_FLOAT);
        $stmt->bindValue(":culture", $culture, SQLITE3_TEXT);
        $stmt->execute();
    } elseif ($action === "delete") {
        $id = require_existing_id($db, "parcelles", $_POST["id"] ?? "", "La parcelle");
        $stmt = $db->prepare("DELETE FROM parcelles WHERE id = :id");
        $stmt->bindValue(":id", $id, SQLITE3_INTEGER);
        $stmt->execute();
    }
});

// Récupération des parcelles
$parcelles = $db->query("SELECT * FROM parcelles");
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
                <h2 style="margin:0; font-size: 1.25rem;">AgriRec</h2>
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
<?= csrf_field(); ?>
            <button class="danger">Déconnexion</button>
        </form>
    </header>

    <div class="container">
        <?= flash_render(); ?>
        <div style="margin-bottom: 2rem;">
            <h1>Gestion des parcelles</h1>
            <p style="color: var(--text-muted);">Répertoriez vos parcelles, leurs surfaces et les cultures en place.</p>
        </div>

        <section class="card">
            <h3>Ajouter une parcelle</h3>
            <form method="post">
<?= csrf_field(); ?>
                <input type="hidden" name="action" value="create">
                <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 1rem; width: 100%;">
                    <div>
                        <label style="display:block; font-size: 0.8rem; font-weight: 600; margin-bottom: 0.25rem;">Nom de la parcelle</label>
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
                        <label style="display:block; font-size: 0.8rem; font-weight: 600; margin-bottom: 0.25rem;">N° Ilot</label>
                        <input type="number" name="ilot" step="1" placeholder="ex: 12" required style="width:100%;">
                    </div>
                    <div>
                        <label style="display:block; font-size: 0.8rem; font-weight: 600; margin-bottom: 0.25rem;">N° Parcelle</label>
                        <input type="text" name="parcelle" placeholder="ex: 1" required style="width:100%;" autofocus>
                    </div>
                </div>
                <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 1rem; width: 100%; margin-top: 1rem;">
                    <div>
                        <label style="display:block; font-size: 0.8rem; font-weight: 600; margin-bottom: 0.25rem;">Surface (ha)</label>
                        <input type="number" name="surface" step="0.01" placeholder="ex: 5.42" required style="width:100%;">
                    </div>
                    <div>
                        <label style="display:block; font-size: 0.8rem; font-weight: 600; margin-bottom: 0.25rem;">Culture</label>
                        <input type="text" id="culture" name="culture" placeholder="ex: Blé" required style="width:100%;"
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
                            <th>N°Ilot</th>
                            <th>N°Parcelle</th>
                            <th>Surface (ha)</th>
                            <th>Culture</th>
                            <th style="text-align: center;">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php while ($parcelle = $parcelles->fetchArray(SQLITE3_ASSOC)): ?>
                        <tr>
                            <td style="font-weight: 600;"><?= htmlspecialchars($parcelle["nom"]); ?></td>
                            <td><?= htmlspecialchars($parcelle["annee_culturale"]); ?></td>
                            <td><?= htmlspecialchars($parcelle["ilot"]); ?></td>
                            <td><?= htmlspecialchars($parcelle["parcelle"]); ?></td>
                            <td><?= htmlspecialchars($parcelle["surface"]); ?> ha</td>
                            <td><?= htmlspecialchars($parcelle["culture"]); ?></td>
                            <td style="text-align: right;">
                                <div style="display: flex; gap: 0.5rem; justify-content: flex-end;">
                                    <button class="secondary"
                                        onclick="showUpdateForm(<?= htmlspecialchars(json_encode($parcelle)); ?>)">Modifier</button>
                                    <form method="post" style="display:inline;">
<?= csrf_field(); ?>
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
<?= csrf_field(); ?>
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
                            <label style="display:block; font-size: 0.8rem; font-weight: 600; margin-bottom: 0.25rem;">N°Ilot</label>
                            <input type="number" name="ilot" id="update_ilot" step="1" required style="width:auto;">
                        </div>
                        <div>
                            <label style="display:block; font-size: 0.8rem; font-weight: 600; margin-bottom: 0.25rem;">N°Parcelle</label>
                            <input type="number" name="parcelle" id="update_parcelle" step="1" required style="width:auto;">
                        </div>
                    </div>

                    <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 1rem; width: 100%; margin-bottom: 1rem;">
                        <div>
                            <label style="display:block; font-size: 0.8rem; font-weight: 600; margin-bottom: 0.25rem;">Surface</label>
                            <input type="number" name="surface" id="update_surface" step="0.01" required style="width:auto;">
                        </div>
                        <div>
                            <label style="display:block; font-size: 0.8rem; font-weight: 600; margin-bottom: 0.25rem;">Culture</label>
                            <input type="text" name="culture" id="update_culture" required style="width:auto;"
                            onkeyup="if(this.value.length>=2)this.setAttribute('list','listecultures');"
                            onkeydown="if(this.value.length<2||event.keyCode==8)this.removeAttribute('list');"
                            onblur="fillFromCulture('update_culture')">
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
            document.getElementById('update_ilot').value = parcelle.ilot;
            document.getElementById('update_parcelle').value = parcelle.parcelle;
            document.getElementById('update_surface').value = parcelle.surface;
            document.getElementById('update_culture').value = htmlSpecialCharsDecode(parcelle.culture);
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
    </script>
</body>

</html>
