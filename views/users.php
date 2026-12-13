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
            $pdo->prepare("INSERT INTO users (name, email, password_hash, role) VALUES (?, ?, ?, ?)")
                ->execute([$name, $email, $hash, $role]);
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
        $pdo->prepare("UPDATE users SET role = ? WHERE user_id = ?")->execute([$newRole, $targetId]);
        logAudit($pdo, (int)$_SESSION['user_id'], "Updated user #$targetId role to '$newRole'");
        $message = "Updated user #$targetId role to $newRole.";
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['delete_user_id'])) {
    $targetId = (int)$_POST['delete_user_id'];
    if ($targetId === (int)$_SESSION['user_id']) {
        $error = "You cannot delete your own currently logged-in admin account.";
    } else {
        try {
            $uRow = $pdo->prepare("SELECT email FROM users WHERE user_id = ?");
            $uRow->execute([$targetId]);
            $uInfo = $uRow->fetch();

            $pdo->beginTransaction();
            $pdo->prepare("UPDATE visits SET host_id = NULL WHERE host_id = ?")->execute([$targetId]);
            $pdo->prepare("UPDATE visits SET approved_by = NULL WHERE approved_by = ?")->execute([$targetId]);
            $pdo->prepare("UPDATE appointments SET host_id = NULL WHERE host_id = ?")->execute([$targetId]);
            $pdo->prepare("UPDATE blacklist SET added_by = NULL WHERE added_by = ?")->execute([$targetId]);
            $pdo->prepare("DELETE FROM notifications WHERE user_id = ?")->execute([$targetId]);
            $pdo->prepare("DELETE FROM audit_logs WHERE user_id = ?")->execute([$targetId]);
            if ($uInfo && !empty($uInfo['email'])) {
                $pdo->prepare("DELETE FROM password_resets WHERE email = ?")->execute([$uInfo['email']]);
            }
            $pdo->prepare("DELETE FROM users WHERE user_id = ?")->execute([$targetId]);
            $pdo->commit();

            logAudit($pdo, (int)$_SESSION['user_id'], "Deleted user account #$targetId");
            $message = "User #$targetId deleted.";
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            $error = "Delete failed for user #$targetId: " . $e->getMessage();
        }
    }
}

$users = $pdo->query("SELECT user_id, name, email, role FROM users ORDER BY role ASC, name ASC")->fetchAll();
renderPageStart('Staff & Users');
?>
<div class="vms-bg-layer vms-bg-layer--light"></div>

<?php if ($error): ?><div class="alert-error"><?= htmlspecialchars($error) ?></div><?php endif; ?>
<?php if ($message): ?><div class="alert-success"><?= htmlspecialchars($message) ?></div><?php endif; ?>

<div class="card" style="border-radius:14px; margin-bottom:1.5rem;">
  <h2 style="font-size:1.15rem; margin:0 0 0.25rem;">Add Staff / Faculty Account</h2>
  <p style="color:var(--muted); font-size:0.88rem; margin-bottom:1.1rem;">Create administrator, gate security, or host accounts.</p>
  <form method="POST" style="display:grid; grid-template-columns:repeat(auto-fit, minmax(200px, 1fr)); gap:0.9rem; align-items:end;">
        <?= csrfInputField() ?>
    <input type="hidden" name="create_user" value="1">
    <div>
      <label>Full Name *</label>
      <input type="text" name="name" required>
    </div>
    <div>
      <label>Email Address *</label>
      <input type="email" name="email" required>
    </div>
    <div>
      <label>Password (min 6 chars) *</label>
      <input type="password" name="password" required>
    </div>
    <div>
      <label>Role *</label>
      <select name="role" required>
        <option value="host">Host</option>
        <option value="security">Security</option>
        <option value="admin">Admin</option>
      </select>
    </div>
    <button type="submit" class="btn">Create Account</button>
  </form>
</div>

<div class="card" style="border-radius:14px;">
  <h3 style="font-size:1.05rem; margin-bottom:0.75rem;">Registered System Users</h3>
  <div class="table-wrap">
    <table>
      <thead>
        <tr>
          <th>ID</th>
          <th>Name</th>
          <th>Email</th>
          <th>Role</th>
          <th>Update Role</th>
          <th>Delete</th>
        </tr>
      </thead>
      <tbody>
        <?php foreach ($users as $u): ?>
          <tr>
            <td><strong>#<?= (int)$u['user_id'] ?></strong></td>
            <td><strong><?= htmlspecialchars($u['name']) ?></strong></td>
            <td><?= htmlspecialchars($u['email']) ?></td>
            <td><span class="status status-approved"><?= htmlspecialchars($u['role']) ?></span></td>
            <td>
              <form method="POST" style="display:inline-flex; gap:0.4rem; align-items:center;">
        <?= csrfInputField() ?>
                <input type="hidden" name="update_role_user_id" value="<?= (int)$u['user_id'] ?>">
                <select name="new_role" style="padding:0.35rem 0.5rem;">
                  <option value="host" <?= $u['role'] === 'host' ? 'selected' : '' ?>>host</option>
                  <option value="security" <?= $u['role'] === 'security' ? 'selected' : '' ?>>security</option>
                  <option value="admin" <?= $u['role'] === 'admin' ? 'selected' : '' ?>>admin</option>
                </select>
                <button type="submit" class="btn btn-sm">Save</button>
              </form>
            </td>
            <td>
              <?php if ((int)$u['user_id'] !== (int)$_SESSION['user_id']): ?>
                <form method="POST" onsubmit="return confirm('Delete user #<?= (int)$u['user_id'] ?> permanently?');">
                  <input type="hidden" name="delete_user_id" value="<?= (int)$u['user_id'] ?>">
                  <button type="submit" class="btn btn-sm btn-danger">Delete</button>
                </form>
              <?php else: ?>
                <span style="color:var(--muted); font-size:0.82rem;">Active Session</span>
              <?php endif; ?>
            </td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</div>
<?php renderPageEnd(); ?>