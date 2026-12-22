<?php
session_start();
require_once 'includes/db.php';
require_once 'includes/functions.php';

if (!file_exists(DB_PATH)) {
    header('Location: install.php');
    exit();
}

$error = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $db = getDB();

    if (isset($_POST['cancel_2fa'])) {
        unset($_SESSION['pending_2fa_user_id']);
        header('Location: login.php');
        exit;
    }

    if (!empty($_SESSION['pending_2fa_user_id']) && isset($_POST['totp_code'])) {
        $stmt = $db->prepare('SELECT * FROM users WHERE id = :id AND actif = "1"');
        $stmt->bindValue(':id', (int) $_SESSION['pending_2fa_user_id'], SQLITE3_INTEGER);
        $user = $stmt->execute()->fetchArray(SQLITE3_ASSOC);

        if ($user && !empty($user['totp_secret']) && verifyTotp($user['totp_secret'], $_POST['totp_code'])) {
            unset($_SESSION['pending_2fa_user_id']);
            session_regenerate_id(true);
            $_SESSION['user_id'] = $user['id'];
            $_SESSION['user_type'] = $user['user_type'];
            header('Location: index.php');
            exit;
        }
        $error = 'Code 2FA invalide';
    } else {
        $username = $_POST['username'] ?? '';
        $password = $_POST['password'] ?? '';

        $stmt = $db->prepare('SELECT * FROM users WHERE username = :username AND actif = "1"');
        $stmt->bindValue(':username', $username, SQLITE3_TEXT);
        $user = $stmt->execute()->fetchArray(SQLITE3_ASSOC);

        if ($user && password_verify($password, $user['password'])) {
            session_regenerate_id(true);

            if (!empty($user['totp_secret'])) {
                $_SESSION['pending_2fa_user_id'] = $user['id'];
            } else {
                $_SESSION['user_id'] = $user['id'];
                $_SESSION['user_type'] = $user['user_type'];
                header('Location: index.php');
                exit;
            }
        } else {
            $error = "Nom d'utilisateur ou mot de passe incorrect";
        }
    }
}

$isTotpStep = !empty($_SESSION['pending_2fa_user_id']);
?>
<!DOCTYPE html>
<html lang="fr">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Connexion - AgriRec</title>
    <link rel="stylesheet" href="includes/style.css">
</head>

<body class="login-body">
    <div class="login-card">
        <img src="assets/logo.png" alt="AgriRec Logo" style="width: 120px; height: auto;">
        <h2><?= $isTotpStep ? 'Double authentification' : 'Bienvenue' ?></h2>
        <p style="margin-bottom: 2rem; color: var(--text-muted);">
            <?= $isTotpStep ? 'Code TOTP depuis KeePassXC' : "Enregistrement d'interventions parcellaires" ?>
        </p>

        <?php if ($error): ?>
        <div
            style="background: rgba(239, 35, 60, 0.1); color: #ef233c; padding: 1rem; border-radius: 8px; margin-bottom: 1.5rem; text-align: left;">
            <?= htmlspecialchars($error); ?>
        </div>
        <?php endif; ?>

        <?php if ($isTotpStep): ?>
            <form method="post">
                <div style="width: 100%; text-align: left; margin-bottom: 1.5rem;">
                    <label for="totp_code" style="display: block; font-size: 0.8rem; font-weight: 600; text-transform: uppercase;">Code à 6 chiffres</label>
                    <input type="text" name="totp_code" inputmode="numeric" pattern="[0-9]{6}" maxlength="6" id="totp_code"
                           autocomplete="one-time-code" required style="width: 100%;">
                </div>
                <input type="submit" value="Vérifier le code" style="width: 100%; padding: 1rem;">
            </form>

            <form method="post" style="margin-top: 0.75rem;">
                <button type="submit" name="cancel_2fa" value="1"
                        style="width: 100%; padding: 0.7rem; background: transparent; border: 1px solid var(--text-muted); color: var(--text-muted); border-radius: 8px; cursor: pointer;">
                    Retour à la connexion
                </button>
            </form>
        <?php else: ?>
            <form method="post">
                <div style="width: 100%; text-align: left; margin-bottom: 1rem;">
                    <label
                        style="display: block; font-size: 0.8rem; font-weight: 600; text-transform: uppercase;">Utilisateur</label>
                    <input type="text" name="username" placeholder="Nom d'utilisateur" required style="width: 100%;">
                </div>

                <div style="width: 100%; text-align: left; margin-bottom: 1.5rem;">
                    <label style="display: block; font-size: 0.8rem; font-weight: 600; text-transform: uppercase;">Mot de
                        passe</label>
                    <input type="password" name="password" placeholder="••••••••" required style="width: 100%;">
                </div>

                <input type="submit" value="Accéder au Logiciel" style="width: 100%; padding: 1rem;">
            </form>
        <?php endif; ?>

        <p style="margin-top: 2rem; font-size: 0.8rem; color: var(--text-muted);">
            Propulsé par AgriRec &copy; 2026
        </p>
    </div>
</body>

</html>