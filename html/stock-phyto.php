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

// CTE commune aux deux requêtes (sans users)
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
    <title>Utilisation Phytos - AgriRec</title>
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
                <h2 style="margin:0; font-size: 1.25rem;">AgriRec</h2>
            </a>
        </div>
        <nav>
            <ul>
                <li><a href="index.php">Tableau de bord </a></li>
                <?php if ( $user_info['user_type'] == 'admin' || $user_info['user_type'] == 'utilisateur' ){ ?><li><a href="interventions_phyto.php">Saisir une intervention</a></li> <?php }; ?>
            </ul>
        </nav>
        <form id="logout" action="logout.php" method="post">
            <button class="danger">Déconnexion</button>
        </form>
    </header>

    <div class="container">
        <div style="margin-bottom: 2rem;">
            <h1>Produits phytosanitaires utilisés</h1>
            <p style="color: var(--text-muted);">Consultez les produits phytosanitaires utilisés.</p>
        </div>

        <section class="card" style="margin-bottom: 3rem;">
            <h3>Filtrer le registre</h3>
            <div class="flex-inline">
                <div>
                    <form method="get" style="display: flex; gap: 1rem; align-items: flex-end;">
                        <div class="flex-inline">
                            <label style="display:block; font-size: 1rem; font-weight: 600; margin-bottom: 0.25rem;">Année culturale</label>
                            <select name="annee" style="width:100%;max-width:200px;">
                                <option value="">Toutes les années</option>
                                <?php foreach ($annees_disponibles as $annee): ?>
                                    <?php $selected = ((string)$annee === (string)$annee_filter) ? 'selected' : ''; ?>
                                    <option value="<?= htmlspecialchars($annee) ?>" <?= $selected ?>><?= htmlspecialchars($annee) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div style="flex:1;">
                            <button type="submit">Appliquer les filtres</button>
                        </div>
                    </form>
                </div>
                <div style="flex:1; margin-top:20px; text-align:right">
                    <a class="button" autofocus href="stock-phyto-brut.php?annee=<?= htmlspecialchars($annee_filter ?? ''); ?>" target="_blank">Imprimer le rapport</a>
                </div>
            </div>
        </section>

        <?php if (empty($interventions)): ?>
        <div class="card" style="text-align: center; color: var(--text-muted);">
            <p>Aucun phytosanitaire trouvé pour les critères sélectionnés.</p>
        </div>
        <?php else: ?>
        <?php foreach ($interventions as $intervention): ?>
        <div style="margin-bottom: 3rem; box-shadow: var(--shadow-md); border-radius: var(--radius); overflow: hidden;">
            <div class="report-header">
                <div>
                    <h3 style="margin:0; color: white;">Année : <?= htmlspecialchars($intervention['parcelle_annee_culturale']) ?></h3>
                </div>
            </div>
            <div class="table-container" style="border-radius: 0; box-shadow: none; margin-bottom: 0;">
                <table>
                    <thead>
                        <tr>
                            <th>Produit</th>
                            <th>Type de produit</th>
                            <th>AMM</th>
                            <th>Volume total</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($intervention['interventions'] as $detail): ?>
                        <tr>
                            <td style="font-weight: 500;"><?= htmlspecialchars($detail['produit_nom']) ?></td>
                            <td><?= htmlspecialchars($detail['produit_type']) ?></td>
                            <td><?= htmlspecialchars($detail['produit_amm']) ?></td>
                            <td>
                                <?= htmlspecialchars($detail['volume_total']) ?>
                                <?= htmlspecialchars($detail['produit_unite']) ?>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
        <?php endforeach; ?>
        <?php endif; ?>
    </div>
</body>

</html>