<?php
// ============================================================
//  Medical_RDV Sénégal — Configuration base de données
// ============================================================

define('DB_HOST',     'localhost');
define('DB_NAME',     'medical_rdv');
define('DB_USER',     'root');       // Utilisateur XAMPP par défaut
define('DB_PASS',     '');           // Mot de passe XAMPP par défaut (vide)
define('DB_CHARSET',  'utf8mb4');

define('SITE_URL',    'http://localhost/Medical_RDV');
define('SITE_NOM',    'Medical_RDV Sénégal');
define('SESSION_NOM', 'medical_rdv_session');

// Durée session : 2 heures
define('SESSION_DUREE', 7200);

// Clé secrète JWT (changez en production !)
define('SECRET_KEY', 'medical_rdv_sn_secret_2025_!@#');

/**
 * Connexion PDO — retourne l'instance unique (singleton)
 */
function getDB(): PDO {
    static $pdo = null;
    if ($pdo === null) {
        $dsn = "mysql:host=" . DB_HOST
             . ";dbname=" . DB_NAME
             . ";charset=" . DB_CHARSET;
        try {
            $pdo = new PDO($dsn, DB_USER, DB_PASS, [
                PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES   => false,
            ]);
        } catch (PDOException $e) {
            http_response_code(500);
            die(json_encode([
                'success' => false,
                'message' => 'Erreur connexion base de données : ' . $e->getMessage()
            ]));
        }
    }
    return $pdo;
}