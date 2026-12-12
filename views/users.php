<?php
require_once '../config/db.php';
require_once '../includes/auth.php';
require_once '../includes/layout.php';
requireLogin(['admin']);

$message = '';
$error = '';
$validRoles = ['admin', 'security', 'host'];

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['create_user'])) {
    $name     = trim($_POST['name'] ?? '');
    $email    = trim($_POST['email'] ?? '');
    $password = $_POST['password'] ?? '';
    $role     = trim($_POST['role'] ?? '');

    if ($name && filter_var($email, FILTER_VALIDATE_EMAIL) && strlen($password) >= 6 && in_array($role, $validRoles, true)) {
        $check = $pdo->prepare("SELECT user_id FROM users WHERE email = ?");
        $check->execute([$email]);

        if ($check->fetch()) {
            $error = "An account with email '$email' already exists.";
        } else {
            $hash = password_hash($password, PASSWORD_DEFAULT);
            $ins = $pdo->prepare("INSERT INTO users (name, email, password_hash, role) VALUES (?, ?, ?, ?)");
            $ins->execute([$name, $email, $hash, $role]);

            logAudit($pdo, (int)$_SESSION['user_id'], "Created new $role account: $name ($email)");
            $message = "Account created for $name ($role).";
        }
    } else {
        $error = "Provide a valid name, email, role, and password (minimum 6 characters).";
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update_role_user_id'], $_POST['new_role'])) {
    $targetId = (int)$_POST['update_role_user_id'];
    $newRole  = trim($_POST['new_role']);

    if (!in_array($newRole, $validRoles, true)) {
        $error = "Invalid role selected.";
    } elseif ($targetId === (int)$_SESSION['user_id'] && $newRole !== 'admin') {
        $error = "You cannot remove your own active admin role.";
    } else {
        $userLookup = $pdo->prepare("SELECT name, email, role FROM users WHERE user_id = ?");
        $userLookup->execute([$targetId]);
        $existingUser = $userLookup->fetch();

        if (!$existingUser) {
            $error = "User #$targetId was not found.";
        } else {
            $upd = $pdo->prepare("UPDATE users SET role = ? WHERE user_id = ?");
            $upd->execute([$newRole, $targetId]);

            logAudit(
                $pdo,
                (int)$_SESSION['user_id'],
                "Updated role for user #$targetId ({$existingUser['email']}) from '{$existingUser['role']}' to '$newRole'"
            );
            $message = "Updated role for {$existingUser['name']} (#$targetId) to $newRole.";
        }
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['delete_user_id'])) {
    $targetId = (int)$_POST['delete_user_id'];
    if ($targetId === (int)$_SESSION['user_id']) {
        $error = "You cannot delete your own currently logged-in admin account.";
    } else {
        try {
            $pdo->beginTransaction();

            // Detach references in visits/appointments and remove non-essential child rows before deleting user
            $pdo->prepare("UPDATE visits SET host_id = NULL WHERE host_id = ?")->execute([$targetId]);
            $pdo->prepare("UPDATE visits SET approved_by = NULL WHERE approved_by = ?")->execute([$targetId]);
            $pdo->prepare("UPDATE appointments SET host_id = NULL WHERE host_id = ?")->execute([$targetId]);
            $pdo->prepare("DELETE FROM notifications WHERE user_id = ?")->execute([$targetId]);
            $pdo->prepare("DELETE FROM audit_logs WHERE user_id = ?")->execute([$targetId]);

            $del = $pdo->prepare("DELETE FROM users WHERE user_id = ?");
            $del->execute([$targetId]);

            $pdo->commit();
            logAudit($pdo, (int)$_SESSION['user_id'], "Deleted user account #$targetId");
            $message = "User #$targetId deleted.";
        } catch (PDOException $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            $error = "Cannot delete user #$targetId because they are still referenced by restricted records (such as blacklist entries).";
        }
    }
}

$users = $pdo->query("SELECT user_id, name, email, role FROM users ORDER BY role ASC, name ASC")->fetchAll();

renderPageStart('Staff & Users');
?>

<?php if ($error): ?>
    <div class="alert-error"><?= htmlspecialchars($error) ?></div>
<?php endif; ?>
<?php if ($message): ?>
    <div class="alert-success"><?= htmlspecialchars($message) ?></div>
<?php endif; ?>

<div class="card" style="margin-bottom: 1.75rem;">
    <h2 style="font-size: 1.15rem; margin-bottom: 0.25rem;">Add Staff / Faculty Account</h2>
    <p style="color: var(--muted); font-size: 0.9rem; margin-bottom: 1.25rem;">Create logins for administrators, gate security personnel, or host faculty members.</p>

    <form method="POST" style="display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 0.9rem; align-items: end;">
        <input type="hidden" name="create_user" value="1">
        <div>
            <label>Full Name *</label>
            <input type="text" name="name" placeholder="e.g., Prof. Neha Gupta" required>
        </div>
        <div>
            <label>Email Address *</label>
            <input type="email" name="email" placeholder="neha@college.edu" required>
        </div>
        <div>
            <label>Password (min 6 chars) *</label>
            <input type="password" name="password" placeholder="••••••••" required>
        </div>
        <div>
            <label>Role *</label>
            <select name="role" required>
                <option value="host">Host (Faculty / Employee)</option>
                <option value="security">Security Staff</option>
                <option value="admin">Administrator</option>
            </select>
        </div>
        <button type="submit" class="btn">Create Account</button>
    </form>
</div>

<div class="card">
    <h3 style="font-size: 1.05rem;">Registered System Users</h3>
    <div class="table-wrap">
        <table>
            <thead>
                <tr>
                    <th>User ID</th>
                    <th>Name</th>
                    <th>Email</th>
                    <th>Current Role</th>
                    <th>Change Role</th>
                    <th>Action</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($users as $u): ?>
                    <tr>
                        <td><strong>#<?= (int)$u['user_id'] ?></strong></td>
                        <td><strong><?= htmlspecialchars($u['name']) ?></strong></td>
                        <td><?= htmlspecialchars($u['email']) ?></td>
                        <td><span class="badge-role" style="background: var(--primary-soft); color: var(--primary);"><?= htmlspecialchars($u['role']) ?></span></td>
                        <td>
                            <form method="POST" style="display: inline-flex; gap: 0.45rem; align-items: center;">
                                <input type="hidden" name="update_role_user_id" value="<?= (int)$u['user_id'] ?>">
                                <select name="new_role" style="padding: 0.35rem 0.5rem;">
                                    <option value="host" <?= $u['role'] === 'host' ? 'selected' : '' ?>>host</option>
                                    <option value="security" <?= $u['role'] === 'security' ? 'selected' : '' ?>>security</option>
                                    <option value="admin" <?= $u['role'] === 'admin' ? 'selected' : '' ?>>admin</option>
                                </select>
                                <button type="submit" class="btn btn-sm">Save Role</button>
                            </form>
                        </td>
                        <td>
                            <?php if ((int)$u['user_id'] !== (int)$_SESSION['user_id']): ?>
                                <form method="POST" onsubmit="return confirm('Delete this user account?');">
                                    <input type="hidden" name="delete_user_id" value="<?= (int)$u['user_id'] ?>">
                                    <button type="submit" class="btn btn-sm btn-danger">Delete</button>
                                </form>
                            <?php else: ?>
                                <span style="color: var(--muted); font-size: 0.82rem;">Current Session</span>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>

<?php renderPageEnd(); ?>