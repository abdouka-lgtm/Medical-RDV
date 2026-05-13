<?php
// ============================================================
//  dashboard-patient.php — Medical_RDV Sénégal
//  Affiche les vraies données depuis MySQL via la session PHP
// ============================================================
session_start();

// ── Vérifier que l'utilisateur est connecté ─────────────────
if (!isset($_SESSION['user_id'])) {
    header('Location: login.php');
    exit;
}
if ($_SESSION['role'] !== 'patient') {
    header('Location: login.php');
    exit;
}

// ── Connexion PDO ────────────────────────────────────────────
function getDB(): PDO {
    try {
        return new PDO(
            "mysql:host=localhost;dbname=medical_rdv;charset=utf8mb4",
            'root', '',
            [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
             PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]
        );
    } catch (PDOException $e) {
        die("<p style='color:red;padding:20px;font-family:sans-serif'>Erreur BDD : " . htmlspecialchars($e->getMessage()) . "</p>");
    }
}

$pdo       = getDB();
$patientId = (int)$_SESSION['user_id'];
$prenom    = htmlspecialchars($_SESSION['prenom'] ?? '');
$nom       = htmlspecialchars($_SESSION['nom']    ?? '');

// ── 1. Infos du patient ──────────────────────────────────────
$stmtUser = $pdo->prepare("
    SELECT prenom, nom, email, telephone, ville, date_naissance, sexe, date_creation
    FROM utilisateurs WHERE id = ?
");
$stmtUser->execute([$patientId]);
$patient = $stmtUser->fetch();

// ── 2. Stats ─────────────────────────────────────────────────
$stmtStats = $pdo->prepare("
    SELECT
        COUNT(*) AS total_rdv,
        SUM(CASE WHEN statut IN ('confirme','en_attente') AND date_rdv >= CURDATE() THEN 1 ELSE 0 END) AS rdv_a_venir,
        SUM(CASE WHEN statut = 'termine' THEN 1 ELSE 0 END) AS consultations_terminees,
        COUNT(DISTINCT medecin_id) AS medecins_consultes
    FROM rendez_vous WHERE patient_id = ?
");
$stmtStats->execute([$patientId]);
$stats = $stmtStats->fetch();

// ── 3. RDV à venir ────────────────────────────────────────────
$stmtAVenir = $pdo->prepare("
    SELECT r.id, r.date_rdv, r.heure_rdv, r.type_rdv, r.statut, r.motif,
           u.prenom AS med_prenom, u.nom AS med_nom,
           s.nom AS specialite, m.cabinet_ville, m.cabinet_adresse
    FROM rendez_vous r
    JOIN medecins m     ON m.id = r.medecin_id
    JOIN utilisateurs u ON u.id = m.utilisateur_id
    JOIN specialites s  ON s.id = m.specialite_id
    WHERE r.patient_id = ?
      AND r.date_rdv >= CURDATE()
      AND r.statut NOT IN ('annule','absent')
    ORDER BY r.date_rdv ASC, r.heure_rdv ASC
    LIMIT 5
");
$stmtAVenir->execute([$patientId]);
$rdvAVenir = $stmtAVenir->fetchAll();

// ── 4. Historique ─────────────────────────────────────────────
$stmtHisto = $pdo->prepare("
    SELECT r.id, r.date_rdv, r.heure_rdv, r.type_rdv, r.statut,
           u.prenom AS med_prenom, u.nom AS med_nom,
           s.nom AS specialite
    FROM rendez_vous r
    JOIN medecins m     ON m.id = r.medecin_id
    JOIN utilisateurs u ON u.id = m.utilisateur_id
    JOIN specialites s  ON s.id = m.specialite_id
    WHERE r.patient_id = ?
      AND (r.date_rdv < CURDATE() OR r.statut IN ('termine','annule'))
    ORDER BY r.date_rdv DESC
    LIMIT 5
");
$stmtHisto->execute([$patientId]);
$historique = $stmtHisto->fetchAll();

// ── 5. Notifications non lues ─────────────────────────────────
$stmtNotif = $pdo->prepare("
    SELECT id, type, titre, message, lu, date_creation
    FROM notifications
    WHERE utilisateur_id = ?
    ORDER BY date_creation DESC
    LIMIT 10
");
$stmtNotif->execute([$patientId]);
$notifs    = $stmtNotif->fetchAll();
$nb_nonlu  = count(array_filter($notifs, fn($n) => !$n['lu']));

// ── Annuler un RDV (action POST) ──────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['annuler_rdv'])) {
    $rdvId = (int)$_POST['rdv_id'];
    $stmt  = $pdo->prepare("
        UPDATE rendez_vous SET statut='annule', annule_par='patient'
        WHERE id = ? AND patient_id = ?
    ");
    $stmt->execute([$rdvId, $patientId]);
    header('Location: dashboard-patient.php?msg=annule');
    exit;
}

// ── Marquer notif lue ─────────────────────────────────────────
if (isset($_GET['lire_notif'])) {
    $nid = (int)$_GET['lire_notif'];
    $pdo->prepare("UPDATE notifications SET lu=1 WHERE id=? AND utilisateur_id=?")
        ->execute([$nid, $patientId]);
    header('Location: dashboard-patient.php');
    exit;
}

// ── Helpers ───────────────────────────────────────────────────
$mois = ['','Jan','Fév','Mar','Avr','Mai','Juin','Juil','Août','Sep','Oct','Nov','Déc'];

function formatDate(string $d, array $mois): string {
    $dt = new DateTime($d);
    return $dt->format('d') . ' ' . $mois[(int)$dt->format('n')] . ' ' . $dt->format('Y');
}
function formatHeure(string $t): string { return substr($t,0,5); }
function statusLabel(string $s): array {
    return match($s) {
        'confirme'   => ['Confirmé ✓',  'sb-ok'],
        'en_attente' => ['En attente',  'sb-warn'],
        'termine'    => ['Terminé',     'sb-done'],
        'annule'     => ['Annulé',      'sb-cancel'],
        default      => [$s,            'sb-done'],
    };
}
?>
<!DOCTYPE html>
<html lang="fr">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Mon Espace — <?= $prenom . ' ' . $nom ?> | Medical_RDV</title>
<link href="https://fonts.googleapis.com/css2?family=Cormorant+Garamond:ital,wght@0,300;0,400;0,600;0,700;1,300;1,400&family=Outfit:wght@300;400;500;600;700&family=JetBrains+Mono:wght@400;500&display=swap" rel="stylesheet">
<style>
*,*::before,*::after{box-sizing:border-box;margin:0;padding:0}
:root{
  --ink:#0A0F14;--ink-s:#1A2530;--em:#0B7A5E;--em-l:#0F9B76;--em-xl:#12C490;
  --cream:#F7F4EF;--ww:#FEFCF9;--gold:#C9A84C;--slate:#6B8099;
  --err:#D94F4F;--ok:#2E9E6B;--warn:#E08C3A;
  --serif:'Cormorant Garamond',serif;--sans:'Outfit',sans-serif;
  --mono:'JetBrains Mono',monospace;--sw:260px
}
body{font-family:var(--sans);font-weight:300;background:var(--cream);color:var(--ink);-webkit-font-smoothing:antialiased;display:flex;min-height:100vh}
/* SIDEBAR */
.sidebar{width:var(--sw);flex-shrink:0;background:#fff;border-right:1px solid rgba(0,0,0,.07);display:flex;flex-direction:column;position:fixed;top:0;left:0;bottom:0;z-index:50;overflow-y:auto}
.sb-logo{padding:22px 20px;border-bottom:1px solid rgba(0,0,0,.07);display:flex;align-items:center;gap:10px;text-decoration:none}
.sb-logo-mark{width:36px;height:36px;border-radius:9px;background:linear-gradient(135deg,var(--em),var(--em-xl));display:flex;align-items:center;justify-content:center;font-family:var(--serif);font-size:18px;font-weight:600;color:#fff}
.sb-logo-text{font-family:var(--mono);font-size:13px;font-weight:500;color:var(--ink)}
.sb-logo-text span{color:var(--em)}
.sb-user{padding:18px 20px;border-bottom:1px solid rgba(0,0,0,.07);display:flex;align-items:center;gap:12px}
.sb-ava{width:40px;height:40px;border-radius:50%;background:linear-gradient(135deg,var(--em),var(--em-xl));display:flex;align-items:center;justify-content:center;font-size:16px;font-weight:700;color:#fff;flex-shrink:0}
.sb-uname{font-size:13px;font-weight:600;color:var(--ink)}
.sb-urole{font-size:11px;color:var(--em);margin-top:2px}
.sb-nav{flex:1;padding:14px 12px}
.sb-section{margin-bottom:20px}
.sb-section-title{font-size:10px;font-weight:600;color:var(--slate);text-transform:uppercase;letter-spacing:1px;padding:0 8px;margin-bottom:6px}
.sb-item{display:flex;align-items:center;gap:10px;padding:9px 12px;border-radius:9px;color:var(--slate);text-decoration:none;font-size:13px;transition:all .2s;margin-bottom:2px}
.sb-item:hover{background:rgba(0,0,0,.04);color:var(--ink)}
.sb-item.active{background:rgba(11,122,94,.08);color:var(--em);font-weight:500}
.sb-icon{font-size:15px;width:20px;text-align:center}
.sb-badge{margin-left:auto;background:var(--em);color:#fff;font-size:10px;font-weight:700;padding:2px 6px;border-radius:100px}
.sb-footer{padding:12px;border-top:1px solid rgba(0,0,0,.07)}
/* MAIN */
.main{margin-left:var(--sw);flex:1;display:flex;flex-direction:column}
.topbar{padding:14px 32px;border-bottom:1px solid rgba(0,0,0,.07);display:flex;align-items:center;justify-content:space-between;background:#fff;position:sticky;top:0;z-index:40}
.tb-title{font-size:15px;font-weight:600;color:var(--ink)}
.tb-right{display:flex;align-items:center;gap:12px}
.notif-btn{width:34px;height:34px;border-radius:8px;background:var(--cream);border:1px solid rgba(0,0,0,.08);display:flex;align-items:center;justify-content:center;cursor:pointer;font-size:14px;position:relative;text-decoration:none}
.nb-dot{position:absolute;top:5px;right:5px;width:7px;height:7px;border-radius:50%;background:var(--em);border:2px solid #fff}
.btn-rdv{padding:8px 18px;border-radius:8px;background:linear-gradient(135deg,var(--em),var(--em-xl));border:none;color:#fff;font-family:var(--sans);font-size:13px;font-weight:500;cursor:pointer;text-decoration:none;transition:all .2s}
.btn-rdv:hover{box-shadow:0 4px 14px rgba(11,122,94,.3)}
/* CONTENT */
.content{padding:28px 32px;flex:1}
/* MSG */
.flash{padding:11px 16px;border-radius:9px;margin-bottom:18px;font-size:13px;line-height:1.5}
.flash-ok{background:rgba(11,122,94,.08);border:1px solid rgba(11,122,94,.25);color:var(--ok)}
/* STATS */
.stats-grid{display:grid;grid-template-columns:repeat(4,1fr);gap:14px;margin-bottom:24px}
.stat-card{background:#fff;border-radius:14px;border:1px solid rgba(0,0,0,.07);padding:20px;position:relative;overflow:hidden}
.stat-card::after{content:'';position:absolute;bottom:-16px;right:-16px;width:60px;height:60px;border-radius:50%;filter:blur(24px)}
.sc1::after{background:rgba(11,122,94,.25)}.sc2::after{background:rgba(201,168,76,.25)}.sc3::after{background:rgba(107,128,153,.25)}.sc4::after{background:rgba(46,158,107,.25)}
.stat-icon{font-size:20px;margin-bottom:10px}
.stat-val{font-family:var(--serif);font-size:28px;font-weight:700;color:var(--ink)}
.stat-lbl{font-size:11px;color:var(--slate);margin-top:3px}
/* GRID */
.dash-grid{display:grid;grid-template-columns:1fr 300px;gap:20px}
/* CARDS */
.card{background:#fff;border-radius:16px;border:1px solid rgba(0,0,0,.07);overflow:hidden;margin-bottom:18px}
.card-head{padding:16px 20px;border-bottom:1px solid rgba(0,0,0,.06);display:flex;align-items:center;justify-content:space-between}
.card-title{font-size:14px;font-weight:600;color:var(--ink)}
.card-link{font-size:12px;color:var(--em);text-decoration:none;font-weight:500}
/* RDV */
.rdv-list{padding:6px 8px}
.rdv-item{display:flex;align-items:center;gap:14px;padding:12px;border-radius:10px;transition:background .15s}
.rdv-item:hover{background:rgba(0,0,0,.02)}
.rdv-date-box{width:46px;height:50px;border-radius:10px;display:flex;flex-direction:column;align-items:center;justify-content:center;flex-shrink:0;background:rgba(11,122,94,.07);border:1px solid rgba(11,122,94,.15)}
.rdb-d{font-family:var(--mono);font-size:18px;font-weight:600;color:var(--em);line-height:1}
.rdb-m{font-size:9px;color:var(--slate);text-transform:uppercase;letter-spacing:.5px;margin-top:2px}
.rdv-date-box.past{background:rgba(0,0,0,.04);border-color:rgba(0,0,0,.07)}
.rdv-date-box.past .rdb-d{color:var(--slate)}
.rdv-info{flex:1}
.ri-doc{font-size:13px;font-weight:500;color:var(--ink);margin-bottom:3px}
.ri-meta{font-size:11px;color:var(--slate)}
.status-badge{padding:3px 9px;border-radius:100px;font-size:10px;font-weight:500;white-space:nowrap;flex-shrink:0}
.sb-ok{background:rgba(46,158,107,.1);color:var(--ok)}
.sb-warn{background:rgba(224,140,58,.1);color:var(--warn)}
.sb-done{background:rgba(0,0,0,.06);color:var(--slate)}
.sb-cancel{background:rgba(217,79,79,.1);color:var(--err)}
.rdv-btns{display:flex;gap:5px;flex-shrink:0}
.rb{padding:5px 10px;border-radius:6px;font-size:10px;font-family:var(--sans);cursor:pointer;border:1px solid rgba(0,0,0,.1);background:transparent;color:var(--slate);transition:all .2s}
.rb:hover{border-color:var(--em);color:var(--em)}
.rb.danger{border:none;background:none;cursor:pointer;font-family:var(--sans);font-size:10px;color:var(--err);padding:5px 10px}
.rb.danger:hover{text-decoration:underline}
.empty-msg{text-align:center;padding:28px;color:var(--slate);font-size:13px}
/* INFO */
.med-grid{display:grid;grid-template-columns:1fr 1fr;gap:10px;padding:16px}
.med-field{background:var(--cream);border-radius:8px;padding:12px}
.mf-lbl{font-size:9px;font-weight:600;color:var(--slate);text-transform:uppercase;letter-spacing:.8px;margin-bottom:5px}
.mf-val{font-size:13px;font-weight:500;color:var(--ink)}
/* QUICK ACTIONS */
.qa-list{padding:10px}
.qa-item{display:flex;align-items:center;gap:12px;padding:11px 10px;border-radius:10px;cursor:pointer;text-decoration:none;color:var(--ink);transition:background .15s}
.qa-item:hover{background:var(--cream)}
.qa-icon{width:36px;height:36px;border-radius:9px;background:rgba(11,122,94,.08);display:flex;align-items:center;justify-content:center;font-size:17px;flex-shrink:0}
.qa-title{font-size:13px;font-weight:500}
.qa-sub{font-size:11px;color:var(--slate);margin-top:1px}
.qa-arrow{margin-left:auto;color:var(--slate);font-size:12px}
/* NOTIFS */
.notif-list{padding:6px 10px}
.notif-item{display:flex;gap:10px;align-items:flex-start;padding:10px;border-radius:8px;transition:background .15s;text-decoration:none;color:inherit}
.notif-item:hover{background:rgba(0,0,0,.02)}
.notif-item.unread{background:rgba(11,122,94,.04)}
.ni-dot{width:7px;height:7px;border-radius:50%;flex-shrink:0;margin-top:5px}
.ni-dot.new{background:var(--em)}.ni-dot.read{background:rgba(0,0,0,.1)}
.ni-text{font-size:12px;color:var(--slate);line-height:1.5}
.ni-text strong{color:var(--ink)}
.ni-time{font-size:10px;color:rgba(107,128,153,.6);margin-top:2px}
@media(max-width:1100px){.dash-grid{grid-template-columns:1fr}.stats-grid{grid-template-columns:repeat(2,1fr)}}
@media(max-width:768px){.sidebar{transform:translateX(-100%)}.main{margin-left:0}.content{padding:16px 18px}}
</style>
<script>
  window.si = window.si || function () { (window.siq = window.siq || []).push(arguments); };
</script>
<script defer src="/_vercel/speed-insights/script.js"></script>
</head>
<body>

<!-- SIDEBAR -->
<aside class="sidebar">
  <a href="../index.html" class="sb-logo">
    <div class="sb-logo-mark">M</div>
    <span class="sb-logo-text">Medical<span>_RDV</span></span>
  </a>
  <div class="sb-user">
    <!-- Initiales du vrai utilisateur -->
    <div class="sb-ava"><?= mb_strtoupper(mb_substr($prenom,0,1) . mb_substr($nom,0,1)) ?></div>
    <div>
      <div class="sb-uname"><?= $prenom . ' ' . $nom ?></div>
      <div class="sb-urole">👤 Patient</div>
    </div>
  </div>
  <nav class="sb-nav">
    <div class="sb-section">
      <div class="sb-section-title">Principal</div>
      <div class="sb-item active"><span class="sb-icon">🏠</span> Tableau de bord</div>
      <a href="medecins.php" class="sb-item"><span class="sb-icon">🔍</span> Trouver un médecin</a>
      <div class="sb-item"><span class="sb-icon">📅</span> Mes rendez-vous
        <?php if (($stats['rdv_a_venir'] ?? 0) > 0): ?>
          <span class="sb-badge"><?= $stats['rdv_a_venir'] ?></span>
        <?php endif; ?>
      </div>
      <div class="sb-item"><span class="sb-icon">💊</span> Ordonnances</div>
      <div class="sb-item"><span class="sb-icon">💬</span> Messagerie</div>
    </div>
    <div class="sb-section">
      <div class="sb-section-title">Compte</div>
      <div class="sb-item"><span class="sb-icon">👤</span> Mon profil</div>
      <div class="sb-item"><span class="sb-icon">🔔</span> Notifications
        <?php if ($nb_nonlu > 0): ?>
          <span class="sb-badge"><?= $nb_nonlu ?></span>
        <?php endif; ?>
      </div>
      <div class="sb-item"><span class="sb-icon">⚙️</span> Paramètres</div>
    </div>
  </nav>
  <div class="sb-footer">
    <a href="logout.php" class="sb-item"><span class="sb-icon">🚪</span> Déconnexion</a>
  </div>
</aside>

<!-- MAIN -->
<div class="main">
  <div class="topbar">
    <div class="tb-title">Bonjour, <?= $prenom ?> 👋</div>
    <div class="tb-right">
      <a href="dashboard-patient.php?lire_notif=all" class="notif-btn" title="Notifications">
        🔔<?php if ($nb_nonlu > 0): ?><div class="nb-dot"></div><?php endif; ?>
      </a>
      <a href="medecins.php" class="btn-rdv">+ Prendre un RDV</a>
    </div>
  </div>

  <div class="content">

    <!-- Flash message -->
    <?php if (isset($_GET['msg']) && $_GET['msg'] === 'annule'): ?>
      <div class="flash flash-ok">✓ Rendez-vous annulé avec succès.</div>
    <?php endif; ?>

    <!-- STATS depuis MySQL -->
    <div class="stats-grid">
      <div class="stat-card sc1">
        <div class="stat-icon">📅</div>
        <div class="stat-val"><?= $stats['rdv_a_venir'] ?? 0 ?></div>
        <div class="stat-lbl">RDV à venir</div>
      </div>
      <div class="stat-card sc2">
        <div class="stat-icon">📋</div>
        <div class="stat-val"><?= $stats['total_rdv'] ?? 0 ?></div>
        <div class="stat-lbl">Consultations totales</div>
      </div>
      <div class="stat-card sc3">
        <div class="stat-icon">👨‍⚕️</div>
        <div class="stat-val"><?= $stats['medecins_consultes'] ?? 0 ?></div>
        <div class="stat-lbl">Médecins consultés</div>
      </div>
      <div class="stat-card sc4">
        <div class="stat-icon">✅</div>
        <div class="stat-val"><?= $stats['consultations_terminees'] ?? 0 ?></div>
        <div class="stat-lbl">Consultations terminées</div>
      </div>
    </div>

    <div class="dash-grid">
      <div>

        <!-- RDV À VENIR depuis MySQL -->
        <div class="card">
          <div class="card-head">
            <span class="card-title">Prochains rendez-vous</span>
            <a href="#" class="card-link">Voir tous →</a>
          </div>
          <div class="rdv-list">
            <?php if (empty($rdvAVenir)): ?>
              <div class="empty-msg">
                Aucun rendez-vous à venir.<br>
                <a href="medecins.php" style="color:var(--em);font-weight:500">Prendre un rendez-vous →</a>
              </div>
            <?php else: ?>
              <?php foreach ($rdvAVenir as $rdv):
                $dt    = new DateTime($rdv['date_rdv']);
                $jour  = $dt->format('d');
                $moisAb= $mois[(int)$dt->format('n')];
                [$label, $class] = statusLabel($rdv['statut']);
                $lieu  = $rdv['type_rdv'] === 'teleconsultation' ? '📹 Téléconsultation' : '📍 ' . htmlspecialchars($rdv['cabinet_ville'] ?? '');
              ?>
              <div class="rdv-item">
                <div class="rdv-date-box">
                  <div class="rdb-d"><?= $jour ?></div>
                  <div class="rdb-m"><?= $moisAb ?></div>
                </div>
                <div class="rdv-info">
                  <div class="ri-doc">
                    👨‍⚕️ Dr. <?= htmlspecialchars($rdv['med_prenom'] . ' ' . $rdv['med_nom']) ?>
                  </div>
                  <div class="ri-meta">
                    <?= htmlspecialchars($rdv['specialite']) ?> ·
                    <?= formatHeure($rdv['heure_rdv']) ?> ·
                    <?= $lieu ?>
                  </div>
                </div>
                <span class="status-badge <?= $class ?>"><?= $label ?></span>
                <div class="rdv-btns">
                  <button class="rb">Détails</button>
                  <form method="POST" style="display:inline"
                        onsubmit="return confirm('Annuler ce rendez-vous ?')">
                    <input type="hidden" name="rdv_id" value="<?= $rdv['id'] ?>">
                    <button type="submit" name="annuler_rdv" class="rb danger">Annuler</button>
                  </form>
                </div>
              </div>
              <?php endforeach; ?>
            <?php endif; ?>
          </div>
        </div>

        <!-- HISTORIQUE depuis MySQL -->
        <div class="card">
          <div class="card-head">
            <span class="card-title">Historique des consultations</span>
            <a href="#" class="card-link">Voir tout →</a>
          </div>
          <div class="rdv-list">
            <?php if (empty($historique)): ?>
              <div class="empty-msg">Aucune consultation dans l'historique.</div>
            <?php else: ?>
              <?php foreach ($historique as $rdv):
                $dt    = new DateTime($rdv['date_rdv']);
                $jour  = $dt->format('d');
                $moisAb= $mois[(int)$dt->format('n')];
                [$label, $class] = statusLabel($rdv['statut']);
              ?>
              <div class="rdv-item">
                <div class="rdv-date-box past">
                  <div class="rdb-d"><?= $jour ?></div>
                  <div class="rdb-m"><?= $moisAb ?></div>
                </div>
                <div class="rdv-info">
                  <div class="ri-doc">
                    👨‍⚕️ Dr. <?= htmlspecialchars($rdv['med_prenom'] . ' ' . $rdv['med_nom']) ?>
                  </div>
                  <div class="ri-meta">
                    <?= htmlspecialchars($rdv['specialite']) ?> ·
                    <?= formatHeure($rdv['heure_rdv']) ?>
                  </div>
                </div>
                <span class="status-badge <?= $class ?>"><?= $label ?></span>
              </div>
              <?php endforeach; ?>
            <?php endif; ?>
          </div>
        </div>

        <!-- INFOS PATIENT depuis MySQL -->
        <div class="card">
          <div class="card-head">
            <span class="card-title">Mes informations personnelles</span>
            <a href="#" class="card-link">Modifier</a>
          </div>
          <div class="med-grid">
            <div class="med-field">
              <div class="mf-lbl">Nom complet</div>
              <div class="mf-val"><?= htmlspecialchars($patient['prenom'] . ' ' . $patient['nom']) ?></div>
            </div>
            <div class="med-field">
              <div class="mf-lbl">Email</div>
              <div class="mf-val"><?= htmlspecialchars($patient['email']) ?></div>
            </div>
            <div class="med-field">
              <div class="mf-lbl">Téléphone</div>
              <div class="mf-val"><?= htmlspecialchars($patient['telephone'] ?: '—') ?></div>
            </div>
            <div class="med-field">
              <div class="mf-lbl">Ville</div>
              <div class="mf-val"><?= htmlspecialchars($patient['ville'] ?: '—') ?></div>
            </div>
            <div class="med-field">
              <div class="mf-lbl">Date de naissance</div>
              <div class="mf-val">
                <?= $patient['date_naissance'] ? formatDate($patient['date_naissance'], $mois) : '—' ?>
              </div>
            </div>
            <div class="med-field">
              <div class="mf-lbl">Membre depuis</div>
              <div class="mf-val"><?= formatDate($patient['date_creation'], $mois) ?></div>
            </div>
          </div>
        </div>

      </div><!-- /col gauche -->

      <!-- COLONNE DROITE -->
      <div>

        <!-- ACTIONS RAPIDES -->
        <div class="card">
          <div class="card-head"><span class="card-title">Actions rapides</span></div>
          <div class="qa-list">
            <a href="medecins.php" class="qa-item">
              <div class="qa-icon">🔍</div>
              <div><div class="qa-title">Trouver un médecin</div><div class="qa-sub">Parcourir les spécialistes</div></div>
              <span class="qa-arrow">→</span>
            </a>
            <div class="qa-item">
              <div class="qa-icon">💊</div>
              <div><div class="qa-title">Mes ordonnances</div><div class="qa-sub">Consulter mes prescriptions</div></div>
              <span class="qa-arrow">→</span>
            </div>
            <a href="logout.php" class="qa-item">
              <div class="qa-icon">🚪</div>
              <div><div class="qa-title">Déconnexion</div><div class="qa-sub">Quitter mon espace</div></div>
              <span class="qa-arrow">→</span>
            </a>
          </div>
        </div>

        <!-- NOTIFICATIONS depuis MySQL -->
        <div class="card">
          <div class="card-head">
            <span class="card-title">Notifications</span>
            <a href="dashboard-patient.php?lire_notif=all" class="card-link">Tout lire</a>
          </div>
          <div class="notif-list">
            <?php if (empty($notifs)): ?>
              <div class="empty-msg">Aucune notification.</div>
            <?php else: ?>
              <?php foreach ($notifs as $notif): ?>
              <a href="dashboard-patient.php?lire_notif=<?= $notif['id'] ?>"
                 class="notif-item <?= !$notif['lu'] ? 'unread' : '' ?>">
                <div class="ni-dot <?= !$notif['lu'] ? 'new' : 'read' ?>"></div>
                <div>
                  <div class="ni-text">
                    <strong><?= htmlspecialchars($notif['titre']) ?></strong><br>
                    <?= htmlspecialchars($notif['message']) ?>
                  </div>
                  <div class="ni-time">
                    <?= (new DateTime($notif['date_creation']))->format('d/m/Y H:i') ?>
                  </div>
                </div>
              </a>
              <?php endforeach; ?>
            <?php endif; ?>
          </div>
        </div>

      </div><!-- /col droite -->
    </div><!-- /dash-grid -->
  </div><!-- /content -->
</div><!-- /main -->

</body>
</html>