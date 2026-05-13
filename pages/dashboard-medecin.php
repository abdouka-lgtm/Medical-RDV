<?php
// ============================================================
//  dashboard-medecin.php — Medical_RDV Sénégal
// ============================================================
session_start();

if (!isset($_SESSION['user_id'])) { header('Location: login.php'); exit; }
if ($_SESSION['role'] !== 'medecin') { header('Location: login.php'); exit; }

function getDB(): PDO {
    try {
        return new PDO("mysql:host=localhost;dbname=medical_rdv;charset=utf8mb4", 'root', '',
            [PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC]);
    } catch (PDOException $e) {
        die("<p style='color:red;padding:20px;font-family:sans-serif'>Erreur BDD : ".htmlspecialchars($e->getMessage())."</p>");
    }
}

$pdo      = getDB();
$userId   = (int)$_SESSION['user_id'];
$prenom   = htmlspecialchars($_SESSION['prenom'] ?? '');
$nom      = htmlspecialchars($_SESSION['nom']    ?? '');

// Récupérer l'ID médecin
$stmtMed = $pdo->prepare("SELECT m.id, m.specialite_id, m.tarif_consultation, s.nom AS specialite
    FROM medecins m JOIN specialites s ON s.id = m.specialite_id WHERE m.utilisateur_id = ?");
$stmtMed->execute([$userId]);
$medecin = $stmtMed->fetch();
if (!$medecin) { die("<p style='padding:20px;font-family:sans-serif'>Profil médecin introuvable.</p>"); }
$medecinId = (int)$medecin['id'];

// ── Actions POST ──────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    $rdvId  = (int)($_POST['rdv_id'] ?? 0);
    if ($action === 'confirmer' && $rdvId) {
        $pdo->prepare("UPDATE rendez_vous SET statut='confirme' WHERE id=? AND medecin_id=?")
            ->execute([$rdvId, $medecinId]);
        // Notifier le patient
        $rdv = $pdo->prepare("SELECT patient_id, date_rdv, heure_rdv FROM rendez_vous WHERE id=?");
        $rdv->execute([$rdvId]); $r = $rdv->fetch();
        if ($r) {
            $pdo->prepare("INSERT INTO notifications(utilisateur_id,type,titre,message) VALUES(?,?,?,?)")
                ->execute([$r['patient_id'],'rdv_confirme','RDV confirmé',
                    "Dr. $prenom $nom a confirmé votre RDV du ".date('d/m/Y', strtotime($r['date_rdv']))." à ".substr($r['heure_rdv'],0,5)]);
        }
        header('Location: dashboard-medecin.php?msg=confirme'); exit;
    }
    if ($action === 'refuser' && $rdvId) {
        $pdo->prepare("UPDATE rendez_vous SET statut='annule', annule_par='medecin' WHERE id=? AND medecin_id=?")
            ->execute([$rdvId, $medecinId]);
        header('Location: dashboard-medecin.php?msg=refuse'); exit;
    }
}

// ── Données ───────────────────────────────────────────────────
$today = date('Y-m-d');
$jours = ['Lun','Mar','Mer','Jeu','Ven','Sam','Dim'];
$mois  = ['','Jan','Fév','Mar','Avr','Mai','Juin','Juil','Août','Sep','Oct','Nov','Déc'];

// Stats
$stmtSt = $pdo->prepare("SELECT
    COUNT(*) AS total,
    SUM(date_rdv = CURDATE()) AS aujourd_hui,
    SUM(statut='en_attente') AS en_attente,
    SUM(date_rdv BETWEEN CURDATE() AND DATE_ADD(CURDATE(),INTERVAL 7 DAY)) AS semaine
    FROM rendez_vous WHERE medecin_id=?");
$stmtSt->execute([$medecinId]);
$stats = $stmtSt->fetch();

// RDV en attente
$stmtWait = $pdo->prepare("
    SELECT r.id, r.date_rdv, r.heure_rdv, r.type_rdv, r.motif,
           u.prenom AS pat_prenom, u.nom AS pat_nom, u.telephone
    FROM rendez_vous r JOIN utilisateurs u ON u.id = r.patient_id
    WHERE r.medecin_id=? AND r.statut='en_attente' AND r.date_rdv >= CURDATE()
    ORDER BY r.date_rdv ASC, r.heure_rdv ASC LIMIT 10");
$stmtWait->execute([$medecinId]);
$enAttente = $stmtWait->fetchAll();

// RDV semaine (planning)
$monday = date('Y-m-d', strtotime('monday this week'));
$sunday = date('Y-m-d', strtotime('sunday this week'));
$stmtWeek = $pdo->prepare("
    SELECT r.id, r.date_rdv, r.heure_rdv, r.type_rdv, r.statut,
           u.prenom AS pat_prenom, u.nom AS pat_nom
    FROM rendez_vous r JOIN utilisateurs u ON u.id = r.patient_id
    WHERE r.medecin_id=? AND r.date_rdv BETWEEN ? AND ?
      AND r.statut NOT IN ('annule','absent')
    ORDER BY r.date_rdv ASC, r.heure_rdv ASC");
$stmtWeek->execute([$medecinId, $monday, $sunday]);
$rdvSemaine = $stmtWeek->fetchAll();

// Grouper par jour
$rdvParJour = [];
foreach ($rdvSemaine as $r) {
    $rdvParJour[$r['date_rdv']][] = $r;
}

// RDV aujourd'hui
$stmtToday = $pdo->prepare("
    SELECT r.id, r.heure_rdv, r.type_rdv, r.statut,
           u.prenom AS pat_prenom, u.nom AS pat_nom
    FROM rendez_vous r JOIN utilisateurs u ON u.id = r.patient_id
    WHERE r.medecin_id=? AND r.date_rdv = CURDATE()
      AND r.statut NOT IN ('annule','absent')
    ORDER BY r.heure_rdv ASC");
$stmtToday->execute([$medecinId]);
$rdvAujourdhui = $stmtToday->fetchAll();

function statusClass(string $s): string {
    return match($s) {
        'confirme'   => 'apt-ok',
        'en_attente' => 'apt-wait',
        'teleconsultation' => 'apt-tele',
        default      => 'apt-ok',
    };
}
?>
<!DOCTYPE html>
<html lang="fr">
<head>
<meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1.0">
<title>Dashboard Médecin — Dr. <?= $prenom.' '.$nom ?></title>
<link href="https://fonts.googleapis.com/css2?family=Cormorant+Garamond:ital,wght@0,300;0,400;0,600;0,700;1,300;1,400&family=Outfit:wght@300;400;500;600;700&family=JetBrains+Mono:wght@400;500&display=swap" rel="stylesheet">
<style>
*,*::before,*::after{box-sizing:border-box;margin:0;padding:0}
:root{--ink:#0A0F14;--em:#0B7A5E;--em-l:#0F9B76;--em-xl:#12C490;--cream:#F7F4EF;--slate:#6B8099;--err:#D94F4F;--ok:#2E9E6B;--warn:#E08C3A;--sky:#2980B9;--sans:'Outfit',sans-serif;--serif:'Cormorant Garamond',serif;--mono:'JetBrains Mono',monospace;--sw:260px}
body{font-family:var(--sans);font-weight:300;background:var(--cream);color:var(--ink);-webkit-font-smoothing:antialiased;display:flex;min-height:100vh}
.sidebar{width:var(--sw);flex-shrink:0;background:#fff;border-right:1px solid rgba(0,0,0,.07);display:flex;flex-direction:column;position:fixed;top:0;left:0;bottom:0;z-index:50;overflow-y:auto}
.sb-logo{padding:22px 20px;border-bottom:1px solid rgba(0,0,0,.07);display:flex;align-items:center;gap:10px;text-decoration:none}
.sb-logo-mark{width:36px;height:36px;border-radius:9px;background:linear-gradient(135deg,var(--em),var(--em-xl));display:flex;align-items:center;justify-content:center;font-family:var(--serif);font-size:18px;font-weight:600;color:#fff}
.sb-logo-text{font-family:var(--mono);font-size:13px;font-weight:500;color:var(--ink)}
.sb-logo-text span{color:var(--em)}
.sb-user{padding:18px 20px;border-bottom:1px solid rgba(0,0,0,.07);display:flex;align-items:center;gap:12px}
.sb-ava{width:42px;height:42px;border-radius:50%;background:linear-gradient(135deg,#1D4E89,#4A90D9);display:flex;align-items:center;justify-content:center;font-size:16px;font-weight:700;color:#fff;flex-shrink:0}
.sb-uname{font-size:13px;font-weight:600;color:var(--ink)}
.sb-urole{font-size:11px;color:var(--em);margin-top:2px}
.online{display:inline-flex;align-items:center;gap:5px;font-size:10px;color:var(--ok);margin-top:3px}
.odot{width:5px;height:5px;border-radius:50%;background:var(--ok);animation:pulse 2s infinite}
@keyframes pulse{0%,100%{opacity:1}50%{opacity:.3}}
.sb-nav{flex:1;padding:14px 12px}
.sb-section{margin-bottom:20px}
.sb-st{font-size:10px;font-weight:600;color:var(--slate);text-transform:uppercase;letter-spacing:1px;padding:0 8px;margin-bottom:6px}
.sb-item{display:flex;align-items:center;gap:10px;padding:9px 12px;border-radius:9px;color:var(--slate);text-decoration:none;font-size:13px;transition:all .2s;margin-bottom:2px}
.sb-item:hover{background:rgba(0,0,0,.04);color:var(--ink)}
.sb-item.active{background:rgba(11,122,94,.08);color:var(--em);font-weight:500}
.sb-icon{font-size:15px;width:20px;text-align:center}
.sb-badge{margin-left:auto;background:var(--warn);color:#fff;font-size:10px;font-weight:700;padding:2px 6px;border-radius:100px}
.sb-footer{padding:12px;border-top:1px solid rgba(0,0,0,.07)}
.main{margin-left:var(--sw);flex:1;display:flex;flex-direction:column}
.topbar{padding:14px 32px;border-bottom:1px solid rgba(0,0,0,.07);display:flex;align-items:center;justify-content:space-between;background:#fff;position:sticky;top:0;z-index:40}
.tb-left{display:flex;flex-direction:column}
.tb-title{font-size:15px;font-weight:600;color:var(--ink)}
.tb-sub{font-size:11px;color:var(--slate);margin-top:1px}
.content{padding:24px 32px;flex:1}
.flash{padding:11px 16px;border-radius:9px;margin-bottom:18px;font-size:13px}
.flash-ok{background:rgba(11,122,94,.08);border:1px solid rgba(11,122,94,.25);color:var(--ok)}
.flash-warn{background:rgba(224,140,58,.08);border:1px solid rgba(224,140,58,.25);color:var(--warn)}
.stats-row{display:grid;grid-template-columns:repeat(4,1fr);gap:14px;margin-bottom:24px}
.stat-card{background:#fff;border-radius:14px;border:1px solid rgba(0,0,0,.07);padding:18px;position:relative;overflow:hidden}
.stat-card::after{content:'';position:absolute;bottom:-14px;right:-14px;width:50px;height:50px;border-radius:50%;filter:blur(20px)}
.sc1::after{background:rgba(11,122,94,.3)}.sc2::after{background:rgba(224,140,58,.3)}.sc3::after{background:rgba(41,128,185,.3)}.sc4::after{background:rgba(217,79,79,.3)}
.stat-icon{font-size:18px;margin-bottom:9px}
.stat-val{font-family:var(--serif);font-size:26px;font-weight:700;color:var(--ink)}
.stat-lbl{font-size:11px;color:var(--slate);margin-top:3px}
.body-grid{display:grid;grid-template-columns:1fr 310px;gap:20px;align-items:start}
.card{background:#fff;border-radius:16px;border:1px solid rgba(0,0,0,.07);overflow:hidden;margin-bottom:18px}
.card-head{padding:16px 20px;border-bottom:1px solid rgba(0,0,0,.06);display:flex;align-items:center;justify-content:space-between}
.card-title{font-size:14px;font-weight:600;color:var(--ink)}
.week-wrap{overflow-x:auto}
.week-grid{display:grid;grid-template-columns:52px repeat(7,1fr);min-width:600px}
.wg-empty{border-bottom:1px solid rgba(0,0,0,.06)}
.wg-day-head{padding:10px 6px;text-align:center;border-bottom:1px solid rgba(0,0,0,.06)}
.wdh-name{font-size:10px;color:var(--slate);text-transform:uppercase;letter-spacing:.4px}
.wdh-num{font-size:17px;font-weight:600;color:var(--ink);margin-top:2px;line-height:1}
.wdh-today .wdh-num{width:30px;height:30px;background:var(--em);color:#fff;border-radius:50%;display:flex;align-items:center;justify-content:center;margin:2px auto 0;font-size:14px}
.wg-time{font-size:9px;color:var(--slate);text-align:right;padding:6px 8px 0 0;display:flex;align-items:flex-start;line-height:1}
.wg-cell{border-left:1px solid rgba(0,0,0,.04);border-bottom:1px solid rgba(0,0,0,.04);min-height:52px;position:relative}
.wg-cell.weekend{background:rgba(0,0,0,.015)}
.apt{position:absolute;top:2px;left:3px;right:3px;border-radius:6px;padding:4px 6px;font-size:11px;overflow:hidden}
.apt-ok{background:rgba(11,122,94,.1);border-left:3px solid var(--em)}
.apt-wait{background:rgba(224,140,58,.1);border-left:3px solid var(--warn)}
.apt-tele{background:rgba(41,128,185,.1);border-left:3px solid var(--sky)}
.apt-name{font-weight:600;color:var(--ink);white-space:nowrap;overflow:hidden;text-overflow:ellipsis;font-size:11px}
.apt-sub{font-size:10px;color:var(--slate)}
.cal-legend{display:flex;gap:16px;flex-wrap:wrap;padding:10px 20px;border-top:1px solid rgba(0,0,0,.05)}
.leg{display:flex;align-items:center;gap:6px;font-size:11px;color:var(--slate)}
.leg-dot{width:10px;height:10px;border-radius:3px}
/* Pending */
.rcard{background:#fff;border-radius:16px;border:1px solid rgba(0,0,0,.07);overflow:hidden;margin-bottom:16px}
.rcard-head{padding:14px 18px;border-bottom:1px solid rgba(0,0,0,.06);display:flex;align-items:center;justify-content:space-between}
.rch-title{font-size:13px;font-weight:600;color:var(--ink)}
.rch-badge{padding:2px 8px;border-radius:100px;font-size:10px;font-weight:600;background:rgba(224,140,58,.1);color:var(--warn)}
.pending-item{display:flex;gap:10px;align-items:flex-start;padding:10px 12px;border-bottom:1px solid rgba(0,0,0,.04)}
.pending-item:last-child{border-bottom:none}
.pi-time{flex-shrink:0;text-align:center;min-width:44px}
.pi-t{font-family:var(--mono);font-size:12px;font-weight:600;color:var(--em)}
.pi-d{font-size:9px;color:var(--slate);margin-top:2px}
.pi-info{flex:1}
.pi-name{font-size:12px;font-weight:500;color:var(--ink);margin-bottom:2px}
.pi-type{font-size:10px;color:var(--slate)}
.pi-acts{display:flex;flex-direction:column;gap:4px;flex-shrink:0}
.pi-btn{padding:4px 9px;border-radius:5px;font-size:10px;font-family:var(--sans);cursor:pointer;border:1px solid;transition:all .2s}
.pi-ok{border-color:rgba(11,122,94,.25);color:var(--ok);background:rgba(11,122,94,.06)}
.pi-no{border-color:rgba(217,79,79,.2);color:var(--err);background:rgba(217,79,79,.05)}
.today-item{display:flex;align-items:center;gap:10px;padding:10px 12px;border-bottom:1px solid rgba(0,0,0,.04)}
.today-item:last-child{border-bottom:none}
.ti-time{font-family:var(--mono);font-size:12px;font-weight:600;color:var(--em);width:42px;flex-shrink:0}
.ti-info{flex:1}
.ti-name{font-size:12px;font-weight:500;color:var(--ink)}
.ti-type{font-size:10px;color:var(--slate)}
.ts-pill{padding:2px 8px;border-radius:100px;font-size:10px}
.ts-ok{background:rgba(11,122,94,.08);color:var(--ok)}
.ts-wait{background:rgba(224,140,58,.1);color:var(--warn)}
.ts-tele{background:rgba(41,128,185,.1);color:var(--sky)}
.empty-msg{text-align:center;padding:20px;font-size:13px;color:var(--slate)}
@media(max-width:1100px){.body-grid{grid-template-columns:1fr}.stats-row{grid-template-columns:repeat(2,1fr)}}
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
  <div class="sb-user">
    <div class="sb-ava"><?= mb_strtoupper(mb_substr($prenom,0,1).mb_substr($nom,0,1)) ?></div>
    <div>
      <div class="sb-uname">Dr. <?= $prenom.' '.$nom ?></div>
      <div class="sb-urole"><?= htmlspecialchars($medecin['specialite']) ?></div>
      <div class="online"><span class="odot"></span> En ligne</div>
    </div>
  </div>
  <nav class="sb-nav">
    <div class="sb-section">
      <div class="sb-st">Gestion</div>
      <div class="sb-item active"><span class="sb-icon">🏠</span> Tableau de bord</div>
      <div class="sb-item"><span class="sb-icon">📅</span> Mon planning</div>
      <div class="sb-item"><span class="sb-icon">👥</span> Mes patients</div>
      <div class="sb-item"><span class="sb-icon">⏳</span> En attente
        <?php if (($stats['en_attente']??0)>0): ?><span class="sb-badge"><?= $stats['en_attente'] ?></span><?php endif; ?>
      </div>
    </div>
    <div class="sb-section">
      <div class="sb-st">Profil</div>
      <div class="sb-item"><span class="sb-icon">🩺</span> Mon profil public</div>
      <div class="sb-item"><span class="sb-icon">⏰</span> Disponibilités</div>
      <div class="sb-item"><span class="sb-icon">📊</span> Statistiques</div>
    </div>
  </nav>
  <div class="sb-footer">
    <a href="logout.php" class="sb-item"><span class="sb-icon">🚪</span> Déconnexion</a>
  </div>
</aside>

<div class="main">
  <div class="topbar">
    <div class="tb-left">
      <div class="tb-title">Bonjour, Dr. <?= $prenom ?> 👨‍⚕️</div>
      <div class="tb-sub"><?= date('l d F Y') ?> · Dakar, Sénégal</div>
    </div>
  </div>

  <div class="content">
    <?php if (isset($_GET['msg'])): ?>
      <?php if ($_GET['msg']==='confirme'): ?>
        <div class="flash flash-ok">✓ Rendez-vous confirmé — le patient a été notifié.</div>
      <?php elseif ($_GET['msg']==='refuse'): ?>
        <div class="flash flash-warn">⚠ Rendez-vous refusé.</div>
      <?php endif; ?>
    <?php endif; ?>

    <!-- STATS -->
    <div class="stats-row">
      <div class="stat-card sc1"><div class="stat-icon">📅</div><div class="stat-val"><?= $stats['aujourd_hui']??0 ?></div><div class="stat-lbl">RDV aujourd'hui</div></div>
      <div class="stat-card sc2"><div class="stat-icon">⏳</div><div class="stat-val"><?= $stats['en_attente']??0 ?></div><div class="stat-lbl">En attente confirmation</div></div>
      <div class="stat-card sc3"><div class="stat-icon">👥</div><div class="stat-val"><?= $stats['semaine']??0 ?></div><div class="stat-lbl">RDV cette semaine</div></div>
      <div class="stat-card sc4"><div class="stat-icon">📊</div><div class="stat-val"><?= $stats['total']??0 ?></div><div class="stat-lbl">Total consultations</div></div>
    </div>

    <div class="body-grid">
      <div>
        <!-- PLANNING SEMAINE -->
        <div class="card">
          <div class="card-head">
            <span class="card-title">Planning de la semaine</span>
            <span style="font-size:12px;color:var(--slate)"><?= date('d M',strtotime($monday)).' — '.date('d M Y',strtotime($sunday)) ?></span>
          </div>
          <div class="week-wrap">
            <div class="week-grid">
              <div class="wg-empty"></div>
              <?php
              $joursNoms = ['Lun','Mar','Mer','Jeu','Ven','Sam','Dim'];
              for ($i=0;$i<7;$i++):
                $dateCol = date('Y-m-d', strtotime($monday." +$i days"));
                $numJour = date('d', strtotime($dateCol));
                $isToday = $dateCol === $today;
              ?>
              <div class="wg-day-head <?= $isToday?'wdh-today':'' ?>">
                <div class="wdh-name"><?= $joursNoms[$i] ?></div>
                <div class="wdh-num"><?= $numJour ?></div>
              </div>
              <?php endfor; ?>

              <?php
              $heures = ['08:00','09:00','10:00','11:00','14:00','15:00','16:00'];
              foreach ($heures as $h):
              ?>
              <div class="wg-time"><?= $h ?></div>
              <?php for ($i=0;$i<7;$i++):
                $dateCol = date('Y-m-d', strtotime($monday." +$i days"));
                $isWE = $i >= 5;
                $aptsDuCreneau = array_filter($rdvParJour[$dateCol] ?? [],
                    fn($r) => substr($r['heure_rdv'],0,5) === $h);
              ?>
              <div class="wg-cell <?= $isWE?'weekend':'' ?>">
                <?php foreach ($aptsDuCreneau as $apt):
                  $cls = $apt['type_rdv']==='teleconsultation' ? 'apt-tele' : ($apt['statut']==='en_attente' ? 'apt-wait' : 'apt-ok');
                ?>
                <div class="apt <?= $cls ?>">
                  <div class="apt-name"><?= $apt['type_rdv']==='teleconsultation'?'📹 ':'' ?><?= htmlspecialchars($apt['pat_prenom'].' '.mb_strtoupper(mb_substr($apt['pat_nom'],0,1)).'.') ?></div>
                  <div class="apt-sub"><?= substr($apt['heure_rdv'],0,5) ?></div>
                </div>
                <?php endforeach; ?>
              </div>
              <?php endfor; ?>
              <?php endforeach; ?>
            </div>
          </div>
          <div class="cal-legend">
            <div class="leg"><div class="leg-dot" style="background:rgba(11,122,94,.2);border-left:3px solid var(--em)"></div> Confirmé</div>
            <div class="leg"><div class="leg-dot" style="background:rgba(224,140,58,.2);border-left:3px solid var(--warn)"></div> En attente</div>
            <div class="leg"><div class="leg-dot" style="background:rgba(41,128,185,.2);border-left:3px solid var(--sky)"></div> Téléconsultation</div>
          </div>
        </div>
      </div>

      <!-- COLONNE DROITE -->
      <div>
        <!-- EN ATTENTE DE CONFIRMATION -->
        <div class="rcard">
          <div class="rcard-head">
            <span class="rch-title">En attente de confirmation</span>
            <span class="rch-badge"><?= count($enAttente) ?></span>
          </div>
          <?php if (empty($enAttente)): ?>
            <div class="empty-msg">Aucun RDV en attente.</div>
          <?php else: foreach ($enAttente as $rdv): ?>
          <div class="pending-item">
            <div class="pi-time">
              <div class="pi-t"><?= substr($rdv['heure_rdv'],0,5) ?></div>
              <div class="pi-d"><?= date('d M', strtotime($rdv['date_rdv'])) ?></div>
            </div>
            <div class="pi-info">
              <div class="pi-name"><?= htmlspecialchars($rdv['pat_prenom'].' '.$rdv['pat_nom']) ?></div>
              <div class="pi-type"><?= $rdv['type_rdv']==='teleconsultation'?'📹 Téléconsultation':'Présentiel' ?></div>
            </div>
            <div class="pi-acts">
              <form method="POST" style="margin:0">
                <input type="hidden" name="rdv_id" value="<?= $rdv['id'] ?>">
                <button type="submit" name="action" value="confirmer" class="pi-btn pi-ok">✓ Confirmer</button>
              </form>
              <form method="POST" style="margin:0">
                <input type="hidden" name="rdv_id" value="<?= $rdv['id'] ?>">
                <button type="submit" name="action" value="refuser" class="pi-btn pi-no">✕ Refuser</button>
              </form>
            </div>
          </div>
          <?php endforeach; endif; ?>
        </div>

        <!-- AUJOURD'HUI -->
        <div class="rcard">
          <div class="rcard-head">
            <span class="rch-title">Aujourd'hui — <?= date('d M') ?></span>
            <span style="font-size:12px;color:var(--em);font-weight:500"><?= count($rdvAujourdhui) ?> RDV</span>
          </div>
          <?php if (empty($rdvAujourdhui)): ?>
            <div class="empty-msg">Aucun RDV aujourd'hui.</div>
          <?php else: foreach ($rdvAujourdhui as $rdv):
            $tsCls = $rdv['type_rdv']==='teleconsultation' ? 'ts-tele' : ($rdv['statut']==='en_attente' ? 'ts-wait' : 'ts-ok');
            $tsLbl = $rdv['type_rdv']==='teleconsultation' ? '📹 Téléconsult.' : ($rdv['statut']==='en_attente' ? 'En attente' : 'Confirmé');
          ?>
          <div class="today-item">
            <span class="ti-time"><?= substr($rdv['heure_rdv'],0,5) ?></span>
            <div class="ti-info">
              <div class="ti-name"><?= htmlspecialchars($rdv['pat_prenom'].' '.$rdv['pat_nom']) ?></div>
              <div class="ti-type"><?= $rdv['type_rdv']==='teleconsultation'?'Téléconsultation':'Consultation' ?></div>
            </div>
            <span class="ts-pill <?= $tsCls ?>"><?= $tsLbl ?></span>
          </div>
          <?php endforeach; endif; ?>
        </div>
      </div>
    </div>
  </div>
</div>
</body>
</html>