<?php
session_start();
require_once 'includes/db.php';

// Vérifier si le fichier de base de données existe
if (!file_exists(DB_PATH)) {
    header("Location: install.php");
    exit();}

if (!isset($_SESSION['user_id'])) {
    header('Location: login.php');
    exit;}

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

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (isset($_POST['action'])) {
        switch ($_POST['action']) {
            case 'create':
                $parcelle_id = (int)($_POST['parcelle_id'] ?? 0 );
                $surface_traitee = (float)($_POST['surface_traitee'] ?? 0 );
                $stade = clean_input($_POST['stade'] ?? '' );
                //gérer le cas de l'intervenant vide
                $intervenantId = ($_POST['intervenant_id'] ?? '') !== '' ? (int)$_POST['intervenant_id'] : null;

                $date_debut = clean_input($_POST['date_debut'] ?? '' );
                if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date_debut)) {
                    http_response_code(400);
                    exit('Le format de date est invalide.');
                }
                $heure_debut = clean_input($_POST['heure_debut'] ?? '' );
                if (!preg_match('/^\d{2}:\d{2}$/', $heure_debut)) {
                    http_response_code(400);
                    exit('Le format de date est invalide.');
                }
                $date_fin = clean_input($_POST['date_fin'] ?? '' );
                if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date_fin)) {
                    http_response_code(400);
                    exit('Le format de date est invalide.');
                }
               $heure_fin = clean_input($_POST['heure_fin'] ?? '' );
                if (!preg_match('/^\d{2}:\d{2}$/', $heure_fin)) {
                    http_response_code(400);
                    exit('Le format de date est invalide.');
                }
                
                $datetime_debut = $date_debut . ' ' . $heure_debut;
                $datetime_fin = $date_fin . ' ' . $heure_fin;

                if (empty($_POST['produit_id']) || !is_array($_POST['produit_id'])) { http_response_code(400); exit('Au moins un produit est requis.');}
                if(!$db->exec('BEGIN IMMEDIATE TRANSACTION')) { 
                    error_log('AgriRec SQLite user:execute error (' . basename(__FILE__) . ':' . __LINE__ . ': ' . $db->lastErrorMsg());
                    http_response_code(500);
                    exit('Une erreur interne est survenue. Veuillez réessayer plus tard.');
                }

                if(!$stmt = $db->prepare('INSERT INTO interventions_phytosanitaires (date_creation, user_id_creation, parcelle_id, surface_traitee, stade, intervenant_id, date_debut, date_fin) VALUES (CURRENT_DATE, :user_id, :parcelle_id, :surface_traitee, :stade, :intervenant_id, :date_debut, :date_fin)')) {
                    abortTransaction($db, 'AgriRec SQLite prepare error (' . basename(__FILE__) . ':' . __LINE__ . '');
                }
                $stmt->bindValue(":user_id", $user_info['id'], SQLITE3_INTEGER);
                $stmt->bindValue(':parcelle_id', $parcelle_id, SQLITE3_INTEGER);
                $stmt->bindValue(':surface_traitee', $surface_traitee, SQLITE3_FLOAT);
                $stmt->bindValue(':stade', $stade, SQLITE3_TEXT);
                if ($intervenantId === null) {
                   $stmt->bindValue(':intervenant_id', null, SQLITE3_NULL);
                } else {
                    $stmt->bindValue(':intervenant_id', $intervenantId, SQLITE3_INTEGER);
                }
                $stmt->bindValue(':date_debut', $datetime_debut, SQLITE3_TEXT);
                $stmt->bindValue(':date_fin', $datetime_fin, SQLITE3_TEXT);
                if(!$stmt->execute()) {
                    abortTransaction($db, 'AgriRec SQLite execute error (' . basename(__FILE__) . ':' . __LINE__ . '');
                }

                $intervention_id = $db->lastInsertRowID();
                
                foreach ($_POST['produit_id'] as $key => $produit_id) {
                    $produit_id = (int) $produit_id;
                    $volume_total = (float)($_POST['volume_total'][$key] ?? 0 );
                    $cible = clean_input($_POST['cible'][$key] ?? '' );

                    if(!$stmt = $db->prepare('INSERT INTO details_interventions_phytosanitaires (intervention_id, produit_id, volume_total, cible) VALUES (:intervention_id, :produit_id, :volume_total, :cible)')) {
                        abortTransaction($db, 'AgriRec SQLite prepare error (' . basename(__FILE__) . ':' . __LINE__ . '');
                    }
                    
                    $stmt->bindValue(':intervention_id', $intervention_id, SQLITE3_INTEGER);
                    $stmt->bindValue(':produit_id', $produit_id, SQLITE3_INTEGER);
                    $stmt->bindValue(':volume_total', $volume_total, SQLITE3_FLOAT);
                    $stmt->bindValue(':cible', $cible, SQLITE3_TEXT);
                    if(!$stmt->execute()) {
                        abortTransaction($db, 'AgriRec SQLite execute error (' . basename(__FILE__) . ':' . __LINE__ . '');
                    };
                }
                if (!$db->exec('COMMIT')) {
                    abortTransaction($db, 'AgriRec SQLite commit error (' . basename(__FILE__) . ':' . __LINE__ . '');
                }
                break;

            case 'delete':
                $id = (int)($_POST['id'] ?? 0 );

                if(!$db->exec('BEGIN IMMEDIATE TRANSACTION')) { 
                    error_log('AgriRec SQLite user:execute error (' . basename(__FILE__) . ':' . __LINE__ . ': ' . $db->lastErrorMsg());
                    http_response_code(500);
                    exit('Une erreur interne est survenue. Veuillez réessayer plus tard.');
                }

                if(!$stmt = $db->prepare("DELETE FROM details_interventions_phytosanitaires
                                            WHERE intervention_id IN (
                                                SELECT ip.id
                                                FROM interventions_phytosanitaires ip
                                                JOIN parcelles p ON ip.parcelle_id = p.id
                                                JOIN users u ON p.user_id_creation = u.id
                                                WHERE ip.id = :id
                                                AND u.telepac = (SELECT telepac FROM users WHERE id = :user_id))")) {
                    abortTransaction($db, 'AgriRec SQLite prepare error (' . basename(__FILE__) . ':' . __LINE__ . '');
                }
                $stmt->bindValue(':id', $id, SQLITE3_INTEGER);
                $stmt->bindValue(':user_id', $user_info['id'], SQLITE3_INTEGER);
                if(!$stmt->execute()) {
                    abortTransaction($db, 'AgriRec SQLite execute error (' . basename(__FILE__) . ':' . __LINE__ . '');}

                if(!$stmt = $db->prepare("DELETE FROM interventions_phytosanitaires WHERE id = :id AND user_id_creation IN (
                                                SELECT id FROM users
                                                WHERE telepac = (SELECT telepac FROM users WHERE id = :user_id))")) {
                    abortTransaction($db, 'AgriRec SQLite prepare error (' . basename(__FILE__) . ':' . __LINE__ . '');
                }
                $stmt->bindValue(':id', $id, SQLITE3_INTEGER);
                $stmt->bindValue(':user_id', $user_info['id'], SQLITE3_INTEGER);
                if(!$stmt->execute()) {
                    abortTransaction($db, 'AgriRec SQLite execute error (' . basename(__FILE__) . ':' . __LINE__ . '');
                }
                if (!$db->exec('COMMIT')) {
                    abortTransaction($db, 'AgriRec SQLite commit error (' . basename(__FILE__) . ':' . __LINE__ . '');
                }
                break;
        }
    }
    header("Location: interventions_phyto.php");
    exit();
}

if(!$parcelles_stmt = $db->prepare("
    SELECT p.*
    FROM parcelles p
    JOIN users u ON p.user_id_creation = u.id
    WHERE p.parcelle_type = 'parcelle'
      AND u.telepac = (
          SELECT telepac
          FROM users
          WHERE id = :current_user_id)
      AND p.actif = '1'
    ORDER BY p.annee_culturale DESC, p.nom
")) {
    error_log('AgriRec SQLite parcelles:prepare error (' . basename(__FILE__) . ':' . __LINE__ . ': ' . $db->lastErrorMsg());
    http_response_code(500);
    exit('Une erreur interne est survenue. Veuillez réessayer plus tard.');}
$parcelles_stmt->bindValue(':current_user_id', (int) $user_info['id'], SQLITE3_INTEGER);

if(!$parcelles = $parcelles_stmt->execute()) {
    error_log('AgriRec SQLite parcelles:execute error (' . basename(__FILE__) . ':' . __LINE__ . ': ' . $db->lastErrorMsg());
    http_response_code(500);
    exit('Une erreur interne est survenue. Veuillez réessayer plus tard.');}

if(!$produits = $db->query("SELECT * FROM produits_phytosanitaires WHERE destination_produit = 'plein' AND actif = '1' ORDER BY nom")) {
    error_log('AgriRec SQLite produits:query error (' . basename(__FILE__) . ':' . __LINE__ . ': ' . $db->lastErrorMsg());
    http_response_code(500);
    exit('Une erreur interne est survenue. Veuillez réessayer plus tard.');}
if(!$intervenants = $db->query("SELECT * FROM intervenants WHERE actif ='1' ORDER BY nom")) {
    error_log('AgriRec SQLite intervenants:query error (' . basename(__FILE__) . ':' . __LINE__ . ': ' . $db->lastErrorMsg());
    http_response_code(500);
    exit('Une erreur interne est survenue. Veuillez réessayer plus tard.');}
if(!$interventions_stmt = $db->prepare("SELECT ip.*, p.nom AS parcelle_nom, p.annee_culturale AS parcelle_annee_culturale, p.culture AS parcelle_culture, p.surface, p.ilot_ou_x AS parcelle_ilot_ou_x, p.parcelle_ou_y AS parcelle_parcelle_ou_y, i.nom AS intervenant_nom
                             FROM interventions_phytosanitaires ip
                             JOIN parcelles p ON ip.parcelle_id = p.id
                             JOIN users u ON p.user_id_creation =u.id
                             LEFT JOIN intervenants i ON ip.intervenant_id = i.id
                             WHERE p.parcelle_type = 'parcelle'
                                AND u.telepac = (
                                    SELECT telepac
                                    FROM users
                                    WHERE id = :current_user_id
                                )
                             ORDER BY annee_culturale DESC, ip.date_debut DESC")) {
    error_log('AgriRec SQLite interventions:prepare error (' . basename(__FILE__) . ':' . __LINE__ . ': ' . $db->lastErrorMsg());
    http_response_code(500);
    exit('Une erreur interne est survenue. Veuillez réessayer plus tard.');}
$interventions_stmt->bindValue(':current_user_id', (int) $user_info['id'], SQLITE3_INTEGER);
if(!$interventions = $interventions_stmt->execute()) {
    error_log('AgriRec SQLite interventions:execute error (' . basename(__FILE__) . ':' . __LINE__ . ': ' . $db->lastErrorMsg());
    http_response_code(500);
    exit('Une erreur interne est survenue. Veuillez réessayer plus tard.');}

if(!$details_stmt = $db->prepare('
    SELECT dip.*, pp.nom AS produit_nom, pp.unite_emballage AS produit_unite
    FROM details_interventions_phytosanitaires dip
    JOIN produits_phytosanitaires pp ON dip.produit_id = pp.id
    WHERE dip.intervention_id = :intervention_id
')) {
    error_log('AgriRec SQLite details:prepare error (' . basename(__FILE__) . ':' . __LINE__ . ': ' . $db->lastErrorMsg());
    http_response_code(500);
    exit('Une erreur interne est survenue. Veuillez réessayer plus tard.');}
?>

<!DOCTYPE html>
<html lang="fr">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Interventions Phyto - AgriRec</title>
    <link rel="stylesheet" href="includes/style.css">
    <script>
        function addProduit() {
            var container = document.getElementById('produits-container');
            var newProduit = document.createElement('div');
            newProduit.className = 'card';
            newProduit.style.background = '#f8f9fa';
            newProduit.style.marginTop = '1rem';
            newProduit.style.padding = '1rem';
            newProduit.innerHTML = `
                <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(180px, 1fr)); gap: 1rem;">
                    <div>
                        <label style="font-size: 0.8rem; font-weight: 600;">Produit</label>
                        <select name="produit_id[]" required style="width:100%;">
                            <option value="" disabled selected>Choisir un phyto</option>
                            <?php
$produits->reset();
while ($produit = $produits->fetchArray(SQLITE3_ASSOC)):
?>
                                <option value="<?= htmlspecialchars($produit['id']); ?>"><?= htmlspecialchars($produit['nom']); ?>
                                <?php if ($produit['unite_emballage'] !== '') { ?> (<?= htmlspecialchars($produit['unite_emballage']); ?>) <?php } ?>
                                </option>
                            <?php
endwhile; ?>
                        </select>
                    </div>
                    <div>
                        <label style="font-size: 0.8rem; font-weight: 600;">Volume total</label>
                        <input type="number" name="volume_total[]" step="0.01" placeholder="ex: 2.5" required style="width:100%;">
                    </div>
                    <div>
                        <label style="font-size: 0.8rem; font-weight: 600;">Cible</label>
                        <input type="text" name="cible[]" placeholder="ex: Adventices" required style="width:100%;">
                    </div>
                    <div style="display: flex; align-items: flex-end;">
                        <button type="button" class="danger" onclick="this.parentElement.parentElement.parentElement.remove()" style="width:100%;">Retirer</button>
                    </div>
                </div>
            `;
            container.appendChild(newProduit);
            newProduit.querySelector('select[name="produit_id[]"]').focus();
        }
    </script>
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
                <li><a href="phytosanitaires.php">Catalogue des produits phytosanitaires</a></li>
                <li><a href="rapport-phyto.php">Registre phytosanitaire</a></li>
            </ul>
        </nav>
        <form id="logout" action="logout.php" method="post">
            <button class="danger">Déconnexion</button>
        </form>
    </header>

    <div class="container">
        <div style="margin-bottom: 2rem;">
            <h1>Interventions Phytosanitaires</h1>
            <p style="color: var(--text-muted);">Enregistrez les traitements de protection des cultures par parcelle.
            </p>
        </div>

        <section class="card">
            <h3>Saisir une nouvelle intervention</h3>
            <form style="display:block" method="post">
                <input type="hidden" name="action" value="create">

                <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 1rem; width: 100%; margin-bottom: 2rem; padding-bottom: 2rem; border-bottom: 1px solid var(--border-color);">
                    <div>
                        <label style="display:block; font-size: 0.8rem; font-weight: 600; margin-bottom: 0.25rem;">Parcelle</label>
                        <select id="parcelle_id" name="parcelle_id" required style="width:100%;" autofocus onchange="mettreAJourSurface()">
                            <option value="" disabled selected>Choisir une parcelle</option>
                            <?php
$parcelles->reset();
while ($parcelle = $parcelles->fetchArray(SQLITE3_ASSOC)): ?>
                            <option value="<?= htmlspecialchars($parcelle['id']); ?>" data-surface="<?= htmlspecialchars($parcelle['surface']); ?>">
                                <?= htmlspecialchars($parcelle['nom']); ?> (<?= htmlspecialchars($parcelle['surface']); ?> ha <?= htmlspecialchars($parcelle["culture"]); ?> <?= htmlspecialchars($parcelle["annee_culturale"]); ?>)
                            </option>
                            <?php
endwhile; ?>
                        </select>
                    </div>
                    <div>
                        <label style="display:block; font-size: 0.8rem; font-weight: 600; margin-bottom: 0.25rem;">Surface traitée réelle (ha)</label>
                        <input type="number" name="surface_traitee" id="surface_traitee" step="0.01" required style="width:100%;">
                    </div>

                    <div>
                        <label style="display:block; font-size: 0.8rem; font-weight: 600; margin-bottom: 0.25rem;">Stade</label>
                        <input type="text" name="stade" value="" placeholder="Ex: 1er noeud" required style="width:100%;">
                    </div>
                </div>
                <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 1rem; width: 100%;">
                    <div>
                        <label style="display:block; font-size: 0.8rem; font-weight: 600; margin-bottom: 0.25rem;">Date du début de l'intervention</label>
                        <input type="date" id="date_debut" name="date_debut" value="<?php echo date('Y-m-d'); ?>" required style="width:100%;" onblur="remplirHeureFin()">
                    </div>
                    <div>
                        <label style="display:block; font-size: 0.8rem; font-weight: 600; margin-bottom: 0.25rem;">Heure de début</label>
                        <input type="time" id="heure_debut" name="heure_debut" value="<?php echo date('H:i'); ?>" required style="width:100%;" onblur="remplirHeureFin()">
                    </div>

                    <div>
                        <label style="display:block; font-size: 0.8rem; font-weight: 600; margin-bottom: 0.25rem;">Date de fin d'intervention</label>
                        <input type="date" id="date_fin" name="date_fin" value="<?php echo date('Y-m-d'); ?>" required style="width:100%;">
                    </div>
                    <div>
                        <label style="display:block; font-size: 0.8rem; font-weight: 600; margin-bottom: 0.25rem;">Heure de fin</label>
                        <input type="time" id="heure_fin" name="heure_fin" value="<?php echo date('H:i'); ?>" required style="width:100%;">
                    </div>                
                </div>
                <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 1rem; width: 100%; margin-bottom: 2rem; padding-bottom: 2rem; border-bottom: 1px solid var(--border-color);">
                    <div>
                        <label style="display:block; font-size: 0.8rem; font-weight: 600; margin-bottom: 0.25rem;">Intervenant externe</label>
                        <select name="intervenant_id" style="width:auto;">
                            <option value="" disabled selected>Choisir un intervenant (Optionnel)</option>
                            <?php
$intervenants->reset();
while ($intervenant = $intervenants->fetchArray(SQLITE3_ASSOC)): ?>
                            <option value="<?= htmlspecialchars($intervenant['id']); ?>">
                                <?= htmlspecialchars($intervenant['nom']); ?>
                            </option>
                            <?php
endwhile; ?>
                        </select>
                    </div>
                </div>
                <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 1rem; width: 100%;">

                </div>

                <div id="produits-container">
                    <h4 style="margin-bottom: 1rem;">Produits utilisés dans cette intervention</h4>
                    <div class="card" style="background: #f8f9fa; padding: 1rem;">
                        <div
                            style="display: grid; grid-template-columns: repeat(auto-fit, minmax(180px, 1fr)); gap: 1rem;">
                            <div>
                                <label style="font-size: 0.8rem; font-weight: 600;">Produit</label>
                                <select name="produit_id[]" required style="width:100%;">
                                    <option value="" disabled selected>Choisir un phyto</option>
                                    <?php
$produits->reset();

while ($produit = $produits->fetchArray(SQLITE3_ASSOC)): ?>
                                    <option value="<?= htmlspecialchars($produit['id']); ?>">
                                        <?= htmlspecialchars($produit['nom']); ?>
                                        (<?= htmlspecialchars($produit['unite_emballage']); ?>)
                                    </option>
                                    <?php
endwhile; ?>
                                </select>
                            </div>
                            <div>
                                <label style="font-size: 0.8rem; font-weight: 600;">Volume total</label>
                                <input type="number" name="volume_total[]" step="0.01" placeholder="ex: 2.5" required
                                    style="width:100%;">
                            </div>
                            <div colspan="2">
                                <label style="font-size: 0.8rem; font-weight: 600;">Cible</label>
                                <input type="text" name="cible[]" placeholder="ex: Adventices" required
                                    style="width:100%;">
                            </div>
                        </div>
                    </div>
                </div>

                <div style="margin-top: 1rem; display: flex; justify-content: space-between; align-items: center;">
                    <button type="button" class="secondary" onclick="addProduit()">+ Ajouter un autre produit à cette intervention</button>
                </div>
                <div style="margin-top: 2rem;">
                    <input type="submit" value="Enregistrer l'intervention">
                </div>
            </form>
        </section>

        <section>
            <h3>Historique des interventions phyto</h3>
            <div class="table-container">
                <table>
                    <thead>
                        <tr>
                            <th>Campagne</th>
                            <th>Parcelle</th>
                            <th>Date / Heure</th>
                            <th>Stade</th>
                            <th>Intervenant</th>
                            <th>Surface traitée (ha)</th>
                            <th>Détail intervention</th>
                            <th style="text-align: center;">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php while ($intervention = $interventions->fetchArray(SQLITE3_ASSOC)): 
                            $ilot_retval = detecterTypeNombre($intervention['parcelle_ilot_ou_x']);?>
                        <tr>
                            <td><span class="badge" style="background: var(--primary-color); color: white;">
                                    <?= htmlspecialchars($intervention['parcelle_annee_culturale']); ?>
                                </span>
                            </td>
                            <td><div><?= htmlspecialchars($intervention['parcelle_nom']); ?></div>
                                <?php switch ($ilot_retval) {
                                    case 1:?>
                                    <div style="font-size: 0.8rem; color: var(--text-muted);">Ilot PAC:
                                        <?= htmlspecialchars($intervention['parcelle_ilot_ou_x']); ?>
                                    </div>
                                    <div style="font-size: 0.8rem; color: var(--text-muted);">Parcelle PAC:
                                        <?= htmlspecialchars($intervention['parcelle_parcelle_ou_y']); ?>
                                    </div>
                                <?php break; case 2:?>
                                    <div style="font-size: 0.8rem; color: var(--text-muted);">Longitude GPS:
                                        <?= htmlspecialchars($intervention['parcelle_ilot_ou_x']); ?>
                                    </div>
                                    <div style="font-size: 0.8rem; color: var(--text-muted);">Latitude GPS:
                                        <?= htmlspecialchars($intervention['parcelle_parcelle_ou_y']); ?>
                                    </div><?php } ?>
                                <div style="font-size: 0.8rem; color: var(--text-muted);">Culture :
                                    <?= htmlspecialchars($intervention['parcelle_culture']); ?>
                                </div>
                            </td>
                            <td><div style="font-size: 0.8rem; color: var(--text-muted);">Début :
                                    <?php echo date('d/m/Y H:i', strtotime($intervention['date_debut'])); ?></div>
                                <div style="font-size: 0.8rem; color: var(--text-muted);">Fin :
                                    <?php echo date('d/m/Y H:i', strtotime($intervention['date_fin'])); ?></div>
                            </td>
                            <td><div><?= htmlspecialchars($intervention['stade']); ?></div></td>
                            <td><div><?= htmlspecialchars($intervention['intervenant_nom']); ?></div></td>
                            <td><div><?= htmlspecialchars($intervention['surface_traitee']); ?></div></td>
                            <td>
                                <div style="display: flex; flex-direction: column; gap: 0.5rem;">
                                    <?php $details_stmt->reset();
                                    $details_stmt->bindValue(':intervention_id', (int) $intervention['id'], SQLITE3_INTEGER);

                                    if(!$details = $details_stmt->execute()) {
                                        error_log('AgriRec SQLite user:execute error (' . basename(__FILE__) . ':' . __LINE__ . ': ' . $db->lastErrorMsg());
                                        http_response_code(500);
                                        exit('Une erreur interne est survenue. Veuillez réessayer plus tard.');
                                    }
                                    while ($detail = $details->fetchArray(SQLITE3_ASSOC)):
?>
                                    <div style="background: #f1f3f5; padding: 0.5rem; border-radius: 6px; font-size: 0.85rem;">
                                        <b><?= htmlspecialchars($detail['produit_nom']); ?></b>:
                                        <?= htmlspecialchars($detail['volume_total']); ?>
                                        <?= htmlspecialchars($detail['produit_unite']); ?>
                                        <br /><small style="color: var(--text-muted);">Dose:
                                            <?php $dose = ($intervention['surface_traitee'] > 0) ? round($detail['volume_total'] / $intervention['surface_traitee'], 3): 0;?>
                                            <?= htmlspecialchars($dose); ?>
                                            <?= htmlspecialchars($detail['produit_unite']); ?>/ha
                                        </small>
                                        <br /><small style="color: var(--text-muted);">Cible:
                                            <?= htmlspecialchars($detail['cible']); ?>
                                        </small>
                                    </div>
                                    <?php
    endwhile; ?>
                                </div>
                            </td>
                            <td style="text-align: right;">
                                <form method="post" style="display:inline;">
                                    <input type="hidden" name="action" value="delete">
                                    <input type="hidden" name="id" value="<?= htmlspecialchars($intervention['id']); ?>">
                                    <button type="submit" class="danger"
                                        onclick="return confirm('Supprimer cette intervention ?');">Supprimer</button>
                                </form>
                            </td>
                        </tr>
                        <?php
endwhile; ?>
                    </tbody>
                </table>
            </div>
        </section>
    </div>
    <script>
    function remplirHeureFin() {
      const dateDebut = document.getElementById('date_debut');
      const heureDebut = document.getElementById('heure_debut');
      const dateFin = document.getElementById('date_fin');
      const heureFin = document.getElementById('heure_fin');

      //on créé un champ date et on ajoute 1 heure
      const date = new Date(dateDebut.value + 'T' + heureDebut.value);
      date.setHours(date.getHours() + 1);

      // Fonction de formatage sur deux chiffres
      const pad = n => String(n).padStart(2, '0');

      // Remplir la date de fin
      dateFin.value = date.getFullYear() + '-' +
                      pad(date.getMonth() + 1) + '-' +
                      pad(date.getDate());

      // Remplir l'heure de fin
      heureFin.value = pad(date.getHours()) + ':' +
                        pad(date.getMinutes());
    }

    function mettreAJourSurface() {
        const selectParcelle = document.getElementById('parcelle_id');
        const champSurface = document.getElementById('surface_traitee');
        const optionChoisie = selectParcelle.options[selectParcelle.selectedIndex];

        if (optionChoisie && optionChoisie.dataset.surface !== undefined) {
            champSurface.value = optionChoisie.dataset.surface;
        }
    }
    </script>
</body>

</html>