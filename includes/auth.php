<?php
require_once __DIR__ . '/security.php';

function requireLogin(array $allowedRoles = []): void {
    if (empty($_SESSION['user_id']) || empty($_SESSION['role'])) {
        header('Location: /index.php');
        exit;
    }

    if (!empty($allowedRoles)) {
        $userRole = strtolower((string)$_SESSION['role']);
        $normalizedRoles = array_map('strtolower', $allowedRoles);
        if (!in_array($userRole, $normalizedRoles, true)) {
            http_response_code(403);
            die('Access Denied: You do not have permission to view this page.');
        }
    }

    if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
        $submittedToken = $_POST['csrf_token'] ?? ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? null);
        if (!verifyCsrfToken($submittedToken)) {
            http_response_code(419);
            die('Security check failed (invalid or expired CSRF token). Please refresh and try again.');
        }
    }
}

function hashUserPassword(string $plainPassword): string {
    return password_hash($plainPassword, PASSWORD_DEFAULT);
}

function logAudit(PDO $pdo, int $userId, string $action): void {
    try {
        $stmt = $pdo->prepare("INSERT INTO audit_logs (user_id, action) VALUES (?, ?)");
        $stmt->execute([$userId, mb_substr($action, 0, 500)]);
    } catch (Throwable $e) {
        error_log('Audit log failed: ' . $e->getMessage());
    }
}
?>