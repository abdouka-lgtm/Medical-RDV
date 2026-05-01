<?php
// ============================================================
//  Medical_RDV — Fonctions utilitaires partagées
// ============================================================
require_once __DIR__ . '/../config/database.php';

// ── Session ──────────────────────────────────────────────────
function startSession(): void {
    if (session_status() === PHP_SESSION_NONE) {
        session_name(SESSION_NOM);
        session_set_cookie_params([
            'lifetime' => SESSION_DUREE,
            'path'     => '/',
            'secure'   => false,   // true en HTTPS
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
        session_start();
    }
}

function isLoggedIn(): bool {
    startSession();
    return isset($_SESSION['user_id']) && !empty($_SESSION['user_id']);
}

function getSessionUser(): ?array {
    startSession();
    return $_SESSION['user'] ?? null;
}

function requireAuth(string $role = ''): void {
    if (!isLoggedIn()) {
        if (isAjax()) { jsonError('Non authentifié', 401); }
        header('Location: ' . SITE_URL . '/pages/login.php');
        exit;
    }
    if ($role && ($_SESSION['user']['role'] ?? '') !== $role) {
        if (isAjax()) { jsonError('Accès interdit', 403); }
        header('Location: ' . SITE_URL . '/pages/login.php');
        exit;
    }
}

// ── Réponses JSON ─────────────────────────────────────────────
function isAjax(): bool {
    return !empty($_SERVER['HTTP_X_REQUESTED_WITH'])
        && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest';
}

function jsonResponse(array $data, int $code = 200): never {
    http_response_code($code);
    header('Content-Type: application/json; charset=utf-8');
    header('Access-Control-Allow-Origin: *');
    header('Access-Control-Allow-Methods: GET, POST, PUT, DELETE, OPTIONS');
    header('Access-Control-Allow-Headers: Content-Type, Authorization');
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
    exit;
}

function jsonSuccess(string $message, array $data = [], int $code = 200): never {
    jsonResponse(['success' => true, 'message' => $message, 'data' => $data], $code);
}

function jsonError(string $message, int $code = 400, array $errors = []): never {
    jsonResponse(['success' => false, 'message' => $message, 'errors' => $errors], $code);
}

// ── Sécurité ──────────────────────────────────────────────────
function sanitize(string $val): string {
    return htmlspecialchars(strip_tags(trim($val)), ENT_QUOTES, 'UTF-8');
}

function hashPassword(string $password): string {
    return password_hash($password, PASSWORD_BCRYPT, ['cost' => 12]);
}

function verifyPassword(string $password, string $hash): bool {
    return password_verify($password, $hash);
}

function generateToken(int $length = 64): string {
    return bin2hex(random_bytes($length / 2));
}

// ── Validation ────────────────────────────────────────────────
function validateEmail(string $email): bool {
    return (bool) filter_var($email, FILTER_VALIDATE_EMAIL);
}

function validatePassword(string $password): bool {
    // Min 8 caractères, au moins 1 majuscule, 1 chiffre
    return strlen($password) >= 8
        && preg_match('/[A-Z]/', $password)
        && preg_match('/[0-9]/', $password);
}

function validatePhone(string $phone): bool {
    // Format sénégalais : +221 7X XXX XX XX
    return (bool) preg_match('/^(\+221|00221)?[0-9]{9}$/', preg_replace('/[\s\-]/', '', $phone));
}

// ── Formatage ─────────────────────────────────────────────────
function formatFCFA(int $montant): string {
    return number_format($montant, 0, ',', ' ') . ' FCFA';
}

function formatDate(string $date): string {
    $mois = ['', 'Jan', 'Fév', 'Mar', 'Avr', 'Mai', 'Juin',
             'Juil', 'Août', 'Sep', 'Oct', 'Nov', 'Déc'];
    $d = new DateTime($date);
    return $d->format('d') . ' ' . $mois[(int)$d->format('n')] . ' ' . $d->format('Y');
}

function formatHeure(string $time): string {
    return substr($time, 0, 5);
}

// ── Notifications ─────────────────────────────────────────────
function creerNotification(int $userId, string $type, string $titre, string $message): void {
    $pdo = getDB();
    $stmt = $pdo->prepare("
        INSERT INTO notifications (utilisateur_id, type, titre, message)
        VALUES (?, ?, ?, ?)
    ");
    $stmt->execute([$userId, $type, $titre, $message]);
}

// ── CORS preflight ────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    header('Access-Control-Allow-Origin: *');
    header('Access-Control-Allow-Methods: GET, POST, PUT, DELETE, OPTIONS');
    header('Access-Control-Allow-Headers: Content-Type, Authorization');
    http_response_code(204);
    exit;
}