<?php
// ============================================================
//  medecins.php — Annuaire des médecins depuis MySQL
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

$pdo  = getDB();
$q    = trim($_GET['q']    ?? '');
$ville= trim($_GET['ville'] ?? '');
$spec = trim($_GET['spec']  ?? '');
$tele = isset($_GET['tele']) && $_GET['tele'] === '1';
$tri  = $_GET['tri'] ?? 'note';

// Charger les spécialités pour le filtre
$specialites = $pdo->query("SELECT id, nom FROM specialites WHERE actif=1 ORDER BY nom")->fetchAll();

// Requête principale
$sql = "SELECT m.id, m.tarif_consultation, m.teleconsultation, m.note_moyenne,
               m.nb_avis, m.cabinet_ville, m.cabinet_adresse, m.secteur, m.langues,
               u.prenom, u.nom, u.photo_url,
               s.nom AS specialite, s.icone AS spec_icone
        FROM medecins m
        JOIN utilisateurs u ON u.id = m.utilisateur_id
        JOIN specialites s  ON s.id = m.specialite_id
        WHERE u.statut = 'actif'";
$params = [];

if ($q) {
    $sql .= " AND (u.prenom LIKE ? OR u.nom LIKE ? OR s.nom LIKE ?)";
    $like = "%$q%"; $params = array_merge($params, [$like, $like, $like]);
}
if ($ville) { $sql .= " AND m.cabinet_ville LIKE ?"; $params[] = "%$ville%"; }
if ($spec)  { $sql .= " AND s.nom = ?"; $params[] = $spec; }
if ($tele)  { $sql .= " AND m.teleconsultation = 1"; }

$sql .= match($tri) {
    'prix_asc'  => " ORDER BY m.tarif_consultation ASC",
    'prix_desc' => " ORDER BY m.tarif_consultation DESC",
    default     => " ORDER BY m.note_moyenne DESC, m.nb_avis DESC",
};

$stmtM = $pdo->prepare($sql);
$stmtM->execute($params);
$medecins = $stmtM->fetchAll();

// Villes disponibles
$villes = $pdo->query("SELECT DISTINCT cabinet_ville FROM medecins WHERE cabinet_ville IS NOT NULL AND cabinet_ville != '' ORDER BY cabinet_ville")->fetchAll(PDO::FETCH_COLUMN);

function formatFCFA(int $n): string {
    return number_format($n, 0, ',', ' ') . ' FCFA';
}
?>
<!DOCTYPE html>
<html lang="fr">
<head>
<meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1.0">
<meta name="description" content="Trouvez votre médecin spécialiste au Sénégal — Medical_RDV">
<title>Médecins — Medical_RDV Sénégal</title>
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
.nav-r{display:flex;gap:10px;align-items:center}
.btn-o{padding:8px 20px;border-radius:8px;border:1.5px solid rgba(0,0,0,.12);background:transparent;color:var(--ink);font-family:var(--sans);font-size:13px;cursor:pointer;text-decoration:none;transition:all .2s}
.btn-o:hover{border-color:var(--em);color:var(--em)}
.btn-f{padding:8px 20px;border-radius:8px;background:var(--em);border:none;color:#fff;font-family:var(--sans);font-size:13px;font-weight:500;cursor:pointer;text-decoration:none}
.search-hero{background:linear-gradient(135deg,var(--ink) 0%,#0D2035 100%);padding:48px 60px;position:relative;overflow:hidden}
.sh-bg{position:absolute;inset:0;background:radial-gradient(ellipse 60% 80% at 30% 50%,rgba(11,122,94,.18),transparent 60%)}
.sh-inner{max-width:1200px;margin:0 auto;position:relative;z-index:1}
.sh-title{font-family:var(--serif);font-size:clamp(28px,3.5vw,44px);font-weight:300;color:#fff;letter-spacing:-.03em;margin-bottom:6px}
.sh-title em{font-style:italic;color:var(--em-xl)}
.sh-sub{font-size:14px;color:rgba(255,255,255,.45);margin-bottom:28px}
.search-form{display:flex;gap:10px;flex-wrap:wrap}
.s-inp{flex:1;min-width:220px;padding:13px 14px 13px 44px;background:rgba(255,255,255,.08);border:1px solid rgba(255,255,255,.15);border-radius:10px;color:#fff;font-family:var(--sans);font-size:14px;transition:all .2s;outline:none;position:relative}
.s-inp:focus{border-color:var(--em-xl);background:rgba(255,255,255,.1)}
.s-inp::placeholder{color:rgba(255,255,255,.35)}
.s-sel{padding:13px 16px;background:rgba(255,255,255,.08);border:1px solid rgba(255,255,255,.15);border-radius:10px;color:#fff;font-family:var(--sans);font-size:14px;outline:none;cursor:pointer;min-width:170px}
.s-sel option{background:#1A2530;color:#fff}
.btn-search{padding:13px 28px;border-radius:10px;background:linear-gradient(135deg,var(--em),var(--em-xl));border:none;color:#fff;font-family:var(--sans);font-size:14px;font-weight:500;cursor:pointer;white-space:nowrap}
.page-body{max-width:1200px;margin:0 auto;padding:32px 60px;display:grid;grid-template-columns:260px 1fr;gap:28px}
.filters{position:sticky;top:80px;align-self:start}
.filter-block{background:#fff;border-radius:14px;border:1px solid rgba(0,0,0,.07);overflow:hidden;margin-bottom:12px}
.fb-head{padding:12px 16px;border-bottom:1px solid rgba(0,0,0,.06);font-size:13px;font-weight:600;color:var(--ink)}
.fb-body{padding:12px 16px}
.filter-opt{display:flex;align-items:center;gap:8px;padding:5px 0;font-size:13px;color:var(--slate)}
.filter-opt input[type=checkbox]{accent-color:var(--em);width:15px;height:15px;cursor:pointer}
.filter-opt label{cursor:pointer}
.results-top{display:flex;align-items:center;justify-content:space-between;margin-bottom:18px;flex-wrap:wrap;gap:10px}
.results-count{font-size:14px;color:var(--slate)}
.results-count strong{color:var(--ink)}
.sort-sel{padding:8px 14px;border-radius:8px;background:#fff;border:1px solid rgba(0,0,0,.1);color:var(--ink);font-family:var(--sans);font-size:13px;outline:none;cursor:pointer}
.doctors-list{display:flex;flex-direction:column;gap:16px}
.doc-card{background:#fff;border-radius:18px;border:1px solid rgba(0,0,0,.07);display:flex;gap:20px;padding:24px;transition:all .3s;text-decoration:none;color:var(--ink)}
.doc-card:hover{border-color:rgba(11,122,94,.3);box-shadow:0 10px 36px rgba(0,0,0,.08);transform:translateY(-2px)}
.doc-ava{width:68px;height:68px;border-radius:50%;background:linear-gradient(135deg,#1D4E89,#4A90D9);display:flex;align-items:center;justify-content:center;font-size:18px;font-weight:700;color:#fff;flex-shrink:0;border:2px solid rgba(0,0,0,.06)}
.doc-info{flex:1}
.doc-name{font-family:var(--serif);font-size:20px;font-weight:600;color:var(--ink);margin-bottom:3px}
.doc-spec{font-size:12px;color:var(--em);font-weight:500;text-transform:uppercase;letter-spacing:.5px;margin-bottom:10px}
.doc-tags{display:flex;gap:6px;flex-wrap:wrap;margin-bottom:10px}
.tag{padding:3px 10px;border-radius:100px;font-size:11px;border:1px solid rgba(0,0,0,.1);color:var(--slate)}
.tag.em{background:rgba(11,122,94,.07);border-color:rgba(11,122,94,.2);color:var(--em)}
.doc-meta{display:flex;gap:16px;flex-wrap:wrap}
.dm{font-size:12px;color:var(--slate);display:flex;align-items:center;gap:4px}
.stars{color:var(--gold)}
.doc-side{display:flex;flex-direction:column;align-items:flex-end;gap:10px;min-width:140px}
.doc-price{font-family:var(--serif);font-size:18px;font-weight:600;color:var(--ink)}
.doc-price-lbl{font-size:10px;color:var(--slate);margin-top:-2px;text-align:right}
.next-slot{font-size:11px;color:var(--em);font-weight:500;background:rgba(11,122,94,.07);border:1px solid rgba(11,122,94,.2);border-radius:8px;padding:6px 10px;text-align:center;width:100%}
.btn-rdv{padding:9px 18px;border-radius:8px;background:linear-gradient(135deg,var(--em),var(--em-xl));border:none;color:#fff;font-family:var(--sans);font-size:13px;font-weight:500;cursor:pointer;width:100%;transition:all .2s;text-decoration:none;text-align:center;display:block}
.btn-rdv:hover{box-shadow:0 4px 14px rgba(11,122,94,.3)}
.empty{text-align:center;padding:60px 20px;background:#fff;border-radius:18px;border:1px solid rgba(0,0,0,.07)}
.empty h3{font-family:var(--serif);font-size:22px;margin-bottom:8px}
.empty p{font-size:14px;color:var(--slate)}
@media(max-width:1000px){.page-body{grid-template-columns:1fr;padding:24px}.filters{position:static}.search-hero{padding:36px 24px}.nav{padding:0 20px}}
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

<div class="search-hero">
  <div class="sh-bg"></div>
  <div class="sh-inner">
    <h1 class="sh-title">Trouvez votre <em>spécialiste</em></h1>
    <p class="sh-sub"><?= count($medecins) ?> médecin<?= count($medecins)>1?'s':'' ?> disponible<?= count($medecins)>1?'s':'' ?> au Sénégal</p>
    <form method="GET" class="search-form">
      <input class="s-inp" name="q" placeholder="🔍 Nom, spécialité…"
             value="<?= htmlspecialchars($q) ?>" style="padding-left:16px">
      <select class="s-sel" name="ville">
        <option value="">📍 Toutes les villes</option>
        <?php foreach ($villes as $v): ?>
          <option value="<?= htmlspecialchars($v) ?>" <?= $ville===$v?'selected':'' ?>><?= htmlspecialchars($v) ?></option>
        <?php endforeach; ?>
      </select>
      <select class="s-sel" name="spec">
        <option value="">🩺 Toutes spécialités</option>
        <?php foreach ($specialites as $sp): ?>
          <option value="<?= htmlspecialchars($sp['nom']) ?>" <?= $spec===$sp['nom']?'selected':'' ?>><?= htmlspecialchars($sp['nom']) ?></option>
        <?php endforeach; ?>
      </select>
      <button type="submit" class="btn-search">Rechercher</button>
    </form>
  </div>
</div>

<div class="page-body">
  <!-- FILTRES -->
  <aside class="filters">
    <div class="filter-block">
      <div class="fb-head">Type de consultation</div>
      <div class="fb-body">
        <form method="GET" id="filterForm">
          <input type="hidden" name="q" value="<?= htmlspecialchars($q) ?>">
          <input type="hidden" name="ville" value="<?= htmlspecialchars($ville) ?>">
          <input type="hidden" name="spec" value="<?= htmlspecialchars($spec) ?>">
          <input type="hidden" name="tri" value="<?= htmlspecialchars($tri) ?>">
          <div class="filter-opt">
            <input type="checkbox" id="tele" name="tele" value="1" <?= $tele?'checked':'' ?> onchange="document.getElementById('filterForm').submit()">
            <label for="tele">📹 Téléconsultation uniquement</label>
          </div>
        </form>
      </div>
    </div>
    <div class="filter-block">
      <div class="fb-head">Spécialités</div>
      <div class="fb-body">
        <div class="filter-opt"><a href="medecins.php?spec=" style="color:var(--em);font-size:12px;text-decoration:none">Toutes les spécialités</a></div>
        <?php foreach ($specialites as $sp): ?>
        <div class="filter-opt">
          <a href="medecins.php?spec=<?= urlencode($sp['nom']) ?>"
             style="color:<?= $spec===$sp['nom']?'var(--em)':'var(--slate)' ?>;font-size:12px;text-decoration:none;font-weight:<?= $spec===$sp['nom']?'600':'300' ?>">
            <?= htmlspecialchars($sp['nom']) ?>
          </a>
        </div>
        <?php endforeach; ?>
      </div>
    </div>
  </aside>

  <!-- RÉSULTATS -->
  <div>
    <div class="results-top">
      <p class="results-count"><strong><?= count($medecins) ?></strong> médecin<?= count($medecins)>1?'s':'' ?> trouvé<?= count($medecins)>1?'s':'' ?></p>
      <form method="GET">
        <input type="hidden" name="q"     value="<?= htmlspecialchars($q) ?>">
        <input type="hidden" name="ville" value="<?= htmlspecialchars($ville) ?>">
        <input type="hidden" name="spec"  value="<?= htmlspecialchars($spec) ?>">
        <?php if ($tele): ?><input type="hidden" name="tele" value="1"><?php endif; ?>
        <select class="sort-sel" name="tri" onchange="this.form.submit()">
          <option value="note"      <?= $tri==='note'     ?'selected':'' ?>>Meilleure note</option>
          <option value="prix_asc"  <?= $tri==='prix_asc' ?'selected':'' ?>>Prix croissant</option>
          <option value="prix_desc" <?= $tri==='prix_desc'?'selected':'' ?>>Prix décroissant</option>
        </select>
      </form>
    </div>

    <?php if (empty($medecins)): ?>
    <div class="empty">
      <h3>Aucun médecin trouvé</h3>
      <p>Essayez de modifier vos critères de recherche.</p>
    </div>
    <?php else: ?>
    <div class="doctors-list">
      <?php foreach ($medecins as $med):
        $initials = mb_strtoupper(mb_substr($med['prenom'],0,1).mb_substr($med['nom'],0,1));
        $bgColors = ['#1D4E89','#5B2C9B','#0B5C35','#8B1C5B','#1A3550','#2A5C1A'];
        $bg       = $bgColors[crc32($med['prenom'].$med['nom']) % count($bgColors)];
        $noteStars= str_repeat('★', round($med['note_moyenne'])) . str_repeat('☆', 5 - round($med['note_moyenne']));
      ?>
      <a href="medecin-profil.php?id=<?= $med['id'] ?>" class="doc-card">
        <div class="doc-ava" style="background:<?= $bg ?>"><?= $initials ?></div>
        <div class="doc-info">
          <div class="doc-name">Dr. <?= htmlspecialchars($med['prenom'].' '.$med['nom']) ?></div>
          <div class="doc-spec"><?= htmlspecialchars($med['spec_icone'].' '.$med['specialite']) ?></div>
          <div class="doc-tags">
            <span class="tag">📍 Présentiel</span>
            <?php if ($med['teleconsultation']): ?><span class="tag em">📹 Téléconsultation</span><?php endif; ?>
            <span class="tag"><?= htmlspecialchars(ucfirst(str_replace('_',' ',$med['secteur']))) ?></span>
            <?php foreach (explode(',', $med['langues'] ?? 'Français') as $lang): ?>
            <span class="tag">🗣 <?= htmlspecialchars(trim($lang)) ?></span>
            <?php endforeach; ?>
          </div>
          <div class="doc-meta">
            <div class="dm"><span class="stars"><?= $noteStars ?></span>&nbsp;<?= number_format($med['note_moyenne'],1) ?>&nbsp;<span style="opacity:.5">(<?= $med['nb_avis'] ?> avis)</span></div>
            <div class="dm">📍 <?= htmlspecialchars($med['cabinet_ville'] ?? '') ?></div>
            <div class="dm">💰 <?= formatFCFA($med['tarif_consultation']) ?></div>
          </div>
        </div>
        <div class="doc-side">
          <div>
            <div class="doc-price"><?= number_format($med['tarif_consultation'],0,',',' ') ?></div>
            <div class="doc-price-lbl">FCFA / consultation</div>
          </div>
          <div class="next-slot">📅 Disponible</div>
          <span class="btn-rdv">Prendre rendez-vous</span>
        </div>
      </a>
      <?php endforeach; ?>
    </div>
    <?php endif; ?>
  </div>
</div>

</body>
</html>