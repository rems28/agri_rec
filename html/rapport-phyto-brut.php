<?php
session_start();
require_once 'includes/db.php';

if (!isset($_SESSION['user_id'])) {
    header('Location: login.php');
    exit;
}

$db = getDB();

// Validation stricte des entrées utilisateur
$annee_filter = isset($_GET['annee']) && ctype_digit($_GET['annee']) ? $_GET['annee'] : null;
$parcelle_filter = isset($_GET['parcelle']) ? $_GET['parcelle'] : null;
$culture_filter = isset($_GET['culture']) ? $_GET['culture'] : null;

// Pagination
$limit = 20; // Nombre d'interventions par page
$page = isset($_GET['page']) && ctype_digit($_GET['page']) ? max(1, intval($_GET['page'])) : 1;
$offset = ($page - 1) * $limit;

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
        dip.cible AS cible,
        u.entity,
        u.telepac,
        u.siret
    FROM
        interventions_phytosanitaires ip, users u
    JOIN
        parcelles p ON ip.parcelle_id = p.id
    LEFT JOIN
        intervenants i ON ip.intervenant_id = i.id
    JOIN
        details_interventions_phytosanitaires dip ON ip.id = dip.intervention_id
    JOIN
        produits_phytosanitaires pp ON dip.produit_id = pp.id
";

$params = [];
if ($annee_filter) {
    $query .= " AND p.annee_culturale = :annee_culturale";
    $params[':annee_culturale'] = $annee_filter;
}
if ($parcelle_filter) {
    $query .= " AND p.nom = :parcelle_nom";
    $params[':parcelle_nom'] = $parcelle_filter;
}
if ($culture_filter) {
    $query .= " AND p.culture = :parcelle_culture";
    $params[':parcelle_culture'] = $culture_filter;
}

$query .= " ORDER BY p.annee_culturale DESC, p.nom, ip.date_debut, pp.nom
            LIMIT :limit OFFSET :offset";

$params[':limit'] = $limit;
$params[':offset'] = $offset;

try {
    $stmt = $db->prepare($query);
    if (!$stmt) {
        throw new Exception($db->lastErrorMsg());
    }

    foreach ($params as $key => $value) {
        $stmt->bindValue($key, $value, is_int($value) ? SQLITE3_INTEGER : SQLITE3_TEXT);
    }

    $result = $stmt->execute();
    if (!$result) {
        throw new Exception($db->lastErrorMsg());
    }

    // Stocker les interventions groupées
    $interventions = [];

    $entity  = '';
    $telepac = '';
    $siret   = '';

    while ($row = $result->fetchArray(SQLITE3_ASSOC)) {
        $key = $row['parcelle_annee_culturale'] . '_' . $row['parcelle_nom'];

        $entity  = $row['entity'];
        $telepac = $row['telepac'];
        $siret   = $row['siret'];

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

} catch (Exception $e) {
    die('Erreur : ' . $e->getMessage());
}

// Compter le nombre total d'interventions pour la pagination
$count_query = "SELECT COUNT(DISTINCT ip.id) as total FROM interventions_phytosanitaires ip
                JOIN parcelles p ON ip.parcelle_id = p.id
                WHERE 1=1";
if ($annee_filter) {
    $count_query .= " AND p.annee_culturale = :annee_culturale";
}
if ($parcelle_filter) {
    $count_query .= " AND p.nom = :parcelle_nom";
}
if ($culture_filter) {
    $count_query .= " AND p.culture = :culture";
}

$count_stmt = $db->prepare($count_query);
if ($annee_filter) {
    $count_stmt->bindValue(':annee_culturale', $annee_filter, SQLITE3_TEXT);
}
if ($parcelle_filter) {
    $count_stmt->bindValue(':parcelle_nom', $parcelle_filter, SQLITE3_TEXT);
}
if ($culture_filter) {
    $count_stmt->bindValue(':culture', $culture_filter, SQLITE3_TEXT);
}

$count_result = $count_stmt->execute();
$total_interventions = $count_result->fetchArray(SQLITE3_ASSOC)['total'];
$total_pages = ceil($total_interventions / $limit);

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
    <h2><?= htmlspecialchars($entity); ?> - Telepac: <?= htmlspecialchars($telepac); ?> - SIRET: <?= htmlspecialchars($siret); ?></h2>
    <br>
    <!-- Formulaire de tri -->
    <form method="get">
        <select name="annee">
            <option value="">Toutes les années</option>
            <?php
            $annees = $db->query("SELECT DISTINCT annee_culturale FROM parcelles ORDER BY annee_culturale");
            while ($annee = $annees->fetchArray(SQLITE3_ASSOC)) {
                $selected = ($annee['annee_culturale'] == $annee_filter) ? 'selected' : '';
                echo "<option value='" . htmlspecialchars($annee['annee_culturale']) . "' $selected>" . htmlspecialchars($annee['annee_culturale']) . "</option>";
            }
            ?>
        </select>
        <select name="parcelle">
            <option value="">Toutes les parcelles</option>
            <?php
            $parcelles = $db->query("SELECT DISTINCT nom FROM parcelles ORDER BY nom");
            while ($parcelle = $parcelles->fetchArray(SQLITE3_ASSOC)) {
                $selected = ($parcelle['nom'] == $parcelle_filter) ? 'selected' : '';
                echo "<option value='" . htmlspecialchars($parcelle['nom']) . "' $selected>" . htmlspecialchars($parcelle['nom']) . "</option>";
            }
            ?>
        </select>
        <select name="culture">
            <option value="">Toutes les cultures</option>
            <?php
            $cultures = $db->query("SELECT DISTINCT culture FROM parcelles ORDER BY culture");
            while ($culture = $cultures->fetchArray(SQLITE3_ASSOC)) {
                $selected = ($culture['culture'] == $culture_filter) ? 'selected' : '';
                echo "<option value='" . htmlspecialchars($culture['culture']) . "' $selected>" . htmlspecialchars($culture['culture']) . "</option>";
            }
            ?>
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
                        <th colspan="7">
                            Année culturale: <?= htmlspecialchars($intervention['parcelle_annee_culturale']) ?> |
                            Parcelle : <?= htmlspecialchars($intervention['parcelle_nom']) ?> <br/>
                            N°Ilot PAC ou longitude GPS (Décimal): <?= htmlspecialchars($intervention['parcelle_ilot_ou_x']) ?> |
                            N°Parcelle PAC ou latitude GPS (Décimal): <?= htmlspecialchars($intervention['parcelle_parcelle_ou_y']) ?> <br/>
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
                    <?php $last_date_debut = ''; ?>
                    <?php foreach ($intervention['interventions'] as $detail) : ?>
                        <tr>
                            <td><?php if ($detail['date_debut'] !== $last_date_debut) { echo htmlspecialchars($detail['date_debut']); $last_date_debut = $detail['date_debut']; $print='1';} ?></td>
                            <td><?php if ($print == '1') { echo htmlspecialchars($detail['date_fin']);} ?></td>
                            <td><?php if ($print == '1') { echo htmlspecialchars($detail['stade']);} ?></td>
                            <td><?php if ($print == '1') { echo htmlspecialchars($detail['parcelle_surface_traitee']);} ?></td>
                            <td><?php if ($print == '1') { echo htmlspecialchars($detail['intervenant_siret']); $print = '0';} ?></td>
                            <td><?= htmlspecialchars($detail['produit_nom']) ?></td>
                            <td><?= htmlspecialchars($detail['produit_type']) ?></td>
                            <td><?= htmlspecialchars($detail['produit_amm']) ?></td>
                            <td><?= htmlspecialchars($detail['volume_total']) ?> <?= htmlspecialchars($detail['produit_unite']) ?></td>
                            <td><?= round($detail['volume_total'] / ($detail['parcelle_surface_traitee']), 3); ?> <?= htmlspecialchars($detail['produit_unite']) ?></td>
                            <td><?= htmlspecialchars($detail['cible']) ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
            <div class="intervention-separator"></div>
        <?php endforeach; ?>
    <?php endif; ?>

    <!-- Pagination -->
    <div class="pagination">
        <?php for ($i = 1; $i <= $total_pages; $i++) : ?>
            <?php if ($i == $page) : ?>
                <span class="current-page"><?= $i ?></span>
            <?php else : ?>
                <a href="?page=<?= $i ?><?= $annee_filter ? '&annee=' . urlencode($annee_filter) : '' ?><?= $parcelle_filter ? '&parcelle=' . urlencode($parcelle_filter) : '' ?><?= $culture_filter ? '&culture=' . urlencode($culture_filter) : '' ?>"><?= $i ?></a>
            <?php endif; ?>
        <?php endfor; ?>
    </div>

</body>
</html>