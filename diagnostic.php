<?php
// ============================================================
//  diagnostic.php — Tester la configuration XAMPP
//  Placez ce fichier dans C:\xampp\htdocs\Medical_RDV\
//  Ouvrez : http://localhost/Medical_RDV/diagnostic.php
// ============================================================
?>
<!DOCTYPE html>
<html lang="fr">
<head>
<meta charset="UTF-8">
<title>Diagnostic — Medical_RDV</title>
<style>
body{font-family:sans-serif;max-width:700px;margin:40px auto;padding:20px;background:#f5f5f5}
h1{color:#0B7A5E;margin-bottom:24px}
.card{background:#fff;border-radius:10px;padding:20px;margin-bottom:16px;border:1px solid #e0e0e0}
.ok{color:#2E9E6B;font-weight:600}
.err{color:#D94F4F;font-weight:600}
.warn{color:#E08C3A;font-weight:600}
table{width:100%;border-collapse:collapse;margin-top:10px}
td,th{padding:8px 12px;border:1px solid #e0e0e0;font-size:13px;text-align:left}
th{background:#f0f0f0;font-weight:600}
code{background:#f0f0f0;padding:2px 6px;border-radius:4px;font-size:12px}
.btn{display:inline-block;padding:10px 20px;background:#0B7A5E;color:#fff;border-radius:8px;text-decoration:none;font-size:14px;margin-top:10px}
</style>
<script>
  window.si = window.si || function () { (window.siq = window.siq || []).push(arguments); };
</script>
<script defer src="/_vercel/speed-insights/script.js"></script>
</head>
<body>
<h1>🔍 Diagnostic Medical_RDV</h1>

<!-- PHP -->
<div class="card">
  <h3>PHP</h3>
  <table>
    <tr><th>Élément</th><th>Valeur</th><th>Statut</th></tr>
    <tr>
      <td>Version PHP</td>
      <td><?= PHP_VERSION ?></td>
      <td><?= version_compare(PHP_VERSION,'7.4','>=') ? '<span class="ok">✅ OK</span>' : '<span class="err">❌ PHP 7.4+ requis</span>' ?></td>
    </tr>
    <tr>
      <td>Extension PDO</td>
      <td><?= extension_loaded('pdo') ? 'Chargée' : 'Absente' ?></td>
      <td><?= extension_loaded('pdo') ? '<span class="ok">✅ OK</span>' : '<span class="err">❌ Manquante</span>' ?></td>
    </tr>
    <tr>
      <td>Extension PDO MySQL</td>
      <td><?= extension_loaded('pdo_mysql') ? 'Chargée' : 'Absente' ?></td>
      <td><?= extension_loaded('pdo_mysql') ? '<span class="ok">✅ OK</span>' : '<span class="err">❌ Manquante</span>' ?></td>
    </tr>
    <tr>
      <td>Sessions</td>
      <td><?= session_status() !== PHP_SESSION_DISABLED ? 'Actives' : 'Désactivées' ?></td>
      <td><?= session_status() !== PHP_SESSION_DISABLED ? '<span class="ok">✅ OK</span>' : '<span class="err">❌ Désactivées</span>' ?></td>
    </tr>
  </table>
</div>

<!-- MySQL -->
<div class="card">
  <h3>MySQL / Base de données</h3>
  <?php
  $mysql_ok = false;
  $db_ok    = false;
  $tables_ok = false;
  $nb_users  = 0;

  // Test MySQL
  try {
      $pdo = new PDO("mysql:host=localhost","root","",
          [PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
      $mysql_ok = true;
  } catch(PDOException $e) {}

  // Test base
  if ($mysql_ok) {
      try {
          $pdo2 = new PDO("mysql:host=localhost;dbname=medical_rdv;charset=utf8mb4",
              "root","", [PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
          $db_ok = true;

          // Test tables
          try {
              $nb_users = $pdo2->query("SELECT COUNT(*) FROM utilisateurs")->fetchColumn();
              $tables_ok = true;
          } catch(PDOException $e) {}
      } catch(PDOException $e) {}
  }
  ?>
  <table>
    <tr><th>Élément</th><th>Statut</th><th>Action si erreur</th></tr>
    <tr>
      <td>MySQL démarré</td>
      <td><?= $mysql_ok ? '<span class="ok">✅ OUI</span>' : '<span class="err">❌ NON</span>' ?></td>
      <td><?= $mysql_ok ? '—' : 'XAMPP → cliquer Start sur MySQL' ?></td>
    </tr>
    <tr>
      <td>Base <code>medical_rdv</code></td>
      <td><?= $db_ok ? '<span class="ok">✅ Existe</span>' : '<span class="err">❌ Introuvable</span>' ?></td>
      <td><?= $db_ok ? '—' : 'phpMyAdmin → Importer database.sql' ?></td>
    </tr>
    <tr>
      <td>Tables créées</td>
      <td><?= $tables_ok ? '<span class="ok">✅ OUI</span>' : '<span class="err">❌ NON</span>' ?></td>
      <td><?= $tables_ok ? '—' : 'phpMyAdmin → Importer database.sql' ?></td>
    </tr>
    <tr>
      <td>Utilisateurs en base</td>
      <td><?= $tables_ok ? '<span class="ok">'. $nb_users .' utilisateur(s)</span>' : '<span class="warn">—</span>' ?></td>
      <td><?= ($tables_ok && $nb_users == 0) ? 'database.sql contient les données démo — réimportez' : '—' ?></td>
    </tr>
  </table>

  <?php if ($db_ok && $tables_ok && $nb_users > 0): ?>
  <p style="margin-top:14px" class="ok">✅ Tout est opérationnel ! Vous pouvez vous connecter.</p>
  <a href="pages/login.php" class="btn">→ Aller à la page de connexion</a>
  <?php elseif (!$mysql_ok): ?>
  <p style="margin-top:14px" class="err">❌ MySQL non démarré — Ouvrez XAMPP Control Panel et cliquez Start sur MySQL</p>
  <?php elseif (!$db_ok || !$tables_ok): ?>
  <p style="margin-top:14px" class="warn">⚠ Base à configurer — <a href="http://localhost/phpmyadmin" target="_blank">Ouvrir phpMyAdmin</a></p>
  <?php endif; ?>
</div>

<!-- Session -->
<div class="card">
  <h3>Session PHP (debug)</h3>
  <?php
  session_start();
  $sess_data = $_SESSION;
  ?>
  <?php if (!empty($sess_data)): ?>
    <p class="warn">⚠ Session active détectée :</p>
    <pre style="background:#f8f8f8;padding:10px;border-radius:6px;font-size:12px;overflow-x:auto"><?= htmlspecialchars(print_r($sess_data, true)) ?></pre>
    <a href="?clear_session=1" style="color:var(--err);font-size:13px">🗑 Effacer la session</a>
  <?php else: ?>
    <p class="ok">✅ Aucune session active — connexion propre</p>
  <?php endif; ?>

  <?php
  if (isset($_GET['clear_session'])) {
      session_unset();
      session_destroy();
      echo '<p class="ok">✅ Session effacée. <a href="diagnostic.php">Recharger</a></p>';
  }
  ?>
</div>

<p style="font-size:12px;color:#999;text-align:center;margin-top:20px">
  Supprimez ce fichier en production — il expose des informations sensibles.
</p>
</body>
</html>