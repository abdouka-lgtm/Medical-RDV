<?php
// ============================================================
//  medecin-profil.php — Medical_RDV Sénégal
// ============================================================
session_start();

function getDB(): PDO {
    try {
        return new PDO("mysql:host=localhost;dbname=medical_rdv;charset=utf8mb4",'root','',
            [PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC]);
    } catch (PDOException $e) {
        die("<p style='color:red;padding:20px;font-family:sans-serif'>Erreur BDD : ".htmlspecialchars($e->getMessage())."</p>");
    }
}

$pdo = getDB();
$medecinId = (int)($_GET['id'] ?? 0);

if (!$medecinId) {
    header('Location: medecins.php'); exit;
}

// ── Profil médecin ────────────────────────────────────────────
$stmt = $pdo->prepare("
    SELECT m.*, u.prenom, u.nom, u.email, u.telephone,
           s.nom AS specialite, s.icone AS spec_icone
    FROM medecins m
    JOIN utilisateurs u ON u.id = m.utilisateur_id
    JOIN specialites s  ON s.id = m.specialite_id
    WHERE m.id = ? AND u.statut = 'actif'
");
$stmt->execute([$medecinId]);
$med = $stmt->fetch();
if (!$med) { header('Location: medecins.php'); exit; }

// ── Disponibilités ────────────────────────────────────────────
$stmtD = $pdo->prepare("SELECT * FROM disponibilites WHERE medecin_id=? AND actif=1 ORDER BY jour_semaine, heure_debut");
$stmtD->execute([$medecinId]);
$dispos = $stmtD->fetchAll();

// ── Avis ──────────────────────────────────────────────────────
$stmtAvis = $pdo->prepare("
    SELECT a.note, a.commentaire, a.date_avis, u.prenom, u.nom
    FROM avis_patients a JOIN utilisateurs u ON u.id = a.patient_id
    WHERE a.medecin_id=? AND a.approuve=1 ORDER BY a.date_avis DESC LIMIT 10");
$stmtAvis->execute([$medecinId]);
$avis = $stmtAvis->fetchAll();

$statsAvis = $pdo->prepare("SELECT COUNT(*) AS nb, ROUND(AVG(note),1) AS moy,
    SUM(note=5) AS n5, SUM(note=4) AS n4, SUM(note=3) AS n3,
    SUM(note=2) AS n2, SUM(note=1) AS n1
    FROM avis_patients WHERE medecin_id=? AND approuve=1");
$statsAvis->execute([$medecinId]);
$noteStats = $statsAvis->fetch();

// ── Réserver un RDV (POST) ────────────────────────────────────
$rdvMsg  = '';
$rdvErr  = '';
$rdvDone = false;
if ($_SERVER['REQUEST_METHOD']==='POST' && isset($_POST['reserver'])) {
    if (!isset($_SESSION['user_id'])) {
        header('Location: login.php?redirect=medecin-profil.php?id='.$medecinId); exit;
    }
    $date    = $_POST['date_rdv']  ?? '';
    $heure   = $_POST['heure_rdv'] ?? '';
    $type    = $_POST['type_rdv']  ?? 'presentiel';
    $motif   = htmlspecialchars(trim($_POST['motif'] ?? ''));
    $patId   = (int)$_SESSION['user_id'];

    if (!$date || !$heure) {
        $rdvErr = 'Veuillez sélectionner une date et un créneau.';
    } else {
        // Vérifier disponibilité
        $chk = $pdo->prepare("SELECT id FROM rendez_vous WHERE medecin_id=? AND date_rdv=? AND heure_rdv=? AND statut NOT IN ('annule','absent')");
        $chk->execute([$medecinId, $date, $heure.':00']);
        if ($chk->fetch()) {
            $rdvErr = 'Ce créneau est déjà réservé. Veuillez en choisir un autre.';
        } else {
            $ins = $pdo->prepare("INSERT INTO rendez_vous(patient_id,medecin_id,date_rdv,heure_rdv,type_rdv,motif,statut) VALUES(?,?,?,?,?,?,'en_attente')");
            $ins->execute([$patId, $medecinId, $date, $heure.':00', $type, $motif]);
            $rdvId = $pdo->lastInsertId();
            // Notifier le médecin
            $medUserId = $med['utilisateur_id'];
            $pdo->prepare("INSERT INTO notifications(utilisateur_id,type,titre,message) VALUES(?,?,?,?)")
                ->execute([$medUserId,'rdv_confirme','Nouvelle demande de RDV',
                    $_SESSION['prenom'].' '.$_SESSION['nom'].' demande un RDV le '.date('d/m/Y',strtotime($date)).' à '.$heure]);
            $rdvDone = true;
            $rdvMsg  = 'Rendez-vous demandé avec succès ! Dr. '.htmlspecialchars($med['prenom'].' '.$med['nom']).' va confirmer sous peu.';
        }
    }
}

// ── Générer créneaux pour les 14 prochains jours ─────────────
$joursNoms = [1=>'Lun',2=>'Mar',3=>'Mer',4=>'Jeu',5=>'Ven',6=>'Sam',7=>'Dim'];
$creneauxParDate = [];
for ($i=0; $i<=13; $i++) {
    $date     = date('Y-m-d', strtotime("+$i days"));
    $jourNum  = (int)date('N', strtotime($date));
    $plages   = array_filter($dispos, fn($d) => (int)$d['jour_semaine']==$jourNum);
    if (!$plages) continue;

    $pris = $pdo->prepare("SELECT heure_rdv FROM rendez_vous WHERE medecin_id=? AND date_rdv=? AND statut NOT IN ('annule','absent')");
    $pris->execute([$medecinId, $date]);
    $prisHeures = array_column($pris->fetchAll(), 'heure_rdv');

    $slots = [];
    foreach ($plages as $p) {
        $debut = new DateTime($p['heure_debut']);
        $fin   = new DateTime($p['heure_fin']);
        $duree = (int)$p['duree_rdv'];
        while ($debut < $fin) {
            $h = $debut->format('H:i:s');
            $slots[] = ['heure'=>substr($h,0,5), 'libre'=>!in_array($h,$prisHeures)];
            $debut->modify("+{$duree} minutes");
        }
    }
    if (!empty($slots)) {
        $label = $i===0?"Aujourd'hui":($i===1?'Demain':$joursNoms[$jourNum].' '.date('d/m',strtotime($date)));
        $creneauxParDate[$date] = ['label'=>$label,'slots'=>$slots];
    }
}

$initials = mb_strtoupper(mb_substr($med['prenom'],0,1).mb_substr($med['nom'],0,1));
$bgColors = ['#1D4E89','#5B2C9B','#0B5C35','#8B1C5B','#1A3550','#2A5C1A'];
$bg       = $bgColors[crc32($med['prenom'].$med['nom']) % count($bgColors)];
$mois     = ['','Jan','Fév','Mar','Avr','Mai','Juin','Juil','Août','Sep','Oct','Nov','Déc'];

function fDate(string $d, array $m): string {
    $dt=new DateTime($d); return $dt->format('d').' '.$m[(int)$dt->format('n')].' '.$dt->format('Y');
}
function noteStars(float $n): string {
    return str_repeat('★',round($n)).str_repeat('☆',5-round($n));
}
?>
<!DOCTYPE html>
<html lang="fr">
<head>
<meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1.0">
<title>Dr. <?= htmlspecialchars($med['prenom'].' '.$med['nom']) ?> — Medical_RDV</title>
<link href="https://fonts.googleapis.com/css2?family=Cormorant+Garamond:ital,wght@0,300;0,400;0,600;0,700;1,300;1,400&family=Outfit:wght@300;400;500;600;700&family=JetBrains+Mono:wght@400;500&display=swap" rel="stylesheet">
<style>
*,*::before,*::after{box-sizing:border-box;margin:0;padding:0}
:root{--ink:#0A0F14;--em:#0B7A5E;--em-l:#0F9B76;--em-xl:#12C490;--cream:#F7F4EF;--slate:#6B8099;--err:#D94F4F;--ok:#2E9E6B;--gold:#C9A84C;--sans:'Outfit',sans-serif;--serif:'Cormorant Garamond',serif;--mono:'JetBrains Mono',monospace}
body{font-family:var(--sans);font-weight:300;background:var(--cream);color:var(--ink);-webkit-font-smoothing:antialiased}
.nav{height:68px;display:flex;align-items:center;justify-content:space-between;padding:0 60px;background:#fff;border-bottom:1px solid rgba(0,0,0,.07);position:sticky;top:0;z-index:50}
.nav-logo{display:flex;align-items:center;gap:10px;text-decoration:none}
.nav-logo-mark{width:36px;height:36px;border-radius:9px;background:linear-gradient(135deg,var(--em),var(--em-xl));display:flex;align-items:center;justify-content:center;font-family:var(--serif);font-size:18px;font-weight:600;color:#fff}
.nav-logo-text{font-family:var(--mono);font-size:13px;font-weight:500;color:var(--ink)}
.nav-logo-text span{color:var(--em)}
.nav-r{display:flex;gap:10px}
.btn-o{padding:8px 18px;border-radius:8px;border:1.5px solid rgba(0,0,0,.12);background:transparent;color:var(--ink);font-family:var(--sans);font-size:13px;text-decoration:none;transition:all .2s}
.btn-o:hover{border-color:var(--em);color:var(--em)}
.btn-f{padding:8px 18px;border-radius:8px;background:var(--em);border:none;color:#fff;font-family:var(--sans);font-size:13px;font-weight:500;text-decoration:none}
.prof-header{background:linear-gradient(135deg,var(--ink) 0%,#0D2035 100%);padding:44px 60px;position:relative;overflow:hidden}
.ph-bg{position:absolute;inset:0;background:radial-gradient(ellipse 50% 80% at 20% 60%,rgba(11,122,94,.18),transparent 60%)}
.ph-inner{max-width:1200px;margin:0 auto;position:relative;z-index:1}
.breadcrumb{font-size:12px;color:rgba(255,255,255,.4);margin-bottom:20px}
.breadcrumb a{color:var(--em-xl);text-decoration:none}
.ph-main{display:flex;gap:24px;align-items:flex-start}
.ph-ava{width:90px;height:90px;border-radius:50%;display:flex;align-items:center;justify-content:center;font-size:28px;font-weight:700;color:#fff;border:3px solid rgba(255,255,255,.15);flex-shrink:0}
.ph-info{flex:1}
.ph-name{font-family:var(--serif);font-size:clamp(24px,3.5vw,38px);font-weight:600;color:#fff;letter-spacing:-.02em;margin-bottom:4px}
.ph-spec{font-size:14px;color:var(--em-xl);margin-bottom:12px}
.ph-meta{display:flex;gap:18px;flex-wrap:wrap;margin-bottom:12px}
.pm{font-size:13px;color:rgba(255,255,255,.55);display:flex;align-items:center;gap:5px}
.stars{color:var(--gold)}
.ph-tags{display:flex;gap:8px;flex-wrap:wrap}
.ph-tag{padding:4px 12px;border-radius:100px;font-size:11px;background:rgba(255,255,255,.08);border:1px solid rgba(255,255,255,.14);color:rgba(255,255,255,.6)}
.ph-tag.em{background:rgba(11,122,94,.2);border-color:rgba(11,122,94,.4);color:var(--em-xl)}
.ph-side{text-align:right;flex-shrink:0}
.ph-price{font-family:var(--serif);font-size:28px;font-weight:600;color:#fff;margin-bottom:4px}
.ph-price-lbl{font-size:12px;color:rgba(255,255,255,.4)}
.prof-body{max-width:1200px;margin:0 auto;padding:36px 60px;display:grid;grid-template-columns:1fr 350px;gap:28px;align-items:start}
.info-card{background:#fff;border-radius:16px;border:1px solid rgba(0,0,0,.07);overflow:hidden;margin-bottom:18px}
.ic-head{padding:14px 20px;border-bottom:1px solid rgba(0,0,0,.07);font-size:14px;font-weight:600;color:var(--ink)}
.ic-body{padding:20px}
.ic-body p{font-size:14px;color:var(--slate);line-height:1.8}
.review-summary{display:flex;gap:24px;align-items:center;padding-bottom:18px;border-bottom:1px solid rgba(0,0,0,.07);margin-bottom:4px}
.rs-score{text-align:center}
.rs-big{font-family:var(--serif);font-size:48px;font-weight:700;color:var(--ink);line-height:1}
.rs-stars{color:var(--gold);font-size:16px;margin-top:4px}
.rs-count{font-size:12px;color:var(--slate);margin-top:2px}
.rs-bars{flex:1}
.rb-row{display:flex;align-items:center;gap:8px;margin-bottom:5px}
.rb-label{font-size:11px;color:var(--slate);width:20px}
.rb-track{flex:1;height:5px;background:rgba(0,0,0,.06);border-radius:3px;overflow:hidden}
.rb-fill{height:100%;border-radius:3px;background:var(--gold)}
.rb-pct{font-size:10px;color:var(--slate);width:28px;text-align:right}
.review-item{padding:16px 0;border-bottom:1px solid rgba(0,0,0,.06)}
.review-item:last-child{border-bottom:none}
.ri-head{display:flex;align-items:center;gap:10px;margin-bottom:6px}
.ri-ava{width:32px;height:32px;border-radius:50%;background:linear-gradient(135deg,var(--em),var(--em-xl));display:flex;align-items:center;justify-content:center;font-size:12px;font-weight:700;color:#fff}
.ri-name{font-size:13px;font-weight:600}
.ri-date{margin-left:auto;font-size:11px;color:var(--slate)}
.ri-stars{color:var(--gold);font-size:12px;margin-bottom:5px}
.ri-text{font-size:13px;color:var(--slate);line-height:1.65;font-style:italic}
/* BOOKING */
.booking-widget{background:#fff;border-radius:16px;border:1px solid rgba(0,0,0,.07);overflow:hidden;position:sticky;top:80px}
.bw-top{padding:16px 20px;border-bottom:1px solid rgba(0,0,0,.07)}
.bw-title{font-size:14px;font-weight:600;color:var(--ink);margin-bottom:4px}
.bw-next{font-size:12px;color:var(--em);font-weight:500}
.bw-body{padding:18px 20px}
.type-tabs{display:flex;background:rgba(0,0,0,.05);border-radius:10px;padding:3px;gap:3px;margin-bottom:18px}
.ttype{flex:1;padding:8px;border-radius:7px;border:none;background:transparent;color:var(--slate);font-family:var(--sans);font-size:12px;cursor:pointer;transition:all .2s;text-align:center}
.ttype.active{background:#fff;color:var(--ink);font-weight:500;box-shadow:0 1px 3px rgba(0,0,0,.1)}
.date-sel-lbl{font-size:11px;font-weight:600;color:var(--ink);text-transform:uppercase;letter-spacing:.5px;margin-bottom:8px}
.dates-row{display:flex;gap:6px;overflow-x:auto;padding-bottom:4px;margin-bottom:16px}
.dates-row::-webkit-scrollbar{display:none}
.date-pill{flex-shrink:0;padding:7px 12px;border-radius:9px;background:rgba(0,0,0,.04);border:1.5px solid rgba(0,0,0,.08);text-align:center;cursor:pointer;transition:all .2s}
.date-pill:hover{border-color:var(--em)}
.date-pill.active{background:rgba(11,122,94,.08);border-color:var(--em)}
.dp-label{font-size:10px;color:var(--slate)}
.dp-date{font-size:11px;font-weight:600;color:var(--ink);margin-top:2px}
.slots-grid{display:grid;grid-template-columns:repeat(3,1fr);gap:6px;margin-bottom:16px}
.slot-btn{padding:9px 4px;border-radius:8px;text-align:center;border:1.5px solid rgba(0,0,0,.1);background:#fff;font-family:var(--mono);font-size:12px;color:var(--slate);cursor:pointer;transition:all .2s}
.slot-btn:hover{border-color:var(--em);color:var(--em)}
.slot-btn.selected{border-color:var(--em);background:rgba(11,122,94,.08);color:var(--em);font-weight:600}
.slot-btn.taken{opacity:.3;cursor:not-allowed;text-decoration:line-through}
.motif-lbl{font-size:11px;font-weight:600;color:var(--ink);text-transform:uppercase;letter-spacing:.5px;margin-bottom:6px;margin-top:14px;display:block}
textarea.motif{width:100%;padding:10px 12px;border-radius:8px;border:1.5px solid rgba(0,0,0,.1);font-family:var(--sans);font-size:13px;color:var(--ink);resize:none;height:70px;outline:none;transition:all .2s}
textarea.motif:focus{border-color:var(--em);box-shadow:0 0 0 3px rgba(11,122,94,.1)}
.btn-confirm{width:100%;padding:13px;border-radius:10px;background:linear-gradient(135deg,var(--em),var(--em-xl));border:none;color:#fff;font-family:var(--sans);font-size:14px;font-weight:500;cursor:pointer;transition:all .25s;margin-top:14px}
.btn-confirm:hover:not(:disabled){box-shadow:0 8px 24px rgba(11,122,94,.35);transform:translateY(-1px)}
.btn-confirm:disabled{opacity:.45;cursor:not-allowed;transform:none}
.bw-note{font-size:11px;color:var(--slate);text-align:center;margin-top:12px;line-height:1.6}
.msg-ok{background:rgba(11,122,94,.09);border:1px solid rgba(11,122,94,.3);border-radius:9px;padding:12px 14px;font-size:13px;color:var(--ok);margin-bottom:14px;line-height:1.5}
.msg-err{background:rgba(217,79,79,.09);border:1px solid rgba(217,79,79,.3);border-radius:9px;padding:12px 14px;font-size:13px;color:var(--err);margin-bottom:14px}
.login-notice{background:rgba(11,122,94,.06);border:1px solid rgba(11,122,94,.2);border-radius:10px;padding:14px;text-align:center;font-size:13px;color:var(--slate)}
.login-notice a{color:var(--em);font-weight:600;text-decoration:none}
@media(max-width:1000px){.prof-body{grid-template-columns:1fr}.prof-header,.nav{padding-left:24px;padding-right:24px}.prof-body{padding:24px}.ph-main{flex-wrap:wrap}.ph-side{text-align:left}}
</style>
<script>
  window.si = window.si || function () { (window.siq = window.siq || []).push(arguments); };
</script>
<script defer src="/_vercel/speed-insights/script.js"></script>
</head>
<body>

<nav class="nav">
  <a href="../index.html" class="nav-logo">
    <div class="nav-logo-mark">M</div>
    <span class="nav-logo-text">Medical<span>_RDV</span></span>
  </a>
  <div class="nav-r">
    <?php if (isset($_SESSION['user_id'])): ?>
      <a href="dashboard-patient.php" class="btn-o">Mon espace</a>
      <a href="logout.php" class="btn-f">Déconnexion</a>
    <?php else: ?>
      <a href="login.php" class="btn-o">Connexion</a>
      <a href="register.php" class="btn-f">Inscription</a>
    <?php endif; ?>
  </div>
</nav>

<div class="prof-header">
  <div class="ph-bg"></div>
  <div class="ph-inner">
    <div class="breadcrumb"><a href="medecins.php">Médecins</a> → Dr. <?= htmlspecialchars($med['prenom'].' '.$med['nom']) ?></div>
    <div class="ph-main">
      <div class="ph-ava" style="background:<?= $bg ?>"><?= $initials ?></div>
      <div class="ph-info">
        <h1 class="ph-name">Dr. <?= htmlspecialchars($med['prenom'].' '.$med['nom']) ?></h1>
        <div class="ph-spec"><?= htmlspecialchars($med['spec_icone'].' '.$med['specialite']) ?> · <?= $med['experience_annees'] ?> ans d'expérience</div>
        <div class="ph-meta">
          <div class="pm"><span class="stars"><?= noteStars($med['note_moyenne']) ?></span> <?= number_format($med['note_moyenne'],1) ?> <span style="opacity:.5">(<?= $med['nb_avis'] ?> avis)</span></div>
          <div class="pm">📍 <?= htmlspecialchars($med['cabinet_ville'] ?? '') ?></div>
          <div class="pm">💰 <?= number_format($med['tarif_consultation'],0,',',' ') ?> FCFA</div>
          <div class="pm">🗣 <?= htmlspecialchars($med['langues'] ?? 'Wolof, Français') ?></div>
        </div>
        <div class="ph-tags">
          <?php if ($med['teleconsultation']): ?><span class="ph-tag em">📹 Téléconsultation</span><?php endif; ?>
          <span class="ph-tag">📍 Présentiel</span>
          <span class="ph-tag">💳 Assurance maladie acceptée</span>
          <span class="ph-tag"><?= htmlspecialchars(ucfirst(str_replace('_',' ',$med['secteur']??''))) ?></span>
        </div>
      </div>
      <div class="ph-side">
        <div class="ph-price"><?= number_format($med['tarif_consultation'],0,',',' ') ?> FCFA</div>
        <div class="ph-price-lbl">par consultation</div>
      </div>
    </div>
  </div>
</div>

<div class="prof-body">
  <div>
    <!-- À PROPOS -->
    <div class="info-card">
      <div class="ic-head">À propos du Dr. <?= htmlspecialchars($med['nom']) ?></div>
      <div class="ic-body">
        <p><?= $med['biographie'] ? htmlspecialchars($med['biographie']) : 'Médecin spécialiste en '.htmlspecialchars($med['specialite']).', '.htmlspecialchars($med['cabinet_ville']??'Sénégal').'. Disponible en consultation présentielle'.($med['teleconsultation']?' et téléconsultation.':'.') ?></p>
      </div>
    </div>

    <!-- AVIS -->
    <div class="info-card">
      <div class="ic-head">Avis patients — <?= $noteStats['nb']??0 ?> avis</div>
      <div class="ic-body">
        <div class="review-summary">
          <div class="rs-score">
            <div class="rs-big"><?= number_format($noteStats['moy']??0,1) ?></div>
            <div class="rs-stars"><?= noteStars($noteStats['moy']??0) ?></div>
            <div class="rs-count"><?= $noteStats['nb']??0 ?> avis</div>
          </div>
          <div class="rs-bars">
            <?php $total = max(1,(int)($noteStats['nb']??1)); ?>
            <?php foreach ([5,4,3,2,1] as $n): $pct = round(($noteStats['n'.$n]??0)/$total*100); ?>
            <div class="rb-row">
              <span class="rb-label"><?= $n ?>★</span>
              <div class="rb-track"><div class="rb-fill" style="width:<?= $pct ?>%"></div></div>
              <span class="rb-pct"><?= $pct ?>%</span>
            </div>
            <?php endforeach; ?>
          </div>
        </div>
        <?php if (empty($avis)): ?>
          <p style="text-align:center;padding:20px;color:var(--slate);font-size:13px">Aucun avis pour le moment.</p>
        <?php else: foreach ($avis as $av): ?>
        <div class="review-item">
          <div class="ri-head">
            <div class="ri-ava"><?= mb_strtoupper(mb_substr($av['prenom'],0,1).mb_substr($av['nom'],0,1)) ?></div>
            <div class="ri-name"><?= htmlspecialchars($av['prenom'].' '.mb_strtoupper(mb_substr($av['nom'],0,1)).'.') ?></div>
            <div class="ri-date"><?= fDate($av['date_avis'],$mois) ?></div>
          </div>
          <div class="ri-stars"><?= noteStars($av['note']) ?></div>
          <div class="ri-text">"<?= htmlspecialchars($av['commentaire'] ?? '') ?>"</div>
        </div>
        <?php endforeach; endif; ?>
      </div>
    </div>
  </div>

  <!-- WIDGET RÉSERVATION -->
  <div class="booking-widget">
    <div class="bw-top">
      <div class="bw-title">Prendre rendez-vous</div>
      <div class="bw-next">⚡ <?= !empty($creneauxParDate) ? 'Prochaine dispo : '.array_values($creneauxParDate)[0]['label'] : 'Aucune disponibilité' ?></div>
    </div>
    <div class="bw-body">

      <?php if ($rdvDone): ?>
        <div class="msg-ok">✅ <?= $rdvMsg ?></div>
        <?php if (isset($_SESSION['user_id'])): ?>
        <a href="dashboard-patient.php" style="display:block;text-align:center;padding:12px;background:var(--em);color:#fff;border-radius:10px;text-decoration:none;font-size:14px;font-weight:500">Voir mes rendez-vous →</a>
        <?php endif; ?>

      <?php elseif (!isset($_SESSION['user_id'])): ?>
        <div class="login-notice">
          <p style="margin-bottom:10px">Connectez-vous pour réserver un rendez-vous</p>
          <a href="login.php">Se connecter</a> · <a href="register.php">S'inscrire</a>
        </div>

      <?php else: ?>
        <?php if ($rdvErr): ?><div class="msg-err">⚠ <?= htmlspecialchars($rdvErr) ?></div><?php endif; ?>

        <form method="POST" id="rdvForm">
          <!-- Type consultation -->
          <div class="type-tabs">
            <button type="button" class="ttype active" onclick="setType(this,'presentiel')">📍 Présentiel</button>
            <?php if ($med['teleconsultation']): ?>
            <button type="button" class="ttype" onclick="setType(this,'teleconsultation')">📹 Téléconsultation</button>
            <?php endif; ?>
          </div>
          <input type="hidden" name="type_rdv" id="typeInput" value="presentiel">

          <!-- Sélection date -->
          <div class="date-sel-lbl">Choisir une date</div>
          <div class="dates-row">
            <?php $first = true; foreach ($creneauxParDate as $date => $info): ?>
            <div class="date-pill <?= $first?'active':'' ?>"
                 onclick="selectDate('<?= $date ?>',this)"
                 data-date="<?= $date ?>">
              <div class="dp-label"><?= $info['label'] ?></div>
              <div class="dp-date"><?= date('d/m', strtotime($date)) ?></div>
            </div>
            <?php $first=false; endforeach; ?>
            <?php if (empty($creneauxParDate)): ?><p style="font-size:12px;color:var(--slate)">Aucune disponibilité dans les 14 prochains jours.</p><?php endif; ?>
          </div>
          <input type="hidden" name="date_rdv" id="dateInput" value="<?= !empty($creneauxParDate) ? array_key_first($creneauxParDate) : '' ?>">

          <!-- Créneaux -->
          <div id="slotsContainer">
            <?php if (!empty($creneauxParDate)):
              $firstDate = array_key_first($creneauxParDate);
              $firstSlots = $creneauxParDate[$firstDate]['slots'];
            ?>
            <div class="date-sel-lbl">Créneaux disponibles</div>
            <div class="slots-grid" id="slotsGrid">
              <?php foreach ($firstSlots as $slot): ?>
              <button type="button"
                      class="slot-btn <?= !$slot['libre']?'taken':'' ?>"
                      onclick="<?= $slot['libre']?"selectSlot(this,'{$slot['heure']}')":'return false' ?>"
                      <?= !$slot['libre']?'disabled':'' ?>>
                <?= $slot['heure'] ?>
              </button>
              <?php endforeach; ?>
            </div>
            <?php endif; ?>
          </div>
          <input type="hidden" name="heure_rdv" id="slotInput" value="">

          <!-- Motif -->
          <label class="motif-lbl">Motif de consultation</label>
          <textarea class="motif" name="motif" placeholder="Décrivez brièvement votre motif…"></textarea>

          <!-- Bouton -->
          <button type="submit" name="reserver" class="btn-confirm" id="btnConfirm" disabled>
            Sélectionnez un créneau
          </button>
        </form>
        <p class="bw-note">🔒 Réservation sécurisée · Annulation gratuite jusqu'à 24h avant</p>

      <?php endif; ?>

      <!-- Créneaux JSON pour JS -->
      <script>
      const ALL_SLOTS = <?= json_encode($creneauxParDate, JSON_UNESCAPED_UNICODE) ?>;

      function setType(btn, type) {
        document.querySelectorAll('.ttype').forEach(b => b.classList.remove('active'));
        btn.classList.add('active');
        document.getElementById('typeInput').value = type;
      }

      function selectDate(date, pill) {
        document.querySelectorAll('.date-pill').forEach(p => p.classList.remove('active'));
        pill.classList.add('active');
        document.getElementById('dateInput').value = date;
        document.getElementById('slotInput').value = '';
        document.getElementById('btnConfirm').disabled = true;
        document.getElementById('btnConfirm').textContent = 'Sélectionnez un créneau';

        const info = ALL_SLOTS[date];
        if (!info) return;
        const grid = document.getElementById('slotsGrid');
        grid.innerHTML = info.slots.map(s => `
          <button type="button" class="slot-btn${!s.libre?' taken':''}"
                  onclick="${s.libre ? `selectSlot(this,'${s.heure}')` : 'return false'}"
                  ${!s.libre ? 'disabled' : ''}>
            ${s.heure}
          </button>`).join('');
      }

      function selectSlot(btn, heure) {
        document.querySelectorAll('.slot-btn').forEach(b => b.classList.remove('selected'));
        btn.classList.add('selected');
        document.getElementById('slotInput').value = heure;
        const btnC = document.getElementById('btnConfirm');
        btnC.disabled = false;
        btnC.textContent = `Confirmer à ${heure} →`;
      }
      </script>
    </div>
  </div>
</div>

</body>
</html>