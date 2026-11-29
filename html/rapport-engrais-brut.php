<?php
session_start();
require_once 'includes/db.php';

if (!isset($_SESSION['user_id'])) {
    header('Location: login.php');
    exit;
}

$db = getDB();

// Paramètres de filtre
$annee_filter = isset($_GET['annee']) ? $_GET['annee'] : null;
$parcelle_filter = isset($_GET['parcelle']) ? $_GET['parcelle'] : null;
$culture_filter = isset($_GET['culture']) ? $_GET['culture'] : null;

// Requête SQL avec filtres
$query = "
    SELECT 
        ie.id AS intervention_id,
        STRFTIME('%d/%m/%Y', ie.date) AS date,
        p.annee_culturale,
        p.id AS parcelle_id,
        p.nom AS parcelle_nom,
        p.ilot AS parcelle_ilot,
        p.parcelle AS parcelle_parcelle,
        p.culture AS type_culture,
        p.surface AS parcelle_surface,
        e.nom AS engrais_nom,
        e.unite AS engrais_unite,
        ie.quantite,
        round((ie.quantite / p.surface), 2) AS quantite_par_ha,
        round((ie.quantite * (e.NO3 / 100) / p.surface), 2)  AS total_NO3,
        round((ie.quantite * (e.P2O5 / 100) / p.surface), 2) AS total_P2O5,
        round((ie.quantite * (e.K2O / 100) / p.surface), 2) AS total_K2O,
        round((ie.quantite * (e.SO3 / 100) / p.surface), 2) AS total_SO3,
        round((ie.quantite * (e.MgO / 100) / p.surface), 2) AS total_MgO,
        round((ie.quantite * (e.CaO / 100) / p.surface), 2) AS total_CaO,
        u.entity,
        u.siret,
        u.telepac
    FROM 
        interventions_engrais ie, users u
    JOIN 
        parcelles p ON ie.parcelle_id = p.id
    JOIN 
        engrais e ON ie.engrais_id = e.id
    " . ($annee_filter ? "AND p.annee_culturale = :annee_culturale " : "") . "
    " . ($parcelle_filter ? "AND p.nom = :parcelle_nom " : "") . "
    " . ($culture_filter ? "AND p.culture = :parcelle_culture " : "") . "
    ORDER BY 
        p.nom, p.annee_culturale DESC, p.culture, ie.date
";

$stmt = $db->prepare($query);
if ($annee_filter) {
    $stmt->bindValue(':annee_culturale', $annee_filter, SQLITE3_TEXT);
}
if ($parcelle_filter) {
    $stmt->bindValue(':parcelle_nom', $parcelle_filter, SQLITE3_TEXT);
}
if ($culture_filter) {
    $stmt->bindValue(':parcelle_culture', $culture_filter, SQLITE3_TEXT);
}
$result = $stmt->execute();

// Stocker les interventions
$totals = [];

while ($row = $result->fetchArray(SQLITE3_ASSOC)) {
    $interventions[] = $row;
    
    $key = $row['parcelle_nom'];
    if (!isset($totals[$key])) {
        $totals[$key] = [
            'parcelle_nom' => $row['parcelle_nom'],
            'parcelle_surface' => $row['parcelle_surface'],
            'NO3' => 0, 'P2O5' => 0, 'K2O' => 0,
            'SO3' => 0, 'MgO' => 0, 'CaO' => 0
        ];
    }
    foreach (['NO3', 'P2O5', 'K2O', 'SO3', 'MgO', 'CaO'] as $element) {
        $totals[$key][$element] += $row['total_' . $element];
    }
}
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
        <h2><?php echo $interventions[0]['entity']; ?> - Telepac: <?php echo $interventions[0]['telepac']; ?> - SIRET: <?php echo $interventions[0]['siret']; ?></h2>
        <!-- Formulaire de tri -->
        <form method="get">
            <select name="annee">
                <option value="">Toutes les années</option>
                <?php
                $annees = $db->query("SELECT DISTINCT annee_culturale FROM parcelles ORDER BY annee_culturale DESC");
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
                    echo "<option value='" . htmlspecialchars($parcelle['nom']) . "' $selected>" . htmlspecialchars_decode($parcelle['nom']) . "</option>";
                }
                ?>
            </select>
            <select name="culture">
                <option value="">Toutes les cultures</option>
                <?php $cultures = $db->query("SELECT DISTINCT culture FROM parcelles ORDER BY culture");
                while ($culture = $cultures->fetchArray(SQLITE3_ASSOC)) {
                    $selected = ($culture['culture'] == $culture_filter) ? 'selected' : '';
                    echo "<option value='" . htmlspecialchars($culture['culture']) . "' $selected>" . htmlspecialchars($culture['culture']) . "</option>";
                }
                ?>
            </select>
            <input type="submit" value="Filtrer">
        </form>

        <?php if (empty($interventions)) { ?>
        <p>Aucune intervention trouvée pour les critères sélectionnés.</p>
        <?php } else {
            $current_parcelle = '';
            $current_annee = '';
            $current_culture = '';
            $totals = ['NO3' => 0, 'P2O5' => 0, 'K2O' => 0, 'SO3' => 0, 'MgO' => 0, 'CaO' => 0];

            function afficherTotal($annee, $totals) {
        ?>
                <tr class="total-row">
                    <td colspan="5">Total pour l'année <?php echo htmlspecialchars($annee); ?></td>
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
                    $totals           = ['NO3' => 0, 'P2O5' => 0, 'K2O' => 0, 'SO3' => 0, 'MgO' => 0, 'CaO' => 0];?>
                    <table>
                        <tr>
                            <th>
                            Année culturale : <?php echo htmlspecialchars($intervention['annee_culturale']); ?> |
                            Nom Parcelle : <?php echo htmlspecialchars_decode($intervention['parcelle_nom']); ?> <br/>
                            Ilot PAC: <?php echo htmlspecialchars($intervention['parcelle_ilot']); ?> <br/>
                            Parcelle PAC : <?php echo htmlspecialchars($intervention['parcelle_parcelle']); ?> <br/>
                            Surface : <?php echo htmlspecialchars($intervention['parcelle_surface']); ?> |
                            Culture : <?php echo htmlspecialchars_decode($intervention['type_culture']); ?>
                            </th>
                            <th colspan="10" class="emptyth"></th>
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
                    $current_annee = $intervention['annee_culturale'];
                } ;
                ?>
                <tr>
                    <td><?php echo htmlspecialchars($intervention['date']); ?></td>
                    <td><?php echo htmlspecialchars_decode($intervention['engrais_nom']); ?></td>
                    <td><?php echo htmlspecialchars($intervention['engrais_unite']); ?></td>
                    <td><?php echo htmlspecialchars($intervention['quantite']); ?></td>
                    <td><?php echo htmlspecialchars($intervention['quantite_par_ha']); ?></td>
                    <td><?php echo round($intervention['total_NO3'], 2); ?></td>
                    <td><?php echo round($intervention['total_P2O5'], 2); ?></td>
                    <td><?php echo round($intervention['total_K2O'], 2); ?></td>
                    <td><?php echo round($intervention['total_SO3'], 2); ?></td>
                    <td><?php echo round($intervention['total_MgO'], 2); ?></td>
                    <td><?php echo round($intervention['total_CaO'], 2); ?></td>
                </tr>
                <?php
                $totals['NO3'] += $intervention['total_NO3'];
                $totals['P2O5'] += $intervention['total_P2O5'];
                $totals['K2O'] += $intervention['total_K2O'];
                $totals['SO3'] += $intervention['total_SO3'];
                $totals['MgO'] += $intervention['total_MgO'];
                $totals['CaO'] += $intervention['total_CaO'];

                // Si c'est la dernière intervention, afficher le total
                if ($index === count($interventions) - 1) {
                    afficherTotal($current_annee, $totals);
                };
            };
        }; ?>
    </body>
</html>
