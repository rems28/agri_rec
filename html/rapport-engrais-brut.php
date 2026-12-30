<?php
session_start();
require_once 'includes/db.php';

// Vérifier si le fichier de base de données existe
if (!file_exists(DB_PATH)) {
    header("Location: install.php");
    exit();}

if (!isset($_SESSION['user_id'])) {
    header('Location: login.php');
    exit();
}

$db = getDB();

// Récupération des informations de l'utilisateur connecté
$user_stmt = $db->prepare("SELECT id, user_type, entity, telepac, siret FROM users WHERE id = :user_id");
if (!$user_stmt) {
    error_log('AgriRec SQLite user:prepare error (' . basename(__FILE__) . ':' . __LINE__ . '): ' . $db->lastErrorMsg());
    http_response_code(500);
    exit('Une erreur interne est survenue. Veuillez réessayer plus tard.');
}
$user_stmt->bindValue(':user_id', $_SESSION['user_id'], SQLITE3_INTEGER);
if(!$user_result = $user_stmt->execute()) {
    error_log('AgriRec SQLite user:execute error (' . basename(__FILE__) . ':' . __LINE__ . '): ' . $db->lastErrorMsg());
    http_response_code(500);
    exit('Une erreur interne est survenue. Veuillez réessayer plus tard.');}
$user_info = $user_result->fetchArray(SQLITE3_ASSOC) ?: [];

if (!is_array($user_info) || empty($user_info)) {
    destroyCurrentSession();
    header("Location: login.php");
    exit();}

if (!in_array($user_info['user_type'] ?? '', ['admin', 'utilisateur', 'invite'], true)) {
    header("Location: index.php");
    exit();}

// Paramètres de filtre
$annee_filter    = isset($_GET['annee']) && ctype_digit($_GET['annee']) ? $_GET['annee'] : null;
$parcelle_filter = isset($_GET['parcelle']) && $_GET['parcelle'] !== '' ? $_GET['parcelle'] : null;
$culture_filter  = isset($_GET['culture']) && $_GET['culture'] !== '' ? $_GET['culture'] : null;

// Tronc commun SQL (sans users)
$base_sql = "
    FROM
        interventions_engrais ie
    JOIN
        parcelles p ON ie.parcelle_id = p.id
    JOIN
        engrais e ON ie.engrais_id = e.id
    JOIN 
        users u ON p.user_id_creation = u.id
    WHERE p.parcelle_type = 'parcelle'
      AND u.telepac = (
          SELECT telepac
          FROM users
          WHERE id = :current_user_id
      )
      AND 1=1
";

$base_params = [];
if ($annee_filter) {
    $base_sql .= " AND p.annee_culturale = :annee_culturale";
    $base_params[':annee_culturale'] = $annee_filter;
}
if ($parcelle_filter) {
    $base_sql .= " AND p.nom = :parcelle_nom";
    $base_params[':parcelle_nom'] = $parcelle_filter;
}
if ($culture_filter) {
    $base_sql .= " AND p.culture = :parcelle_culture";
    $base_params[':parcelle_culture'] = $culture_filter;
}

$base_params[':current_user_id'] = $user_info['id'];

// Requête SQL avec filtres
$query = "
    SELECT
        ie.id AS intervention_id,
        STRFTIME('%d/%m/%Y', ie.date) AS date,
        p.annee_culturale,
        p.id AS parcelle_id,
        p.nom AS parcelle_nom,
        p.ilot_ou_x AS parcelle_ilot_ou_x,
        p.parcelle_ou_y AS parcelle_parcelle_ou_y,
        p.culture AS type_culture,
        p.surface AS parcelle_surface,
        e.nom AS engrais_nom,
        e.unite AS engrais_unite,
        ie.quantite,
        CASE WHEN p.surface > 0 THEN round((ie.quantite / p.surface), 2) ELSE 0 END AS quantite_par_ha,
        CASE WHEN p.surface > 0 THEN round((ie.quantite * (e.NO3 / 100) / p.surface), 2) ELSE 0 END AS total_NO3,
        CASE WHEN p.surface > 0 THEN round((ie.quantite * (e.P2O5 / 100) / p.surface), 2) ELSE 0 END AS total_P2O5,
        CASE WHEN p.surface > 0 THEN round((ie.quantite * (e.K2O / 100) / p.surface), 2) ELSE 0 END AS total_K2O,
        CASE WHEN p.surface > 0 THEN round((ie.quantite * (e.SO3 / 100) / p.surface), 2) ELSE 0 END AS total_SO3,
        CASE WHEN p.surface > 0 THEN round((ie.quantite * (e.MgO / 100) / p.surface), 2) ELSE 0 END AS total_MgO,
        CASE WHEN p.surface > 0 THEN round((ie.quantite * (e.CaO / 100) / p.surface), 2) ELSE 0 END AS total_CaO
    " . $base_sql . "
    ORDER BY
        p.nom, p.annee_culturale DESC, p.culture, ie.date
";

try {
    $stmt = $db->prepare($query);
    if (!$stmt) {
        error_log('AgriRec SQLite user:execute error (' . basename(__FILE__) . ':' . __LINE__ . '): ' . $db->lastErrorMsg());
        http_response_code(500);
        exit('Une erreur interne est survenue. Veuillez réessayer plus tard.');
    }

    foreach ($base_params as $key => $value) {
        $stmt->bindValue($key, $value, is_int($value) ? SQLITE3_INTEGER : SQLITE3_TEXT);
    }

    $result = $stmt->execute();
    if (!$result) {
        error_log('AgriRec SQLite user:execute error (' . basename(__FILE__) . ':' . __LINE__ . '): ' . $db->lastErrorMsg());
        http_response_code(500);
        exit('Une erreur interne est survenue. Veuillez réessayer plus tard.');}

    // Stocker les interventions
    $interventions = [];
    while ($row = $result->fetchArray(SQLITE3_ASSOC)) {
        $interventions[] = $row;
    }

    // Récupération des années, parcelles et cultures présentes dans la requête filtrée
    $filters_sql = "
        SELECT DISTINCT
            p.annee_culturale,
            p.nom AS parcelle_nom,
            p.culture AS type_culture
        " . $base_sql . "
        ORDER BY p.annee_culturale DESC, p.nom, p.culture
    ";
    $filters_stmt = $db->prepare($filters_sql);
    if (!$filters_stmt) {
        error_log('AgriRec SQLite user:execute error (' . basename(__FILE__) . ':' . __LINE__ . '): ' . $db->lastErrorMsg());
        http_response_code(500);
        exit('Une erreur interne est survenue. Veuillez réessayer plus tard.');}
    foreach ($base_params as $key => $value) {
        $filters_stmt->bindValue($key, $value, is_int($value) ? SQLITE3_INTEGER : SQLITE3_TEXT);
    }
    $filters_result = $filters_stmt->execute();
    if (!$filters_result) {
        error_log('AgriRec SQLite user:execute error (' . basename(__FILE__) . ':' . __LINE__ . '): ' . $db->lastErrorMsg());
        http_response_code(500);
        exit('Une erreur interne est survenue. Veuillez réessayer plus tard.');}

    $annees_disponibles = [];
    $parcelles_disponibles = [];
    $cultures_disponibles = [];

    while ($f_row = $filters_result->fetchArray(SQLITE3_ASSOC)) {
        if (!empty($f_row['annee_culturale']) && !in_array($f_row['annee_culturale'], $annees_disponibles, true)) {
            $annees_disponibles[] = $f_row['annee_culturale'];
        }
        if (!empty($f_row['parcelle_nom']) && !in_array($f_row['parcelle_nom'], $parcelles_disponibles, true)) {
            $parcelles_disponibles[] = $f_row['parcelle_nom'];
        }
        if (!empty($f_row['type_culture']) && !in_array($f_row['type_culture'], $cultures_disponibles, true)) {
            $cultures_disponibles[] = $f_row['type_culture'];
        }
    }

    natcasesort($parcelles_disponibles);
    natcasesort($cultures_disponibles);

} catch (Exception $e) {
    error_log('AgriRec SQLite user:execute error (' . basename(__FILE__) . ':' . __LINE__ . '): ' . $db->lastErrorMsg());
    http_response_code(500);
    exit('Une erreur interne est survenue. Veuillez réessayer plus tard.');}
?>
<!DOCTYPE html>
<html lang="fr">
    <head>
        <meta charset="UTF-8" />
        <meta name="viewport" content="width=device-width, initial-scale=1.0" />
        <title>Registre des interventions engrais</title>
        <link rel="stylesheet" href="includes/style.brut.css" />
    </head>
    <body>
        <h1>Registre des interventions engrais</h1>
        <h2><?= htmlspecialchars($user_info['entity']); ?> - Telepac: <?= htmlspecialchars($user_info['telepac']); ?> - SIRET: <?= htmlspecialchars($user_info['siret']); ?></h2>

        <!-- Formulaire de tri -->
        <form method="get">
            <select name="annee">
                <option value="">Toutes les années</option>
                <?php foreach ($annees_disponibles as $annee): ?>
                    <?php $selected = ((string)$annee === (string)$annee_filter) ? 'selected' : ''; ?>
                    <option value="<?= htmlspecialchars($annee) ?>" <?= $selected ?>><?= htmlspecialchars($annee) ?></option>
                <?php endforeach; ?>
            </select>
            <select name="parcelle">
                <option value="">Toutes les parcelles</option>
                <?php foreach ($parcelles_disponibles as $parcelle_nom): ?>
                    <?php $selected = ($parcelle_nom === $parcelle_filter) ? 'selected' : ''; ?>
                    <option value="<?= htmlspecialchars($parcelle_nom) ?>" <?= $selected ?>><?= htmlspecialchars($parcelle_nom) ?></option>
                <?php endforeach; ?>
            </select>
            <select name="culture">
                <option value="">Toutes les cultures</option>
                <?php foreach ($cultures_disponibles as $culture_nom): ?>
                    <?php $selected = ($culture_nom === $culture_filter) ? 'selected' : ''; ?>
                    <option value="<?= htmlspecialchars($culture_nom) ?>" <?= $selected ?>><?= htmlspecialchars($culture_nom) ?></option>
                <?php endforeach; ?>
            </select>
            <input type="submit" value="Filtrer">
        </form>

        <?php if (empty($interventions)): ?>
        <p>Aucune intervention trouvée pour les critères sélectionnés.</p>
        <?php else:
            $current_parcelle = '';
            $current_annee = '';
            $current_culture = '';
            $totals = ['NO3' => 0, 'P2O5' => 0, 'K2O' => 0, 'SO3' => 0, 'MgO' => 0, 'CaO' => 0];

            function afficherTotal($annee, $totals) {
        ?>
                <tr class="total-row">
                    <td colspan="5">Total pour l'année <?= htmlspecialchars($annee); ?></td>
                    <td><?php echo round($totals['NO3'], 2); ?></td>
                    <td><?php echo round($totals['P2O5'], 2); ?></td>
                    <td><?php echo round($totals['K2O'], 2); ?></td>
                    <td><?php echo round($totals['SO3'], 2); ?></td>
                    <td><?php echo round($totals['MgO'], 2); ?></td>
                    <td><?php echo round($totals['CaO'], 2); ?></td>
                </tr>
            </table>
        <?php
            }

            foreach ($interventions as $index => $intervention) {
                $parcelle = trim((string)($intervention['parcelle_nom'] ?? ''));
                $annee    = trim((string)($intervention['annee_culturale'] ?? ''));
                $culture  = trim((string)($intervention['type_culture'] ?? ''));

                // Rupture dès qu'au moins un des 3 critères change
                $groupeChange = (
                    $parcelle !== $current_parcelle ||
                    $annee    !== $current_annee ||
                    $culture  !== $current_culture
                );
                if ($groupeChange) {
                    if ($index > 0) {
                        afficherTotal($current_annee, $totals);
                    }
                    $current_parcelle = $parcelle;
                    $current_annee    = $annee;
                    $current_culture  = $culture;
                    $totals           = ['NO3' => 0, 'P2O5' => 0, 'K2O' => 0, 'SO3' => 0, 'MgO' => 0, 'CaO' => 0];
        ?>
                    <table>
                        <tr>
                            <th colspan="4">
                            <?php $ilot_retval = detecterTypeNombre($intervention['parcelle_ilot_ou_x']);?>
                            Année culturale : <?= htmlspecialchars($intervention['annee_culturale']); ?> |
                            Nom Parcelle : <?= htmlspecialchars($intervention['parcelle_nom']); ?> <br/>
                            <?php switch ($ilot_retval) {
                                case 1:?>
                                    N°Ilot PAC: <?= htmlspecialchars($intervention['parcelle_ilot_ou_x']) ?> |
                                    N°Parcelle PAC: <?= htmlspecialchars($intervention['parcelle_parcelle_ou_y']) ?> <br/>
                                <?php break; case 2:?>
                                    Longitude GPS (décimal): <?= htmlspecialchars($intervention['parcelle_ilot_ou_x']) ?> |
                                    Latitude GPS (décimal): <?= htmlspecialchars($intervention['parcelle_parcelle_ou_y']) ?> <br/>
                            <?php break; } ?>
                            Surface : <?= htmlspecialchars($intervention['parcelle_surface']); ?> |
                            Culture : <?= htmlspecialchars($intervention['type_culture']); ?>
                            </th>
                            <th colspan="7" class="emptyth"></th>
                        </tr>
                        <tr>
                            <th>Date</th>
                            <th>Engrais</th>
                            <th>Unité</th>
                            <th>Quantité totale</th>
                            <th>Quantité par ha</th>
                            <th>NO3 (U/ha)</th>
                            <th>P2O5 (U/ha)</th>
                            <th>K2O (U/ha)</th>
                            <th>SO3 (U/ha)</th>
                            <th>MgO (U/ha)</th>
                            <th>CaO (U/ha)</th>
                        </tr>
        <?php
                }
        ?>
                <tr>
                    <td><?= htmlspecialchars($intervention['date']); ?></td>
                    <td><?= htmlspecialchars($intervention['engrais_nom']); ?></td>
                    <td><?= htmlspecialchars($intervention['engrais_unite']); ?></td>
                    <td><?= htmlspecialchars($intervention['quantite']); ?></td>
                    <td><?= htmlspecialchars($intervention['quantite_par_ha']); ?></td>
                    <td><?php echo round($intervention['total_NO3'], 2); ?></td>
                    <td><?php echo round($intervention['total_P2O5'], 2); ?></td>
                    <td><?php echo round($intervention['total_K2O'], 2); ?></td>
                    <td><?php echo round($intervention['total_SO3'], 2); ?></td>
                    <td><?php echo round($intervention['total_MgO'], 2); ?></td>
                    <td><?php echo round($intervention['total_CaO'], 2); ?></td>
                </tr>
        <?php
                $totals['NO3']  += $intervention['total_NO3'];
                $totals['P2O5'] += $intervention['total_P2O5'];
                $totals['K2O']  += $intervention['total_K2O'];
                $totals['SO3']  += $intervention['total_SO3'];
                $totals['MgO']  += $intervention['total_MgO'];
                $totals['CaO']  += $intervention['total_CaO'];

                // Si c'est la dernière intervention, afficher le total
                if ($index === count($interventions) - 1) {
                    afficherTotal($current_annee, $totals);
                }
            }
        endif; ?>
    </body>
</html>