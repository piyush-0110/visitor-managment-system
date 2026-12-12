<?php
require_once '../config/db.php';
require_once '../includes/auth.php';
require_once '../includes/layout.php';
requireLogin(['admin', 'security', 'host']);

$message = '';
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $visitId  = (int)($_POST['visit_id'] ?? 0);
    $visitorId = (int)($_POST['visitor_id'] ?? 0);
    $action   = $_POST['action'] ?? '';

    try {
        if ($action === 'approve' && $visitId > 0) {
            $pdo->prepare("UPDATE visits SET status = 'approved', approved_by = ? WHERE visit_id = ?")
                ->execute([(int)$_SESSION['user_id'], $visitId]);
            logAudit($pdo, (int)$_SESSION['user_id'], "Approved Visit #$visitId");
            $message = "Visit #$visitId approved.";
        } elseif ($action === 'reject' && $visitId > 0) {
            $pdo->prepare("UPDATE visits SET status = 'rejected', approved_by = ? WHERE visit_id = ?")
                ->execute([(int)$_SESSION['user_id'], $visitId]);
            logAudit($pdo, (int)$_SESSION['user_id'], "Rejected Visit #$visitId");
            $message = "Visit #$visitId rejected.";
        } elseif ($action === 'checkin' && $visitId > 0) {
            $pdo->prepare("UPDATE visits SET status = 'checked_in', check_in_time = ? WHERE visit_id = ?")
                ->execute([date('Y-m-d H:i:s'), $visitId]);
            logAudit($pdo, (int)$_SESSION['user_id'], "Checked in Visit #$visitId");
            $message = "Visit #$visitId checked in (IST).";
        } elseif ($action === 'checkout' && $visitId > 0) {
            $pdo->prepare("UPDATE visits SET status = 'checked_out', check_out_time = ? WHERE visit_id = ?")
                ->execute([date('Y-m-d H:i:s'), $visitId]);
            logAudit($pdo, (int)$_SESSION['user_id'], "Checked out Visit #$visitId");
            $message = "Visit #$visitId checked out (IST).";
        } elseif ($action === 'blacklist' && $visitorId > 0) {
            $vRow = $pdo->prepare("SELECT name, phone FROM visitors WHERE visitor_id = ?");
            $vRow->execute([$visitorId]);
            $vis = $vRow->fetch();
            if ($vis) {
                $reason = trim($_POST['blacklist_reason'] ?? 'Blacklisted from Gate & Approvals');
                $pdo->beginTransaction();
                $pdo->prepare("UPDATE visitors SET is_blacklisted = 1 WHERE visitor_id = ?")->execute([$visitorId]);
                $pdo->prepare("INSERT INTO blacklist (added_by, visitor_name, phone, reason) VALUES (?, ?, ?, ?) ON DUPLICATE KEY UPDATE reason = VALUES(reason)")
                    ->execute([(int)$_SESSION['user_id'], $vis['name'], $vis['phone'], $reason]);
                if ($visitId > 0) {
                    $pdo->prepare("UPDATE visits SET status = 'rejected', approved_by = ? WHERE visit_id = ?")->execute([(int)$_SESSION['user_id'], $visitId]);
                }
                $pdo->commit();
                logAudit($pdo, (int)$_SESSION['user_id'], "Blacklisted visitor #{$visitorId} ({$vis['name']} / {$vis['phone']})");
                $message = "Visitor {$vis['name']} added to blacklist.";
            }
        } elseif ($action === 'delete_visitor' && $visitorId > 0) {
            $pdo->beginTransaction();
            $pdo->prepare("DELETE FROM appointments WHERE visitor_id = ?")->execute([$visitorId]);
            $pdo->prepare("DELETE FROM visits WHERE visitor_id = ?")->execute([$visitorId]);
            $pdo->prepare("DELETE FROM visitors WHERE visitor_id = ?")->execute([$visitorId]);
            $pdo->commit();
            logAudit($pdo, (int)$_SESSION['user_id'], "Permanently deleted visitor #$visitorId and associated visits");
            $message = "Visitor #$visitorId permanently deleted.";
        }
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        $error = "Action failed: " . $e->getMessage();
    }
}

$visits = $pdo->query("
    SELECT v.visit_id, v.visitor_id, v.purpose, v.status, v.check_in_time, v.check_out_time,
           vis.name AS visitor_name, vis.phone, vis.organization, vis.is_blacklisted,
           COALESCE(u.name, v.custom_host_name) AS host_name
    FROM visits v
    JOIN visitors vis ON v.visitor_id = vis.visitor_id
    LEFT JOIN users u ON v.host_id = u.user_id
    ORDER BY v.visit_id DESC
")->fetchAll();

renderPageStart('Gate & Approvals');
?>
<div class="vms-bg-layer vms-bg-layer--light"></div>

<div class="card" style="border-radius:14px;">
  <h2 style="font-size:1.18rem; margin-bottom:0.25rem;">Gate &amp; Approvals</h2>
  <p style="color:var(--muted); font-size:0.88rem; margin-bottom:1rem;">Approve, check in/out, blacklist, or delete visitor records.</p>

  <?php if ($error): ?><div class="alert-error"><?= htmlspecialchars($error) ?></div><?php endif; ?>
  <?php if ($message): ?><div class="alert-success"><?= htmlspecialchars($message) ?></div><?php endif; ?>

  <div class="table-wrap">
    <table>
      <thead>
        <tr>
          <th>Visit #</th>
          <th>Visitor</th>
          <th>Phone</th>
          <th>Host</th>
          <th>Purpose</th>
          <th>Status</th>
          <th>Actions</th>
        </tr>
      </thead>
      <tbody>
        <?php foreach ($visits as $v): ?>
          <tr>
            <td><strong>#<?= (int)$v['visit_id'] ?></strong></td>
            <td>
              <strong><?= htmlspecialchars($v['visitor_name']) ?></strong>
              <?php if ((int)$v['is_blacklisted'] === 1): ?>
                <span class="status status-rejected" style="margin-left:4px;">Blacklisted</span>
              <?php endif; ?>
            </td>
            <td><?= htmlspecialchars($v['phone']) ?></td>
            <td><?= htmlspecialchars($v['host_name'] ?: '—') ?></td>
            <td><?= htmlspecialchars($v['purpose']) ?></td>
            <td><span class="status status-<?= htmlspecialchars($v['status']) ?>"><?= htmlspecialchars(str_replace('_', ' ', $v['status'])) ?></span></td>
            <td>
              <div style="display:flex; flex-wrap:wrap; gap:0.35rem;">
                <?php if ($v['status'] === 'pending'): ?>
                  <form method="POST" style="display:inline;">
                    <input type="hidden" name="visit_id" value="<?= (int)$v['visit_id'] ?>">
                    <input type="hidden" name="action" value="approve">
                    <button type="submit" class="btn btn-sm">Approve</button>
                  </form>
                  <form method="POST" style="display:inline;">
                    <input type="hidden" name="visit_id" value="<?= (int)$v['visit_id'] ?>">
                    <input type="hidden" name="action" value="reject">
                    <button type="submit" class="btn btn-sm btn-danger">Reject</button>
                  </form>
                <?php elseif ($v['status'] === 'approved'): ?>
                  <form method="POST" style="display:inline;">
                    <input type="hidden" name="visit_id" value="<?= (int)$v['visit_id'] ?>">
                    <input type="hidden" name="action" value="checkin">
                    <button type="submit" class="btn btn-sm">Check In</button>
                  </form>
                <?php elseif ($v['status'] === 'checked_in'): ?>
                  <form method="POST" style="display:inline;">
                    <input type="hidden" name="visit_id" value="<?= (int)$v['visit_id'] ?>">
                    <input type="hidden" name="action" value="checkout">
                    <button type="submit" class="btn btn-sm btn-dark">Check Out</button>
                  </form>
                <?php endif; ?>

                <form method="POST" style="display:inline;" onsubmit="return confirm('Blacklist this visitor?');">
                  <input type="hidden" name="visit_id" value="<?= (int)$v['visit_id'] ?>">
                  <input type="hidden" name="visitor_id" value="<?= (int)$v['visitor_id'] ?>">
                  <input type="hidden" name="action" value="blacklist">
                  <button type="submit" class="btn btn-sm btn-danger">Blacklist</button>
                </form>

                <form method="POST" style="display:inline;" onsubmit="return confirm('Permanently delete visitor #<?= (int)$v['visitor_id'] ?> and all their visits?');">
                  <input type="hidden" name="visitor_id" value="<?= (int)$v['visitor_id'] ?>">
                  <input type="hidden" name="action" value="delete_visitor">
                  <button type="submit" class="btn btn-sm btn-dark">Delete Visitor</button>
                </form>
              </div>
            </td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</div>
<?php renderPageEnd(); ?>