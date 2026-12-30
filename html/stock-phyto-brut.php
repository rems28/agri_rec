<?php
session_start();
require_once 'includes/db.php';

// Vérifier si le fichier de base de données existe
if (!file_exists(DB_PATH)) {
    header("Location: install.php");
    exit();}

if (!isset($_SESSION['user_id'])) {
    header('Location: login.php');
    exit();}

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
$annee_filter = isset($_GET['annee']) && ctype_digit($_GET['annee']) ? $_GET['annee'] : null;

// CTE commune aux requêtes (sans users)
$cte_sql = "
WITH toutes_interventions_details AS (
    -- 1. Branche Interventions Phytosanitaires
    SELECT
        ip.parcelle_id,
        dip.produit_id,
        dip.volume_total
    FROM interventions_phytosanitaires ip
    JOIN details_interventions_phytosanitaires dip
        ON ip.id = dip.intervention_id

    UNION ALL

    -- 2. Branche Traitements de Semences (table d'interventions distincte)
    SELECT
        its.parcelle_id,
        dits.produit_id,
        dits.volume_total
    FROM interventions_traitement_semences its
    JOIN details_interventions_traitement_semences dits
        ON its.id = dits.intervention_id
)
";

$where_sql = "";
$where_sql = " JOIN users u
    ON p.user_id_creation = u.id
WHERE u.telepac = (
    SELECT telepac
    FROM users
    WHERE id = :current_user_id
)";
$params = [];
if ($annee_filter) {
    $where_sql .= " AND p.annee_culturale = :parcelle_annee_culturale";
    $params[':parcelle_annee_culturale'] = $annee_filter;
}
$params[':current_user_id'] = $user_info['id'];
// Requête principale avec filtre
$query = $cte_sql . "
SELECT
    p.id AS parcelle_id,
    p.annee_culturale AS parcelle_annee_culturale,
    pp.nom AS produit_nom,
    pp.unite_emballage AS produit_unite,
    pp.type_produit AS produit_type,
    pp.amm AS produit_amm,
    COALESCE(SUM(tid.volume_total), 0) AS volume_total
FROM toutes_interventions_details tid
JOIN produits_phytosanitaires pp
    ON tid.produit_id = pp.id
JOIN parcelles p
    ON tid.parcelle_id = p.id
" . $where_sql . "
GROUP BY p.annee_culturale, pp.nom
ORDER BY p.annee_culturale DESC, pp.nom
";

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

    // Stocker les interventions groupées par année culturale
    $interventions = [];

    while ($row = $result->fetchArray(SQLITE3_ASSOC)) {
        $key = $row['parcelle_annee_culturale'];

        if (!isset($interventions[$key])) {
            $interventions[$key] = [
                'parcelle_annee_culturale' => $row['parcelle_annee_culturale'],
                'parcelle_id' => $row['parcelle_id'],
                'interventions' => []
            ];
        }

        $interventions[$key]['interventions'][] = [
            'produit_nom'   => $row['produit_nom'],
            'produit_unite' => $row['produit_unite'],
            'produit_type'  => $row['produit_type'],
            'produit_amm'   => $row['produit_amm'],
            'volume_total'  => $row['volume_total'],
        ];
    }

    // Récupération des années culturelles présentes dans la requête filtrée
    $annees_query = $cte_sql . "
    SELECT DISTINCT
        p.annee_culturale
    FROM toutes_interventions_details tid
    JOIN produits_phytosanitaires pp
        ON tid.produit_id = pp.id
    JOIN parcelles p
        ON tid.parcelle_id = p.id
    " . $where_sql . "
    ORDER BY p.annee_culturale DESC
    ";

    $annees_stmt = $db->prepare($annees_query);
    if (!$annees_stmt) {
        error_log('AgriRec SQLite annees:prepare error (' . basename(__FILE__) . ':' . __LINE__ . '): ' . $db->lastErrorMsg());
        http_response_code(500);
        exit('Une erreur interne est survenue. Veuillez réessayer plus tard.');}

    foreach ($params as $key => $value) {
        $annees_stmt->bindValue($key, $value, is_int($value) ? SQLITE3_INTEGER : SQLITE3_TEXT);
    }

    $annees_result = $annees_stmt->execute();
    if (!$annees_result) {
        error_log('AgriRec SQLite annees:execute error (' . basename(__FILE__) . ':' . __LINE__ . '): ' . $db->lastErrorMsg());
        http_response_code(500);
        exit('Une erreur interne est survenue. Veuillez réessayer plus tard.');}

    $annees_disponibles = [];
    while ($a_row = $annees_result->fetchArray(SQLITE3_ASSOC)) {
        if (!empty($a_row['annee_culturale']) && !in_array($a_row['annee_culturale'], $annees_disponibles, true)) {
            $annees_disponibles[] = $a_row['annee_culturale'];
        }
    }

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
    <title>Produits phytosanitaires utilisés</title>
    <link rel="stylesheet" href="includes/style.brut.css" />
</head>
<body>
    <h1>Produits phytosanitaires utilisés</h1>
    <h2>Société: <?= htmlspecialchars($user_info['entity']); ?> - Telepac: <?= htmlspecialchars($user_info['telepac']); ?> - SIRET: <?= htmlspecialchars($user_info['siret']); ?></h2>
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
                            Année culturale: <?= htmlspecialchars($intervention['parcelle_annee_culturale']) ?>
                        </th>
                    </tr>
                    <tr>
                        <th>Produit</th>
                        <th>Type de produit</th>
                        <th>AMM</th>
                        <th>Volume total utilisé sur l'année</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($intervention['interventions'] as $detail) : ?>
                        <tr>
                            <td><?= htmlspecialchars($detail['produit_nom']) ?></td>
                            <td><?= htmlspecialchars($detail['produit_type']) ?></td>
                            <td><?= htmlspecialchars($detail['produit_amm']) ?></td>
                            <td><?= htmlspecialchars($detail['volume_total']) ?> <?= htmlspecialchars($detail['produit_unite']) ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
            <div class="intervention-separator"></div>
        <?php endforeach; ?>
    <?php endif; ?>

</body>
</html>