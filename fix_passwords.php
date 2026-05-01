<?php
// Script pour corriger les mots de passe des comptes démo
// À placer dans C:\xampp\htdocs\Medical_RDV\fix_passwords.php
// Ouvrir : http://localhost/Medical_RDV/fix_passwords.php

try {
    $pdo = new PDO("mysql:host=localhost;dbname=medical_rdv;charset=utf8mb4",
        'root', '',
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
         PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
    echo "<h2 style='font-family:sans-serif;color:green'>✅ Connexion BDD OK</h2>";
    echo "<pre style='font-family:monospace;font-size:13px'>";
    
    // Définir les vrais hash bcrypt pour chaque compte
    $comptes = [
        ['email' => 'aminata.d@email.sn',          'mdp' => 'Patient@2025'],
        ['email' => 'mlô@gmail.com',                'mdp' => 'Patient@2025'],
        ['email' => 'smbaye@outlook.com',           'mdp' => 'Patient@2025'],
        ['email' => 'kseck@email.sn',               'mdp' => 'Patient@2025'],
        ['email' => 'bniang@outlook.com',           'mdp' => 'Patient@2025'],
        ['email' => 'mdiallo@clinique-dakar.sn',   'mdp' => 'Medecin@2025'],
        ['email' => 'fndiaye@dermo-thies.sn',      'mdp' => 'Medecin@2025'],
        ['email' => 'isow@cardio-ziguinchor.sn',   'mdp' => 'Medecin@2025'],
        ['email' => 'adiop@pediatrie-dakar.sn',    'mdp' => 'Medecin@2025'],
        ['email' => 'msarr@ophtalmo-mbour.sn',     'mdp' => 'Medecin@2025'],
        ['email' => 'mba@gyneco-dakar.sn',          'mdp' => 'Medecin@2025'],
        ['email' => 'cfall@neuro-kaolack.sn',      'mdp' => 'Medecin@2025'],
        ['email' => 'rgueye@medgen-saintlouis.sn', 'mdp' => 'Medecin@2025'],
        ['email' => 'admin@medical-rdv.sn',        'mdp' => 'Admin@2025'],
    ];
    
    $stmt = $pdo->prepare("UPDATE utilisateurs SET mot_de_passe = ? WHERE email = ?");
    
    foreach ($comptes as $c) {
        $hash = password_hash($c['mdp'], PASSWORD_BCRYPT, ['cost' => 10]);
        $stmt->execute([$hash, $c['email']]);
        $nb = $stmt->rowCount();
        
        // Vérification immédiate
        $check = $pdo->prepare("SELECT mot_de_passe FROM utilisateurs WHERE email = ?");
        $check->execute([$c['email']]);
        $row = $check->fetch();
        $ok  = $row && password_verify($c['mdp'], $row['mot_de_passe']);
        
        echo ($ok ? "✅" : "❌") . " {$c['email']} → {$c['mdp']} " . ($nb ? "(mis à jour)" : "(email non trouvé)") . "\n";
    }
    
    echo "\n";
    echo "====================================\n";
    echo "Liste de tous les utilisateurs en BDD :\n";
    echo "====================================\n";
    $all = $pdo->query("SELECT email, role, statut FROM utilisateurs ORDER BY role, email")->fetchAll();
    foreach ($all as $u) {
        echo "[{$u['role']}] [{$u['statut']}] {$u['email']}\n";
    }
    echo "</pre>";
    echo "<p style='font-family:sans-serif;color:green;font-size:14px'>✅ Mots de passe corrigés ! Supprimez ce fichier après utilisation.</p>";
    echo "<p><a href='pages/login.php' style='font-family:sans-serif'>→ Aller à la page de connexion</a></p>";
    
} catch (PDOException $e) {
    echo "<p style='color:red;font-family:sans-serif'>❌ Erreur : " . htmlspecialchars($e->getMessage()) . "</p>";
    echo "<p style='font-family:sans-serif'>Vérifiez que MySQL est démarré et que la base medical_rdv existe (importez database.sql).</p>";
}