<?php
// ============================================================
//  API : Utilisateurs & Notifications
//  GET  /api/utilisateurs.php?action=profil
//  POST /api/utilisateurs.php?action=modifier_profil
//  GET  /api/utilisateurs.php?action=notifications
//  POST /api/utilisateurs.php?action=lire_notif&id=X
//  GET  /api/utilisateurs.php?action=liste        (admin)
//  POST /api/utilisateurs.php?action=changer_statut (admin)
// ============================================================
require_once __DIR__ . '/../includes/helpers.php';

startSession();
if (!isLoggedIn()) { jsonError('Non authentifié.', 401); }

$action = $_GET['action'] ?? '';
$input  = json_decode(file_get_contents('php://input'), true) ?? $_POST;
$pdo    = getDB();
$user   = getSessionUser();

switch ($action) {

    // ── PROFIL ────────────────────────────────────────────────
    case 'profil':
        $stmt = $pdo->prepare("
            SELECT u.id, u.prenom, u.nom, u.email, u.telephone,
                   u.role, u.statut, u.ville, u.date_naissance, u.sexe,
                   u.photo_url, u.date_creation, u.derniere_connexion,
                   m.id AS medecin_id, m.specialite_id, m.tarif_consultation,
                   m.teleconsultation, m.note_moyenne, m.nb_avis,
                   m.cabinet_ville, m.cabinet_adresse, m.biographie,
                   m.experience_annees, m.langues, m.secteur,
                   s.nom AS specialite
            FROM utilisateurs u
            LEFT JOIN medecins m   ON m.utilisateur_id = u.id
            LEFT JOIN specialites s ON s.id = m.specialite_id
            WHERE u.id = ?
        ");
        $stmt->execute([$user['id']]);
        $profil = $stmt->fetch();
        unset($profil['mot_de_passe']);
        jsonSuccess('OK', ['profil' => $profil]);
        break;

    // ── MODIFIER PROFIL ───────────────────────────────────────
    case 'modifier_profil':
        $prenom    = sanitize($input['prenom']    ?? $user['prenom']);
        $nom       = sanitize($input['nom']       ?? $user['nom']);
        $telephone = sanitize($input['telephone'] ?? '');
        $ville     = sanitize($input['ville']     ?? '');
        $sexe      = sanitize($input['sexe']      ?? '');

        $pdo->prepare("
            UPDATE utilisateurs
            SET prenom=?, nom=?, telephone=?, ville=?, sexe=?
            WHERE id=?
        ")->execute([$prenom, $nom, $telephone, $ville, $sexe, $user['id']]);

        // Si médecin : mettre à jour profil médecin
        if ($user['role'] === 'medecin' && !empty($user['medecin_id'])) {
            $bio   = sanitize($input['biographie'] ?? '');
            $tarif = (int)($input['tarif_consultation'] ?? 0);
            $tele  = (int)($input['teleconsultation']   ?? 0);
            $adresse = sanitize($input['cabinet_adresse'] ?? '');

            if ($bio || $tarif || $adresse !== '') {
                $pdo->prepare("
                    UPDATE medecins
                    SET biographie=COALESCE(NULLIF(?,''), biographie),
                        tarif_consultation=COALESCE(NULLIF(?,0), tarif_consultation),
                        teleconsultation=?,
                        cabinet_adresse=COALESCE(NULLIF(?,''), cabinet_adresse)
                    WHERE id=?
                ")->execute([$bio, $tarif, $tele, $adresse, $user['medecin_id']]);
            }
        }

        // Changer mot de passe si fourni
        if (!empty($input['ancien_mdp']) && !empty($input['nouveau_mdp'])) {
            $hash = $pdo->query("SELECT mot_de_passe FROM utilisateurs WHERE id={$user['id']}")->fetchColumn();
            if (!verifyPassword($input['ancien_mdp'], $hash)) {
                jsonError('Ancien mot de passe incorrect.');
            }
            if (!validatePassword($input['nouveau_mdp'])) {
                jsonError('Nouveau mot de passe trop faible.');
            }
            $pdo->prepare("UPDATE utilisateurs SET mot_de_passe=? WHERE id=?")
                ->execute([hashPassword($input['nouveau_mdp']), $user['id']]);
        }

        jsonSuccess('Profil mis à jour avec succès.');
        break;

    // ── NOTIFICATIONS ─────────────────────────────────────────
    case 'notifications':
        $stmt = $pdo->prepare("
            SELECT id, type, titre, message, lu, date_creation
            FROM notifications
            WHERE utilisateur_id = ?
            ORDER BY date_creation DESC
            LIMIT 30
        ");
        $stmt->execute([$user['id']]);
        $notifs = $stmt->fetchAll();

        $nb_non_lu = array_sum(array_column($notifs, 'lu') === array_map(fn($n) => $n['lu'], $notifs)
            ? []
            : array_filter($notifs, fn($n) => !$n['lu']));
        $nb_non_lu = count(array_filter($notifs, fn($n) => !$n['lu']));

        jsonSuccess('OK', ['notifications' => $notifs, 'non_lues' => $nb_non_lu]);
        break;

    // ── MARQUER NOTIF LUES ────────────────────────────────────
    case 'lire_notif':
        $id = (int)($_GET['id'] ?? 0);
        if ($id) {
            $pdo->prepare("UPDATE notifications SET lu=1 WHERE id=? AND utilisateur_id=?")
                ->execute([$id, $user['id']]);
        } else {
            $pdo->prepare("UPDATE notifications SET lu=1 WHERE utilisateur_id=?")
                ->execute([$user['id']]);
        }
        jsonSuccess('OK');
        break;

    // ── LISTE UTILISATEURS (admin) ────────────────────────────
    case 'liste':
        if ($user['role'] !== 'admin') { jsonError('Accès interdit.', 403); }

        $role    = sanitize($_GET['role']    ?? '');
        $statut  = sanitize($_GET['statut']  ?? '');
        $q       = sanitize($_GET['q']       ?? '');

        $sql    = "SELECT u.id, u.prenom, u.nom, u.email, u.telephone,
                          u.role, u.statut, u.ville, u.date_creation, u.derniere_connexion,
                          s.nom AS specialite
                   FROM utilisateurs u
                   LEFT JOIN medecins m   ON m.utilisateur_id = u.id
                   LEFT JOIN specialites s ON s.id = m.specialite_id
                   WHERE 1=1";
        $params = [];

        if ($role)   { $sql .= " AND u.role = ?";    $params[] = $role; }
        if ($statut) { $sql .= " AND u.statut = ?";  $params[] = $statut; }
        if ($q) {
            $sql .= " AND (u.prenom LIKE ? OR u.nom LIKE ? OR u.email LIKE ?)";
            $like = "%$q%";
            $params = array_merge($params, [$like, $like, $like]);
        }
        $sql .= " ORDER BY u.date_creation DESC LIMIT 200";

        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);

        // Stats globales
        $stats = $pdo->query("
            SELECT
                COUNT(*) AS total,
                SUM(role='patient') AS patients,
                SUM(role='medecin') AS medecins,
                SUM(statut='en_attente') AS en_attente,
                SUM(statut='actif') AS actifs
            FROM utilisateurs
        ")->fetch();

        jsonSuccess('OK', ['utilisateurs' => $stmt->fetchAll(), 'stats' => $stats]);
        break;

    // ── CHANGER STATUT (admin) ────────────────────────────────
    case 'changer_statut':
        if ($user['role'] !== 'admin') { jsonError('Accès interdit.', 403); }

        $id     = (int)($input['id']     ?? 0);
        $statut = sanitize($input['statut'] ?? '');

        if (!$id || !in_array($statut, ['actif', 'suspendu', 'en_attente'])) {
            jsonError('id et statut valide requis.');
        }

        $pdo->prepare("UPDATE utilisateurs SET statut=? WHERE id=?")->execute([$statut, $id]);

        // Notifier l'utilisateur
        $msg = $statut === 'actif' ? 'Votre compte a été activé.' : 'Votre compte a été suspendu.';
        creerNotification($id, 'message', 'Statut de compte modifié', $msg);

        jsonSuccess("Statut mis à jour : $statut.");
        break;

    // ── SPÉCIALITÉS ───────────────────────────────────────────
    case 'specialites':
        $stmt = $pdo->query("SELECT * FROM specialites WHERE actif=1 ORDER BY nom");
        jsonSuccess('OK', ['specialites' => $stmt->fetchAll()]);
        break;

    default:
        jsonError('Action invalide.');
}