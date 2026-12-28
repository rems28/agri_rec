<?php
function abortTransaction(
    SQLite3 $db,
    string $context,
    int $status = 500,
    string $userMsg = 'Une erreur interne est survenue. Veuillez réessayer plus tard.'
): void {
    error_log($context . ': ' . $db->lastErrorMsg());
    @$db->exec('ROLLBACK');
    http_response_code($status);
    exit($userMsg);
}

function clean_input(mixed $data): string
{
    return trim((string)$data);
}

function destroyCurrentSession(): void
{
    if (session_status() !== PHP_SESSION_ACTIVE) {
        return;
    }

    // 1. Vider le tableau en mémoire
    $_SESSION = [];

    // 2. Expirer le cookie de session côté navigateur
    if (ini_get('session.use_cookies')) {
        $params = session_get_cookie_params();
        setcookie(
            session_name(),
            '',
            [
                'expires'  => time() - 42000,
                'path'     => $params['path'] ?: '/',
                'domain'   => $params['domain'] ?: '',
                'secure'   => (bool) $params['secure'],
                'httponly' => (bool) $params['httponly'],
                'samesite' => $params['samesite'] ?: 'Lax',
            ]
        );
    }

    // 3. Détruire la session côté serveur
    session_destroy();
}

function detecterTypeNombre(mixed $valeur): int
{
    if (is_bool($valeur) || !is_numeric($valeur)) {
        return 127;
    }

    // Normalise la virgule décimale éventuelle (ex. "12,5" -> "12.5") puis convertit en float
    $chaineNormalisee = str_replace(',', '.', trim((string)$valeur));
    $nombre = (float)$chaineNormalisee;

    // Si la valeur numérique n'a pas de partie décimale (ex. 10.0, "10.0", 42), c'est un entier
    if (floor($nombre) === $nombre) {
        return 1;
    }

    return 2;
}


function base32Encode(string $data): string {
    $alphabet = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';
    $bits = '';
    foreach (str_split($data) as $char) {
        $bits .= str_pad(decbin(ord($char)), 8, '0', STR_PAD_LEFT);
    }
    $out = '';
    foreach (str_split($bits, 5) as $chunk) {
        if (strlen($chunk) < 5) {
            $chunk = str_pad($chunk, 5, '0', STR_PAD_RIGHT);
        }
        $out .= $alphabet[bindec($chunk)];
    }
    return $out;
}

function base32Decode(string $secret): string {
    $alphabet = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';
    $secret = strtoupper(preg_replace('/[^A-Z2-7]/', '', $secret));
    $bits = '';
    foreach (str_split($secret) as $char) {
        $bits .= str_pad(decbin(strpos($alphabet, $char)), 5, '0', STR_PAD_LEFT);
    }
    $out = '';
    foreach (str_split($bits, 8) as $byte) {
        if (strlen($byte) === 8) {
            $out .= chr(bindec($byte));
        }
    }
    return $out;
}

function verifyTotp(string $secretBase32, string $code, int $window = 1): bool {
    $code = preg_replace('/\D/', '', $code);
    if (strlen($code) !== 6) {
        return false;
    }
    $key = base32Decode($secretBase32);
    $slice = (int) floor(time() / 30);

    for ($i = -$window; $i <= $window; $i++) {
        $msg = pack('N*', 0) . pack('N*', $slice + $i);
        $hash = hash_hmac('sha1', $msg, $key, true);
        $offset = ord($hash[19]) & 0x0F;
        $bin = ((ord($hash[$offset]) & 0x7F) << 24)
             | ((ord($hash[$offset + 1]) & 0xFF) << 16)
             | ((ord($hash[$offset + 2]) & 0xFF) << 8)
             | (ord($hash[$offset + 3]) & 0xFF);
        $otp = str_pad((string) ($bin % 1000000), 6, '0', STR_PAD_LEFT);
        if (hash_equals($otp, $code)) {
            return true;
        }
    }
    return false;
}
// depuis cultures.csv,
// Chercher: "$
// Remplacer par: ",
// Sauf le dernier de la liste, pas de virgule !
$listecultures=[
"AVH - Avoine d’hiver",
"AVP - Avoine de printemps",
"BDH - Blé dur",
"BDP - Blé dur de printemps",
"BTH - Blé tendre",
"BTP - Blé tendre de printemps",
"EPE - Épeautre (petit épeautre ou engrain et grand épeautre)",
"MIS - Maïs (hors maïs doux)",
"MID - Maïs doux",
"MLT - Millet",
"MOH - Moha",
"ORH - Orge",
"ORP - Orge de printemps",
"RIZ - Riz",
"SRS - Sarrasin",
"SGH - Seigle",
"SGP - Seigle de printemps",
"SOG - Sorgho",
"TTH - Triticale d’hiver",
"TTP - Triticale de printemps",
"CAG - Autre céréale ou pseudo-céréale secondaire de printemps (alpiste, quinoa, chia,...)",
"CAH - Autre céréale/pseudo-céréale secondaire d’hiver",
"MCS - Mélange de céréales ou pseudo-céréales de printemps entre elles",
"MCR - Mélange de céréales ou pseudo-céréales d’hiver entre elles",
"CML - Cameline",
"CZH - Colza d’hiver",
"CZP - Colza de printemps",
"LIH - Lin non textile d’hiver",
"LIP - Lin non textile de printemps",
"MOT - Moutarde d’hiver",
"OEI - Oeillette (pavot)",
"TRN - Tournesol",
"OAG - Autres oléagineux ou mélange d’oléagineux de printemps et d’été (dont moutarde ou navette d’été, sésame et nyger)",
"OHR - Autres oléagineux ou mélange d’oléagineux d’hiver (dont navette d’hiver)",
"ARA - Arachide",
"FEV - Fève",
"FNU - Fenugrec",
"FVL - Féverole d’hiver",
"FVP - Féverole de printemps",
"GES - Cornille, dolique (y/c lablab), gesse",
"LEC - Lentille",
"LDH - Lupin doux d’hiver",
"LDP - Lupin doux de printemps",
"LOT - Lotier, minette",
"PCH - Pois chiche",
"PHI - Pois protéagineux d’hiver (alimentation animale)",
"PPR - Pois protéagineux de printemps (alimentation animale)",
"PHS - Pois et haricot secs (alimentation humaine)",
"PHF - Pois et haricot frais (alimentation humaine)",
"LUZ - Luzerne",
"SAI - Sainfoin",
"SOJ - Soja",
"TRE - Trèfle",
"VES - Vesce, mélilot, jarosse, serradelle",
"PAG - Autre légumineuse à graines ou fourragères",
"MLF - Mélange de légumineuses à graines ou fourragères pures",
"MPC - Mélange multi-espèces avec légumineuses à graines prépondérantes sans graminées prairiales",
"MLC - Mélange multi-espèces avec légumineuses fourragères prépondérantes sans graminées prairiales",
"CPL - Mélange multi-espèces (céréales, oléagineux, légumineuses,…) sans graminées prairiales et sans prédominance de légumineuses",
"CID - Cultures conduites en inter-rangs (bandes de cultures différentes) - 2 cultures représentant chacune plus de 25%",
"CIT - Cultures conduites en inter-rangs (bandes de cultures différentes) - 3 cultures représentant chacune plus de 25%",
"MDI - Maraîchage diversifié (plusieurs espèces de fruits et légumes majoritairement non pérennes)",
"SHD - Surfaces hautement diversifiées (DOM)",
"MLG - Mélange de légumineuses prépondérantes et de graminées fourragères de 5 ans ou moins",
"PTR - Prairie temporaire de 5 ans ou moins et autre mélange avec graminées",
"GRA - Graminée pure exclusivement pour gazon ou pour production de semences certifiées",
"JAC - Jachère (terre arable)",
"PPH - Prairie de 6 ans et plus (couvert herbacé)",
"SPH - Prairie avec herbe prédominante et ressources fourragères ligneuses présentes",
"SPL - Surface pastorale à ressources fourragères ligneuses prédominantes",
"CAE - Châtaigneraie entretenue par des porcins ou petits ruminants",
"CEE - Chênaie entretenue par des porcins ou petits ruminants",
"BTN - Betterave",
"CHV - Chanvre",
"CSA - Canne à sucre",
"HBL - Houblon",
"LIF - Lin fibres",
"PTC - Pomme de terre",
"TAB - Tabac",
"AIL - Ail",
"ANA - Ananas",
"ART - Artichaut",
"BEF - Banane (export)",
"BCA - Banane (hors export)",
"CAR - Carotte",
"CEL - Céleri",
"CHU - Chou",
"CCN - Concombre, cornichon et courgette",
"EPI - Épinard, oseille et bette",
"FRA - Fraise (en pleine terre)",
"LBF - Laitue, endive et autres salades",
"MLO - Melon et pastèque",
"NVT - Navet, rutabaga et autres légumes racines (hors carotte, radis, betterave)",
"OIG - Oignon et échalote",
"RDI - Radis",
"POR - Poireau",
"PVP - Poivron, piment et aubergine",
"POT - Potiron, citrouille et autres courges",
"TOM - Tomate (en pleine terre)",
"TBT - Tubercule tropical",
"FLA - Autre légume ou fruit annuel",
"FLP - Autre légume ou fruit pérenne (hors petits fruits à baie)",
"AGR - Agrume",
"CAC - Café et cacao",
"CBT - Cerise",
"CTG - Châtaigne",
"NOS - Noisette",
"NOX - Noix (y compris noix de coco)",
"OLI - Oliveraie",
"PVT - Pêche (y/c nectarine, brugnon)",
"PWT - Poire",
"PRU - Prune (y compris mirabelle, quetsche, reine-claude…)",
"VRG - Autre verger (y compris DOM)",
"PFR - Petit fruit à baie (hors fraise)",
"PPP - Plantes médicinales pérennes (arbres ou arbustes) sauf cassis",
"VRC - Vigne (hors vigne rouge)",
"ARP - Plante aromatique pérenne non arbustive ou arborée autre que la vanille",
"VNL - Vanille",
"AAR - Plantes aromatiques herbacées non pérennes (< 5 ans) autres que persil",
"PSL - Persil",
"PRF - Plantes à parfum pérennes autres que lavande et lavandin",
"LAV - Lavande et lavandin",
"AME - Plantes médicinales et à parfum non pérennes (< 5 ans)",
"PME - Plantes médicinales pérennes (autres que arbres)",
"HPC - Horticulture ornementale",
"AFG - Autre plante fourragère annuelle (ni légumineuse, ni graminée, ni céréale, ni oléagineux)",
"JNO - Jachère sanitaire imposée par l’administration",
"MSW - Culture pérenne à forte biomasse (miscanthus, switchgrass, silphie, canne fourragère,…)",
"ACP - Autre culture pérenne et jachère dans les bananeraies",
"PEP - Pépinière (plants laissés en terre plus d’un an)",
"PEV - Pépinière (plants laissés en terre moins d’un an)",
"TRU - Truffières (chênaie de plants mycorhizés)",
"TCR - Taillis à courte rotation",
"SBO - Boisement aidé d’une surface agricole",
"BOR - Bordure de champ",
"BTA - Bande tampon",
"BFS - Bordure le long des forêts sans production",
"CSS - Cultures sous serre hors sol",
"MRS - Marais salants",
"SAG - Roselière (récolte de sagnes)",
"SNU - Parc d'élevage de monogastriques avec couvert dégradé voire sol nu",
"SNE - Surface agricole temporairement non admissible, autre que surface pâturable",
"SIN - Surface pastorale ou parcours non utilisé"
];

?>