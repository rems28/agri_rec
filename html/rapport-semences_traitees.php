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
        interventions_semences_traitees ist
    JOIN
        parcelles p ON ist.parcelle_id = p.id
    LEFT JOIN
        intervenants i ON ist.intervenant_id = i.id
    JOIN
        details_interventions_semences_traitees dist ON ist.id = dist.intervention_id
    JOIN
        produits_phytosanitaires pp ON dist.produit_id = pp.id
    JOIN 
        users u ON p.user_id_creation = u.id
    WHERE p.parcelle_type = 'parcelle'
      AND u.telepac = (
          SELECT telepac
          FROM users
          WHERE id = :current_user_id
      )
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
// Requête principale avec filtres et pagination
$query = "
    SELECT
        ist.id AS intervention_id,
        STRFTIME('%d/%m/%Y %H:%M', ist.date_debut) AS date_debut,
        STRFTIME('%d/%m/%Y %H:%M', ist.date_fin) AS date_fin,
        ist.variete AS intervention_variete,
        ist.surface_semee AS intervention_surface_semee,
        ist.quantite AS intervention_quantite,
        ist.n_lot AS intervention_n_lot,
        p.id AS parcelle_id,
        p.nom AS parcelle_nom,
        p.annee_culturale AS parcelle_annee_culturale,
        p.ilot_ou_x AS parcelle_ilot_ou_x,
        p.parcelle_ou_y AS parcelle_parcelle_ou_y,
        i.id AS intervenant_id,
        i.siret AS intervenant_siret,
        p.culture AS type_culture,
        p.surface AS parcelle_surface,
        pp.nom AS produit_nom,
        pp.type_produit AS produit_type,
        pp.amm AS produit_amm,
        pp.substances_actives AS produit_substances_actives
    " . $base_sql . "
    ORDER BY p.annee_culturale DESC, p.nom, ist.date_debut, pp.nom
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
        exit('Une erreur interne est survenue. Veuillez réessayer plus tard.');
    }

    foreach ($params as $key => $value) {
        $stmt->bindValue($key, $value, is_int($value) ? SQLITE3_INTEGER : SQLITE3_TEXT);
    }

    $result = $stmt->execute();
    if (!$result) {
        error_log('AgriRec SQLite try:execute error (' . basename(__FILE__) . ':' . __LINE__ . '): ' . $db->lastErrorMsg());
        http_response_code(500);
        exit('Une erreur interne est survenue. Veuillez réessayer plus tard.');
    }

    // Stocker les interventions groupées
    $interventions = [];

    while ($row = $result->fetchArray(SQLITE3_ASSOC)) {
        $key = $row['parcelle_annee_culturale'] . '_' . $row['parcelle_nom'];

        if (!isset($interventions[$key])) {
            $interventions[$key] = [
                'parcelle_annee_culturale' => $row['parcelle_annee_culturale'],
                'parcelle_id' => $row['parcelle_id'],
                'parcelle_nom' => $row['parcelle_nom'],
                'parcelle_ilot_ou_x' => $row['parcelle_ilot_ou_x'],
                'parcelle_parcelle_ou_y' => $row['parcelle_parcelle_ou_y'],
                'parcelle_surface' => $row['parcelle_surface'],
                'date_debut' => $row['date_debut'],
                'date_fin' => $row['date_fin'],
                'type_culture' => $row['type_culture'],
                'intervention_variete' => $row['intervention_variete'],
                'intervention_surface_semee' => $row['intervention_surface_semee'],
                'intervention_quantite' => $row['intervention_quantite'],
                'intervention_n_lot' => $row['intervention_n_lot'],
                'intervenant_siret' => $row['intervenant_siret'],
                'interventions' => []
            ];
        }

        $interventions[$key]['interventions'][] = [
            'date_debut' => $row['date_debut'],
            'date_fin' => $row['date_fin'],
            'type_culture' => $row['type_culture'],
            'intervention_variete' => $row['intervention_variete'],
            'intervention_surface_semee' => $row['intervention_surface_semee'],
            'intervention_quantite' => $row['intervention_quantite'],
            'intervention_n_lot' => $row['intervention_n_lot'],
            'intervenant_siret' => $row['intervenant_siret'],
            'produit_nom' => $row['produit_nom'],
            'produit_substances_actives' => $row['produit_substances_actives'],
        ];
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
        error_log('AgriRec SQLite filters:prepare error (' . basename(__FILE__) . ':' . __LINE__ . '): ' . $db->lastErrorMsg());
        http_response_code(500);
        exit('Une erreur interne est survenue. Veuillez réessayer plus tard.');
    }
    foreach ($base_params as $key => $value) {
        $filters_stmt->bindValue($key, $value, is_int($value) ? SQLITE3_INTEGER : SQLITE3_TEXT);
    }
    $filters_result = $filters_stmt->execute();
    if (!$filters_result) {
        error_log('AgriRec SQLite filters:execute error (' . basename(__FILE__) . ':' . __LINE__ . '): ' . $db->lastErrorMsg());
        http_response_code(500);
        exit('Une erreur interne est survenue. Veuillez réessayer plus tard.');
    }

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

    // Tri propre des parcelles et cultures
    natcasesort($parcelles_disponibles);
    natcasesort($cultures_disponibles);

    // Compter le nombre total d'interventions pour la pagination
    $count_stmt = $db->prepare("SELECT COUNT(DISTINCT ist.id) AS total " . $base_sql);
    if (!$count_stmt) {
        error_log('AgriRec SQLite count:prepare error (' . basename(__FILE__) . ':' . __LINE__ . '): ' . $db->lastErrorMsg());
        http_response_code(500);
        exit('Une erreur interne est survenue. Veuillez réessayer plus tard.');
    }
    foreach ($base_params as $key => $value) {
        $count_stmt->bindValue($key, $value, is_int($value) ? SQLITE3_INTEGER : SQLITE3_TEXT);
    }
    $count_result = $count_stmt->execute();
    if (!$count_result) {
        error_log('AgriRec SQLite count:execute error (' . basename(__FILE__) . ':' . __LINE__ . '): ' . $db->lastErrorMsg());
        http_response_code(500);
        exit('Une erreur interne est survenue. Veuillez réessayer plus tard.');
    }

    $total_interventions = $count_result->fetchArray(SQLITE3_ASSOC)['total'] ?? 0;
    $total_pages = ceil($total_interventions / $limit);

} catch (Exception $e) {
    error_log('AgriRec SQLite catch error (' . basename(__FILE__) . ':' . __LINE__ . '): ' . $db->lastErrorMsg());
    http_response_code(500);
    exit('Une erreur interne est survenue. Veuillez réessayer plus tard.');
}
?>

<!DOCTYPE html>
<html lang="fr">

<head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <title>Registre des semences traitées - AgriRec</title>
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
                <h2 style="margin:0; font-size: 1.25rem;">AgriRec Bienvenue <?= htmlspecialchars($user_info['username'])?></h2>
            </a>
        </div>
        <nav>
            <ul>
                <li><a href="index.php">Tableau de bord</a></li>
                <?php if ($user_info['user_type'] == 'admin' || $user_info['user_type'] == 'utilisateur' ){ ?><li><a href="interventions_semences_traitees.php">Saisir un semis de semences traitées</a></li> <?php }; ?>
            </ul>
        </nav>
        <form id="logout" action="logout.php" method="post">
            <button class="danger">Déconnexion</button>
        </form>
    </header>

    <div class="container">
        <div style="margin-bottom: 2rem;">
            <h1>Registre des semences traitées</h1>
            <p style="color: var(--text-muted);">Consultez le registre</p>
        </div>

        <section class="card" style="margin-bottom: 3rem;">
            <h3 style="display: inline">Filtrer le registre</h3>
            <a class="button" autofocus style="margin-left: 20px" href="rapport-phyto-brut.php?annee=<?= htmlspecialchars($annee_filter ?? ''); ?>&parcelle=<?= htmlspecialchars($parcelle_filter ?? ''); ?>&culture=<?= htmlspecialchars($culture_filter ?? ''); ?>" target="_blank">Imprimer le rapport</a>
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
        <?php else: ?>
        <?php foreach ($interventions as $intervention): ?>
        <div style="margin-bottom: 3rem; box-shadow: var(--shadow-md); border-radius: var(--radius); overflow: hidden;">
            <div class="report-header">
                <div>
                    <h3 style="margin:0; color: white;">Parcelle :
                        <?= htmlspecialchars($intervention['parcelle_nom']) ?>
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
                        <span>Surface: <b><?= htmlspecialchars($intervention['parcelle_surface']) ?> ha</b></span>
                        <span>Culture: <b><?= htmlspecialchars($intervention['type_culture']) ?></b></span>
                    </div>
                </div>
                <div style="text-align: right;">
                    <span class="badge">CAMPAGNE <?= htmlspecialchars($intervention['parcelle_annee_culturale']) ?></span>
                </div>
            </div>
            <div class="table-container" style="border-radius: 0; box-shadow: none; margin-bottom: 0;">
                <table>
                    <thead>
                        <tr>
                            <th>Date & heure de début</th>
                            <th>Date & heure de fin</th>
                            <th>Variété</th>
                            <th>Surface semée réelle</th>
                            <th>Quantité totale</th>
                            <th>Dose/ha</th>
                            <th>N° lot</th>
                            <th>Intervenant</th>
                            <th>Produit</th>
                            <th>Substances actives</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php $last_date_debut = ''; $print = '0'; ?>
                        <?php foreach ($intervention['interventions'] as $detail): ?>
                        <tr>
                            <td>
                                <?php if ($detail['date_debut'] !== $last_date_debut): ?>
                                    <span style="font-weight: 600;">
                                        <?= htmlspecialchars($detail['date_debut']) ?>
                                    </span>
                                    <?php $last_date_debut = $detail['date_debut']; $print = '1'; ?>
                                <?php endif; ?>
                            </td>
                            <td>
                                <?php if ($print == '1'): ?>
                                    <span style="font-weight: 600;">
                                        <?= htmlspecialchars($detail['date_fin']) ?>
                                    </span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <?php if ($print == '1'): ?>
                                    <span style="font-weight: 600;">
                                        <?= htmlspecialchars($detail['intervention_variete']) ?>
                                    </span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <?php if ($print == '1'): ?>
                                    <span style="font-weight: 600;">
                                        <?= htmlspecialchars($detail['intervention_surface_semee']) ?>
                                    </span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <?php if ($print == '1'): ?>
                                    <span style="font-weight: 600;">
                                        <?= htmlspecialchars($detail['intervention_quantite']) ?>
                                    </span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <?php if ($print == '1'): ?>
                                    <span style="font-weight: 600;">
                                        <?= (!empty($detail['intervention_surface_semee']) && (float)$detail['intervention_surface_semee'] > 0)
                                            ? round((float)$detail['intervention_quantite'] / (float)$detail['intervention_surface_semee'], 3)
                                            : 0; ?>
                                    </span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <?php if ($print == '1'): ?>
                                    <span style="font-weight: 600;">
                                        <?= htmlspecialchars($detail['intervention_n_lot']) ?>
                                    </span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <?php if ($print == '1'): ?>
                                    <span style="font-weight: 600;">
                                        <?= htmlspecialchars($detail['intervenant_siret']) ?>
                                    </span>
                                    <?php $print = '0'; ?>
                                <?php endif; ?>
                            </td>
                            <td style="font-weight: 500;">
                                <?= htmlspecialchars($detail['produit_nom']) ?>
                            </td>
                            <td><?= htmlspecialchars($detail['produit_substances_actives']) ?></td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
        <?php endforeach; ?>
        <?php endif; ?>

        <?php if ($total_pages > 1): ?>
        <div style="display: flex; justify-content: center; gap: 0.5rem; margin-top: 2rem; margin-bottom: 4rem;">
            <?php for ($i = 1; $i <= $total_pages; $i++): ?>
            <a href="?page=<?= $i ?><?= $annee_filter ? '&annee=' . urlencode($annee_filter) : '' ?><?= $parcelle_filter ? '&parcelle=' . urlencode($parcelle_filter) : '' ?><?= $culture_filter ? '&culture=' . urlencode($culture_filter) : '' ?>"
                style="padding: 0.5rem 1rem; border-radius: var(--radius); text-decoration: none; <?= ($i == $page) ? 'background: var(--primary-color); color: white;' : 'background: white; color: var(--primary-color); border: 1px solid var(--primary-color);' ?>">
                <?= $i ?>
            </a>
            <?php endfor; ?>
        </div>
        <?php endif; ?>
    </div>
</body>

</html>