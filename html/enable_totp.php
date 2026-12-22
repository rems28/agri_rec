
<?php
session_start();
require_once 'includes/db.php';
require_once 'includes/functions.php';

// À adapter selon ta gestion d'auth existante
if (empty($_SESSION['user_id'])) {
    header('Location: login.php');
    exit;
}

$db = getDB();
$userId = (int) $_SESSION['user_id'];

$stmt = $db->prepare('SELECT username, totp_secret FROM users WHERE id = :id');
$stmt->bindValue(':id', $userId, SQLITE3_INTEGER);
$user = $stmt->execute()->fetchArray(SQLITE3_ASSOC);

if (!$user) {
    exit('Utilisateur introuvable');
}

// Générer un secret temporaire uniquement en session (pas encore en base)
if (empty($_SESSION['pending_totp_secret'])) {
    $_SESSION['pending_totp_secret'] = base32Encode(random_bytes(20));
}
$pendingSecret = $_SESSION['pending_totp_secret'];

$error = null;
$success = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (isset($_POST['cancel_totp'])) {
        unset($_SESSION['pending_totp_secret']);
        header('Location: enable_totp.php');
        exit;
    }

    $code = $_POST['totp_code'] ?? '';

    if (verifyTotp($pendingSecret, $code)) {
        // Validation OK : on enregistre enfin le secret en base
        $upd = $db->prepare('UPDATE users SET totp_secret = :secret WHERE id = :id');
        $upd->bindValue(':secret', $pendingSecret, SQLITE3_TEXT);
        $upd->bindValue(':id', $userId, SQLITE3_INTEGER);
        $upd->execute();

        unset($_SESSION['pending_totp_secret']);
        $success = '2FA TOTP activée et enregistrée.';
        $user['totp_secret'] = $pendingSecret;
    } else {
        $error = 'Code invalide. Vérifie l’horloge du serveur et ton entrée KeePassXC.';
    }
}

$issuer = 'AgriRec';
$label = rawurlencode($issuer . ':' . $user['username']);
$otpauthUri = sprintf(
    'otpauth://totp/%s?secret=%s&issuer=%s&algorithm=SHA1&digits=6&period=30',
    $label,
    $pendingSecret,
    rawurlencode($issuer)
);
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <title>Activer la 2FA - AgriRec</title>
    <link rel="stylesheet" href="includes/style.css">
</head>
<body class="login-body">
    <div class="login-card">
        <h2>Activer la 2FA (KeePassXC)</h2>

        <?php if ($success): ?>
            <p style="color: #2b9348;"><?= htmlspecialchars($success) ?></p>
            <p style="font-size: 0.9rem; color: var(--text-muted);">
                Redirection dans <span id="countdown">5</span> s… <a href="index.php">Continuer maintenant</a>
            </p>
            <script>
                let remaining = 5;
                const el = document.getElementById('countdown');
                const timer = setInterval(() => {
                    remaining -= 1;
                    if (remaining <= 0) {
                        clearInterval(timer);
                        window.location.href = 'index.php';
                    } else if (el) {
                        el.textContent = remaining;
                    }
                }, 1000);
            </script>
        <?php elseif (!empty($user['totp_secret'])): ?>
            <p>La 2FA est déjà active sur ce compte.</p>
            <a href="index.php">Retour à l’accueil</a>
        <?php else: ?>
            <?php if ($error): ?>
                <div style="color: #ef233c; margin-bottom: 1rem;"><?= htmlspecialchars($error) ?></div>
            <?php endif; ?>

            <p style="text-align: left; font-size: 0.9rem;">
                Dans KeePassXC : <strong>Modifier l’entrée → TOTP → Configurer TOTP</strong>, puis colle ce secret :
            </p>
            <code style="display: block; padding: 0.75rem; margin-bottom: 1rem; word-break: break-all;">
                <?= htmlspecialchars($pendingSecret) ?>
            </code>
            <p style="font-size: 0.75rem; color: var(--text-muted); word-break: break-all;">
                URI : <?= htmlspecialchars($otpauthUri) ?>
            </p>

            <form method="post">
                <label style="display: block; text-align: left; font-size: 0.8rem;">Code à 6 chiffres</label>
                <input type="text" name="totp_code" inputmode="numeric" pattern="[0-9]{6}" maxlength="6"
                       autocomplete="one-time-code" required style="width: 100%; margin-bottom: 1rem;">
                <input type="submit" value="Valider et activer" style="width: 100%; padding: 0.9rem;">
            </form>

            <form method="post" style="margin-top: 0.75rem;">
                <button type="submit" name="cancel_totp" value="1"
                        style="width: 100%; padding: 0.7rem; background: transparent; border: 1px solid var(--text-muted); color: var(--text-muted); border-radius: 8px; cursor: pointer;">
                    Annuler et générer un autre secret
                </button>
            </form>
        <?php endif; ?>
    </div>
</body>
</html>