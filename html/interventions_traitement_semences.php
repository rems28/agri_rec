<?php
session_start();
require_once 'includes/db.php';

if (!isset($_SESSION['user_id'])) {
    header('Location: login.php');
    exit;
}
$is_privileged = 0;

switch($_SESSION['user_type']){
    case 'admin':
        $is_privileged = 1;
        break;
    case 'utilisateur':
        $is_privileged = 1;
        break;}

if ($is_privileged == 0){header("Location: index.php"); exit();}

$db = getDB();

// Récupération des informations de l'utilisateur connecté
$user_stmt = $db->prepare("SELECT id, username, user_type FROM users WHERE id = :user_id");
if (!$user_stmt) {
    die('Erreur : ' . $db->lastErrorMsg());
}

$user_stmt->bindValue(':user_id', $_SESSION['user_id'], SQLITE3_INTEGER);
$user_result = $user_stmt->execute();
$user_info = $user_result ? $user_result->fetchArray(SQLITE3_ASSOC) : [];


function clean_input($data)
{
    return htmlspecialchars(stripslashes(trim($data)));
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (isset($_POST['action'])) {
        switch ($_POST['action']) {
            case 'create':
                $parcelle_id = intval($_POST['parcelle_id']);
                //gérer le cas de l'intervenant vide
                $intervenantId = ($_POST['intervenant_id'] ?? '') !== '' ? (int)$_POST['intervenant_id'] : null;
                $date_debut = clean_input($_POST['date_debut']);
                $heure_debut = clean_input($_POST['heure_debut']);
                $date_fin = clean_input($_POST['date_fin']);
                $heure_fin = clean_input($_POST['heure_fin']);
                $quantite = floatval($_POST['quantite']);
                $culture = clean_input($_POST['culture']);
                $n_lot = clean_input($_POST['n_lot']);
                $datetime_debut = $date_debut . ' ' . $heure_debut;
                $datetime_fin = $date_fin . ' ' . $heure_fin;

                $db->exec('BEGIN TRANSACTION');

                $stmt = $db->prepare('INSERT INTO interventions_traitement_semences (date_creation, user_id_creation, parcelle_id, quantite, culture, n_lot, intervenant_id, date_debut, date_fin) VALUES (CURRENT_DATE, :user_id, :parcelle_id, :quantite, :culture, :n_lot, :intervenant_id, :date_debut, :date_fin)');
                $stmt->bindValue(":user_id", $user_info['id'], SQLITE3_INTEGER);
                $stmt->bindValue(':parcelle_id', $parcelle_id, SQLITE3_INTEGER);
                $stmt->bindValue(':quantite', $quantite, SQLITE3_FLOAT);
                $stmt->bindValue(':culture', $culture, SQLITE3_TEXT);
                $stmt->bindValue(':n_lot', $n_lot, SQLITE3_TEXT);
                if ($intervenantId === null) {
                   $stmt->bindValue(':intervenant_id', null, SQLITE3_NULL);
                } else {
                    $stmt->bindValue(':intervenant_id', $intervenantId, SQLITE3_INTEGER);
                }
                $stmt->bindValue(':date_debut', $datetime_debut, SQLITE3_TEXT);
                $stmt->bindValue(':date_fin', $datetime_fin, SQLITE3_TEXT);
                $stmt->execute();

                $intervention_id = $db->lastInsertRowID();

                foreach ($_POST['produit_id'] as $key => $produit_id) {
                    $volume_total = floatval($_POST['volume_total'][$key]);
                    $cible = clean_input($_POST['cible'][$key]);

                    $stmt = $db->prepare('INSERT INTO details_interventions_traitement_semences (intervention_id, produit_id, volume_total, cible) VALUES (:intervention_id, :produit_id, :volume_total, :cible)');
                    $stmt->bindValue(':intervention_id', $intervention_id, SQLITE3_INTEGER);
                    $stmt->bindValue(':produit_id', $produit_id, SQLITE3_INTEGER);
                    $stmt->bindValue(':volume_total', $volume_total, SQLITE3_FLOAT);
                    $stmt->bindValue(':cible', $cible, SQLITE3_TEXT);
                    $stmt->execute();
                }

                $db->exec('COMMIT');
                break;

            case 'delete':
                $id = intval($_POST['id']);

                $db->exec('BEGIN TRANSACTION');

                $stmt = $db->prepare('DELETE FROM details_interventions_traitement_semences WHERE intervention_id = :id');
                $stmt->bindValue(':id', $id, SQLITE3_INTEGER);
                $stmt->execute();

                $stmt = $db->prepare('DELETE FROM interventions_traitement_semences WHERE id = :id');
                $stmt->bindValue(':id', $id, SQLITE3_INTEGER);
                $stmt->execute();

                $db->exec('COMMIT');
                break;
        }
    }
    header("Location: interventions_traitement_semences.php");
}
$parcelles_stmt = $db->prepare("
    SELECT p.*
    FROM parcelles p
    JOIN users u ON p.user_id_creation = u.id
    WHERE p.parcelle_type = 'lieu'
    AND p.actif = '1'
      AND u.telepac = (
          SELECT telepac
          FROM users
          WHERE id = :current_user_id
      )
    ORDER BY p.annee_culturale DESC, p.nom
");

$parcelles_stmt->bindValue(':current_user_id', (int) $user_info['id'], SQLITE3_INTEGER);

$parcelles = $parcelles_stmt->execute();
$produits = $db->query('SELECT * FROM produits_phytosanitaires WHERE destination_produit = "trtsem" AND actif = "1" ORDER BY nom');
$intervenants = $db->query('SELECT * FROM intervenants WHERE actif = "1" ORDER BY nom');
$interventions_stmt = $db->prepare('SELECT its.*, p.nom AS parcelle_nom, p.annee_culturale AS parcelle_annee_culturale, p.ilot_ou_x AS parcelle_ilot_ou_x, p.parcelle_ou_y AS parcelle_parcelle_ou_y, i.nom AS intervenant_nom
                             FROM interventions_traitement_semences its
                             JOIN parcelles p ON its.parcelle_id = p.id
                             JOIN users u ON p.user_id_creation = u.id
                             LEFT JOIN intervenants i ON its.intervenant_id = i.id
                             WHERE p.parcelle_type = "lieu"
                                AND u.telepac = (
                                    SELECT telepac
                                    FROM users
                                    WHERE id = :current_user_id
                                )
                             ORDER BY p.annee_culturale DESC, its.date_debut DESC');

$interventions_stmt->bindValue(':current_user_id', (int) $user_info['id'], SQLITE3_INTEGER);
$interventions = $interventions_stmt->execute();
?>

<!DOCTYPE html>
<html lang="fr">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Interventions traitement semences - AgriRec</title>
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
                            <option value="" disabled selected>Choisir un produit de traitement de semences</option>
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
                        <input type="text" name="cible[]" placeholder="ex: Fusarioses" required style="width:100%;">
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
                <li><a href="rapport-traitement_semences.php">Rapport des traitements sur semences fermières</a></li>
            </ul>
        </nav>
        <form id="logout" action="logout.php" method="post">
            <button class="danger">Déconnexion</button>
        </form>
    </header>

    <div class="container">
        <div style="margin-bottom: 2rem;">
            <h1>Interventions phytosanitaires sur les semences de ferme</h1>
            <p style="color: var(--text-muted);">Enregistrez les traitements de protection des semences.
            </p>
        </div>

        <section class="card">
            <h3>Saisir une nouvelle intervention</h3>
            <form style="display:block" method="post">
                <input type="hidden" name="action" value="create">

                <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 1rem; width: 100%; margin-bottom: 2rem; padding-bottom: 2rem; border-bottom: 1px solid var(--border-color);">
                    <div>
                        <label style="display:block; font-size: 0.8rem; font-weight: 600; margin-bottom: 0.25rem;">Parcelle</label>
                        <select name="parcelle_id" required style="width:100%;" autofocus>
                            <option value="" disabled selected>Choisir un lieu</option>
                            <?php
$parcelles->reset();
while ($parcelle = $parcelles->fetchArray(SQLITE3_ASSOC)): ?>
                            <option value="<?= htmlspecialchars($parcelle['id']); ?>">
                                <?= htmlspecialchars($parcelle['nom']); ?> (<?= htmlspecialchars($parcelle["annee_culturale"]); ?>)
                            </option>
                            <?php
endwhile; ?>
                        </select>
                    </div>
                    <div>
                        <label style="display:block; font-size: 0.8rem; font-weight: 600; margin-bottom: 0.25rem;">Quantité totale réalisée (en T)</label>
                        <input type="number" name="quantite" step="0.001" placeholder="Ex: 2.525" required style="width:100%;">
                    </div>
                    <div>
                        <label style="display:block; font-size: 0.8rem; font-weight: 600; margin-bottom: 0.25rem;">Culture</label>
                        <input type="text" id="culture" name="culture" value="" placeholder="Ex: Blé" required style="width:100%;"
                            onkeyup="if(this.value.length>=2)this.setAttribute('list','listecultures');"
                            onkeydown="if(this.value.length<2||event.keyCode==8)this.removeAttribute('list');"
                            onblur="fillFromCulture('culture')"/>
                        <datalist id="listecultures">
                            <?php
                            foreach ($listecultures as $nomculture) {
                                echo "<option value='" . htmlspecialchars($nomculture) . "'>" . htmlspecialchars($nomculture) . "</option>";
                            }
                            ?>
                        </datalist>
                    </div>
                    <div>
                        <label style="display:block; font-size: 0.8rem; font-weight: 600; margin-bottom: 0.25rem;">N° lot</label>
                        <input type="text" name="n_lot" value="" placeholder="Ex: Blé_pondor_2027" required style="width:100%;">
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
                                <input type="text" name="cible[]" placeholder="ex: Fusariose" required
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
            <h3>Historique des interventions de traitement de semences fermières</h3>
            <div class="table-container">
                <table>
                    <thead>
                        <tr>
                            <th>Campagne</th>
                            <th>Lieu du traitement</th>
                            <th>Date / Heure</th>
                            <th>Culture</th>
                            <th>Intervenant</th>
                            <th>Quantité totale</th>
                            <th>N° de lot</th>
                            <th>Détail intervention</th>
                            <th style="text-align: center;">Action</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php while ($intervention = $interventions->fetchArray(SQLITE3_ASSOC)): ?>
                        <tr>
                            <td><span class="badge">
                                    <?= htmlspecialchars($intervention['parcelle_annee_culturale']); ?>
                                </span>
                            </td>
                            <td>
                                <div><?= htmlspecialchars($intervention['parcelle_nom']); ?></div>
                                <div style="font-size: 0.8rem; color: var(--text-muted);">Longitude :
                                    <?= htmlspecialchars($intervention['parcelle_ilot_ou_x']); ?>
                                </div>
                                <div style="font-size: 0.8rem; color: var(--text-muted);">Latitude :
                                    <?= htmlspecialchars($intervention['parcelle_parcelle_ou_y']); ?>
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
                            <td><div><?= htmlspecialchars($intervention['culture']); ?></div></td>
                            <td><div><?= htmlspecialchars($intervention['intervenant_nom']); ?></div></td>
                            <td><div><?= htmlspecialchars($intervention['quantite']); ?> T</div></td>
                            <td><div><?= htmlspecialchars($intervention['n_lot']); ?></div></td>
                            <td>
                                <div style="display: flex; flex-direction: column; gap: 0.5rem;">
                                    <?php
    $details = $db->query('SELECT dits.*, pp.nom as produit_nom, pp.unite_emballage as produit_unite
                                                           FROM details_interventions_traitement_semences dits
                                                           JOIN produits_phytosanitaires pp ON dits.produit_id = pp.id
                                                           WHERE dits.intervention_id = ' . $intervention['id']);
    while ($detail = $details->fetchArray(SQLITE3_ASSOC)):
?>
                                    <div
                                        style="background: #f1f3f5; padding: 0.5rem; border-radius: 6px; font-size: 0.85rem;">
                                        <b><?= htmlspecialchars($detail['produit_nom']); ?></b>:
                                        <?= htmlspecialchars($detail['volume_total']); ?><?= htmlspecialchars($detail['produit_unite']); ?>
                                        <br /><small style="color: var(--text-muted);">Dose:
                                            <?php echo round($detail['volume_total'] / ($intervention['quantite']), 2); ?>
                                            <?= htmlspecialchars($detail['produit_unite']); ?>/T
                                        </small>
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
    function fillFromCulture(nom) {
            const culture = document.getElementById(nom).value;
            const datalist = document.getElementById('listecultures');

            const produit = Array.from(datalist.options).find(
                option => option.value === culture
            );
            if (!produit) {
                return;
            }
        }
    // valider la saisie du type culture à la création ou à la mise à jour
        document.addEventListener('DOMContentLoaded', () => {
            
            const input1 = document.getElementById('culture');
            const input2 = document.getElementById('update_culture');

            // Valeurs autorisées, en minuscules pour une comparaison insensible à la casse
            const valeurs = new Map(
                Array.from(document.querySelectorAll('#listecultures option'),
                        o => [o.value.toLowerCase(), o.value])
            );

            function verifier(the_input) {
                const v = the_input.value.trim();
                if (v === '') {                       // champ vide : à toi de voir (ou ajoute required)
                    the_input.setCustomValidity('');
                    return;
                }
                const canonique = valeurs.get(v.toLowerCase());
                if (canonique) {
                    the_input.value = canonique;          // "blé" devient "Blé"
                    the_input.setCustomValidity('');
                } else {
                    the_input.setCustomValidity('Choisissez une culture dans la liste');
                }
            }
           
            input1.addEventListener('input', () => input1.setCustomValidity('')); // pas d'erreur pendant la frappe
            input1.addEventListener('change', verifier(input1));
            input1.form?.addEventListener('submit', e => {
                verifier(input1);
                if (!input1.checkValidity()) { e.preventDefault(); input1.reportValidity(); }
            });

            input2.addEventListener('input', () => input2.setCustomValidity('')); // pas d'erreur pendant la frappe
            input2.addEventListener('change', verifier(input2));
            input2.form?.addEventListener('submit', e => {
                verifier(input2);
                if (!input2.checkValidity()) { e.preventDefault(); input2.reportValidity(); }
            });
        });
    </script>
</body>

</html>

</body>

</html>
