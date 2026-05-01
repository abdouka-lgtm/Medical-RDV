<?php
// ============================================================
//  API : Authentification (login + register)
//  POST /api/auth.php?action=login
//  POST /api/auth.php?action=register
//  POST /api/auth.php?action=logout
//  GET  /api/auth.php?action=me
// ============================================================
require_once __DIR__ . '/../includes/helpers.php';

startSession();
$action = $_GET['action'] ?? $_POST['action'] ?? '';
$input  = json_decode(file_get_contents('php://input'), true) ?? $_POST;

switch ($action) {

    // ── LOGIN ─────────────────────────────────────────────────
    case 'login':
        $email    = sanitize($input['email']    ?? '');
        $password = $input['mot_de_passe']       ?? $input['password'] ?? '';
        $role     = sanitize($input['role']      ?? 'patient');

        if (!$email || !$password) {
            jsonError('Email et mot de passe requis.');
        }
        if (!validateEmail($email)) {
            jsonError('Adresse email invalide.');
        }

        $pdo  = getDB();
        $stmt = $pdo->prepare("
            SELECT u.*, m.id AS medecin_id, m.tarif_consultation, m.teleconsultation
            FROM utilisateurs u
            LEFT JOIN medecins m ON m.utilisateur_id = u.id
            WHERE u.email = ? AND u.role = ?
            LIMIT 1
        ");
        $stmt->execute([$email, $role]);
        $user = $stmt->fetch();

        if (!$user || !verifyPassword($password, $user['mot_de_passe'])) {
            jsonError('Email ou mot de passe incorrect.');
        }
        if ($user['statut'] === 'suspendu') {
            jsonError('Votre compte a été suspendu. Contactez l\'administration.');
        }
        if ($user['statut'] === 'en_attente' && $role === 'medecin') {
            jsonError('Votre compte médecin est en attente de validation par l\'administration.');
        }

        // Mettre à jour dernière connexion
        $pdo->prepare("UPDATE utilisateurs SET derniere_connexion = NOW() WHERE id = ?")
            ->execute([$user['id']]);

        // Créer session
        unset($user['mot_de_passe'], $user['token_verify']);
        $_SESSION['user_id'] = $user['id'];
        $_SESSION['user']    = $user;

        jsonSuccess('Connexion réussie.', [
            'user'     => $user,
            'redirect' => getRedirectUrl($user['role'])
        ]);
        break;

    // ── REGISTER ──────────────────────────────────────────────
    case 'register':
        $prenom    = sanitize($input['prenom']    ?? '');
        $nom       = sanitize($input['nom']       ?? '');
        $email     = sanitize($input['email']     ?? '');
        $telephone = sanitize($input['telephone'] ?? '');
        $password  = $input['mot_de_passe']        ?? $input['password'] ?? '';
        $role      = sanitize($input['role']       ?? 'patient');
        $specialite_id = (int)($input['specialite_id'] ?? 0);

        // Validations
        $errors = [];
        if (!$prenom) $errors[] = 'Prénom requis.';
        if (!$nom)    $errors[] = 'Nom requis.';
        if (!validateEmail($email))    $errors[] = 'Email invalide.';
        if (!validatePassword($password)) $errors[] = 'Mot de passe trop faible (8+ car., 1 majuscule, 1 chiffre).';
        if ($telephone && !validatePhone($telephone)) $errors[] = 'Numéro de téléphone invalide.';
        if ($role === 'medecin' && !$specialite_id) $errors[] = 'Spécialité requise pour un médecin.';

        if ($errors) { jsonError('Données invalides.', 422, $errors); }

        $pdo = getDB();

        // Email unique
        $check = $pdo->prepare("SELECT id FROM utilisateurs WHERE email = ?");
        $check->execute([$email]);
        if ($check->fetch()) { jsonError('Cet email est déjà utilisé.'); }

        // Créer utilisateur
        $hash   = hashPassword($password);
        $statut = ($role === 'medecin') ? 'en_attente' : 'actif';
        $token  = generateToken();

        $stmt = $pdo->prepare("
            INSERT INTO utilisateurs (prenom, nom, email, telephone, mot_de_passe, role, statut, token_verify)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?)
        ");
        $stmt->execute([$prenom, $nom, $email, $telephone, $hash, $role, $statut, $token]);
        $userId = (int)$pdo->lastInsertId();

        // Si médecin : créer profil médecin
        if ($role === 'medecin') {
            $tarif = (int)($input['tarif_consultation'] ?? 15000);
            $stmt2 = $pdo->prepare("
                INSERT INTO medecins (utilisateur_id, specialite_id, tarif_consultation, teleconsultation)
                VALUES (?, ?, ?, ?)
            ");
            $stmt2->execute([$userId, $specialite_id, $tarif, 0]);

            // Notifier admin
            $adminId = $pdo->query("SELECT id FROM utilisateurs WHERE role='admin' LIMIT 1")->fetchColumn();
            if ($adminId) {
                creerNotification((int)$adminId, 'message',
                    'Nouveau médecin à valider',
                    "Dr. $prenom $nom ($email) attend validation.");
            }
        }

        jsonSuccess(
            $role === 'medecin'
                ? 'Compte créé. En attente de validation par l\'administration.'
                : 'Compte créé avec succès. Vous pouvez vous connecter.',
            ['user_id' => $userId]
        );
        break;

    // ── LOGOUT ────────────────────────────────────────────────
    case 'logout':
        startSession();
        session_destroy();
        jsonSuccess('Déconnexion réussie.');
        break;

    // ── ME ────────────────────────────────────────────────────
    case 'me':
        if (!isLoggedIn()) { jsonError('Non authentifié.', 401); }
        $user = getSessionUser();
        unset($user['mot_de_passe']);
        jsonSuccess('OK', ['user' => $user]);
        break;

    default:
        jsonError('Action invalide.', 400);
}

// ── Helper redirect ───────────────────────────────────────────
function getRedirectUrl(string $role): string {
    return match($role) {
        'medecin' => SITE_URL . '/pages/dashboard-medecin.php',
        'admin'   => SITE_URL . '/pages/dashboard-admin.php',
        default   => SITE_URL . '/pages/dashboard-patient.php',
    };
}