<?php
require_once "includes/security.php";
require_once 'includes/db.php';

if (!isset($_SESSION['user_id'])) {
    header('Location: login.php');
    exit;
}

$db = getDB();

function clean_input($data)
{
    return htmlspecialchars(stripslashes(trim($data)));
}

// Traitement du formulaire (CSRF vérifié, validation des formats)
handle_post("interventions_phyto.php", function () use ($db) {
    $action = $_POST['action'] ?? '';

    if ($action === 'create') {
        $parcelle_id = require_existing_id($db, 'parcelles', $_POST['parcelle_id'] ?? '', 'La parcelle');
        $pourcentage = require_decimal($_POST['pourcentage'] ?? '', 'Le pourcentage réalisé de la parcelle', 0, 100, true);
        $stade = clean_input(post_text('stade', 'Le stade'));

        // Intervenant externe facultatif : NULL si non renseigné
        $intervenant_brut = $_POST['intervenant_id'] ?? '';
        $intervenant_id = ($intervenant_brut === '' || $intervenant_brut === null)
            ? null
            : require_existing_id($db, 'intervenants', $intervenant_brut, "L'intervenant externe");

        $date_debut = require_date($_POST['date_debut'] ?? '', 'La date de début');
        $heure_debut = require_time($_POST['heure_debut'] ?? '', "L'heure de début");
        $date_fin = require_date($_POST['date_fin'] ?? '', 'La date de fin');
        $heure_fin = require_time($_POST['heure_fin'] ?? '', "L'heure de fin");

        $datetime_debut = $date_debut . ' ' . $heure_debut;
        $datetime_fin = $date_fin . ' ' . $heure_fin;
        if ($datetime_fin < $datetime_debut) {
            throw new ValidationException("La fin de l'intervention doit être postérieure ou égale au début.");
        }

        // Produits : au moins un, chacun valide
        $produits_ids = $_POST['produit_id'] ?? [];
        if (!is_array($produits_ids) || count($produits_ids) === 0) {
            throw new ValidationException("Au moins un produit doit être renseigné.");
        }
        $details = [];
        $n = 0;
        foreach ($produits_ids as $key => $produit_brut) {
            $n++;
            $details[] = [
                'produit_id' => require_existing_id($db, 'produits_phytosanitaires', $produit_brut, "Le produit n°$n"),
                'volume_total' => require_decimal($_POST['volume_total'][$key] ?? '', "Le volume total du produit n°$n", 0, 1000000, true),
                'cible' => clean_input(trim((string) ($_POST['cible'][$key] ?? ''))),
            ];
            if ($details[$n - 1]['cible'] === '') {
                throw new ValidationException("La cible du produit n°$n est obligatoire.");
            }
        }

        $db->exec('BEGIN TRANSACTION');

        $stmt = $db->prepare('INSERT INTO interventions_phytosanitaires (parcelle_id, pourcentage, stade, intervenant_id, date_debut, date_fin) VALUES (:parcelle_id, :pourcentage, :stade, :intervenant_id, :date_debut, :date_fin)');
        $stmt->bindValue(':parcelle_id', $parcelle_id, SQLITE3_INTEGER);
        $stmt->bindValue(':pourcentage', $pourcentage, SQLITE3_FLOAT);
        $stmt->bindValue(':stade', $stade, SQLITE3_TEXT);
        $stmt->bindValue(':intervenant_id', $intervenant_id, $intervenant_id === null ? SQLITE3_NULL : SQLITE3_INTEGER);
        $stmt->bindValue(':date_debut', $datetime_debut, SQLITE3_TEXT);
        $stmt->bindValue(':date_fin', $datetime_fin, SQLITE3_TEXT);
        $stmt->execute();

        $intervention_id = $db->lastInsertRowID();

        $stmt = $db->prepare('INSERT INTO details_interventions_phytosanitaires (intervention_id, produit_id, volume_total, cible) VALUES (:intervention_id, :produit_id, :volume_total, :cible)');
        foreach ($details as $detail) {
            $stmt->bindValue(':intervention_id', $intervention_id, SQLITE3_INTEGER);
            $stmt->bindValue(':produit_id', $detail['produit_id'], SQLITE3_INTEGER);
            $stmt->bindValue(':volume_total', $detail['volume_total'], SQLITE3_FLOAT);
            $stmt->bindValue(':cible', $detail['cible'], SQLITE3_TEXT);
            $stmt->execute();
            $stmt->reset();
        }

        $db->exec('COMMIT');
    } elseif ($action === 'delete') {
        $id = require_existing_id($db, 'interventions_phytosanitaires', $_POST['id'] ?? '', "L'intervention");

        $db->exec('BEGIN TRANSACTION');

        $stmt = $db->prepare('DELETE FROM details_interventions_phytosanitaires WHERE intervention_id = :id');
        $stmt->bindValue(':id', $id, SQLITE3_INTEGER);
        $stmt->execute();

        $stmt = $db->prepare('DELETE FROM interventions_phytosanitaires WHERE id = :id');
        $stmt->bindValue(':id', $id, SQLITE3_INTEGER);
        $stmt->execute();

        $db->exec('COMMIT');
    }
}, $db);

$parcelles = $db->query('SELECT * FROM parcelles ORDER BY nom');
$produits = $db->query('SELECT * FROM produits_phytosanitaires ORDER BY nom');
$intervenants = $db->query('SELECT * FROM intervenants ORDER BY nom');
$interventions = $db->query('SELECT ip.*, p.nom AS parcelle_nom, p.annee_culturale AS parcelle_annee_culturale, p.culture AS parcelle_culture, p.surface, p.ilot AS parcelle_ilot, p.parcelle AS parcelle_parcelle, i.nom AS intervenant_nom
                             FROM interventions_phytosanitaires ip
                             JOIN parcelles p ON ip.parcelle_id = p.id
                             LEFT JOIN intervenants i ON ip.intervenant_id = i.id
                             ORDER BY ip.date_debut DESC');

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
                <h2 style="margin:0; font-size: 1.25rem;">AgriRec</h2>
            </a>
        </div>
        <nav>
            <ul>
                <li><a href="index.php">Tableau de bord</a></li>
                <li><a href="phytosanitaires.php">Catalogue Phyto</a></li>
                <li><a href="rapport-phyto.php">Rapports</a></li>
            </ul>
        </nav>
        <form id="logout" action="logout.php" method="post">
<?= csrf_field(); ?>
            <button class="danger">Déconnexion</button>
        </form>
    </header>

    <div class="container">
        <?= flash_render(); ?>
        <div style="margin-bottom: 2rem;">
            <h1>Interventions Phytosanitaires</h1>
            <p style="color: var(--text-muted);">Enregistrez les traitements de protection des cultures par parcelle.
            </p>
        </div>

        <section class="card">
            <h3>Saisir une nouvelle intervention</h3>
            <form style="display:block" method="post">
<?= csrf_field(); ?>
                <input type="hidden" name="action" value="create">

                <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 1rem; width: 100%; margin-bottom: 2rem; padding-bottom: 2rem; border-bottom: 1px solid var(--border-color);">
                    <div>
                        <label style="display:block; font-size: 0.8rem; font-weight: 600; margin-bottom: 0.25rem;">Parcelle</label>
                        <select name="parcelle_id" required style="width:100%;" autofocus>
                            <option value="" disabled selected>Choisir une parcelle</option>
                            <?php
$parcelles->reset();
while ($parcelle = $parcelles->fetchArray(SQLITE3_ASSOC)): ?>
                            <option value="<?= htmlspecialchars($parcelle['id']); ?>">
                                <?= htmlspecialchars($parcelle['nom']); ?> (<?= htmlspecialchars($parcelle['surface']); ?> ha <?= htmlspecialchars($parcelle["culture"]); ?> <?= htmlspecialchars($parcelle["annee_culturale"]); ?>)
                            </option>
                            <?php
endwhile; ?>
                        </select>
                    </div>
                    <div>
                        <label style="display:block; font-size: 0.8rem; font-weight: 600; margin-bottom: 0.25rem;">Pourcentage réalisé de la parcelle (%)</label>
                        <input type="text" name="pourcentage" value="100" inputmode="decimal" title="Pourcentage entre 0 (exclu) et 100" required style="width:100%;">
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
                                        <?php if ($produit['unite_emballage'] !== '') { ?> (<?= htmlspecialchars($produit['unite_emballage']); ?>) <?php } ?>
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
                            <th>% réalisé</th>
                            <th>Détail intervention</th>
                            <th style="text-align: center;">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php while ($intervention = $interventions->fetchArray(SQLITE3_ASSOC)): ?>
                        <tr>
                            <td><span class="badge" style="background: var(--primary-color); color: white;">
                                    <?= htmlspecialchars($intervention['parcelle_annee_culturale']); ?>
                                </span>
                            </td>
                            <td>
                                <div>
                                    <?= htmlspecialchars($intervention['parcelle_nom']); ?>
                                </div>
                                <div style="font-size: 0.8rem; color: var(--text-muted);">Ilot :
                                    <?= htmlspecialchars($intervention['parcelle_ilot']); ?>
                                </div>
                                <div style="font-size: 0.8rem; color: var(--text-muted);">Parcelle :
                                    <?= htmlspecialchars($intervention['parcelle_parcelle']); ?>
                                </div>
                                <div style="font-size: 0.8rem; color: var(--text-muted);">Culture :
                                    <?= htmlspecialchars($intervention['parcelle_culture']); ?>
                                </div>
                            </td>
                            <td>
                                <div style="font-size: 0.8rem; color: var(--text-muted);">Début :
                                    <?php echo date('d/m/Y H:i', strtotime($intervention['date_debut'])); ?>
                                </div>
                                <div style="font-size: 0.8rem; color: var(--text-muted);">Fin :
                                    <?php echo date('d/m/Y H:i', strtotime($intervention['date_fin'])); ?>
                                </div>
                            </td>
                            <td>
                                <div>
                                    <?= htmlspecialchars($intervention['stade']); ?>
                                </div>
                            </td>
                            <td>
                                <div>
                                    <?= htmlspecialchars($intervention['intervenant_nom']); ?>
                                </div>
                            </td>
                            <td>
                                <div>
                                    <?= htmlspecialchars($intervention['pourcentage']); ?>
                                </div>
                            </td>
                            <td>
                                <div style="display: flex; flex-direction: column; gap: 0.5rem;">
                                    <?php
    $details = $db->query('SELECT dip.*, pp.nom as produit_nom, pp.unite_emballage as produit_unite
                                                           FROM details_interventions_phytosanitaires dip
                                                           JOIN produits_phytosanitaires pp ON dip.produit_id = pp.id
                                                           WHERE dip.intervention_id = ' . $intervention['id']);
    while ($detail = $details->fetchArray(SQLITE3_ASSOC)):
?>
                                    <div
                                        style="background: #f1f3f5; padding: 0.5rem; border-radius: 6px; font-size: 0.85rem;">
                                        <b>
                                            <?= htmlspecialchars($detail['produit_nom']); ?>
                                        </b>:
                                        <?= htmlspecialchars($detail['volume_total']); ?>
                                        <?= htmlspecialchars($detail['produit_unite']); ?>
                                        (<span style="color: var(--primary-color); font-weight: 600;">
                                            <?php echo round($detail['volume_total'] / ($intervention['surface'] * ($intervention['pourcentage'] / 100)), 3); ?>
                                            <?= htmlspecialchars($detail['produit_unite']); ?>/ha
                                        </span>)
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
<?= csrf_field(); ?>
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
    </script>
</body>

</html>

</body>

</html>
