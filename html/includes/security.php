<?php
/**
 * Sécurité commune : session, CSRF, messages flash et validation des formats.
 *
 * À inclure en tête de chaque page à la place de session_start().
 */
require_once __DIR__ . '/config.php';

// Durée d'inactivité maximale avant déconnexion automatique (secondes)
if (!defined('SESSION_TIMEOUT')) {
    define('SESSION_TIMEOUT', 2 * 3600);
}

/* ------------------------------------------------------------------ */
/* Erreurs : jamais affichées à l'utilisateur hors mode debug          */
/* ------------------------------------------------------------------ */
ini_set('display_errors', DEBUG_MODE ? '1' : '0');
ini_set('log_errors', '1');
error_reporting(E_ALL);

/* ------------------------------------------------------------------ */
/* Session                                                             */
/* ------------------------------------------------------------------ */
function app_is_https(): bool
{
    return (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (($_SERVER['SERVER_PORT'] ?? null) == 443)
        || (strtolower($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
}

function app_session_start(): void
{
    if (session_status() === PHP_SESSION_ACTIVE) {
        return;
    }

    ini_set('session.use_strict_mode', '1');
    ini_set('session.use_only_cookies', '1');
    ini_set('session.use_trans_sid', '0');

    session_name('AGRIRECSESSID');
    session_set_cookie_params([
        'lifetime' => 0,
        'path' => '/',
        'secure' => app_is_https(),
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    session_start();

    // Déconnexion après une période d'inactivité
    if (isset($_SESSION['last_activity']) && (time() - $_SESSION['last_activity']) > SESSION_TIMEOUT) {
        $_SESSION = [];
        session_regenerate_id(true);
        flash_set('error', 'Votre session a expiré, veuillez vous reconnecter.');
    }
    $_SESSION['last_activity'] = time();
}

function send_security_headers(): void
{
    if (headers_sent()) {
        return;
    }
    header('X-Frame-Options: SAMEORIGIN');
    header('X-Content-Type-Options: nosniff');
    header('Referrer-Policy: same-origin');
    if (app_is_https()) {
        header('Strict-Transport-Security: max-age=31536000');
    }
}

function is_logged_in(): bool
{
    return isset($_SESSION['user_id']);
}

function require_login(): void
{
    if (!is_logged_in()) {
        header('Location: login.php');
        exit();
    }
}

/** À appeler après une authentification réussie (évite la fixation de session). */
function login_user(int $user_id): void
{
    session_regenerate_id(true);
    $_SESSION['user_id'] = $user_id;
    $_SESSION['last_activity'] = time();
    unset($_SESSION['csrf_token']); // nouveau jeton pour la session authentifiée
}

function logout_user(): void
{
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $p = session_get_cookie_params();
        setcookie(session_name(), '', [
            'expires' => time() - 42000,
            'path' => $p['path'],
            'domain' => $p['domain'],
            'secure' => $p['secure'],
            'httponly' => $p['httponly'],
            'samesite' => $p['samesite'] ?? 'Lax',
        ]);
    }
    session_destroy();
}

/* ------------------------------------------------------------------ */
/* CSRF                                                                */
/* ------------------------------------------------------------------ */
function csrf_token(): string
{
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

function csrf_field(): string
{
    return '<input type="hidden" name="csrf_token" value="' . htmlspecialchars(csrf_token(), ENT_QUOTES) . '">';
}

/** Arrête la requête (HTTP 403) si le jeton CSRF est absent ou invalide. */
function csrf_verify(): void
{
    $sent = $_POST['csrf_token'] ?? '';
    $expected = $_SESSION['csrf_token'] ?? '';
    if (!is_string($sent) || $expected === '' || !hash_equals($expected, $sent)) {
        http_response_code(403);
        header('Content-Type: text/html; charset=UTF-8');
        echo '<!DOCTYPE html><html lang="fr"><head><meta charset="UTF-8"><title>Requête refusée - AgriRec</title></head><body>';
        echo '<p>Requête refusée : le formulaire a expiré ou n\'est pas valide. ';
        echo '<a href="javascript:history.back()">Revenir en arrière</a>, recharger la page et réessayer.</p></body></html>';
        exit();
    }
}

/* ------------------------------------------------------------------ */
/* Messages flash (affichés après redirection)                         */
/* ------------------------------------------------------------------ */
function flash_set(string $type, string $message): void
{
    $_SESSION['flash'][] = ['type' => $type, 'message' => $message];
}

function flash_render(): string
{
    if (empty($_SESSION['flash'])) {
        return '';
    }
    $html = '';
    foreach ($_SESSION['flash'] as $f) {
        $is_error = $f['type'] === 'error';
        $style = $is_error
            ? 'background: rgba(239, 35, 60, 0.1); color: #ef233c;'
            : 'background: #d4edda; color: #155724;';
        $html .= '<div class="flash flash-' . htmlspecialchars($f['type'], ENT_QUOTES) . '" role="'
            . ($is_error ? 'alert' : 'status') . '" style="' . $style
            . ' padding: 1rem; border-radius: 8px; margin-bottom: 1.5rem;">'
            . nl2br(htmlspecialchars($f['message'], ENT_QUOTES)) . '</div>';
    }
    unset($_SESSION['flash']);
    return $html;
}

/* ------------------------------------------------------------------ */
/* Validation des formats                                              */
/* ------------------------------------------------------------------ */
class ValidationException extends RuntimeException
{
}

/** Supprime espaces (y compris insécables), points et tirets d'un identifiant numérique. */
function normalize_digits(string $value): string
{
    return preg_replace('/[\s\x{00A0}\x{202F}.\-]+/u', '', $value) ?? '';
}

/** Clé de Luhn sur une chaîne de chiffres. */
function luhn_ok(string $digits): bool
{
    $sum = 0;
    $len = strlen($digits);
    for ($i = 0; $i < $len; $i++) {
        $d = (int) $digits[$len - 1 - $i];
        if ($i % 2 === 1) { // un chiffre sur deux en partant de la droite
            $d *= 2;
            if ($d > 9) {
                $d -= 9;
            }
        }
        $sum += $d;
    }
    return $sum % 10 === 0;
}

/**
 * SIRET : 14 chiffres + clé de Luhn.
 * Exception La Poste (SIREN 356000000) : établissements contrôlés par somme des chiffres multiple de 5.
 */
function is_valid_siret(string $siret): bool
{
    if (!preg_match('/^\d{14}$/', $siret)) {
        return false;
    }
    if (luhn_ok($siret)) {
        return true;
    }
    return substr($siret, 0, 9) === '356000000' && array_sum(str_split($siret)) % 5 === 0;
}

/** Numéro d'AMM : 7 chiffres (annexe II de l'arrêté du 24/12/2025). */
function is_valid_amm(string $amm): bool
{
    return (bool) preg_match('/^\d{7}$/', $amm);
}

function is_valid_date(string $date): bool
{
    $d = DateTime::createFromFormat('!Y-m-d', $date);
    return $d !== false && $d->format('Y-m-d') === $date;
}

function is_valid_time(string $time): bool
{
    $t = DateTime::createFromFormat('!H:i', $time);
    return $t !== false && $t->format('H:i') === $time;
}

/** Lit un champ POST texte (trim). Lève une ValidationException si requis et vide ou trop long. */
function post_text(string $name, string $label, bool $required = true, int $max_length = 255): string
{
    $raw = $_POST[$name] ?? '';
    if (!is_string($raw)) {
        throw new ValidationException("$label : valeur invalide.");
    }
    $value = trim($raw);
    if ($required && $value === '') {
        throw new ValidationException("$label est obligatoire.");
    }
    if (mb_strlen($value) > $max_length) {
        throw new ValidationException("$label ne doit pas dépasser $max_length caractères.");
    }
    return $value;
}

/** Convertit une saisie décimale (virgule ou point) en float, ou null si vide / invalide. */
function parse_decimal($value): ?float
{
    if (!is_string($value) && !is_int($value) && !is_float($value)) {
        return null;
    }
    $value = str_replace([',', ' '], ['.', ''], trim((string) $value));
    if ($value === '' || !is_numeric($value)) {
        return null;
    }
    return (float) $value;
}

/** Nombre décimal obligatoire compris dans [min, max] (bornes incluses sauf exclusions). */
function require_decimal($value, string $label, float $min, float $max, bool $min_exclusive = false): float
{
    $n = parse_decimal($value);
    if ($n === null || is_nan($n) || is_infinite($n)) {
        throw new ValidationException("$label doit être un nombre.");
    }
    if (($min_exclusive ? $n <= $min : $n < $min) || $n > $max) {
        $borne = $min_exclusive ? "strictement supérieur à $min" : "supérieur ou égal à $min";
        throw new ValidationException("$label doit être $borne et inférieur ou égal à $max.");
    }
    return $n;
}

/** Entier obligatoire compris dans [min, max]. */
function require_int($value, string $label, int $min, int $max): int
{
    $value = is_string($value) ? trim($value) : $value;
    if (is_int($value)) {
        $n = $value;
    } elseif (is_string($value) && preg_match('/^-?\d+$/', $value)) {
        $n = (int) $value;
    } else {
        throw new ValidationException("$label doit être un nombre entier.");
    }
    if ($n < $min || $n > $max) {
        throw new ValidationException("$label doit être compris entre $min et $max.");
    }
    return $n;
}

/** SIRET obligatoire et valide ; renvoie les 14 chiffres normalisés. */
function require_siret($value, string $label = 'Le n° SIRET'): string
{
    $siret = normalize_digits(is_string($value) ? $value : '');
    if (!is_valid_siret($siret)) {
        throw new ValidationException("$label doit comporter 14 chiffres et être valide (clé de contrôle).");
    }
    return $siret;
}

/** N° AMM obligatoire à 7 chiffres ; renvoie la valeur normalisée. */
function require_amm($value, string $label = 'Le n° d\'AMM'): string
{
    $amm = normalize_digits(is_string($value) ? $value : '');
    if (!is_valid_amm($amm)) {
        throw new ValidationException("$label doit comporter exactement 7 chiffres.");
    }
    return $amm;
}

function require_date($value, string $label): string
{
    $date = is_string($value) ? trim($value) : '';
    if (!is_valid_date($date)) {
        throw new ValidationException("$label n'est pas une date valide.");
    }
    return $date;
}

function require_time($value, string $label): string
{
    $time = is_string($value) ? trim($value) : '';
    if (!is_valid_time($time)) {
        throw new ValidationException("$label n'est pas une heure valide (HH:MM).");
    }
    return $time;
}

/** Vérifie qu'un identifiant existe dans une table (liste blanche des tables). */
function require_existing_id(SQLite3 $db, string $table, $value, string $label): int
{
    $allowed = ['parcelles', 'engrais', 'produits_phytosanitaires', 'intervenants', 'interventions_engrais', 'interventions_phytosanitaires'];
    if (!in_array($table, $allowed, true)) {
        throw new LogicException("Table non autorisée : $table");
    }
    $id = is_string($value) && ctype_digit($value) ? (int) $value : (is_int($value) ? $value : 0);
    if ($id <= 0) {
        throw new ValidationException("$label est obligatoire.");
    }
    $stmt = $db->prepare("SELECT 1 FROM $table WHERE id = :id");
    $stmt->bindValue(':id', $id, SQLITE3_INTEGER);
    if ($stmt->execute()->fetchArray() === false) {
        throw new ValidationException("$label n'existe pas.");
    }
    return $id;
}

/** Annule une transaction éventuellement en cours, sans lever d'erreur s'il n'y en a pas. */
function db_rollback_quietly(?SQLite3 $db): void
{
    if ($db === null) {
        return;
    }
    try {
        $db->exec('ROLLBACK');
    } catch (Throwable $ignored) {
        // aucune transaction active
    }
}

/**
 * Exécute le traitement d'un formulaire POST : vérification CSRF, gestion des erreurs
 * de validation et des erreurs techniques, puis redirection (motif Post/Redirect/Get).
 */
function handle_post(string $redirect, callable $handler, ?SQLite3 $db = null): void
{
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        return;
    }
    csrf_verify();
    try {
        $handler();
    } catch (ValidationException $e) {
        db_rollback_quietly($db);
        flash_set('error', $e->getMessage());
    } catch (Throwable $e) {
        db_rollback_quietly($db);
        error_log('AgriRec : ' . $e);
        flash_set('error', DEBUG_MODE
            ? 'Erreur technique : ' . $e->getMessage()
            : 'Une erreur technique est survenue, l\'opération n\'a pas été enregistrée.');
    }
    header('Location: ' . $redirect);
    exit();
}

if (PHP_SAPI !== 'cli') {
    app_session_start();
    send_security_headers();
}
