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



if ($_SERVER["REQUEST_METHOD"] === "POST") {
    if (isset($_POST["action"])) {
        switch ($_POST["action"]) {
            case "create":
                $nom = clean_input($_POST["nom"] ?? '' );
                $unite_emballage = clean_input($_POST["unite_emballage"] ?? '' );
                $type_produit = clean_input($_POST["type_produit"] ?? '' );
                $destination_produit = clean_input($_POST["destination_produit"] ?? '' );
                $amm = clean_input($_POST["amm"] ?? 0 );
                $substances_actives = clean_input($_POST["substances_actives"] ?? '' );
                $actif = (int)($_POST["actif"] ?? 0 );

                if(!$stmt = $db->prepare(
                    "INSERT INTO produits_phytosanitaires (date_creation, user_id_creation, nom, unite_emballage, destination_produit, type_produit, amm, substances_actives, actif) VALUES (CURRENT_DATE, :user_id, :nom, :unite_emballage, :destination_produit, :type_produit, :amm, :substances_actives, :actif)",
                )) {
                    error_log('AgriRec SQLite create:prepare error (' . basename(__FILE__) . ':' . __LINE__ . ': ' . $db->lastErrorMsg());
                    http_response_code(500);
                    exit('Une erreur interne est survenue. Veuillez réessayer plus tard.');
                }; 
                $stmt->bindValue(":user_id", $user_info['id'], SQLITE3_INTEGER);
                $stmt->bindValue(":nom", $nom, SQLITE3_TEXT);
                $stmt->bindValue(":unite_emballage", $unite_emballage, SQLITE3_TEXT);
                $stmt->bindValue(":destination_produit", $destination_produit, SQLITE3_TEXT);
                $stmt->bindValue(":type_produit", $type_produit, SQLITE3_TEXT);
                $stmt->bindValue(":amm", $amm, SQLITE3_TEXT);
                $stmt->bindValue(":substances_actives", $substances_actives, SQLITE3_TEXT);
                $stmt->bindValue(":actif", $actif, SQLITE3_INTEGER);
                if(!$stmt->execute()) {
                    error_log('AgriRec SQLite execute:prepare error (' . basename(__FILE__) . ':' . __LINE__ . ': ' . $db->lastErrorMsg());
                    http_response_code(500);
                    exit('Une erreur interne est survenue. Veuillez réessayer plus tard.');
                };
                break;

            case "update":
                $id = (int)($_POST["id"] ?? 0 );
                $nom = clean_input($_POST["nom"] ?? '' );
                $unite_emballage = clean_input($_POST["unite_emballage"] ?? '' );
                $type_produit = clean_input($_POST["type_produit"] ?? '' );
                $destination_produit = clean_input($_POST["destination_produit"] ?? '' );
                $amm = clean_input($_POST["amm"] ?? 0 );
                $substances_actives = clean_input($_POST["substances_actives"] ?? '' );
                $actif = (int)($_POST["actif"] ?? 0 );

                if(!$stmt = $db->prepare(
                    "UPDATE produits_phytosanitaires SET date_modification = CURRENT_DATE, user_id_modification = :user_id, nom = :nom, unite_emballage = :unite_emballage, type_produit = :type_produit, destination_produit = :destination_produit, amm = :amm, substances_actives = :substances_actives, actif = :actif WHERE id = :id",
                )) {
                    error_log('AgriRec SQLite update:prepare error (' . basename(__FILE__) . ':' . __LINE__ . ': ' . $db->lastErrorMsg());
                    http_response_code(500);
                    exit('Une erreur interne est survenue. Veuillez réessayer plus tard.');
                };
                $stmt->bindValue(":user_id", $user_info['id'], SQLITE3_INTEGER);
                $stmt->bindValue(":id", $id, SQLITE3_INTEGER);
                $stmt->bindValue(":nom", $nom, SQLITE3_TEXT);
                $stmt->bindValue(":unite_emballage", $unite_emballage, SQLITE3_TEXT);
                $stmt->bindValue(":destination_produit", $destination_produit, SQLITE3_TEXT);
                $stmt->bindValue(":type_produit", $type_produit, SQLITE3_TEXT);
                $stmt->bindValue(":amm", $amm, SQLITE3_TEXT);
                $stmt->bindValue(":substances_actives", $substances_actives, SQLITE3_TEXT);
                $stmt->bindValue(":actif", $actif, SQLITE3_INTEGER);
                if(!$stmt->execute()) {
                    error_log('AgriRec SQLite update:execute error (' . basename(__FILE__) . ':' . __LINE__ . ': ' . $db->lastErrorMsg());
                    http_response_code(500);
                    exit('Une erreur interne est survenue. Veuillez réessayer plus tard.');
                };
                break;

            case "delete":
                $id = (int)($_POST["id"] ?? 0 );

                if(!$stmt = $db->prepare(
                    "DELETE FROM produits_phytosanitaires WHERE id = :id",
                )) {
                    error_log('AgriRec SQLite create:prepare error (' . basename(__FILE__) . ':' . __LINE__ . ': ' . $db->lastErrorMsg());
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
    header("Location: phytosanitaires.php");
    exit();
}

if(!$produits = $db->query("SELECT * FROM produits_phytosanitaires ORDER BY nom")) {
                    error_log('AgriRec SQLite produits:query error (' . basename(__FILE__) . ':' . __LINE__ . ': ' . $db->lastErrorMsg());
                    http_response_code(500);
                    exit('Une erreur interne est survenue. Veuillez réessayer plus tard.');
                };
?>

<!DOCTYPE html>
<html lang="fr">

<head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <title>Catalogue Phytosanitaires - AgriRec</title>
    <link rel="stylesheet" href="includes/style.css" />
</head>

<body>
    <header>
        <div class="logo-area">
            <a href="index.php" style="display: flex; align-items: center; gap: 0.5rem; color: inherit;">
                <img src="assets/logo.png" alt="AgriRec Logo">
                <h2 style="margin:0; font-size: 1.25rem;">AgriRec Bienvenue <?= htmlspecialchars((string)$user_info['username'])?></h2>
            </a>
        </div>
        <nav>
            <ul>
                <li><a href="index.php">Tableau de bord</a></li>
                <li><a href="parcelles.php">Parcelles</a></li>
                <li><a href="interventions_phyto.php">Nouvelle Intervention</a></li>
            </ul>
        </nav>
        <form id="logout" action="logout.php" method="post">
            <button class="danger">Déconnexion</button>
        </form>
    </header>

    <div id="popupProduits" class="popup-produits">
        <div class="popup-header">
            <span>Mise à jour des produits</span>
            <button type="button" onclick="fermerPopupProduits()">×</button>
        </div>

        <iframe id="iframeProduits" title="Mise à jour des produits"></iframe>
    </div>

    <div class="container">
        <div style="margin-bottom: 2rem;">
            <h1>Catalogue Phytosanitaires</h1>
            <p style="color: var(--text-muted);">Gérez votre catalogue de produits de protection des cultures.</p>
        </div>

        <section class="card">
            <div class="flex-inline">
                <h3>Ajouter un produit </h3>
                <a style="margin-left: auto;" href="#" onclick='ouvrirPopupProduits(); return false;' class="button">Mettre à jour la base produits</a>
            </div>
            <form method="post">
                <input type="hidden" name="action" value="create">
                <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 1rem; width: 100%;">
                    <div><label style="display:block; font-size: 0.8rem; font-weight: 600; margin-bottom: 0.25rem;">Nom du produit</label>
                        <input type="text" id="nom_produit" name="nom" placeholder="ex: RoundUp" required style="width:100%;"
                            onkeyup="if(this.value.length>=2)this.setAttribute('list','produitspublics');"
                            onkeydown="if(this.value.length<2||event.keyCode==8)this.removeAttribute('list');"
                            autofocus onblur="fillFromNom()" />
                        <datalist id="produitspublics">
                            <?php
                            $pdo_public_ppp = new PDO('sqlite:' . DB_PUBLIC_PPP);
                            $pdo_public_ppp->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

                            $produitspp = $pdo_public_ppp->query("SELECT id, substances_actives, type_produit, numero_amm, nom_produit FROM produits WHERE type_produit IN ('PPP', 'ADJUVANT', 'MFSC') ORDER BY nom_produit");
                            $produitspp->execute();
                            while ($produitpp = $produitspp->fetch(PDO::FETCH_ASSOC)) {
                                echo "<option data-substancesactives='" . htmlspecialchars($produitpp['substances_actives']) . "' data-typeproduit='" . htmlspecialchars($produitpp['type_produit']) . "' data-amm='" . htmlspecialchars($produitpp['numero_amm']) . "' value='" . htmlspecialchars($produitpp['nom_produit']) . "'>" . htmlspecialchars($produitpp['nom_produit']) . "</option>";
                            }
                            ?>
                        </datalist>
                    </div>
                    <div>
                        <label style="display:block; font-size: 0.8rem; font-weight: 600; margin-bottom: 0.25rem;">N° AMM (7 chiffres)</label>
                        <input type="text" id="amm" name="amm" placeholder="Ex: 2040523" pattern="[0-9]{7}" required style="width:100%;">
                    </div>
                    <div>
                        <label style="display:block; font-size: 0.8rem; font-weight: 600; margin-bottom: 0.25rem;">Type produit</label>
                        <input type="text" id="type_produit" name="type_produit" placeholder="Ex: ADJUVANT" required style="width:100%;">
                    </div>
                    <div>
                        <label style="display:block; font-size: 0.8rem; font-weight: 600; margin-bottom: 0.25rem;">Substances actives</label>
                        <input type="text" id="substances_actives" name="substances_actives" placeholder="Ex: Azoxystrobine 90g/L" required style="width:100%;">
                    </div>
                    
                </div>
                <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 1rem; width: 100%;">
                    <div>
                        <label style="display:block; font-size: 0.8rem; font-weight: 600; margin-bottom: 0.25rem;">Unité d'emballage</label>
                        <input type="text" name="unite_emballage" placeholder="Ex: Litre" required style="width:100%;">
                    </div>
                    <div>
                        <label style="display:block; font-size: 0.8rem; font-weight: 600; margin-bottom: 0.25rem;">Destination du produit</label>
                        <select name="destination_produit" required style="width:100%;">
                            <option value="plein">Plein champ</option>
                            <option value="trtsem">Traitement de semences</option>
                            <option value="semtrts">Semences traitées</option>
                        </select>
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
                    <input type="submit" value="Enregistrer le produit">
                </div>
            </form>
        </section>

        <section>
            <h3>Catalogue des produits</h3>
            <div class="table-container">
                <table>
                    <thead>
                        <tr>
                            <th>Nom</th>
                            <th>Unité</th>
                            <th>Destination</th>
                            <th>Type produit</th>
                            <th>AMM</th>
                            <th>Substances actives</th>
                            <th>Actif</th>
                            <th style="text-align: center;">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php 
                        $produit = [];
                        while ($produit = $produits->fetchArray(SQLITE3_ASSOC)): 
                            
                            switch ($produit["destination_produit"]) {
                                case 'plein':
                                    $destination_produit = 'plein champ';
                                    break;
                                case 'trtsem':
                                    $destination_produit = 'traitement de semences';
                                    break;
                                case 'semtrts':
                                    $destination_produit = 'semences traitées';
                                    break;
                            } ?>
                        <tr>
                            <td style="font-weight: 600;">
                                <?= htmlspecialchars((string)$produit["nom"]); ?>
                            </td>
                            <td style="color: var(--text-muted);">
                                <?= htmlspecialchars((string)$produit["unite_emballage"]); ?>
                            </td>
                            <td style="color: var(--text-muted);">
                                <?= htmlspecialchars((string)$destination_produit); ?>
                            </td>
                            <td style="color: var(--text-muted);">
                                <?= htmlspecialchars((string)$produit["type_produit"]); ?>
                            </td>
                            <td><?= htmlspecialchars((string)$produit["amm"]); ?></td>
                            <td><div style="display: flex; flex-direction: column; gap: 0.5rem;">
                                    <?php $substances_activeArray = explode('|', $produit["substances_actives"]);
                                        foreach ($substances_activeArray as $substance_active) { ?>
                                            <div style="background: #f1f3f5; padding: 0.25rem; border-radius: 8px; font-size: 0.85rem;">
                                                <small style="color: var(--text-muted);">
                                                <?= htmlspecialchars((string)$substance_active); ?></small>
                                            </div><?php } ?>
                                </div>
                            </td>
                            <td><?= htmlspecialchars((int)$produit["actif"]); ?></td>
                            <td style="text-align: center;">
                                <div>
                                    <button class="secondary"
                                        onclick='showUpdateForm(<?= htmlspecialchars(json_encode($produit, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP), ENT_QUOTES, "UTF-8"); ?>)'>Modifier</button>
                                    <form method="post" style="display:inline;">
                                        <input type="hidden" name="action" value="delete">
                                        <input type="hidden" name="id" value="<?= htmlspecialchars($produit["id"]); ?>">
                                        <button type="submit" class="danger"
                                            onclick="return confirm('Supprimer ce produit ?');">Supprimer</button>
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
            <div class="card" style="width: 100%; max-width: 600px; margin: 2rem;">
                <h3>Modifier le produit</h3>
                <form method="post">
                    <input type="hidden" name="action" value="update">
                    <input type="hidden" name="id" id="update_id">

                    <div style="width: 100%; margin-bottom: 1rem;">
                        <label
                            style="display:block; font-size: 0.8rem; font-weight: 600; margin-bottom: 0.25rem;">Nom</label>
                        <input type="text" name="nom" id="update_nom" required style="width:100%;">
                    </div>

                    <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 1rem; width: 100%; margin-bottom: 1.5rem;">
                        <div>
                            <label
                                style="display:block; font-size: 0.8rem; font-weight: 600; margin-bottom: 0.25rem;">Unité</label>
                            <input type="text" name="unite_emballage" id="update_unite_emballage" required
                                style="width:100%;">
                        </div>
                        <div>
                            <label style="display:block; font-size: 0.8rem; font-weight: 600; margin-bottom: 0.25rem;">Destination du produit</label>
                            <select name="destination_produit" style="width:100%;" id=update_destination_produit required>
                                <option value="plein">Plein champ</option>
                                <option value="trtsem">Traitement de semences</option>
                                <option value="semtrts">Semences traitées</option>
                            </select>
                        </div>
                        <div>
                            <label
                                style="display:block; font-size: 0.8rem; font-weight: 600; margin-bottom: 0.25rem;">Type produit</label>
                            <input type="text" name="type_produit" id="update_type_produit" required
                                style="width:100%;">
                        </div>
                        <div>
                            <label
                                style="display:block; font-size: 0.8rem; font-weight: 600; margin-bottom: 0.25rem;">AMM</label>
                            <input type="text" name="amm" id="update_amm" required style="width:100%;">
                        </div>
                        <div>
                            <label
                                style="display:block; font-size: 0.8rem; font-weight: 600; margin-bottom: 0.25rem;">Substances actives</label>
                            <input type="text" name="substances_actives" id="update_substances_actives" required style="width:100%;">
                        </div>
                        <div>
                            <label style="display:block; font-size: 0.8rem; font-weight: 600; margin-bottom: 0.25rem;">Actif</label>
                                <select name="actif" id="update_actif" required style="width:100%;">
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
      function showUpdateForm(produit) {
        document.getElementById('updateFormBackdrop').style.display = 'flex';
        document.getElementById('update_id').value = produit.id;
        document.getElementById('update_nom').value = htmlSpecialCharsDecode(produit.nom);
        document.getElementById('update_unite_emballage').value = produit.unite_emballage;
        document.getElementById('update_destination_produit').value = produit.destination_produit;
        document.getElementById('update_type_produit').value = produit.type_produit;
        document.getElementById('update_amm').value = produit.amm;
        document.getElementById('update_substances_actives').value = produit.substances_actives;
        document.getElementById('update_actif').value = produit.actif;
      }

      function hideUpdateForm() {
        document.getElementById('updateFormBackdrop').style.display = 'none';
      }

      window.addEventListener("message", function(event) {
        if (event.origin !== window.location.origin) return;

        if (event.data === "produits_termines") {
            window.location.reload();
        }
      });

      function ouvrirPopupProduits() {
        document.getElementById("popupProduits").style.display = "block";

        document.getElementById("iframeProduits").src = "produits-publics.php";
      }

      function fermerPopupProduits() {
        document.getElementById("popupProduits").style.display = "none";
      }

      function fillFromNom() {
        const nom_produit = document.getElementById('nom_produit').value;
        const datalist = document.getElementById('produitspublics');

        const produit = Array.from(datalist.options).find(
          option => option.value === nom_produit
        );
        if (!produit) {
          return;
        }

        document.getElementById('type_produit').value = produit.dataset.typeproduit || '';
        document.getElementById('amm').value = produit.dataset.amm || '';
        document.getElementById('substances_actives').value = produit.dataset.substancesactives || '';
      }
    </script>
</body>

</html>
