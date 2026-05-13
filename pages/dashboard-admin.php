<?php
// ============================================================
//  dashboard-admin.php — Medical_RDV Sénégal
// ============================================================
session_start();
if (!isset($_SESSION['user_id'])) { header('Location: login.php'); exit; }
if ($_SESSION['role'] !== 'admin') { header('Location: login.php'); exit; }

function getDB(): PDO {
    try {
        return new PDO("mysql:host=localhost;dbname=medical_rdv;charset=utf8mb4",'root','',
            [PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC]);
    } catch (PDOException $e) {
        die("<p style='color:red;padding:20px;font-family:sans-serif'>Erreur BDD : ".htmlspecialchars($e->getMessage())."</p>");
    }
}
$pdo    = getDB();
$prenom = htmlspecialchars($_SESSION['prenom'] ?? 'Admin');

// ── Actions POST ──────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    $uid    = (int)($_POST['user_id'] ?? 0);
    if ($action === 'activer' && $uid) {
        $pdo->prepare("UPDATE utilisateurs SET statut='actif' WHERE id=?")->execute([$uid]);
        $pdo->prepare("INSERT INTO notifications(utilisateur_id,type,titre,message) VALUES(?,'message','Compte activé','Votre compte Medical_RDV a été activé par l\'administrateur.')")->execute([$uid]);
        header('Location: dashboard-admin.php?msg=active'); exit;
    }
    if ($action === 'suspendre' && $uid) {
        $pdo->prepare("UPDATE utilisateurs SET statut='suspendu' WHERE id=?")->execute([$uid]);
        header('Location: dashboard-admin.php?msg=suspendu'); exit;
    }
    if ($action === 'annuler_rdv') {
        $rdvId = (int)($_POST['rdv_id']??0);
        if ($rdvId) {
            $pdo->prepare("UPDATE rendez_vous SET statut='annule',annule_par='admin' WHERE id=?")->execute([$rdvId]);
            header('Location: dashboard-admin.php?msg=rdv_annule'); exit;
        }
    }
}

// ── Big stats ─────────────────────────────────────────────────
$globalStats = $pdo->query("SELECT
    (SELECT COUNT(*) FROM utilisateurs) AS total_users,
    (SELECT COUNT(*) FROM utilisateurs WHERE role='patient') AS patients,
    (SELECT COUNT(*) FROM utilisateurs WHERE role='medecin' AND statut='actif') AS medecins,
    (SELECT COUNT(*) FROM utilisateurs WHERE statut='en_attente') AS en_attente,
    (SELECT COUNT(*) FROM rendez_vous WHERE MONTH(date_rdv)=MONTH(NOW()) AND YEAR(date_rdv)=YEAR(NOW())) AS rdv_mois,
    (SELECT COUNT(*) FROM rendez_vous WHERE date_rdv=CURDATE()) AS rdv_aujourd_hui
")->fetch();

// ── Liste utilisateurs ─────────────────────────────────────────
$filtre  = $_GET['filtre']  ?? '';
$search  = $_GET['search']  ?? '';
$sql = "SELECT u.id, u.prenom, u.nom, u.email, u.telephone, u.role, u.statut,
               u.ville, u.date_creation, u.derniere_connexion, s.nom AS specialite
        FROM utilisateurs u
        LEFT JOIN medecins m ON m.utilisateur_id = u.id
        LEFT JOIN specialites s ON s.id = m.specialite_id
        WHERE 1=1";
$params = [];
if ($filtre) { $sql .= " AND u.role = ?"; $params[] = $filtre; }
if ($search) { $sql .= " AND (u.prenom LIKE ? OR u.nom LIKE ? OR u.email LIKE ?)"; $like="%$search%"; $params=array_merge($params,[$like,$like,$like]); }
$sql .= " ORDER BY u.date_creation DESC LIMIT 50";
$stmtU = $pdo->prepare($sql); $stmtU->execute($params);
$utilisateurs = $stmtU->fetchAll();

// ── RDV récents ────────────────────────────────────────────────
$stmtRDV = $pdo->query("
    SELECT r.id, r.date_rdv, r.heure_rdv, r.type_rdv, r.statut,
           up.prenom AS pat_prenom, up.nom AS pat_nom,
           um.prenom AS med_prenom, um.nom AS med_nom
    FROM rendez_vous r
    JOIN utilisateurs up ON up.id = r.patient_id
    JOIN medecins m      ON m.id  = r.medecin_id
    JOIN utilisateurs um ON um.id = m.utilisateur_id
    ORDER BY r.date_creation DESC LIMIT 10");
$rdvRecents = $stmtRDV->fetchAll();

// ── Activité récente (notifications admin) ────────────────────
$adminId = $_SESSION['user_id'];
$stmtAct = $pdo->prepare("SELECT titre,message,date_creation FROM notifications WHERE utilisateur_id=? ORDER BY date_creation DESC LIMIT 8");
$stmtAct->execute([$adminId]);
$activite = $stmtAct->fetchAll();

// ── Stats par spécialité ───────────────────────────────────────
$stmtSpec = $pdo->query("
    SELECT s.nom, s.icone, COUNT(r.id) AS nb_rdv
    FROM specialites s
    LEFT JOIN medecins m  ON m.specialite_id = s.id
    LEFT JOIN rendez_vous r ON r.medecin_id = m.id
    GROUP BY s.id ORDER BY nb_rdv DESC LIMIT 5");
$statsSpec = $stmtSpec->fetchAll();
$maxRdv = $statsSpec ? max(array_column($statsSpec,'nb_rdv')) : 1;

function statusClass(string $s): string {
    return match($s) {
        'actif'      => 'sp-actif',
        'en_attente' => 'sp-attente',
        'suspendu'   => 'sp-suspendu',
        default      => ''
    };
}
function roleClass(string $r): string {
    return match($r) { 'patient'=>'rp-patient','medecin'=>'rp-medecin','admin'=>'rp-admin',default=>'' };
}
function rdvStatusClass(string $s): string {
    return match($s) {
        'confirme'=>'rs-ok','en_attente'=>'rs-att','annule'=>'rs-ann','termine'=>'rs-done',default=>''
    };
}
$mois = ['','Jan','Fév','Mar','Avr','Mai','Juin','Juil','Août','Sep','Oct','Nov','Déc'];
function fDate(string $d, array $m): string {
    $dt=new DateTime($d); return $dt->format('d').' '.$m[(int)$dt->format('n')].' '.$dt->format('Y');
}
?>
<!DOCTYPE html>
<html lang="fr">
<head>
<meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1.0">
<title>Administration — Medical_RDV</title>
<link href="https://fonts.googleapis.com/css2?family=Cormorant+Garamond:ital,wght@0,300;0,400;0,600;0,700;1,300;1,400&family=Outfit:wght@300;400;500;600;700&family=JetBrains+Mono:wght@400;500&display=swap" rel="stylesheet">
<style>
*,*::before,*::after{box-sizing:border-box;margin:0;padding:0}
:root{--ink:#0A0F14;--em:#0B7A5E;--em-l:#0F9B76;--em-xl:#12C490;--cream:#F7F4EF;--slate:#6B8099;--err:#D94F4F;--ok:#2E9E6B;--warn:#E08C3A;--sky:#2980B9;--gold:#C9A84C;--sans:'Outfit',sans-serif;--serif:'Cormorant Garamond',serif;--mono:'JetBrains Mono',monospace;--sw:260px}
body{font-family:var(--sans);font-weight:300;background:var(--cream);color:var(--ink);-webkit-font-smoothing:antialiased;display:flex;min-height:100vh}
.sidebar{width:var(--sw);flex-shrink:0;background:#fff;border-right:1px solid rgba(0,0,0,.07);display:flex;flex-direction:column;position:fixed;top:0;left:0;bottom:0;z-index:50;overflow-y:auto}
.sb-logo{padding:22px 20px;border-bottom:1px solid rgba(0,0,0,.07);display:flex;align-items:center;gap:10px;text-decoration:none}
.sb-logo-mark{width:36px;height:36px;border-radius:9px;background:linear-gradient(135deg,var(--em),var(--em-xl));display:flex;align-items:center;justify-content:center;font-family:var(--serif);font-size:18px;font-weight:600;color:#fff}
.sb-logo-text{font-family:var(--mono);font-size:13px;font-weight:500;color:var(--ink)}
.sb-logo-text span{color:var(--em)}
.admin-badge{margin:14px 16px;background:rgba(201,168,76,.08);border:1px solid rgba(201,168,76,.2);border-radius:10px;padding:11px 14px;display:flex;align-items:center;gap:10px}
.ab-title{font-size:12px;font-weight:600;color:var(--gold)}
.ab-sub{font-size:10px;color:var(--slate);margin-top:2px}
.sb-nav{flex:1;padding:8px 12px}
.sb-section{margin-bottom:18px}
.sb-st{font-size:10px;font-weight:600;color:var(--slate);text-transform:uppercase;letter-spacing:1px;padding:0 8px;margin-bottom:5px}
.sb-item{display:flex;align-items:center;gap:10px;padding:9px 12px;border-radius:9px;color:var(--slate);text-decoration:none;font-size:13px;transition:all .2s;margin-bottom:2px}
.sb-item:hover{background:rgba(0,0,0,.04);color:var(--ink)}
.sb-item.active{background:rgba(11,122,94,.08);color:var(--em);font-weight:500}
.sb-icon{font-size:14px;width:20px;text-align:center}
.sb-badge{margin-left:auto;font-size:10px;font-weight:700;padding:2px 7px;border-radius:100px}
.sb-r{background:var(--err);color:#fff}.sb-o{background:var(--warn);color:#fff}
.sb-footer{padding:12px;border-top:1px solid rgba(0,0,0,.07)}
.main{margin-left:var(--sw);flex:1;display:flex;flex-direction:column}
.topbar{padding:14px 32px;border-bottom:1px solid rgba(0,0,0,.07);display:flex;align-items:center;justify-content:space-between;background:#fff;position:sticky;top:0;z-index:40}
.tb-title{font-size:15px;font-weight:600;color:var(--ink)}
.tb-sub{font-size:11px;color:var(--slate);margin-top:1px}
.sys-ok{display:flex;align-items:center;gap:6px;font-size:12px;color:var(--ok);padding:6px 12px;border-radius:8px;background:rgba(46,158,107,.07);border:1px solid rgba(46,158,107,.2)}
.sys-dot{width:6px;height:6px;border-radius:50%;background:var(--ok);animation:blink 2s infinite}
@keyframes blink{0%,100%{opacity:1}50%{opacity:.3}}
.content{padding:24px 32px;flex:1}
.flash{padding:11px 16px;border-radius:9px;margin-bottom:18px;font-size:13px}
.flash-ok{background:rgba(11,122,94,.08);border:1px solid rgba(11,122,94,.25);color:var(--ok)}
.flash-warn{background:rgba(224,140,58,.08);border:1px solid rgba(224,140,58,.25);color:var(--warn)}
.big-stats{display:grid;grid-template-columns:repeat(4,1fr);gap:14px;margin-bottom:24px}
.bstat{background:#fff;border-radius:14px;border:1px solid rgba(0,0,0,.07);padding:20px;position:relative;overflow:hidden;transition:box-shadow .2s}
.bstat:hover{box-shadow:0 6px 20px rgba(0,0,0,.07)}
.bstat::after{content:'';position:absolute;bottom:-14px;right:-14px;width:50px;height:50px;border-radius:50%;filter:blur(20px)}
.bs1::after{background:rgba(11,122,94,.3)}.bs2::after{background:rgba(41,128,185,.3)}.bs3::after{background:rgba(201,168,76,.3)}.bs4::after{background:rgba(224,140,58,.3)}
.bstat-icon{font-size:20px;margin-bottom:10px}
.bstat-val{font-family:var(--serif);font-size:28px;font-weight:700;color:var(--ink)}
.bstat-lbl{font-size:11px;color:var(--slate);margin-top:3px}
.main-grid{display:grid;grid-template-columns:1fr 300px;gap:20px}
.card{background:#fff;border-radius:16px;border:1px solid rgba(0,0,0,.07);overflow:hidden;margin-bottom:18px}
.card-head{padding:14px 20px;border-bottom:1px solid rgba(0,0,0,.06);display:flex;align-items:center;justify-content:space-between;flex-wrap:wrap;gap:10px}
.card-title{font-size:14px;font-weight:600;color:var(--ink)}
.card-actions{display:flex;gap:6px;align-items:center;flex-wrap:wrap}
.search-inp{padding:7px 10px 7px 28px;background:var(--cream);border:1px solid rgba(0,0,0,.08);border-radius:7px;color:var(--ink);font-family:var(--sans);font-size:12px;outline:none;width:180px;position:relative}
.filter-sel{padding:7px 10px;background:var(--cream);border:1px solid rgba(0,0,0,.08);border-radius:7px;color:var(--ink);font-family:var(--sans);font-size:12px;outline:none;cursor:pointer}
.btn-sm{padding:6px 12px;border-radius:7px;border:1px solid rgba(0,0,0,.09);background:#fff;color:var(--slate);font-family:var(--sans);font-size:12px;cursor:pointer;transition:all .2s;text-decoration:none}
.btn-sm:hover{border-color:var(--em);color:var(--em)}
.table-wrap{overflow-x:auto}
table{width:100%;border-collapse:collapse}
thead tr{border-bottom:1px solid rgba(0,0,0,.07)}
th{padding:9px 16px;text-align:left;font-size:10px;font-weight:600;color:var(--slate);text-transform:uppercase;letter-spacing:.6px}
td{padding:10px 16px;font-size:12px;border-bottom:1px solid rgba(0,0,0,.04);vertical-align:middle}
tr:last-child td{border-bottom:none}
tr:hover td{background:rgba(0,0,0,.01)}
.user-cell{display:flex;align-items:center;gap:9px}
.u-ava{width:30px;height:30px;border-radius:50%;display:flex;align-items:center;justify-content:center;font-size:11px;font-weight:700;flex-shrink:0;color:#fff}
.u-name{font-size:12px;font-weight:500;color:var(--ink);line-height:1.3}
.u-email{font-size:10px;color:var(--slate)}
.role-pill{padding:2px 8px;border-radius:100px;font-size:10px;font-weight:600}
.rp-patient{background:rgba(11,122,94,.1);color:var(--em)}
.rp-medecin{background:rgba(41,128,185,.1);color:var(--sky)}
.rp-admin{background:rgba(201,168,76,.1);color:var(--gold)}
.status-pill{padding:2px 8px;border-radius:100px;font-size:10px;font-weight:500}
.sp-actif{background:rgba(46,158,107,.1);color:var(--ok)}
.sp-attente{background:rgba(224,140,58,.1);color:var(--warn)}
.sp-suspendu{background:rgba(217,79,79,.1);color:var(--err)}
.a-btn{padding:4px 9px;border-radius:5px;border:1px solid rgba(0,0,0,.09);background:#fff;color:var(--slate);font-size:10px;font-family:var(--sans);cursor:pointer;transition:all .2s;white-space:nowrap}
.a-btn:hover{border-color:var(--em);color:var(--em)}
.a-btn.act{border-color:rgba(11,122,94,.3);color:var(--ok);background:rgba(11,122,94,.06)}
.a-btn.sus{border-color:rgba(217,79,79,.2);color:var(--err);background:rgba(217,79,79,.05)}
.rs-ok{background:rgba(46,158,107,.1);color:var(--ok);padding:2px 8px;border-radius:100px;font-size:10px;font-weight:500}
.rs-att{background:rgba(224,140,58,.1);color:var(--warn);padding:2px 8px;border-radius:100px;font-size:10px}
.rs-ann{background:rgba(217,79,79,.1);color:var(--err);padding:2px 8px;border-radius:100px;font-size:10px}
.rs-done{background:rgba(107,128,153,.1);color:var(--slate);padding:2px 8px;border-radius:100px;font-size:10px}
.rcard{background:#fff;border-radius:16px;border:1px solid rgba(0,0,0,.07);overflow:hidden;margin-bottom:16px}
.rcard-head{padding:14px 18px;border-bottom:1px solid rgba(0,0,0,.06);font-size:13px;font-weight:600;color:var(--ink)}
.rcard-body{padding:10px 14px}
.act-item{display:flex;gap:10px;align-items:flex-start;padding:8px 0;border-bottom:1px solid rgba(0,0,0,.04)}
.act-item:last-child{border-bottom:none}
.act-dot{width:7px;height:7px;border-radius:50%;flex-shrink:0;margin-top:5px;background:var(--em)}
.act-text{font-size:12px;color:var(--slate);line-height:1.5}
.act-text strong{color:var(--ink)}
.act-time{font-size:10px;color:rgba(107,128,153,.5);margin-top:1px}
.perf-list{display:flex;flex-direction:column;gap:10px;padding:14px}
.perf-header{display:flex;justify-content:space-between;font-size:12px;margin-bottom:4px}
.perf-lbl{color:var(--slate)}
.perf-val{font-weight:600;color:var(--ink)}
.perf-track{height:5px;background:rgba(0,0,0,.07);border-radius:3px;overflow:hidden}
.perf-fill{height:100%;border-radius:3px}
.empty-msg{text-align:center;padding:20px;font-size:13px;color:var(--slate)}
.avt-colors{background:linear-gradient(135deg,#1B4A7A,#2A6AB0)}
@media(max-width:1100px){.main-grid{grid-template-columns:1fr}.big-stats{grid-template-columns:repeat(2,1fr)}}
@media(max-width:768px){.sidebar{transform:translateX(-100%)}.main{margin-left:0}.content{padding:16px}}
</style>
<script>
  window.si = window.si || function () { (window.siq = window.siq || []).push(arguments); };
</script>
<script defer src="/_vercel/speed-insights/script.js"></script>
</head>
<body>

<aside class="sidebar">
  <a href="../index.html" class="sb-logo">
    <div class="sb-logo-mark">M</div>
    <span class="sb-logo-text">Medical<span>_RDV</span></span>
  </a>
  <div class="admin-badge">
    <span style="font-size:20px">🔧</span>
    <div><div class="ab-title">Administration</div><div class="ab-sub">Accès complet · Niveau 3</div></div>
  </div>
  <nav class="sb-nav">
    <div class="sb-section">
      <div class="sb-st">Supervision</div>
      <div class="sb-item active"><span class="sb-icon">📊</span> Tableau de bord</div>
      <div class="sb-item"><span class="sb-icon">🚨</span> Alertes
        <?php if (($globalStats['en_attente']??0)>0): ?><span class="sb-badge sb-o"><?= $globalStats['en_attente'] ?></span><?php endif; ?>
      </div>
    </div>
    <div class="sb-section">
      <div class="sb-st">Utilisateurs</div>
      <a href="dashboard-admin.php" class="sb-item"><span class="sb-icon">👥</span> Tous les utilisateurs</a>
      <a href="dashboard-admin.php?filtre=patient" class="sb-item"><span class="sb-icon">👤</span> Patients</a>
      <a href="dashboard-admin.php?filtre=medecin" class="sb-item"><span class="sb-icon">👨‍⚕️</span> Médecins</a>
      <a href="dashboard-admin.php?filtre=en_attente" class="sb-item"><span class="sb-icon">⏳</span> À valider
        <?php if (($globalStats['en_attente']??0)>0): ?><span class="sb-badge sb-o"><?= $globalStats['en_attente'] ?></span><?php endif; ?>
      </a>
    </div>
    <div class="sb-section">
      <div class="sb-st">Gestion</div>
      <div class="sb-item"><span class="sb-icon">📅</span> Tous les RDV</div>
      <div class="sb-item"><span class="sb-icon">📋</span> Rapports</div>
    </div>
  </nav>
  <div class="sb-footer">
    <a href="logout.php" class="sb-item"><span class="sb-icon">🚪</span> Déconnexion</a>
  </div>
</aside>

<div class="main">
  <div class="topbar">
    <div>
      <div class="tb-title">Administration — Medical_RDV</div>
      <div class="tb-sub"><?= date('d F Y') ?> · Dakar, Sénégal</div>
    </div>
    <div class="sys-ok"><div class="sys-dot"></div> Système opérationnel</div>
  </div>

  <div class="content">
    <?php if (isset($_GET['msg'])): ?>
    <div class="flash <?= in_array($_GET['msg'],['active','rdv_annule']) ? 'flash-ok' : 'flash-warn' ?>">
      <?= match($_GET['msg']) {
        'active'     => '✓ Compte activé avec succès.',
        'suspendu'   => '⚠ Compte suspendu.',
        'rdv_annule' => '✓ Rendez-vous annulé.',
        default      => ''
      } ?>
    </div>
    <?php endif; ?>

    <!-- BIG STATS depuis MySQL -->
    <div class="big-stats">
      <div class="bstat bs1"><div class="bstat-icon">👥</div><div class="bstat-val"><?= $globalStats['total_users']??0 ?></div><div class="bstat-lbl">Utilisateurs totaux</div></div>
      <div class="bstat bs2"><div class="bstat-icon">👨‍⚕️</div><div class="bstat-val"><?= $globalStats['medecins']??0 ?></div><div class="bstat-lbl">Médecins actifs</div></div>
      <div class="bstat bs3"><div class="bstat-icon">📅</div><div class="bstat-val"><?= $globalStats['rdv_mois']??0 ?></div><div class="bstat-lbl">RDV ce mois</div></div>
      <div class="bstat bs4"><div class="bstat-icon">⏳</div><div class="bstat-val"><?= $globalStats['en_attente']??0 ?></div><div class="bstat-lbl">Comptes à valider</div></div>
    </div>

    <div class="main-grid">
      <div>
        <!-- TABLE UTILISATEURS depuis MySQL -->
        <div class="card">
          <div class="card-head">
            <span class="card-title">Gestion des utilisateurs</span>
            <div class="card-actions">
              <form method="GET" style="display:flex;gap:6px;flex-wrap:wrap">
                <input class="search-inp" name="search" placeholder="🔍 Rechercher…"
                       value="<?= htmlspecialchars($search) ?>">
                <select class="filter-sel" name="filtre" onchange="this.form.submit()">
                  <option value="" <?= !$filtre?'selected':'' ?>>Tous les rôles</option>
                  <option value="patient"  <?= $filtre==='patient' ?'selected':'' ?>>Patients</option>
                  <option value="medecin"  <?= $filtre==='medecin' ?'selected':'' ?>>Médecins</option>
                  <option value="admin"    <?= $filtre==='admin'   ?'selected':'' ?>>Admins</option>
                </select>
                <button type="submit" class="btn-sm">Filtrer</button>
              </form>
            </div>
          </div>
          <div class="table-wrap">
            <table>
              <thead>
                <tr>
                  <th>Utilisateur</th><th>Rôle</th><th>Statut</th>
                  <th>Inscription</th><th>Dernière connexion</th><th>Actions</th>
                </tr>
              </thead>
              <tbody>
                <?php if (empty($utilisateurs)): ?>
                  <tr><td colspan="6" style="text-align:center;padding:20px;color:var(--slate)">Aucun utilisateur trouvé.</td></tr>
                <?php else: foreach ($utilisateurs as $u):
                  $initials = mb_strtoupper(mb_substr($u['prenom'],0,1).mb_substr($u['nom'],0,1));
                  $bgColor  = ['patient'=>'#1B4A7A','medecin'=>'#0B5C3A','admin'=>'#5C4A1B'][$u['role']] ?? '#555';
                ?>
                <tr>
                  <td>
                    <div class="user-cell">
                      <div class="u-ava" style="background:<?= $bgColor ?>"><?= $initials ?></div>
                      <div>
                        <div class="u-name"><?= htmlspecialchars($u['prenom'].' '.$u['nom']) ?></div>
                        <div class="u-email"><?= htmlspecialchars($u['email']) ?></div>
                      </div>
                    </div>
                  </td>
                  <td><span class="role-pill <?= roleClass($u['role']) ?>"><?= ucfirst($u['role']) ?></span></td>
                  <td><span class="status-pill <?= statusClass($u['statut']) ?>"><?= ucfirst($u['statut']) ?></span></td>
                  <td style="color:var(--slate);font-size:11px"><?= fDate($u['date_creation'],$mois) ?></td>
                  <td style="color:var(--slate);font-size:11px"><?= $u['derniere_connexion'] ? fDate($u['derniere_connexion'],$mois) : '—' ?></td>
                  <td>
                    <div style="display:flex;gap:4px;flex-wrap:wrap">
                      <?php if ($u['statut'] === 'en_attente' || $u['statut'] === 'suspendu'): ?>
                      <form method="POST" style="margin:0">
                        <input type="hidden" name="user_id" value="<?= $u['id'] ?>">
                        <button type="submit" name="action" value="activer" class="a-btn act">✓ Activer</button>
                      </form>
                      <?php endif; ?>
                      <?php if ($u['statut'] === 'actif' && $u['role'] !== 'admin'): ?>
                      <form method="POST" style="margin:0">
                        <input type="hidden" name="user_id" value="<?= $u['id'] ?>">
                        <button type="submit" name="action" value="suspendre" class="a-btn sus"
                                onclick="return confirm('Suspendre ce compte ?')">Suspendre</button>
                      </form>
                      <?php endif; ?>
                    </div>
                  </td>
                </tr>
                <?php endforeach; endif; ?>
              </tbody>
            </table>
          </div>
        </div>

        <!-- TABLE RDV RÉCENTS depuis MySQL -->
        <div class="card">
          <div class="card-head">
            <span class="card-title">Rendez-vous récents</span>
          </div>
          <div class="table-wrap">
            <table>
              <thead>
                <tr><th>Patient</th><th>Médecin</th><th>Date & Heure</th><th>Type</th><th>Statut</th><th>Action</th></tr>
              </thead>
              <tbody>
                <?php if (empty($rdvRecents)): ?>
                  <tr><td colspan="6" style="text-align:center;padding:20px;color:var(--slate)">Aucun rendez-vous.</td></tr>
                <?php else: foreach ($rdvRecents as $rdv): ?>
                <tr>
                  <td><?= htmlspecialchars($rdv['pat_prenom'].' '.$rdv['pat_nom']) ?></td>
                  <td style="color:var(--slate)">Dr. <?= htmlspecialchars($rdv['med_prenom'].' '.$rdv['med_nom']) ?></td>
                  <td style="font-family:var(--mono);font-size:11px;color:var(--slate)">
                    <?= date('d/m/Y', strtotime($rdv['date_rdv'])) ?> · <?= substr($rdv['heure_rdv'],0,5) ?>
                  </td>
                  <td><?= $rdv['type_rdv']==='teleconsultation'?'📹 Téléconsultation':'Présentiel' ?></td>
                  <td><span class="<?= rdvStatusClass($rdv['statut']) ?>"><?= ucfirst($rdv['statut']) ?></span></td>
                  <td>
                    <?php if (!in_array($rdv['statut'],['annule','termine'])): ?>
                    <form method="POST" style="margin:0">
                      <input type="hidden" name="rdv_id" value="<?= $rdv['id'] ?>">
                      <button type="submit" name="action" value="annuler_rdv" class="a-btn sus"
                              onclick="return confirm('Annuler ce RDV ?')">Annuler</button>
                    </form>
                    <?php endif; ?>
                  </td>
                </tr>
                <?php endforeach; endif; ?>
              </tbody>
            </table>
          </div>
        </div>
      </div>

      <!-- COLONNE DROITE -->
      <div>
        <!-- ACTIVITÉ RÉCENTE depuis MySQL -->
        <div class="rcard">
          <div class="rcard-head">⚡ Activité récente</div>
          <div class="rcard-body">
            <?php if (empty($activite)): ?>
              <div class="empty-msg">Aucune activité récente.</div>
            <?php else: foreach ($activite as $act): ?>
            <div class="act-item">
              <div class="act-dot"></div>
              <div>
                <div class="act-text"><strong><?= htmlspecialchars($act['titre']) ?></strong><br><?= htmlspecialchars($act['message']) ?></div>
                <div class="act-time"><?= (new DateTime($act['date_creation']))->format('d/m/Y H:i') ?></div>
              </div>
            </div>
            <?php endforeach; endif; ?>
          </div>
        </div>

        <!-- VOLUME PAR SPÉCIALITÉ depuis MySQL -->
        <div class="rcard">
          <div class="rcard-head">🏥 Volume par spécialité</div>
          <div class="perf-list">
            <?php foreach ($statsSpec as $sp):
              $pct = $maxRdv > 0 ? round($sp['nb_rdv']/$maxRdv*100) : 0;
              $colors = ['var(--em)','var(--sky)','var(--gold)','var(--warn)','var(--slate)'];
              static $ci = 0; $col = $colors[$ci++ % 5];
            ?>
            <div>
              <div class="perf-header">
                <span class="perf-lbl"><?= htmlspecialchars($sp['icone'].' '.$sp['nom']) ?></span>
                <span class="perf-val" style="color:<?= $col ?>"><?= $sp['nb_rdv'] ?> RDV</span>
              </div>
              <div class="perf-track">
                <div class="perf-fill" style="width:<?= max($pct,3) ?>%;background:<?= $col ?>"></div>
              </div>
            </div>
            <?php endforeach; ?>
            <?php if (empty($statsSpec)): ?><div class="empty-msg">Aucune donnée.</div><?php endif; ?>
          </div>
        </div>
      </div>
    </div>
  </div>
</div>
</body>
</html>