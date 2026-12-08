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

// Requête SQL avec filtres et pagination
$query = "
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
    FROM interventions_traitement_semences its -- Nom exact de la table d'interventions à vérifier
    JOIN details_interventions_traitement_semences dits
        ON its.id = dits.intervention_id
)
SELECT
    p.id AS parcelle_id,
    p.annee_culturale AS parcelle_annee_culturale,
    pp.nom AS produit_nom,
    pp.unite_emballage AS produit_unite,
    pp.type_produit AS produit_type,
    pp.amm AS produit_amm,
    COALESCE(SUM(tid.volume_total), 0) AS volume_total,
    u.entity,
    u.siret,
    u.telepac
FROM toutes_interventions_details tid, users u
JOIN produits_phytosanitaires pp
    ON tid.produit_id = pp.id
JOIN parcelles p
    ON tid.parcelle_id = p.id
";

$params = [];
if ($annee_filter) {
    $query .= " WHERE p.annee_culturale = :parcelle_annee_culturale";
    $params[':parcelle_annee_culturale'] = $annee_filter;
}

$query .= " GROUP BY p.annee_culturale, pp.nom
            ORDER BY p.annee_culturale DESC, pp.nom";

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
        $key = $row['parcelle_annee_culturale'];

        $entity = $row['entity'];
        $siret = $row['siret'];
        $telepac = $row['telepac'];

        if (!isset($interventions[$key])) {
            $interventions[$key] = [
                'parcelle_annee_culturale' => $row['parcelle_annee_culturale'],
                'parcelle_id' => $row['parcelle_id'],
                'interventions' => []
            ];
        }

        $interventions[$key]['interventions'][] = [
            'produit_nom' => $row['produit_nom'],
            'produit_unite' => $row['produit_unite'],
            'produit_type' => $row['produit_type'],
            'produit_amm' => $row['produit_amm'],
            'volume_total' => $row['volume_total'],
        ];
    }

} catch (Exception $e) {
    die('Erreur : ' . $e->getMessage());
}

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
    <h2>Société: <?= htmlspecialchars($entity); ?> - Telepac: <?= htmlspecialchars($telepac); ?> - SIRET: <?=htmlspecialchars($siret); ?></h2>
    <br>
    <!-- Formulaire de tri -->
    <form method="get">
        <select name="annee">
            <option value="">Toutes les années</option>
            <?php
            $annees = $db->query("SELECT DISTINCT annee_culturale FROM parcelles ORDER BY annee_culturale DESC");
            while ($annee = $annees->fetchArray(SQLITE3_ASSOC)) {
                $selected = ($annee['parcelle_annee_culturale'] == $annee_filter) ? 'selected' : '';
                echo "<option value='" . htmlspecialchars($annee['parcelle_annee_culturale']) . "' $selected>" . htmlspecialchars($annee['parcelle_annee_culturale']) . "</option>";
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
                            Année culturale: <?= htmlspecialchars($intervention['parcelle_annee_culturale']) ?>
                        </th>
                    </tr>
                    <tr>
                        <th>Produit</th>
                        <th>Type de produit</th>
                        <th>AMM</th>
                        <th>Volume total</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($intervention['interventions'] as $detail) : ?>
                        <tr>
                            <td><?= htmlspecialchars($detail['produit_nom']) ?></td>
                            <td><?= htmlspecialchars($detail['produit_type'])?></td>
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