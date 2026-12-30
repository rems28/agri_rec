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
    error_log('AgriRec SQLite user:prepare error (' . basename(__FILE__) . ':' . __LINE__ . '): ' . $db->lastErrorMsg());
    http_response_code(500);
    exit('Une erreur interne est survenue. Veuillez réessayer plus tard.');
}
$user_info = $user_result->fetchArray(SQLITE3_ASSOC) ?: [];

if (!is_array($user_info) || empty($user_info)) {
    destroyCurrentSession();
    header("Location: login.php");
    exit();}

if (!in_array($user_info['user_type'] ?? '', ['admin', 'utilisateur', 'invite'], true)) {
    header("Location: index.php");
    exit();}

// Validation stricte des entrées utilisateur
$annee_filter    = isset($_GET['annee']) && ctype_digit($_GET['annee']) ? $_GET['annee'] : null;
$parcelle_filter = isset($_GET['parcelle']) && $_GET['parcelle'] !== '' ? $_GET['parcelle'] : null;
$culture_filter  = isset($_GET['culture']) && $_GET['culture'] !== '' ? $_GET['culture'] : null;

// Pagination
$limit  = 20; // Nombre d'interventions par page
$page   = isset($_GET['page']) && ctype_digit($_GET['page']) ? max(1, intval($_GET['page'])) : 1;
$offset = ($page - 1) * $limit;

// Tronc commun SQL (sans users)
$base_sql = "
    FROM
        interventions_phytosanitaires ip
    JOIN
        parcelles p ON ip.parcelle_id = p.id
    LEFT JOIN
        intervenants i ON ip.intervenant_id = i.id
    JOIN
        details_interventions_phytosanitaires dip ON ip.id = dip.intervention_id
    JOIN
        produits_phytosanitaires pp ON dip.produit_id = pp.id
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
// Requête SQL avec filtres et pagination
$query = "
    SELECT
        ip.id AS intervention_id,
        STRFTIME('%d/%m/%Y %H:%M', ip.date_debut) AS date_debut,
        STRFTIME('%d/%m/%Y %H:%M', ip.date_fin) AS date_fin,
        ip.stade,
        ip.surface_traitee AS parcelle_surface_traitee,
        p.id AS parcelle_id,
        p.nom AS parcelle_nom,
        p.annee_culturale AS parcelle_annee_culturale,
        p.ilot_ou_x AS parcelle_ilot_ou_x,
        p.parcelle_ou_y AS parcelle_parcelle_ou_y,
        i.id AS intervenant_id,
        i.siret AS intervenant_siret,
        p.culture AS type_culture,
        p.surface,
        pp.nom AS produit_nom,
        pp.unite_emballage AS produit_unite,
        pp.type_produit AS produit_type,
        pp.amm AS produit_amm,
        dip.volume_total,
        dip.cible AS cible
    " . $base_sql . "
    ORDER BY p.annee_culturale DESC, p.nom, ip.date_debut, pp.nom
    LIMIT :limit OFFSET :offset
";

$params = $base_params;
$params[':limit'] = $limit;
$params[':offset'] = $offset;

try {
    $stmt = $db->prepare($query);
    if (!$stmt) {
        error_log('AgriRec SQLite try:prepare error (' . basename(__FILE__) . ':' . __LINE__ . '): ' . $db->lastErrorMsg());
        http_response_code(500);
        exit('Une erreur interne est survenue. Veuillez réessayer plus tard.');}

    foreach ($params as $key => $value) {
        $stmt->bindValue($key, $value, is_int($value) ? SQLITE3_INTEGER : SQLITE3_TEXT);
    }

    $result = $stmt->execute();
    if (!$result) {
        error_log('AgriRec SQLite try:execute error (' . basename(__FILE__) . ':' . __LINE__ . '): ' . $db->lastErrorMsg());
        http_response_code(500);
        exit('Une erreur interne est survenue. Veuillez réessayer plus tard.');}

    // Stocker les interventions groupées
    $interventions = [];

    while ($row = $result->fetchArray(SQLITE3_ASSOC)) {
        $key = $row['parcelle_annee_culturale'] . '_' . $row['parcelle_nom'];

        if (!isset($interventions[$key])) {
            $interventions[$key] = [
                'parcelle_id' => $row['parcelle_id'],
                'parcelle_nom' => $row['parcelle_nom'],
                'parcelle_annee_culturale' => $row['parcelle_annee_culturale'],
                'parcelle_ilot_ou_x' => $row['parcelle_ilot_ou_x'],
                'parcelle_parcelle_ou_y' => $row['parcelle_parcelle_ou_y'],
                'surface' => $row['surface'],
                'type_culture' => $row['type_culture'],
                'interventions' => []
            ];
        }

        $interventions[$key]['interventions'][] = [
            'date_debut' => $row['date_debut'],
            'date_fin' => $row['date_fin'],
            'stade' => $row['stade'],
            'produit_nom' => $row['produit_nom'],
            'produit_unite' => $row['produit_unite'],
            'produit_type' => $row['produit_type'],
            'produit_amm' => $row['produit_amm'],
            'volume_total' => $row['volume_total'],
            'surface' => $row['surface'],
            'parcelle_surface_traitee' => $row['parcelle_surface_traitee'],
            'intervenant_siret' => $row['intervenant_siret'],
            'cible' => $row['cible']
        ];
    }

    // Récupération des années, parcelles et cultures présentes dans la requête filtrée
    $filters_sql = "
        SELECT DISTINCT
            p.annee_culturale,
            p.nom AS parcelle_nom,
            p.culture AS type_culture
        " . $base_sql . "
        ORDER BY p.annee_culturale, p.nom, p.culture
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

    // Compter le nombre total d'interventions pour la pagination
    $count_stmt = $db->prepare("SELECT COUNT(DISTINCT ip.id) AS total " . $base_sql);
    if (!$count_stmt) {
    error_log('AgriRec SQLite count:prepare error (' . basename(__FILE__) . ':' . __LINE__ . '): ' . $db->lastErrorMsg());
    http_response_code(500);
    exit('Une erreur interne est survenue. Veuillez réessayer plus tard.');}

    foreach ($base_params as $key => $value) {
        $count_stmt->bindValue($key, $value, is_int($value) ? SQLITE3_INTEGER : SQLITE3_TEXT);
    }
    $count_result = $count_stmt->execute();
    if (!$count_result) {
    error_log('AgriRec SQLite count:execute error (' . basename(__FILE__) . ':' . __LINE__ . '): ' . $db->lastErrorMsg());
    http_response_code(500);
    exit('Une erreur interne est survenue. Veuillez réessayer plus tard.');}

    $total_interventions = $count_result->fetchArray(SQLITE3_ASSOC)['total'] ?? 0;
    $total_pages = ceil($total_interventions / $limit);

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
    <title>Registre des interventions phytosanitaires - Agrirec</title>
    <link rel="stylesheet" href="includes/style.brut.css" />
</head>
<body>
    <h1>Registre des interventions phytosanitaires</h1>
    <h2><?= htmlspecialchars($user_info['entity']); ?> - Telepac: <?= htmlspecialchars($user_info['telepac']); ?> - SIRET: <?= htmlspecialchars($user_info['siret']); ?></h2>
    <br>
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

    <!-- Affichage du tableau des interventions -->
    <?php if (empty($interventions)) : ?>
        <p>Aucune intervention trouvée pour les critères sélectionnés.</p>
    <?php else : ?>
        <?php foreach ($interventions as $intervention) : ?>
            <table>
                <thead>
                    <tr>
                        <th colspan="4">
                            <?php $ilot_retval = detecterTypeNombre($intervention['parcelle_ilot_ou_x']);?>
                            Année culturale: <?= htmlspecialchars($intervention['parcelle_annee_culturale']) ?> |
                            Parcelle : <?= htmlspecialchars($intervention['parcelle_nom']) ?> <br/>
                            <?php switch ($ilot_retval) {
                                case 1:?>
                                    N°Ilot PAC: <?= htmlspecialchars($intervention['parcelle_ilot_ou_x']) ?> |
                                    N°Parcelle PAC: <?= htmlspecialchars($intervention['parcelle_parcelle_ou_y']) ?> <br/>
                                <?php break; case 2:?>
                                    Longitude GPS (décimal): <?= htmlspecialchars($intervention['parcelle_ilot_ou_x']) ?> |
                                    Latitude GPS (décimal): <?= htmlspecialchars($intervention['parcelle_parcelle_ou_y']) ?> <br/>
                            <?php break; } ?>
                            Surface : <?= htmlspecialchars($intervention['surface']) ?> ha |
                            Culture : <?= htmlspecialchars($intervention['type_culture']) ?>
                        </th>
                    </tr>
                    <tr>
                        <th>Date & heure de début</th>
                        <th>Date & heure de fin</th>
                        <th>Stade</th>
                        <th>Surface traitée réelle (ha)</th>
                        <th>Intervenant</th>
                        <th>Produit</th>
                        <th>Type de produit</th>
                        <th>AMM</th>
                        <th>Volume total</th>
                        <th>Dose/ha</th>
                        <th>Cible</th>
                    </tr>
                </thead>
                <tbody>
                    <?php $last_date_debut = ''; $print = '0'; ?>
                    <?php foreach ($intervention['interventions'] as $detail) : ?>
                        <tr>
                            <td><?php if ($detail['date_debut'] !== $last_date_debut) { echo htmlspecialchars($detail['date_debut']); $last_date_debut = $detail['date_debut']; $print = '1'; } ?></td>
                            <td><?php if ($print == '1') { echo htmlspecialchars($detail['date_fin']); } ?></td>
                            <td><?php if ($print == '1') { echo htmlspecialchars($detail['stade']); } ?></td>
                            <td><?php if ($print == '1') { echo htmlspecialchars($detail['parcelle_surface_traitee']); } ?></td>
                            <td><?php if ($print == '1') { echo htmlspecialchars($detail['intervenant_siret']); $print = '0'; } ?></td>
                            <td><?= htmlspecialchars($detail['produit_nom']) ?></td>
                            <td><?= htmlspecialchars($detail['produit_type']) ?></td>
                            <td><?= htmlspecialchars($detail['produit_amm']) ?></td>
                            <td><?= htmlspecialchars($detail['volume_total']) ?> <?= htmlspecialchars($detail['produit_unite']) ?></td>
                            <td>
                                <?= (!empty($detail['parcelle_surface_traitee']) && (float)$detail['parcelle_surface_traitee'] > 0)
                                    ? round((float)$detail['volume_total'] / (float)$detail['parcelle_surface_traitee'], 3)
                                    : 0; ?>
                                <?= htmlspecialchars($detail['produit_unite']) ?>
                            </td>
                            <td><?= htmlspecialchars($detail['cible']) ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
            <div class="intervention-separator"></div>
        <?php endforeach; ?>
    <?php endif; ?>

    <!-- Pagination -->
    <?php if ($total_pages > 1) : ?>
    <div class="pagination">
        <?php for ($i = 1; $i <= $total_pages; $i++) : ?>
            <?php if ($i == $page) : ?>
                <span class="current-page"><?= $i ?></span>
            <?php else : ?>
                <a href="?page=<?= $i ?><?= $annee_filter ? '&annee=' . urlencode($annee_filter) : '' ?><?= $parcelle_filter ? '&parcelle=' . urlencode($parcelle_filter) : '' ?><?= $culture_filter ? '&culture=' . urlencode($culture_filter) : '' ?>"><?= $i ?></a>
            <?php endif; ?>
        <?php endfor; ?>
    </div>
    <?php endif; ?>

</body>
</html>