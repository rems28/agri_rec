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
$user_stmt = $db->prepare("SELECT id, username, user_type FROM users WHERE id = :user_id");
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

// Validation des paramètres de filtre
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
        error_log('AgriRec SQLite try:prepare error (' . basename(__FILE__) . ':' . __LINE__ . '): ' . $db->lastErrorMsg());
        http_response_code(500);
        exit('Une erreur interne est survenue. Veuillez réessayer plus tard.');}

    foreach ($base_params as $key => $value) {
        $stmt->bindValue($key, $value, is_int($value) ? SQLITE3_INTEGER : SQLITE3_TEXT);
    }

    $result = $stmt->execute();
    if (!$result) {
        error_log('AgriRec SQLite try:execute error (' . basename(__FILE__) . ':' . __LINE__ . '): ' . $db->lastErrorMsg());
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
        error_log('AgriRec SQLite filter:prepare error (' . basename(__FILE__) . ':' . __LINE__ . '): ' . $db->lastErrorMsg());
        http_response_code(500);
        exit('Une erreur interne est survenue. Veuillez réessayer plus tard.');}

    foreach ($base_params as $key => $value) {
        $filters_stmt->bindValue($key, $value, is_int($value) ? SQLITE3_INTEGER : SQLITE3_TEXT);
    }
    $filters_result = $filters_stmt->execute();
    if (!$filters_result) {
    error_log('AgriRec SQLite filter:execute error (' . basename(__FILE__) . ':' . __LINE__ . '): ' . $db->lastErrorMsg());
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
    error_log('AgriRec SQLite catch error (' . basename(__FILE__) . ':' . __LINE__ . '): ' . $db->lastErrorMsg());
    http_response_code(500);
    exit('Une erreur interne est survenue. Veuillez réessayer plus tard.');}
?>
<!DOCTYPE html>
<html lang="fr">

<head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <title>Registre Engrais - AgriRec</title>
    <link rel="stylesheet" href="includes/style.css" />
    <style>
        .report-header {
            background: var(--primary-dark);
            color: white;
            padding: 1.5rem;
            border-radius: var(--radius) var(--radius) 0 0;
            display: flex;
            justify-content: space-between;
            align-items: center;
        }

        .report-meta {
            font-size: 0.9rem;
            opacity: 0.9;
            display: flex;
            gap: 1.5rem;
            margin-top: 0.5rem;
        }

        .total-row {
            background: #f8f9fa;
            font-weight: 700;
            color: var(--primary-dark);
        }

        .badge {
            padding: 0.2rem 0.6rem;
            border-radius: 12px;
            font-size: 0.75rem;
            font-weight: 600;
            background: rgba(255, 255, 255, 0.2);
        }
    </style>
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
                <?php if ($user_info['user_type'] == 'admin' || $user_info['user_type'] == 'utilisateur' ){ ?> <li><a href="interventions_engrais.php">Saisir une intervention</a></li> <?php }; ?>
            </ul>
        </nav>
        <form id="logout" action="logout.php" method="post">
            <button class="danger">Déconnexion</button>
        </form>
    </header>

    <div class="container">
        <div style="margin-bottom: 2rem;">
            <h1>Registre engrais</h1>
            <p style="color: var(--text-muted);">Consultez les bilans de fertilisation par campagne, parcelle et culture.</p>
        </div>

        <section class="card" style="margin-bottom: 3rem;">
            <h3 style="display: inline">Filtrer le rapport</h3>
            <a class="button" autofocus style="margin-left: 20px" href="rapport-engrais-brut.php?annee=<?= htmlspecialchars($annee_filter ?? ''); ?>&parcelle=<?= htmlspecialchars($parcelle_filter ?? ''); ?>&culture=<?= htmlspecialchars($culture_filter ?? ''); ?>" target="_blank">Imprimer le rapport</a>
            <div style="margin-top: 2rem;">
                <form method="get" style="display: flex; gap: 1rem; align-items: flex-end;">
                    <div style="flex:1;">
                        <label style="display:block; font-size: 1rem; font-weight: 600; margin-bottom: 0.25rem;">Année Culturale</label>
                        <select name="annee" style="width:100%;">
                            <option value="">Toutes les années</option>
                            <?php foreach ($annees_disponibles as $annee): ?>
                                <?php $selected = ((string)$annee === (string)$annee_filter) ? 'selected' : ''; ?>
                                <option value="<?= htmlspecialchars($annee) ?>" <?= $selected ?>><?= htmlspecialchars($annee) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div style="flex:1;">
                        <label style="display:block; font-size: 1rem; font-weight: 600; margin-bottom: 0.25rem;">Parcelle</label>
                        <select name="parcelle" style="width:100%;">
                            <option value="">Toutes les parcelles</option>
                            <?php foreach ($parcelles_disponibles as $parcelle_nom): ?>
                                <?php $selected = ($parcelle_nom === $parcelle_filter) ? 'selected' : ''; ?>
                                <option value="<?= htmlspecialchars($parcelle_nom) ?>" <?= $selected ?>><?= htmlspecialchars($parcelle_nom) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div style="flex:1;">
                        <label style="display:block; font-size: 1rem; font-weight: 600; margin-bottom: 0.25rem;">Culture</label>
                        <select name="culture" style="width:100%;">
                            <option value="">Toutes les cultures</option>
                            <?php foreach ($cultures_disponibles as $culture_nom): ?>
                                <?php $selected = ($culture_nom === $culture_filter) ? 'selected' : ''; ?>
                                <option value="<?= htmlspecialchars($culture_nom) ?>" <?= $selected ?>><?= htmlspecialchars($culture_nom) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <button type="submit">Appliquer les filtres</button>
                </form>
            </div>
        </section>

        <?php if (empty($interventions)): ?>
        <div class="card" style="text-align: center; color: var(--text-muted);">
            <p>Aucune intervention trouvée pour les critères sélectionnés.</p>
        </div>
        <?php else:
            $current_parcelle = '';
            $current_annee = '';
            $current_culture = '';
            $totals = ['NO3' => 0, 'P2O5' => 0, 'K2O' => 0, 'SO3' => 0, 'MgO' => 0, 'CaO' => 0];

            function afficherTotal($totals)
            {
        ?>
                <tr class="total-row">
                    <td colspan="5" style="text-align: right; padding-right: 2rem;">TOTAL CUMULÉ (U/ha)</td>
                    <td><?php echo round($totals['NO3'], 2); ?></td>
                    <td><?php echo round($totals['P2O5'], 2); ?></td>
                    <td><?php echo round($totals['K2O'], 2); ?></td>
                    <td><?php echo round($totals['SO3'], 2); ?></td>
                    <td><?php echo round($totals['MgO'], 2); ?></td>
                    <td><?php echo round($totals['CaO'], 2); ?></td>
                </tr>
                </tbody>
                </table>
            </div>
        </div>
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
                        afficherTotal($totals);
                    }
                    $current_parcelle = $parcelle;
                    $current_annee    = $annee;
                    $current_culture  = $culture;
                    $totals           = ['NO3' => 0, 'P2O5' => 0, 'K2O' => 0, 'SO3' => 0, 'MgO' => 0, 'CaO' => 0];
        ?>
        <div style="margin-bottom: 3rem; box-shadow: var(--shadow-md); border-radius: var(--radius); overflow: hidden;">
            <div class="report-header">
                <div>
                    <h3 style="margin:0; color: white;">Nom de Parcelle :
                        <?= htmlspecialchars($intervention['parcelle_nom']); ?>
                    </h3>
                    <div class="report-meta">
                        <?php $ilot_retval = detecterTypeNombre($intervention['parcelle_ilot_ou_x']);?>
                        <?php switch ($ilot_retval) {
                            case 1:?>
                                <span>Ilot PAC: <b><?= htmlspecialchars($intervention['parcelle_ilot_ou_x']) ?></b></span>
                                <span>Parcelle PAC: <b><?= htmlspecialchars($intervention['parcelle_parcelle_ou_y']) ?></b></span>
                            <?php break; case 2:?>
                                <span>Longitude GPS (décimal): <b><?= htmlspecialchars($intervention['parcelle_ilot_ou_x']) ?></b></span>
                                <span>Latitude GPS (décimal): <b><?= htmlspecialchars($intervention['parcelle_parcelle_ou_y']) ?></b></span>
                        <?php break; } ?>
                        <span>Surface: <b><?= htmlspecialchars($intervention['parcelle_surface']); ?> ha</b></span>
                        <span>Culture: <b><?= htmlspecialchars($intervention['type_culture']); ?></b></span>
                    </div>
                </div>
                <div style="text-align: right;">
                    <span class="badge">CAMPAGNE <?= htmlspecialchars($intervention['annee_culturale']); ?></span>
                </div>
            </div>
            <div class="table-container" style="border-radius: 0; box-shadow: none; margin-bottom: 0;">
                <table>
                    <thead>
                        <tr>
                            <th>Date</th>
                            <th>Engrais</th>
                            <th>Qté Totale</th>
                            <th>Qté/ha</th>
                            <th>Unité</th>
                            <th>NO3</th>
                            <th>P2O5</th>
                            <th>K2O</th>
                            <th>SO3</th>
                            <th>MgO</th>
                            <th>CaO</th>
                        </tr>
                    </thead>
                    <tbody>
        <?php
                }
        ?>
                        <tr>
                            <td><?= htmlspecialchars($intervention['date']); ?></td>
                            <td style="font-weight: 500;"><?= htmlspecialchars($intervention['engrais_nom']); ?></td>
                            <td><?= htmlspecialchars($intervention['quantite']); ?></td>
                            <td><?= htmlspecialchars($intervention['quantite_par_ha']); ?></td>
                            <td style="color: var(--text-muted); font-size: 0.8rem;"><?= htmlspecialchars($intervention['engrais_unite']); ?></td>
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

                if ($index === count($interventions) - 1) {
                    afficherTotal($totals);
                }
            }
        endif; ?>
    </div>
</body>

</html>