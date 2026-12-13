<?php
require_once '../config/db.php';
require_once '../includes/auth.php';
require_once '../includes/layout.php';
requireLogin(['admin', 'security', 'host']);

$pdo->exec("
    CREATE TABLE IF NOT EXISTS blacklist (
        blacklist_id INT AUTO_INCREMENT PRIMARY KEY,
        added_by INT NULL,
        visitor_name VARCHAR(150) NULL,
        phone VARCHAR(40) NOT NULL UNIQUE,
        reason VARCHAR(255) NOT NULL,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
    )
");

$statusFilter = $_GET['status'] ?? 'all';
$allowedStatuses = ['all', 'pending', 'approved', 'checked_in', 'checked_out', 'rejected'];
if (!in_array($statusFilter, $allowedStatuses, true)) {
    $statusFilter = 'all';
}

$message = '';
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $visitId   = (int)($_POST['visit_id'] ?? 0);
    $visitorId = (int)($_POST['visitor_id'] ?? 0);
    $action    = $_POST['action'] ?? '';

    try {
        if ($action === 'approve' && $visitId > 0) {
            $pdo->prepare("UPDATE visits SET status = 'approved', approved_by = ? WHERE visit_id = ?")
                ->execute([(int)$_SESSION['user_id'], $visitId]);
            logAudit($pdo, (int)$_SESSION['user_id'], "Approved Visit #$visitId");
            $message = "Visit #$visitId approved. QR Pass is ready.";
        } elseif ($action === 'reject' && $visitId > 0) {
            $pdo->prepare("UPDATE visits SET status = 'rejected', approved_by = ? WHERE visit_id = ?")
                ->execute([(int)$_SESSION['user_id'], $visitId]);
            logAudit($pdo, (int)$_SESSION['user_id'], "Rejected Visit #$visitId");
            $message = "Visit #$visitId rejected.";
        } elseif ($action === 'checkin' && $visitId > 0) {
            $pdo->prepare("UPDATE visits SET status = 'checked_in', check_in_time = COALESCE(check_in_time, ?) WHERE visit_id = ?")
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
                $pdo->prepare("
                    INSERT INTO blacklist (added_by, visitor_name, phone, reason)
                    VALUES (?, ?, ?, ?)
                    ON DUPLICATE KEY UPDATE
                        visitor_name = COALESCE(VALUES(visitor_name), visitor_name),
                        reason = VALUES(reason)
                ")->execute([(int)$_SESSION['user_id'], $vis['name'], $vis['phone'], $reason]);
                if ($visitId > 0) {
                    $pdo->prepare("UPDATE visits SET status = 'rejected', approved_by = ? WHERE visit_id = ?")
                        ->execute([(int)$_SESSION['user_id'], $visitId]);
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

if ($statusFilter === 'all') {
    $visits = $pdo->query("
        SELECT v.visit_id, v.visitor_id, v.purpose, v.status, v.check_in_time, v.check_out_time,
               vis.name AS visitor_name, vis.phone, vis.organization, vis.is_blacklisted,
               COALESCE(u.name, v.custom_host_name) AS host_name
        FROM visits v
        JOIN visitors vis ON v.visitor_id = vis.visitor_id
        LEFT JOIN users u ON v.host_id = u.user_id
        ORDER BY v.visit_id DESC
    ")->fetchAll();
} else {
    $stmt = $pdo->prepare("
        SELECT v.visit_id, v.visitor_id, v.purpose, v.status, v.check_in_time, v.check_out_time,
               vis.name AS visitor_name, vis.phone, vis.organization, vis.is_blacklisted,
               COALESCE(u.name, v.custom_host_name) AS host_name
        FROM visits v
        JOIN visitors vis ON v.visitor_id = vis.visitor_id
        LEFT JOIN users u ON v.host_id = u.user_id
        WHERE v.status = ?
        ORDER BY v.visit_id DESC
    ");
    $stmt->execute([$statusFilter]);
    $visits = $stmt->fetchAll();
}

renderPageStart('Gate & Approvals');
?>
<div class="vms-bg-layer vms-bg-layer--light"></div>

<style>
  .filter-bar {
    display: flex;
    flex-wrap: wrap;
    gap: 0.45rem;
    margin-bottom: 1rem;
  }
  .filter-chip {
    padding: 0.36rem 0.8rem;
    border-radius: 999px;
    border: 1px solid #cbd5e1;
    background: #ffffff;
    color: #334155;
    font-size: 0.8rem;
    font-weight: 600;
    text-decoration: none;
  }
  .filter-chip.active,
  .filter-chip:hover {
    background: #1d4ed8;
    color: #ffffff;
    border-color: #1d4ed8;
  }
  .qr-modal-backdrop {
    position: fixed;
    inset: 0;
    background: rgba(2, 6, 23, 0.65);
    display: none;
    align-items: center;
    justify-content: center;
    z-index: 90;
    padding: 1rem;
  }
  .qr-modal-backdrop.open {
    display: flex;
  }
  .qr-modal-card {
    background: #ffffff;
    border-radius: 14px;
    padding: 1.5rem;
    max-width: 380px;
    width: 100%;
    text-align: center;
    box-shadow: 0 24px 60px rgba(0, 0, 0, 0.35);
  }
</style>

<div class="card" style="border-radius:14px;">
  <div style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:0.75rem; margin-bottom:0.75rem;">
    <div>
      <h2 style="font-size:1.18rem; margin:0 0 0.2rem;">Gate &amp; Approvals</h2>
      <p style="color:var(--muted); font-size:0.88rem; margin:0;">Filter by visit status, generate or print QR passes, approve/check in visitors, or blacklist/delete records.</p>
    </div>
  </div>

  <div class="filter-bar">
    <?php
      $filterLabels = [
          'all'         => 'All Visits',
          'pending'     => 'Pending',
          'approved'    => 'Approved',
          'checked_in'  => 'Checked In',
          'checked_out' => 'Checked Out',
          'rejected'    => 'Rejected',
      ];
      foreach ($filterLabels as $fKey => $fText):
    ?>
      <a href="?status=<?= urlencode($fKey) ?>" class="filter-chip <?= $statusFilter === $fKey ? 'active' : '' ?>">
        <?= htmlspecialchars($fText) ?>
      </a>
    <?php endforeach; ?>
  </div>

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
          <th>QR Pass &amp; Actions</th>
        </tr>
      </thead>
      <tbody>
        <?php if (empty($visits)): ?>
          <tr><td colspan="7" style="text-align:center; color:var(--muted);">No visits found for status "<?= htmlspecialchars($statusFilter) ?>".</td></tr>
        <?php else: ?>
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
                  <button type="button"
                          class="btn btn-sm btn-dark"
                          onclick="openVisitorQr(<?= (int)$v['visit_id'] ?>, '<?= htmlspecialchars(addslashes($v['visitor_name'])) ?>', '<?= htmlspecialchars(addslashes($v['status'])) ?>')">
                    QR Pass
                  </button>

                  <?php if ($v['status'] === 'pending'): ?>
                    <form method="POST" style="display:inline;">
        <?= csrfInputField() ?>
                      <input type="hidden" name="visit_id" value="<?= (int)$v['visit_id'] ?>">
                      <input type="hidden" name="action" value="approve">
                      <button type="submit" class="btn btn-sm">Approve</button>
                    </form>
                    <form method="POST" style="display:inline;">
        <?= csrfInputField() ?>
                      <input type="hidden" name="visit_id" value="<?= (int)$v['visit_id'] ?>">
                      <input type="hidden" name="action" value="reject">
                      <button type="submit" class="btn btn-sm btn-danger">Reject</button>
                    </form>
                  <?php elseif ($v['status'] === 'approved'): ?>
                    <form method="POST" style="display:inline;">
        <?= csrfInputField() ?>
                      <input type="hidden" name="visit_id" value="<?= (int)$v['visit_id'] ?>">
                      <input type="hidden" name="action" value="checkin">
                      <button type="submit" class="btn btn-sm">Check In</button>
                    </form>
                  <?php elseif ($v['status'] === 'checked_in'): ?>
                    <form method="POST" style="display:inline;">
        <?= csrfInputField() ?>
                      <input type="hidden" name="visit_id" value="<?= (int)$v['visit_id'] ?>">
                      <input type="hidden" name="action" value="checkout">
                      <button type="submit" class="btn btn-sm btn-dark">Check Out</button>
                    </form>
                  <?php endif; ?>

                  <form method="POST" style="display:inline;" onsubmit="return confirm('Blacklist this visitor?');">
        <?= csrfInputField() ?>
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
        <?php endif; ?>
      </tbody>
    </table>
  </div>
</div>

<!-- QR Pass Modal with Print Button -->
<div class="qr-modal-backdrop" id="qrModal">
  <div class="qr-modal-card">
    <h3 id="qrModalTitle" style="margin:0 0 0.25rem; font-size:1.1rem;">Visitor QR Pass</h3>
    <p id="qrModalMeta" style="color:var(--muted); font-size:0.84rem; margin:0 0 1rem;"></p>
    <div id="qrCodeBox" style="display:flex; justify-content:center; align-items:center; min-height:190px; margin-bottom:1.1rem;"></div>
    <div style="display:flex; justify-content:center; gap:0.5rem;">
      <button type="button" class="btn btn-sm" onclick="printVisitorQr()">Print QR Pass</button>
      <button type="button" class="btn btn-sm btn-dark" onclick="closeVisitorQr()">Close</button>
    </div>
  </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/qrcodejs@1.0.0/qrcode.min.js"></script>
<script>
  let currentQrTitle = "";
  let currentQrMeta = "";

  function openVisitorQr(visitId, visitorName, status) {
    const modal = document.getElementById("qrModal");
    const box = document.getElementById("qrCodeBox");
    currentQrTitle = `${visitorName} (Visit #${visitId})`;
    currentQrMeta = `Status: ${status.replace("_", " ")} | Scan ID: ${visitId}`;
    document.getElementById("qrModalTitle").textContent = currentQrTitle;
    document.getElementById("qrModalMeta").textContent = currentQrMeta;
    box.innerHTML = "";
    if (window.QRCode) {
      new QRCode(box, {
        text: String(visitId),
        width: 180,
        height: 180
      });
    } else {
      box.innerHTML = `<strong>Visit ID: ${visitId}</strong>`;
    }
    modal.classList.add("open");
  }

  function printVisitorQr() {
    const box = document.getElementById("qrCodeBox");
    const img = box.querySelector("img");
    const canvas = box.querySelector("canvas");
    const qrSrc = img ? img.src : (canvas ? canvas.toDataURL("image/png") : "");

    const win = window.open("", "_blank", "width=420,height=520");
    if (!win) return;
    win.document.write(`
      <!DOCTYPE html>
      <html>
      <head>
        <title>Visitor QR Pass</title>
        <style>
          body { font-family: Arial, sans-serif; text-align: center; padding: 28px; color: #0f172a; }
          .pass { border: 2px dashed #1e3a8a; border-radius: 12px; padding: 24px; max-width: 300px; margin: 0 auto; }
          h2 { margin: 0 0 6px; font-size: 18px; }
          p { margin: 0 0 16px; font-size: 13px; color: #475569; }
          img { width: 180px; height: 180px; }
        </style>
      </head>
      <body>
        <div class="pass">
          <h2>${currentQrTitle}</h2>
          <p>${currentQrMeta}</p>
          ${qrSrc ? `<img src="${qrSrc}" alt="Visitor QR Code">` : ""}
        </div>
        <script>window.onload = function(){ window.print(); window.close(); };<\/script>
      </body>
      </html>
    `);
    win.document.close();
  }

  function closeVisitorQr() {
    document.getElementById("qrModal").classList.remove("open");
  }

  document.getElementById("qrModal").addEventListener("click", (e) => {
    if (e.target.id === "qrModal") closeVisitorQr();
  });
</script>
<?php renderPageEnd(); ?>