
<body style="font-family: 'Outfit', sans-serif; font-size: 0.8rem;">

<?php
session_start();

// Vérifier si le fichier de base de données existe
if (!file_exists(DB_PUBLIC_PPP)) {
    header("Location: install.php");
    exit();}

if (!isset($_SESSION["user_id"])) {
    destroyCurrentSession();
    header("Location: login.php");
    exit();

    }
// Appeler les variables
require_once 'includes/db.php';

$is_privileged = 0;

switch($_SESSION['user_type']){
    case 'admin':
        $is_privileged = 1;
        break;
    case 'utilisateur':
        $is_privileged = 1;
        break;}

if ($is_privileged == 0){header("Location: index.php"); exit();}

// Augmenter les limites pour traiter un gros fichier CSV sans timeout
set_time_limit(600);
ini_set('memory_limit', '512M');

// Création d'un dossier temporaire unique dans /tmp
$tmp_dir = rtrim(sys_get_temp_dir(), '/') . '/ephy_' . bin2hex(random_bytes(8));
if (!mkdir($tmp_dir, 0700, true) && !is_dir($tmp_dir)) {
    die("Erreur : Impossible de créer le dossier temporaire dans /tmp.\n");
}

// Suppression garantie du dossier et de son contenu à la fin (succès, die(), exit, erreur fatale)
register_shutdown_function(static function () use ($tmp_dir): void {
    if (!is_dir($tmp_dir)) {
        return;
    }

    $items = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($tmp_dir, FilesystemIterator::SKIP_DOTS),
        RecursiveIteratorIterator::CHILD_FIRST
    );

    foreach ($items as $item) {
        if ($item->isDir()) {
            @rmdir($item->getPathname());
        } else {
            @unlink($item->getPathname());
        }
    }

    @rmdir($tmp_dir);
});

echo "--- ÉTAPE 1 : Récupération de l'URL du fichier ZIP ---\n";
$dataset_slug = "donnees-ouvertes-du-catalogue-e-phy-des-produits-phytopharmaceutiques-matieres-fertilisantes-et-supports-de-culture-adjuvants-produits-mixtes-et-melanges";
$api_url = "https://www.data.gouv.fr/api/1/datasets/" . $dataset_slug . "/";

$ch = curl_init($api_url);
curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
curl_setopt($ch, CURLOPT_USERAGENT, 'PHP-Script-EPhy-Download');
$response = curl_exec($ch);
$http_code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
curl_close($ch);

if ($http_code !== 200 || !$response) {
    die("Erreur : Impossible de joindre l'API data.gouv.fr (Code HTTP: $http_code)\n");
}

$data = json_decode($response, true);
$target_url = null;
foreach ($data['resources'] as $resource) {
    $file_url = $resource['url'] ?? '';
    if (preg_match('/decisionamm-intrant-format-csv-.*-utf8\.zip/i', $file_url)) {
        $target_url = $file_url;
        break;
    }
}

if (!$target_url) {
    die("Erreur : Impossible de trouver le fichier ZIP UTF-8 correspondant.\n");
}

$zip_filename = basename(parse_url($target_url, PHP_URL_PATH));
$zip_path = $tmp_dir . '/' . $zip_filename;
echo "Lien trouvé : $target_url\n";

// Extraire la date (8 chiffres AAAAMMJJ) du nom du fichier ZIP distant
$file_date = "";
if (preg_match('/(\d{8})/', $zip_filename, $matches)) {
    $file_date = $matches[1];
}

if (empty($file_date)) {
    die("Erreur : Impossible d'extraire la date du nom du fichier ZIP.\n");
}

echo "--- ÉTAPE 2 : Vérification de la mise à jour (Date source : $file_date) ---\n";

$pdo = new PDO('sqlite:' . DB_PATH);
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

// Vérifier si la date est déjà enregistrée en base
$stmt = $pdo->prepare("SELECT date_synchro FROM synchro WHERE synchro_name = 'synchro_ppp'");
$stmt->execute();
$stored_date = $stmt->fetchColumn();

if ($stored_date && $stored_date === $file_date) {
    echo "=> La base de données est déjà à jour (Date : $file_date). Aucune action requise.\n";
    exit;
}

echo "=> Nouvelle version détectée (Ancienne : " . ($stored_date ?: 'Aucune') . "). Lancement de la mise à jour...\n";

echo "--- ÉTAPE 3 : Téléchargement du fichier ZIP ---\n";
$fp = fopen($zip_path, 'w+');
if ($fp === false) {
    die("Erreur : Impossible d'ouvrir le fichier ZIP temporaire en écriture.\n");
}

$ch = curl_init($target_url);
curl_setopt($ch, CURLOPT_FILE, $fp);
curl_setopt($ch, CURLOPT_TIMEOUT, 600);
curl_setopt($ch, CURLOPT_FOLLOWLOCATION, true);
curl_setopt($ch, CURLOPT_USERAGENT, 'PHP-Script-EPhy-Download');
curl_exec($ch);
$download_code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
curl_close($ch);
fclose($fp);

if ($download_code !== 200 || !file_exists($zip_path)) {
    die("Erreur : Échec du téléchargement du fichier ZIP (Code HTTP: $download_code).\n");
}
echo "Téléchargement terminé : $zip_path\n";

echo "--- ÉTAPE 4 : Extraction stricte de 'usages_des_produits_autorises_utf8.csv' ---\n";
$zip = new ZipArchive();
$csv_filename = 'usages_des_produits_autorises_utf8.csv';
$csv_path = $tmp_dir . '/' . $csv_filename;

if ($zip->open($zip_path) === TRUE) {
    if ($zip->locateName($csv_filename) !== false) {
        $zip->extractTo($tmp_dir, $csv_filename);
    } else {
        $zip->close();
        die("Erreur : Le fichier obligatoire '$csv_filename' est introuvable dans l'archive ZIP.\n");
    }
    $zip->close();
} else {
    die("Erreur : Impossible d'ouvrir l'archive ZIP.\n");
}

if (!file_exists($csv_path)) {
    die("Erreur : Le fichier CSV n'a pas pu être extrait.\n");
}
echo "Fichier CSV extrait avec succès : $csv_path\n";

echo "--- ÉTAPE 5 : Initialisation SQLite & Synchronisation (UPSERT) ---\n";

$pdo_public_ppp = new PDO('sqlite:' . DB_PUBLIC_PPP);
$pdo_public_ppp->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

$pdo_public_ppp->exec("CREATE TABLE IF NOT EXISTS produits (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    type_produit TEXT,
    numero_amm TEXT,
    nom_produit TEXT,
    substances_actives TEXT
)");
$pdo_public_ppp->exec("CREATE UNIQUE INDEX IF NOT EXISTS idx_produit_unique ON produits(numero_amm, nom_produit);");

$normalize = static function ($str): string {
    $str = preg_replace('/^\xEF\xBB\xBF/', '', (string)$str);
    $str = str_replace(["’", "'"], "'", $str);
    return mb_strtolower(trim(preg_replace('/\s+/', ' ', $str)), 'UTF-8');
};

if (($handle = fopen($csv_path, 'r')) !== FALSE) {
    $header = fgetcsv($handle, 0, ';');
    if (isset($header[0])) {
        $header[0] = preg_replace('/^\xEF\xBB\xBF/', '', $header[0]); // Nettoyage BOM UTF-8
    }

    $map = [];
    foreach ($header as $i => $h) {
        $map[$normalize($h)] = $i;
    }

    $idx_type       = $map['type produit'] ?? false;
    $idx_amm        = $map['numero amm'] ?? false;
    $idx_nom        = $map['nom produit'] ?? false;
    $idx_sec        = $map['seconds noms commerciaux'] ?? false;
    $idx_substances = $map['substances actives'] ?? false;

    if ($idx_type === false || $idx_amm === false || $idx_nom === false) {
        fclose($handle);
        die("Erreur : Colonnes obligatoires manquantes dans l'en-tête du CSV.\n");
    }

    $pdo_public_ppp->beginTransaction();

    $stmt = $pdo_public_ppp->prepare("
        INSERT INTO produits (
            type_produit,
            numero_amm,
            nom_produit,
            substances_actives
        )
        VALUES (?, ?, ?, ?)
        ON CONFLICT(numero_amm, nom_produit)
        DO UPDATE SET
            type_produit = excluded.type_produit,
            substances_actives = excluded.substances_actives
    ");

    $count = 0;
    while (($row = fgetcsv($handle, 0, ';')) !== FALSE) {
        $type          = ($idx_type !== false && isset($row[$idx_type])) ? trim($row[$idx_type]) : '';
        $amm           = ($idx_amm !== false && isset($row[$idx_amm])) ? trim($row[$idx_amm]) : '';
        $nom_principal = ($idx_nom !== false && isset($row[$idx_nom])) ? trim($row[$idx_nom]) : '';
        $seconds       = ($idx_sec !== false && isset($row[$idx_sec])) ? trim($row[$idx_sec]) : '';
        $substances    = ($idx_substances !== false && isset($row[$idx_substances])) ? trim($row[$idx_substances]) : '';

        $noms = [];
        if (!empty($nom_principal)) {
            $noms[] = $nom_principal;
        }

        if (!empty($seconds) && strtolower($seconds) !== 'nan') {
            $parts = explode('|', $seconds);
            foreach ($parts as $p) {
                $p_clean = trim($p);
                if (!empty($p_clean) && !in_array($p_clean, $noms)) {
                    $noms[] = $p_clean;
                }
            }
        }

        foreach ($noms as $nom) {
            $stmt->execute([$type, $amm, $nom, $substances]);
            $count++;
        }
    }
    fclose($handle);
    $pdo_public_ppp->commit();

    // Mettre à jour la date source dans la table synchro
    $stmt = $pdo->prepare("INSERT INTO synchro (synchro_name, date_synchro) VALUES (:synchro_name, :date_synchro) ON CONFLICT(synchro_name) DO UPDATE SET date_synchro = :date_synchro");
    $stmt->execute([':synchro_name' => 'synchro_ppp', ':date_synchro' => $file_date]);

    echo "Synchronisation terminée avec succès !\n";
    echo "Total de lignes traitées / synchronisées : $count\n";
} else {
    die("Erreur : Impossible d'ouvrir le fichier CSV extrait.\n");
}

echo "Processus de mise à jour mené à son terme avec succès !\n";

?>

<script>
  window.parent.postMessage("produits_termines", window.location.origin);
</script>
</body>