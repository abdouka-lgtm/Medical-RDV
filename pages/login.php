<?php
// ============================================================
//  login.php — Medical_RDV Sénégal
//  CORRECTION : suppression redirection automatique + debug BDD
// ============================================================

// Démarrer session
session_start();

// ── TOUJOURS détruire la session au chargement de login.php ─
// Cela empêche la redirection automatique vers dashboard
session_unset();
session_destroy();
session_start();

// ── Connexion PDO ──────────────────────────────────────────
function getDB(): ?PDO {
    try {
        return new PDO(
            "mysql:host=localhost;dbname=medical_rdv;charset=utf8mb4",
            'root', '',
            [
                PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES   => false,
            ]
        );
    } catch (PDOException $e) {
        return null;
    }
}

// ── Tester l'état de la BDD ───────────────────────────────
function testBDD(): array {
    // Test 1 : MySQL tourne-t-il ?
    try {
        $pdo = new PDO("mysql:host=localhost", 'root', '',
            [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
    } catch (PDOException $e) {
        return ['etat' => 'mysql_off', 'msg' => 'MySQL non démarré.'];
    }

    // Test 2 : La base medical_rdv existe-t-elle ?
    try {
        $pdo2 = new PDO("mysql:host=localhost;dbname=medical_rdv;charset=utf8mb4",
            'root', '', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
    } catch (PDOException $e) {
        return ['etat' => 'no_db', 'msg' => 'Base medical_rdv introuvable.'];
    }

    // Test 3 : La table utilisateurs existe-t-elle ?
    try {
        $nb = $pdo2->query("SELECT COUNT(*) FROM utilisateurs")->fetchColumn();
        return ['etat' => 'ok', 'msg' => 'Connectée · ' . $nb . ' utilisateur(s)'];
    } catch (PDOException $e) {
        return ['etat' => 'no_table', 'msg' => 'Tables manquantes — importez database.sql.'];
    }
}

$bdd = testBDD();

// ── Variables ───────────────────────────────────────────────
$erreur    = '';
$email_val = '';

// ── Traitement du formulaire POST ───────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $email    = trim($_POST['email']    ?? '');
    $password = trim($_POST['password'] ?? '');
    $role     = trim($_POST['role']     ?? 'patient');
    $email_val = htmlspecialchars($email);

    // Validation des champs
    if (empty($email) || empty($password)) {
        $erreur = 'Veuillez remplir tous les champs.';

    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $erreur = 'Adresse email invalide.';

    } elseif ($bdd['etat'] !== 'ok') {
        $erreur = 'Base de données non disponible. Démarrez MySQL et importez database.sql.';

    } else {
        $pdo = getDB();

        // Chercher l'utilisateur
        $stmt = $pdo->prepare("
            SELECT u.*, m.id AS medecin_id
            FROM utilisateurs u
            LEFT JOIN medecins m ON m.utilisateur_id = u.id
            WHERE u.email = ? AND u.role = ?
            LIMIT 1
        ");
        $stmt->execute([$email, $role]);
        $user = $stmt->fetch();

        if (!$user) {
            $erreur = 'Aucun compte trouvé avec cet email pour le rôle « ' . ucfirst($role) . ' ».';

        } elseif (!password_verify($password, $user['mot_de_passe'])) {
            $erreur = 'Mot de passe incorrect.';

        } elseif ($user['statut'] === 'suspendu') {
            $erreur = 'Votre compte est suspendu. Contactez l\'administration.';

        } elseif ($user['statut'] === 'en_attente') {
            $erreur = 'Votre compte est en attente de validation par l\'administrateur.';

        } else {
            // ✅ Connexion réussie — enregistrer en session  
            $pdo->prepare("UPDATE utilisateurs SET derniere_connexion = NOW() WHERE id = ?")
                ->execute([$user['id']]);

            $_SESSION['user_id']    = $user['id'];
            $_SESSION['prenom']     = $user['prenom'];
            $_SESSION['nom']        = $user['nom'];
            $_SESSION['email']      = $user['email'];
            $_SESSION['role']       = $user['role'];
            $_SESSION['medecin_id'] = $user['medecin_id'] ?? null;

            // Redirection selon rôle
            switch ($user['role']) {
                case 'medecin': header('Location: dashboard-medecin.php'); break;
                case 'admin':   header('Location: dashboard-admin.php');   break;
                default:        header('Location: dashboard-patient.php'); break;
            }
            exit;
        }
    }
}
?>
<!DOCTYPE html>
<html lang="fr">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Connexion — Medical_RDV</title>
<link href="https://fonts.googleapis.com/css2?family=Cormorant+Garamond:ital,wght@0,300;0,400;0,600;0,700;1,300;1,400&family=Outfit:wght@300;400;500;600;700&family=JetBrains+Mono:wght@400;500&display=swap" rel="stylesheet">
<style>
*,*::before,*::after{box-sizing:border-box;margin:0;padding:0}
:root{
  --ink:#0A0F14;--em:#0B7A5E;--em-l:#0F9B76;--em-xl:#12C490;
  --cream:#F7F4EF;--slate:#6B8099;--err:#D94F4F;--ok:#2E9E6B;--warn:#E08C3A;
  --g-bg:rgba(255,255,255,.05);--g-bd:rgba(255,255,255,.10);
  --serif:'Cormorant Garamond',serif;
  --sans:'Outfit',sans-serif;
  --mono:'JetBrains Mono',monospace;
}
html,body{height:100%;margin:0}
body{font-family:var(--sans);font-weight:300;-webkit-font-smoothing:antialiased;display:flex;min-height:100vh}
.left{flex:1;background:var(--ink);display:flex;flex-direction:column;justify-content:space-between;padding:48px;position:relative;overflow:hidden}
.lbg{position:absolute;inset:0;background:radial-gradient(ellipse 70% 60% at 20% 60%,rgba(11,122,94,.22),transparent 60%),radial-gradient(ellipse 50% 40% at 80% 20%,rgba(12,196,144,.08),transparent 50%),var(--ink)}
.lgrid{position:absolute;inset:0;opacity:.04;background-image:linear-gradient(rgba(255,255,255,.6) 1px,transparent 1px),linear-gradient(90deg,rgba(255,255,255,.6) 1px,transparent 1px);background-size:64px 64px}
.lcontent{position:relative;z-index:1;display:flex;flex-direction:column;height:100%;justify-content:space-between}
.logo{display:flex;align-items:center;gap:12px;text-decoration:none}
.logo-mark{width:42px;height:42px;border-radius:11px;background:linear-gradient(135deg,var(--em),var(--em-xl));display:flex;align-items:center;justify-content:center;font-family:var(--serif);font-size:22px;font-weight:600;color:#fff}
.logo-text{font-family:var(--mono);font-size:15px;font-weight:500;color:#fff}
.logo-text span{color:var(--em-xl)}
.l-heading{font-family:var(--serif);font-size:clamp(36px,4vw,56px);font-weight:300;line-height:1.1;letter-spacing:-.03em;color:#fff;margin-bottom:18px}
.l-heading em{font-style:italic;color:var(--em-xl)}
.l-sub{font-size:15px;color:rgba(255,255,255,.4);line-height:1.8;max-width:380px}
.badges{display:flex;flex-direction:column;gap:12px}
.badge{display:flex;align-items:center;gap:14px;background:var(--g-bg);border:1px solid var(--g-bd);border-radius:14px;padding:14px 18px}
.bi{font-size:22px}
.bt{font-size:13px;font-weight:500;color:#fff;margin-bottom:2px}
.bs{font-size:11px;color:var(--slate)}
.right{width:520px;flex-shrink:0;background:var(--cream);display:flex;flex-direction:column;justify-content:center;padding:52px}
.back{font-size:12px;color:var(--slate);text-decoration:none;display:flex;align-items:center;gap:6px;margin-bottom:28px;transition:color .2s}
.back:hover{color:var(--em)}
.r-title{font-family:var(--serif);font-size:36px;font-weight:600;color:var(--ink);letter-spacing:-.03em;margin-bottom:5px}
.r-sub{font-size:14px;color:var(--slate);margin-bottom:22px;line-height:1.6}
.r-sub a{color:var(--em);text-decoration:none;font-weight:500}
/* Bannière BDD */
.bdd-banner{border-radius:10px;padding:13px 16px;margin-bottom:18px;font-size:12px;line-height:1.65;border:1.5px solid}
.bdd-ok{background:rgba(11,122,94,.07);border-color:rgba(11,122,94,.3);color:var(--ok)}
.bdd-warn{background:rgba(224,140,58,.07);border-color:rgba(224,140,58,.35);color:var(--warn)}
.bdd-err{background:rgba(217,79,79,.07);border-color:rgba(217,79,79,.35);color:var(--err)}
.bdd-banner strong{display:block;font-size:13px;margin-bottom:4px}
.bdd-banner ol{margin:6px 0 0 16px}
.bdd-banner li{margin-bottom:3px}
.bdd-banner code{background:rgba(0,0,0,.09);padding:1px 5px;border-radius:3px;font-family:var(--mono);font-size:10px}
.bdd-banner a{color:inherit;font-weight:600}
/* Onglets */
.tabs{display:flex;background:rgba(0,0,0,.06);border-radius:10px;padding:4px;gap:4px;margin-bottom:20px}
.tab{flex:1;padding:9px 6px;border-radius:7px;border:none;background:transparent;color:var(--slate);font-family:var(--sans);font-size:13px;cursor:pointer;transition:all .2s}
.tab.active{background:#fff;color:var(--ink);font-weight:500;box-shadow:0 1px 4px rgba(0,0,0,.1)}
/* Erreur */
.err{background:rgba(217,79,79,.08);border:1px solid rgba(217,79,79,.28);border-radius:9px;padding:11px 14px;font-size:13px;color:var(--err);margin-bottom:14px;line-height:1.5}
/* Champs */
.field{margin-bottom:15px}
.field label{display:block;font-size:11px;font-weight:600;color:var(--ink);text-transform:uppercase;letter-spacing:.4px;margin-bottom:7px}
.iw{position:relative}
.ii{position:absolute;left:14px;top:50%;transform:translateY(-50%);font-size:16px;pointer-events:none;opacity:.4}
input[type=email],input[type=password]{width:100%;padding:12px 42px 12px 44px;background:#fff;border:1.5px solid rgba(0,0,0,.1);border-radius:10px;color:var(--ink);font-family:var(--sans);font-size:14px;font-weight:300;transition:border .2s,box-shadow .2s;outline:none}
input:focus{border-color:var(--em);box-shadow:0 0 0 3px rgba(11,122,94,.1)}
input::placeholder{color:rgba(107,128,153,.45)}
.eye{position:absolute;right:12px;top:50%;transform:translateY(-50%);background:none;border:none;cursor:pointer;font-size:15px;opacity:.35;padding:0}
.eye:hover{opacity:.7}
.opts{display:flex;justify-content:space-between;align-items:center;margin-bottom:18px}
.rem{display:flex;align-items:center;gap:8px;font-size:13px;color:var(--slate);cursor:pointer}
input[type=checkbox]{width:16px;height:16px;accent-color:var(--em);cursor:pointer}
.forgot{font-size:13px;color:var(--em);text-decoration:none;font-weight:500}
.btn{width:100%;padding:14px;border-radius:10px;background:linear-gradient(135deg,var(--em),var(--em-xl));border:none;color:#fff;font-family:var(--sans);font-size:15px;font-weight:500;cursor:pointer;transition:all .25s;margin-bottom:14px}
.btn:hover:not(:disabled){box-shadow:0 8px 28px rgba(11,122,94,.35);transform:translateY(-1px)}
.btn:disabled{opacity:.45;cursor:not-allowed;transform:none}
/* Démo */
.demo{margin-top:16px;padding:12px 16px;background:rgba(0,0,0,.04);border-radius:10px;border:1px solid rgba(0,0,0,.07)}
.demo-ttl{font-size:10px;font-weight:600;color:var(--slate);text-transform:uppercase;letter-spacing:.5px;margin-bottom:8px}
.drow{display:flex;align-items:center;gap:8px;padding:6px 8px;border-radius:6px;cursor:pointer;border-bottom:1px solid rgba(0,0,0,.05);transition:background .15s}
.drow:last-child{border-bottom:none}
.drow:hover{background:rgba(11,122,94,.07)}
.dr{font-size:10px;font-weight:700;color:var(--em);width:52px;flex-shrink:0}
.de{font-family:var(--mono);font-size:10px;color:var(--ink);flex:1}
.dp{font-family:var(--mono);font-size:10px;color:var(--slate)}
.dh{font-size:10px;color:var(--slate);margin-top:7px;text-align:center}
@media(max-width:900px){body{flex-direction:column}.left{padding:28px 24px;min-height:28vh}.right{width:100%;padding:32px 24px}.badges{display:none}}
</style>
<script>
  window.si = window.si || function () { (window.siq = window.siq || []).push(arguments); };
</script>
<script defer src="/_vercel/speed-insights/script.js"></script>
</head>
<body>

<!-- GAUCHE -->
<div class="left">
  <div class="lbg"></div><div class="lgrid"></div>
  <div class="lcontent">
    <a href="../index.html" class="logo">
      <div class="logo-mark">M</div>
      <span class="logo-text">Medical<span>_RDV</span></span>
    </a>
    <div>
      <h2 class="l-heading">Votre santé,<br>votre médecin,<br><em>en un clic.</em></h2>
      <p class="l-sub">Connectez-vous à votre espace Medical_RDV Sénégal.</p>
    </div>
    <div class="badges">
      <div class="badge"><span class="bi">🔐</span><div><div class="bt">Données sécurisées</div><div class="bs">Chiffrement AES-256</div></div></div>
      <div class="badge"><span class="bi">⚡</span><div><div class="bt">Confirmation instantanée</div><div class="bs">RDV confirmé en < 1 minute</div></div></div>
      <div class="badge"><span class="bi">🔔</span><div><div class="bt">Rappels automatiques</div><div class="bs">SMS et email avant chaque RDV</div></div></div>
    </div>
  </div>
</div>

<!-- DROITE -->
<div class="right">
  <a href="../index.html" class="back">← Retour à l'accueil</a>
  <h1 class="r-title">Bon retour 👋</h1>
  <p class="r-sub">Pas encore de compte ? <a href="register.php">S'inscrire</a></p>

  <!-- STATUT BASE DE DONNÉES -->
  <?php if ($bdd['etat'] === 'mysql_off'): ?>
  <div class="bdd-banner bdd-err">
    <strong>❌ MySQL non démarré</strong>
    Ouvrez XAMPP Control Panel et cliquez <strong>Start</strong> sur MySQL, puis rechargez cette page.
  </div>

  <?php elseif ($bdd['etat'] === 'no_db'): ?>
  <div class="bdd-banner bdd-warn">
    <strong>⚠ Base de données à créer</strong>
    MySQL fonctionne mais la base <code>medical_rdv</code> n'existe pas.
    <ol>
      <li>Ouvrez <a href="http://localhost/phpmyadmin" target="_blank">phpMyAdmin</a></li>
      <li>Cliquez <strong>Importer</strong> → choisir <code>database.sql</code></li>
      <li>Cliquez <strong>Exécuter</strong> → rechargez cette page</li>
    </ol>
  </div>

  <?php elseif ($bdd['etat'] === 'no_table'): ?>
  <div class="bdd-banner bdd-warn">
    <strong>⚠ Tables manquantes</strong>
    La base existe mais les tables ne sont pas créées.
    Importez le fichier <code>database.sql</code> dans phpMyAdmin.
  </div>

  <?php else: ?>
  <div class="bdd-banner bdd-ok">
    ✅ Base de données connectée — <?= htmlspecialchars($bdd['msg']) ?>
  </div>
  <?php endif; ?>

  <!-- ONGLETS RÔLE -->
  <div class="tabs">
    <button type="button" class="tab <?= ($_POST['role']??'patient')==='patient'?'active':'' ?>"
            onclick="setRole('patient',this)">👤 Patient</button>
    <button type="button" class="tab <?= ($_POST['role']??'')==='medecin'?'active':'' ?>"
            onclick="setRole('medecin',this)">👨‍⚕️ Médecin</button>
    <button type="button" class="tab <?= ($_POST['role']??'')==='admin'?'active':'' ?>"
            onclick="setRole('admin',this)">🔧 Admin</button>
  </div>

  <!-- ERREUR -->
  <?php if ($erreur): ?>
    <div class="err">⚠ <?= htmlspecialchars($erreur) ?></div>
  <?php endif; ?>

  <!-- FORMULAIRE POST PHP -->
  <form method="POST" action="login.php">
    <input type="hidden" name="role" id="roleInput"
           value="<?= htmlspecialchars($_POST['role'] ?? 'patient') ?>">

    <div class="field">
      <label for="email">Adresse email</label>
      <div class="iw">
        <span class="ii">✉️</span>
        <input type="email" name="email" id="email"
               placeholder="vous@exemple.sn"
               value="<?= $email_val ?>"
               autocomplete="email" required>
      </div>
    </div>

    <div class="field">
      <label for="password">Mot de passe</label>
      <div class="iw">
        <span class="ii">🔒</span>
        <input type="password" name="password" id="password"
               placeholder="Votre mot de passe"
               autocomplete="current-password" required>
        <button type="button" class="eye" onclick="togglePwd()">👁️</button>
      </div>
    </div>

    <div class="opts">
      <label class="rem">
        <input type="checkbox" name="remember" value="1"> Se souvenir de moi
      </label>
      <a href="#" class="forgot">Mot de passe oublié ?</a>
    </div>

    <button type="submit" class="btn"
            <?= $bdd['etat'] !== 'ok' ? 'disabled' : '' ?>>
      Se connecter →
    </button>
  </form>

  <!-- COMPTES DÉMO -->
  <div class="demo">
    <div class="demo-ttl">Comptes démo — cliquez pour remplir</div>
    <div class="drow" onclick="fill('aminata.d@email.sn','Patient@2025','patient')">
      <span class="dr">Patient</span>
      <span class="de">aminata.d@email.sn</span>
      <span class="dp">Patient@2025</span>
    </div>
    <div class="drow" onclick="fill('mdiallo@clinique-dakar.sn','Medecin@2025','medecin')">
      <span class="dr">Médecin</span>
      <span class="de">mdiallo@clinique-dakar.sn</span>
      <span class="dp">Medecin@2025</span>
    </div>
    <div class="drow" onclick="fill('admin@medical-rdv.sn','Admin@2025','admin')">
      <span class="dr">Admin</span>
      <span class="de">admin@medical-rdv.sn</span>
      <span class="dp">Admin@2025</span>
    </div>
    <div class="dh">💡 Cliquez une ligne pour remplir le formulaire</div>
  </div>
</div>

<script>
function setRole(role, btn) {
  document.getElementById('roleInput').value = role;
  document.querySelectorAll('.tab').forEach(t => t.classList.remove('active'));
  btn.classList.add('active');
}
function fill(email, pwd, role) {
  document.getElementById('email').value     = email;
  document.getElementById('password').value  = pwd;
  document.getElementById('roleInput').value = role;
  document.querySelectorAll('.tab').forEach(t => t.classList.remove('active'));
  document.querySelectorAll('.tab')[{patient:0,medecin:1,admin:2}[role]].classList.add('active');
}
function togglePwd() {
  const i = document.getElementById('password');
  i.type  = i.type === 'password' ? 'text' : 'password';
}
</script>
</body>
</html>