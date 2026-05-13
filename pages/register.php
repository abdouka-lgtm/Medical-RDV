<?php
// ============================================================
//  register.php — Inscription en PHP natif côté serveur
//  Medical_RDV Sénégal
// ============================================================
session_start();

// Si déjà connecté, rediriger
if (isset($_SESSION['user_id'])) {
    header('Location: dashboard-patient.php');
    exit;
}

// ── Connexion PDO ──────────────────────────────────────────
function getDB(): PDO {
    try {
        $pdo = new PDO(
            "mysql:host=localhost;dbname=medical_rdv;charset=utf8mb4",
            'root', '',
            [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
             PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]
        );
        return $pdo;
    } catch (PDOException $e) {
        die("<p style='color:red;font-family:sans-serif;padding:20px'>
            <strong>Erreur base de données :</strong> " . htmlspecialchars($e->getMessage()) . "<br>
            Vérifiez que MySQL est démarré et que la base <code>medical_rdv</code> existe.
        </p>");
    }
}

// ── Variables par défaut ───────────────────────────────────
$erreurs  = [];
$success  = false;
$msg_ok   = '';
$step     = (int)($_POST['step'] ?? 1);

// Récupérer les données POST précédentes (conservation entre étapes)
$data = [
    'role'          => $_POST['role']          ?? 'patient',
    'prenom'        => $_POST['prenom']        ?? '',
    'nom'           => $_POST['nom']           ?? '',
    'email'         => $_POST['email']         ?? '',
    'telephone'     => $_POST['telephone']     ?? '',
    'date_naissance'=> $_POST['date_naissance']?? '',
    'sexe'          => $_POST['sexe']          ?? '',
    'ville'         => $_POST['ville']         ?? '',
    'specialite_id' => $_POST['specialite_id'] ?? '',
    'tarif'         => $_POST['tarif']         ?? '15000',
    'adresse'       => $_POST['adresse']       ?? '',
];

// ── Charger les spécialités depuis la BDD ──────────────────
$specialites = [];
try {
    $pdo = getDB();
    $specialites = $pdo->query("SELECT id, nom, icone FROM specialites WHERE actif=1 ORDER BY nom")
                       ->fetchAll();
} catch (Exception $e) {
    // Fallback si BDD non disponible
    $specialites = [
        ['id'=>1,'nom'=>'Cardiologie',      'icone'=>'❤️'],
        ['id'=>2,'nom'=>'Dermatologie',     'icone'=>'🧴'],
        ['id'=>3,'nom'=>'Pédiatrie',        'icone'=>'👶'],
        ['id'=>4,'nom'=>'Ophtalmologie',    'icone'=>'👁️'],
        ['id'=>5,'nom'=>'Neurologie',       'icone'=>'🧠'],
        ['id'=>6,'nom'=>'Orthopédie',       'icone'=>'🦴'],
        ['id'=>7,'nom'=>'Gynécologie',      'icone'=>'🌸'],
        ['id'=>8,'nom'=>'Médecine générale','icone'=>'🩺'],
        ['id'=>9,'nom'=>'Psychiatrie',      'icone'=>'💭'],
        ['id'=>10,'nom'=>'Radiologie',      'icone'=>'📷'],
    ];
}

// ── Traitement selon l'étape ───────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    // -- ÉTAPE 1 → 2 : validation du rôle --
    if ($step === 1) {
        if (!in_array($data['role'], ['patient','medecin'])) {
            $erreurs[] = 'Veuillez sélectionner un rôle.';
        } else {
            $step = 2; // Passer à l'étape 2
        }
    }

    // -- ÉTAPE 2 → 3 : validation des infos personnelles --
    elseif ($step === 2) {
        if (empty(trim($data['prenom'])))  $erreurs[] = 'Le prénom est requis.';
        if (empty(trim($data['nom'])))     $erreurs[] = 'Le nom est requis.';
        if (empty(trim($data['email'])))   $erreurs[] = 'L\'adresse email est requise.';
        elseif (!filter_var($data['email'], FILTER_VALIDATE_EMAIL))
                                           $erreurs[] = 'Adresse email invalide.';
        if ($data['role'] === 'medecin' && empty($data['specialite_id']))
                                           $erreurs[] = 'Veuillez sélectionner une spécialité.';

        // Vérifier si l'email existe déjà
        if (empty($erreurs)) {
            $pdo  = getDB();
            $chk  = $pdo->prepare("SELECT id FROM utilisateurs WHERE email = ?");
            $chk->execute([$data['email']]);
            if ($chk->fetch()) {
                $erreurs[] = 'Cette adresse email est déjà utilisée. <a href="login.php">Se connecter ?</a>';
            }
        }

        if (empty($erreurs)) $step = 3;
    }

    // -- ÉTAPE 3 → ENREGISTREMENT en BDD --
    elseif ($step === 3) {
        $password  = $_POST['password']  ?? '';
        $password2 = $_POST['password2'] ?? '';
        $terms     = $_POST['terms']     ?? '';

        if (strlen($password) < 8)
            $erreurs[] = 'Le mot de passe doit contenir au moins 8 caractères.';
        if (!preg_match('/[A-Z]/', $password))
            $erreurs[] = 'Le mot de passe doit contenir au moins une majuscule.';
        if (!preg_match('/[0-9]/', $password))
            $erreurs[] = 'Le mot de passe doit contenir au moins un chiffre.';
        if ($password !== $password2)
            $erreurs[] = 'Les mots de passe ne correspondent pas.';
        if (empty($terms))
            $erreurs[] = 'Vous devez accepter les conditions d\'utilisation.';

        if (empty($erreurs)) {
            // ✅ Enregistrement en base de données
            $pdo    = getDB();
            $hash   = password_hash($password, PASSWORD_BCRYPT, ['cost' => 12]);
            $statut = ($data['role'] === 'medecin') ? 'en_attente' : 'actif';

            try {
                // Insérer utilisateur
                $stmt = $pdo->prepare("
                    INSERT INTO utilisateurs
                        (prenom, nom, email, telephone, mot_de_passe,
                         role, statut, date_naissance, sexe, ville, date_creation)
                    VALUES
                        (:prenom, :nom, :email, :telephone, :mot_de_passe,
                         :role, :statut, :dob, :sexe, :ville, NOW())
                ");
                $stmt->execute([
                    ':prenom'       => htmlspecialchars(trim($data['prenom'])),
                    ':nom'          => htmlspecialchars(trim($data['nom'])),
                    ':email'        => trim($data['email']),
                    ':telephone'    => trim($data['telephone']),
                    ':mot_de_passe' => $hash,
                    ':role'         => $data['role'],
                    ':statut'       => $statut,
                    ':dob'          => !empty($data['date_naissance']) ? $data['date_naissance'] : null,
                    ':sexe'         => $data['sexe'],
                    ':ville'        => $data['ville'],
                ]);

                $userId = (int)$pdo->lastInsertId();

                // Si médecin : créer profil médecin
                if ($data['role'] === 'medecin') {
                    $tarif = max(1000, (int)($data['tarif'] ?? 15000));
                    $stmt2 = $pdo->prepare("
                        INSERT INTO medecins
                            (utilisateur_id, specialite_id, tarif_consultation,
                             cabinet_adresse, cabinet_ville, date_creation)
                        VALUES (?, ?, ?, ?, ?, NOW())
                    ");
                    $stmt2->execute([
                        $userId,
                        (int)$data['specialite_id'],
                        $tarif,
                        trim($data['adresse']),
                        $data['ville'],
                    ]);

                    // Notifier l'admin
                    $adminId = $pdo->query("SELECT id FROM utilisateurs WHERE role='admin' LIMIT 1")
                                   ->fetchColumn();
                    if ($adminId) {
                        $pdo->prepare("
                            INSERT INTO notifications (utilisateur_id, type, titre, message)
                            VALUES (?, 'message', 'Nouveau médecin à valider', ?)
                        ")->execute([$adminId,
                            "Dr. {$data['prenom']} {$data['nom']} ({$data['email']}) attend validation."
                        ]);
                    }
                }

                $success = true;
                $step    = 4;

                if ($data['role'] === 'medecin') {
                    $msg_ok = "Votre compte médecin a été créé et est en attente de validation par l'administrateur. Vous recevrez une confirmation par email.";
                } else {
                    $msg_ok = "Votre compte patient a été créé avec succès ! Vous pouvez maintenant vous connecter.";
                }

            } catch (PDOException $e) {
                if ($e->getCode() === '23000') {
                    $erreurs[] = 'Cette adresse email est déjà utilisée.';
                } else {
                    $erreurs[] = 'Erreur lors de l\'enregistrement : ' . htmlspecialchars($e->getMessage());
                }
                $step = 2; // Retour à l'étape 2 en cas d'erreur BDD
            }
        }
        // Si erreurs à l'étape 3 : rester à l'étape 3
        if (!empty($erreurs)) $step = 3;
    }
}
?>
<!DOCTYPE html>
<html lang="fr">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<meta name="description" content="Inscription — Medical_RDV Sénégal">
<title>Inscription — Medical_RDV</title>
<link href="https://fonts.googleapis.com/css2?family=Cormorant+Garamond:ital,wght@0,300;0,400;0,600;0,700;1,300;1,400&family=Outfit:wght@300;400;500;600;700&family=JetBrains+Mono:wght@400;500&display=swap" rel="stylesheet">
<style>
*,*::before,*::after{box-sizing:border-box;margin:0;padding:0}
:root{
  --ink:#0A0F14;--em:#0B7A5E;--em-l:#0F9B76;--em-xl:#12C490;
  --cream:#F7F4EF;--slate:#6B8099;--err:#D94F4F;--ok:#2E9E6B;
  --sans:'Outfit',sans-serif;--serif:'Cormorant Garamond',serif;
  --mono:'JetBrains Mono',monospace;
}
body{font-family:var(--sans);font-weight:300;background:var(--cream);color:var(--ink);-webkit-font-smoothing:antialiased;margin:0}
/* NAV */
.nav{padding:18px 60px;display:flex;align-items:center;justify-content:space-between;background:#fff;border-bottom:1px solid rgba(0,0,0,.07);position:sticky;top:0;z-index:50}
.nav-logo{display:flex;align-items:center;gap:10px;text-decoration:none}
.nav-logo-mark{width:36px;height:36px;border-radius:9px;background:linear-gradient(135deg,var(--em),var(--em-xl));display:flex;align-items:center;justify-content:center;font-family:var(--serif);font-size:18px;font-weight:600;color:#fff}
.nav-logo-text{font-family:var(--mono);font-size:13px;font-weight:500;color:var(--ink)}
.nav-logo-text span{color:var(--em)}
/* PROGRESS */
.progress-bar{background:#fff;border-bottom:1px solid rgba(0,0,0,.07);padding:0 60px}
.progress-inner{max-width:700px;margin:0 auto;padding:18px 0;display:flex;align-items:center}
.prog-step{display:flex;align-items:center;gap:10px;flex:1}
.prog-step:last-child{flex:none}
.prog-circle{width:36px;height:36px;border-radius:50%;border:2px solid rgba(0,0,0,.12);display:flex;align-items:center;justify-content:center;font-family:var(--mono);font-size:12px;color:var(--slate);background:#fff;flex-shrink:0}
.prog-circle.active{border-color:var(--em);color:var(--em);background:rgba(11,122,94,.06)}
.prog-circle.done{border-color:var(--em);background:var(--em);color:#fff}
.prog-label{font-size:12px;color:var(--slate)}
.prog-label.active{color:var(--ink);font-weight:500}
.prog-line{flex:1;height:2px;background:rgba(0,0,0,.08);margin:0 12px}
.prog-line.done{background:var(--em)}
/* MAIN */
.main{max-width:700px;margin:0 auto;padding:48px 24px 80px}
.step-title{font-family:var(--serif);font-size:34px;font-weight:600;color:var(--ink);letter-spacing:-.03em;margin-bottom:8px}
.step-sub{font-size:14px;color:var(--slate);margin-bottom:32px;line-height:1.65}
/* Messages */
.msg-err{background:rgba(217,79,79,.09);border:1px solid rgba(217,79,79,.3);border-radius:9px;padding:12px 16px;font-size:13px;color:var(--err);margin-bottom:18px;line-height:1.6}
.msg-err ul{margin:6px 0 0 18px}
.msg-err li{margin-bottom:3px}
.msg-ok{background:rgba(11,122,94,.09);border:1px solid rgba(11,122,94,.3);border-radius:9px;padding:12px 16px;font-size:13px;color:var(--ok);margin-bottom:18px;line-height:1.6}
/* Rôle */
.role-grid{display:grid;grid-template-columns:1fr 1fr;gap:16px;margin-bottom:28px}
.role-label{display:block;cursor:pointer}
.role-card{padding:28px;border-radius:16px;border:2px solid rgba(0,0,0,.1);background:#fff;text-align:center;transition:all .2s}
input[type=radio]:checked + .role-card{border-color:var(--em);background:rgba(11,122,94,.04);box-shadow:0 0 0 3px rgba(11,122,94,.1)}
.role-label:hover .role-card{border-color:rgba(11,122,94,.4);transform:translateY(-2px);box-shadow:0 8px 24px rgba(0,0,0,.08)}
input[type=radio]{position:absolute;opacity:0;width:0;height:0}
.rc-icon{font-size:42px;display:block;margin-bottom:14px}
.rc-title{font-family:var(--serif);font-size:20px;font-weight:600;color:var(--ink);margin-bottom:6px}
.rc-desc{font-size:13px;color:var(--slate);line-height:1.6}
/* Champs */
.fields-grid{display:grid;grid-template-columns:1fr 1fr;gap:16px;margin-bottom:8px}
.f-full{grid-column:1/-1}
.field{display:flex;flex-direction:column;gap:7px}
.field label{font-size:11px;font-weight:600;color:var(--ink);text-transform:uppercase;letter-spacing:.5px}
.inp-wrap{position:relative}
.inp-ico{position:absolute;left:13px;top:50%;transform:translateY(-50%);font-size:15px;pointer-events:none;opacity:.4}
input[type=text],input[type=email],input[type=password],input[type=date],input[type=number],select{width:100%;padding:12px 13px 12px 40px;background:#fff;border:1.5px solid rgba(0,0,0,.1);border-radius:10px;color:var(--ink);font-family:var(--sans);font-size:14px;font-weight:300;transition:all .2s;outline:none}
select{cursor:pointer}
input:focus,select:focus{border-color:var(--em);box-shadow:0 0 0 3px rgba(11,122,94,.1)}
input::placeholder{color:rgba(107,128,153,.5)}
/* Mot de passe */
.pwd-bars{display:flex;gap:4px;margin-top:6px}
.pwd-bar{flex:1;height:4px;border-radius:2px;background:rgba(0,0,0,.08);transition:background .3s}
.pwd-hint{font-size:11px;color:var(--slate);margin-top:4px}
/* Checkbox */
.check-row{display:flex;align-items:flex-start;gap:10px;font-size:13px;color:var(--slate);margin-top:14px;line-height:1.55;cursor:pointer}
.check-row input[type=checkbox]{width:17px;height:17px;margin-top:2px;flex-shrink:0;accent-color:var(--em);cursor:pointer}
.check-row a{color:var(--em);text-decoration:none}
/* Boutons */
.form-actions{display:flex;gap:12px;margin-top:32px}
.btn-back{padding:13px 24px;border-radius:10px;background:transparent;border:1.5px solid rgba(0,0,0,.12);color:var(--slate);font-family:var(--sans);font-size:14px;cursor:pointer;text-decoration:none;display:flex;align-items:center;justify-content:center}
.btn-next{flex:1;padding:13px;border-radius:10px;background:linear-gradient(135deg,var(--em),var(--em-xl));border:none;color:#fff;font-family:var(--sans);font-size:14px;font-weight:500;cursor:pointer;transition:all .25s}
.btn-next:hover{box-shadow:0 8px 24px rgba(11,122,94,.3);transform:translateY(-1px)}
/* Succès */
.success-wrap{text-align:center;padding:48px 0}
.success-icon{font-size:72px;display:block;margin-bottom:24px}
.success-h{font-family:var(--serif);font-size:40px;font-weight:600;color:var(--ink);margin-bottom:12px}
.success-sub{font-size:15px;color:var(--slate);max-width:440px;margin:0 auto 32px;line-height:1.75}
.success-box{background:rgba(11,122,94,.06);border:1px solid rgba(11,122,94,.2);border-radius:14px;padding:20px;max-width:440px;margin:0 auto 32px;text-align:left}
.sbox-row{display:flex;justify-content:space-between;font-size:13px;padding:5px 0;border-bottom:1px solid rgba(0,0,0,.06)}
.sbox-row:last-child{border-bottom:none}
.sbox-lbl{color:var(--slate)}
.sbox-val{font-weight:500;color:var(--ink)}
.btn-goto{display:inline-flex;align-items:center;gap:8px;padding:14px 36px;border-radius:10px;background:linear-gradient(135deg,var(--em),var(--em-xl));color:#fff;text-decoration:none;font-family:var(--sans);font-size:15px;font-weight:500;transition:all .25s}
.btn-goto:hover{box-shadow:0 8px 24px rgba(11,122,94,.3);transform:translateY(-1px)}
@media(max-width:640px){.nav{padding:16px 20px}.progress-bar{padding:0 20px}.main{padding:28px 20px 60px}.role-grid,.fields-grid{grid-template-columns:1fr}.f-full{grid-column:1}}
</style>
<script>
  window.si = window.si || function () { (window.siq = window.siq || []).push(arguments); };
</script>
<script defer src="/_vercel/speed-insights/script.js"></script>
</head>
<body>

<!-- NAV -->
<nav class="nav">
  <a href="../index.html" class="nav-logo">
    <div class="nav-logo-mark">M</div>
    <span class="nav-logo-text">Medical<span>_RDV</span></span>
  </a>
  <p style="font-size:13px;color:var(--slate)">
    Déjà inscrit ? <a href="login.php" style="color:var(--em);text-decoration:none;font-weight:500">Se connecter</a>
  </p>
</nav>

<!-- BARRE DE PROGRESSION -->
<div class="progress-bar">
  <div class="progress-inner">

    <?php
    // Générer dynamiquement la barre de progression
    $labels = ['Mon profil','Informations','Sécurité','Terminé'];
    for ($i = 1; $i <= 4; $i++):
      $cls_circle = $i < $step ? 'done' : ($i === $step ? 'active' : '');
      $cls_label  = $i === $step ? 'active' : '';
      $num        = $i < $step ? '✓' : $i;
    ?>
      <div class="prog-step">
        <div class="prog-circle <?= $cls_circle ?>"><?= $num ?></div>
        <div class="prog-label <?= $cls_label ?>"><?= $labels[$i-1] ?></div>
      </div>
      <?php if ($i < 4): ?>
        <div class="prog-line <?= $i < $step ? 'done' : '' ?>"></div>
      <?php endif; ?>
    <?php endfor; ?>

  </div>
</div>

<div class="main">

  <!-- Affichage des erreurs -->
  <?php if (!empty($erreurs)): ?>
    <div class="msg-err">
      <?php if (count($erreurs) === 1): ?>
        ⚠ <?= $erreurs[0] ?>
      <?php else: ?>
        ⚠ Veuillez corriger les erreurs suivantes :
        <ul>
          <?php foreach ($erreurs as $e): ?>
            <li><?= $e ?></li>
          <?php endforeach; ?>
        </ul>
      <?php endif; ?>
    </div>
  <?php endif; ?>

  <!-- ══════════════════════════════════════════ -->
  <!-- ÉTAPE 1 : Choix du rôle                  -->
  <!-- ══════════════════════════════════════════ -->
  <?php if ($step === 1): ?>
  <h2 class="step-title">Bienvenue sur Medical_RDV Sénégal</h2>
  <p class="step-sub">Choisissez votre type de compte pour personnaliser votre expérience.</p>

  <form method="POST" action="register.php">
    <input type="hidden" name="step" value="1">

    <div class="role-grid">
      <label class="role-label" style="position:relative">
        <input type="radio" name="role" value="patient"
               <?= ($data['role'] === 'patient') ? 'checked' : '' ?>>
        <div class="role-card">
          <span class="rc-icon">👤</span>
          <div class="rc-title">Je suis patient</div>
          <div class="rc-desc">Je veux prendre rendez-vous avec des médecins spécialistes</div>
        </div>
      </label>
      <label class="role-label" style="position:relative">
        <input type="radio" name="role" value="medecin"
               <?= ($data['role'] === 'medecin') ? 'checked' : '' ?>>
        <div class="role-card">
          <span class="rc-icon">👨‍⚕️</span>
          <div class="rc-title">Je suis médecin</div>
          <div class="rc-desc">Je veux gérer mon planning et mes consultations en ligne</div>
        </div>
      </label>
    </div>

    <div class="form-actions" style="margin-top:0">
      <button type="submit" class="btn-next">Continuer →</button>
    </div>
  </form>

  <!-- ══════════════════════════════════════════ -->
  <!-- ÉTAPE 2 : Informations personnelles       -->
  <!-- ══════════════════════════════════════════ -->
  <?php elseif ($step === 2): ?>
  <h2 class="step-title">Vos informations</h2>
  <p class="step-sub">
    Remplissez vos informations personnelles.
    <?= $data['role'] === 'medecin' ? 'En tant que médecin, renseignez aussi votre spécialité.' : '' ?>
  </p>

  <form method="POST" action="register.php">
    <input type="hidden" name="step"  value="2">
    <input type="hidden" name="role"  value="<?= htmlspecialchars($data['role']) ?>">

    <div class="fields-grid">
      <div class="field">
        <label for="prenom">Prénom *</label>
        <div class="inp-wrap">
          <span class="inp-ico">👤</span>
          <input type="text" name="prenom" id="prenom"
                 placeholder="Aminata"
                 value="<?= htmlspecialchars($data['prenom']) ?>"
                 autocomplete="given-name" required>
        </div>
      </div>
      <div class="field">
        <label for="nom">Nom *</label>
        <div class="inp-wrap">
          <span class="inp-ico">👤</span>
          <input type="text" name="nom" id="nom"
                 placeholder="Diallo"
                 value="<?= htmlspecialchars($data['nom']) ?>"
                 autocomplete="family-name" required>
        </div>
      </div>
      <div class="field f-full">
        <label for="email">Adresse email *</label>
        <div class="inp-wrap">
          <span class="inp-ico">✉️</span>
          <input type="email" name="email" id="email"
                 placeholder="prenom.nom@email.sn"
                 value="<?= htmlspecialchars($data['email']) ?>"
                 autocomplete="email" required>
        </div>
      </div>
      <div class="field">
        <label for="telephone">Téléphone</label>
        <div class="inp-wrap">
          <span class="inp-ico">📱</span>
          <input type="text" name="telephone" id="telephone"
                 placeholder="+221 77 000 00 00"
                 value="<?= htmlspecialchars($data['telephone']) ?>"
                 autocomplete="tel">
        </div>
      </div>
      <div class="field">
        <label for="date_naissance">Date de naissance</label>
        <div class="inp-wrap">
          <span class="inp-ico">📅</span>
          <input type="date" name="date_naissance" id="date_naissance"
                 value="<?= htmlspecialchars($data['date_naissance']) ?>"
                 style="padding-left:40px">
        </div>
      </div>
      <div class="field">
        <label for="sexe">Sexe</label>
        <div class="inp-wrap">
          <span class="inp-ico">👥</span>
          <select name="sexe" id="sexe" style="padding-left:40px">
            <option value="">— Sélectionner —</option>
            <option value="M" <?= $data['sexe']==='M'?'selected':'' ?>>Masculin</option>
            <option value="F" <?= $data['sexe']==='F'?'selected':'' ?>>Féminin</option>
          </select>
        </div>
      </div>
      <div class="field">
        <label for="ville">Ville</label>
        <div class="inp-wrap">
          <span class="inp-ico">📍</span>
          <select name="ville" id="ville" style="padding-left:40px">
            <option value="">— Sélectionner —</option>
            <?php
            $villes = ['Dakar','Thiès','Saint-Louis','Ziguinchor','Kaolack',
                       'Mbour','Diourbel','Touba','Tambacounda','Kolda','Matam','Kédougou','Autre'];
            foreach ($villes as $v): ?>
              <option value="<?= $v ?>" <?= $data['ville']===$v?'selected':'' ?>><?= $v ?></option>
            <?php endforeach; ?>
          </select>
        </div>
      </div>

      <?php if ($data['role'] === 'medecin'): ?>
      <!-- Champs supplémentaires médecin -->
      <div class="field f-full">
        <label for="specialite_id">Spécialité médicale *</label>
        <div class="inp-wrap">
          <span class="inp-ico">🩺</span>
          <select name="specialite_id" id="specialite_id" style="padding-left:40px" required>
            <option value="">— Sélectionner votre spécialité —</option>
            <?php foreach ($specialites as $sp): ?>
              <option value="<?= $sp['id'] ?>"
                      <?= $data['specialite_id']==$sp['id']?'selected':'' ?>>
                <?= htmlspecialchars($sp['icone'].' '.$sp['nom']) ?>
              </option>
            <?php endforeach; ?>
          </select>
        </div>
      </div>
      <div class="field">
        <label for="tarif">Tarif consultation (FCFA)</label>
        <div class="inp-wrap">
          <span class="inp-ico">💰</span>
          <input type="number" name="tarif" id="tarif"
                 placeholder="15000" min="1000" step="500"
                 value="<?= htmlspecialchars($data['tarif']) ?>"
                 style="padding-left:40px">
        </div>
      </div>
      <div class="field f-full">
        <label for="adresse">Adresse du cabinet</label>
        <div class="inp-wrap">
          <span class="inp-ico">🏥</span>
          <input type="text" name="adresse" id="adresse"
                 placeholder="Rue, Quartier, Ville"
                 value="<?= htmlspecialchars($data['adresse']) ?>">
        </div>
      </div>
      <?php endif; ?>
    </div>

    <div class="form-actions">
      <a href="register.php" class="btn-back">← Retour</a>
      <button type="submit" class="btn-next">Continuer →</button>
    </div>
  </form>

  <!-- ══════════════════════════════════════════ -->
  <!-- ÉTAPE 3 : Sécurité (mot de passe)         -->
  <!-- ══════════════════════════════════════════ -->
  <?php elseif ($step === 3): ?>
  <h2 class="step-title">Sécurisez votre compte</h2>
  <p class="step-sub">Choisissez un mot de passe fort pour protéger vos données médicales.</p>

  <form method="POST" action="register.php">
    <!-- Conserver toutes les données des étapes précédentes -->
    <input type="hidden" name="step"           value="3">
    <input type="hidden" name="role"           value="<?= htmlspecialchars($data['role']) ?>">
    <input type="hidden" name="prenom"         value="<?= htmlspecialchars($data['prenom']) ?>">
    <input type="hidden" name="nom"            value="<?= htmlspecialchars($data['nom']) ?>">
    <input type="hidden" name="email"          value="<?= htmlspecialchars($data['email']) ?>">
    <input type="hidden" name="telephone"      value="<?= htmlspecialchars($data['telephone']) ?>">
    <input type="hidden" name="date_naissance" value="<?= htmlspecialchars($data['date_naissance']) ?>">
    <input type="hidden" name="sexe"           value="<?= htmlspecialchars($data['sexe']) ?>">
    <input type="hidden" name="ville"          value="<?= htmlspecialchars($data['ville']) ?>">
    <input type="hidden" name="specialite_id"  value="<?= htmlspecialchars($data['specialite_id']) ?>">
    <input type="hidden" name="tarif"          value="<?= htmlspecialchars($data['tarif']) ?>">
    <input type="hidden" name="adresse"        value="<?= htmlspecialchars($data['adresse']) ?>">

    <div class="fields-grid">
      <div class="field f-full">
        <label for="password">Mot de passe *</label>
        <div class="inp-wrap">
          <span class="inp-ico">🔒</span>
          <input type="password" name="password" id="password"
                 placeholder="Minimum 8 car., 1 majuscule, 1 chiffre"
                 oninput="checkStrength(this.value)" required>
        </div>
        <div class="pwd-bars">
          <div class="pwd-bar" id="pb1"></div>
          <div class="pwd-bar" id="pb2"></div>
          <div class="pwd-bar" id="pb3"></div>
          <div class="pwd-bar" id="pb4"></div>
        </div>
        <div class="pwd-hint" id="pwdHint">Entrez votre mot de passe</div>
      </div>
      <div class="field f-full">
        <label for="password2">Confirmer le mot de passe *</label>
        <div class="inp-wrap">
          <span class="inp-ico">🔒</span>
          <input type="password" name="password2" id="password2"
                 placeholder="Répétez votre mot de passe" required>
        </div>
      </div>
    </div>

    <label class="check-row">
      <input type="checkbox" name="terms" value="1" required>
      <span>J'accepte les <a href="#">Conditions d'utilisation</a> et la
            <a href="#">Politique de confidentialité</a> de Medical_RDV</span>
    </label>
    <label class="check-row">
      <input type="checkbox" name="rgpd" value="1">
      <span>J'autorise le traitement de mes données personnelles conformément
            à la réglementation sénégalaise sur la protection des données</span>
    </label>

    <div class="form-actions">
      <!-- Bouton retour → revient à l'étape 2 en repassant les données -->
      <button type="button" class="btn-back" onclick="history.back()">← Retour</button>
      <button type="submit" class="btn-next">Créer mon compte ✓</button>
    </div>
  </form>

  <script>
  function checkStrength(v) {
    const bars  = [1,2,3,4].map(i => document.getElementById('pb'+i));
    const hint  = document.getElementById('pwdHint');
    let score   = 0;
    if (v.length >= 8)           score++;
    if (/[A-Z]/.test(v))         score++;
    if (/[0-9]/.test(v))         score++;
    if (/[^A-Za-z0-9]/.test(v)) score++;
    const cols  = ['#e0e0e0','#D94F4F','#E08C3A','#E8C96A','#0B7A5E'];
    const lbls  = ['Entrez votre mot de passe','Trop faible','Faible','Moyen','Fort 🔒'];
    bars.forEach((b,i) => b.style.background = i < score ? cols[score] : 'rgba(0,0,0,.08)');
    hint.textContent = v.length === 0 ? lbls[0] : (lbls[score] || lbls[1]);
  }
  </script>

  <!-- ══════════════════════════════════════════ -->
  <!-- ÉTAPE 4 : Succès                          -->
  <!-- ══════════════════════════════════════════ -->
  <?php elseif ($step === 4 && $success): ?>
  <div class="success-wrap">
    <span class="success-icon"><?= $data['role']==='medecin' ? '⏳' : '🎉' ?></span>
    <h2 class="success-h"><?= $data['role']==='medecin' ? 'Compte soumis !' : 'Compte créé !' ?></h2>
    <p class="success-sub"><?= htmlspecialchars($msg_ok) ?></p>
    <div class="success-box">
      <div class="sbox-row">
        <span class="sbox-lbl">Rôle</span>
        <span class="sbox-val"><?= $data['role']==='medecin' ? 'Médecin' : 'Patient' ?></span>
      </div>
      <div class="sbox-row">
        <span class="sbox-lbl">Nom complet</span>
        <span class="sbox-val"><?= htmlspecialchars($data['prenom'].' '.$data['nom']) ?></span>
      </div>
      <div class="sbox-row">
        <span class="sbox-lbl">Email</span>
        <span class="sbox-val"><?= htmlspecialchars($data['email']) ?></span>
      </div>
      <div class="sbox-row">
        <span class="sbox-lbl">Ville</span>
        <span class="sbox-val"><?= htmlspecialchars($data['ville'] ?: '—') ?></span>
      </div>
    </div>
    <a href="login.php" class="btn-goto">Accéder à la connexion →</a>
  </div>
  <?php endif; ?>

</div>
</body>
</html>