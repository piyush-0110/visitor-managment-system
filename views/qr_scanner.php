<?php
require_once '../config/db.php';
require_once '../includes/auth.php';
require_once '../includes/layout.php';
requireLogin(['admin', 'security']);

$visitorDetails = null;
$scanError = '';
$scanMessage = '';
$lastScanMode = $_POST['scan_action'] ?? 'toggle';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $rawPayload = trim($_POST['qr_payload'] ?? '');
    $scanAction = $_POST['scan_action'] ?? 'toggle';
    $lastScanMode = $scanAction;
    $visitId = 0;

    // Parse plain number ("12"), "#VMS-0012", "VMS-12", or JSON ({"visit_id":12})
    if (preg_match('/^\d+$/', $rawPayload)) {
        $visitId = (int)$rawPayload;
    } elseif (preg_match('/#?VMS[-_]?0*(\d+)/i', $rawPayload, $m)) {
        $visitId = (int)$m[1];
    } elseif (preg_match('/visit[_\s-]?id["\']?\s*[:=]\s*["\']?0*(\d+)/i', $rawPayload, $m)) {
        $visitId = (int)$m[1];
    } elseif (preg_match('/(\d+)/', $rawPayload, $m)) {
        $visitId = (int)$m[1];
    }

    if ($visitId <= 0) {
        $scanError = "Could not detect a valid Visit ID from QR payload (" . htmlspecialchars($rawPayload, ENT_QUOTES, 'UTF-8') . ").";
    } else {
        $checkStmt = $pdo->prepare("
            SELECT v.visit_id, v.status, vis.name, vis.is_blacklisted
            FROM visits v
            JOIN visitors vis ON v.visitor_id = vis.visitor_id
            WHERE v.visit_id = ?
            LIMIT 1
        ");
        $checkStmt->execute([$visitId]);
        $currentVisit = $checkStmt->fetch();

        if (!$currentVisit) {
            $scanError = "No visit record found for Visit #$visitId.";
        } elseif ((int)$currentVisit['is_blacklisted'] === 1) {
            $scanError = "SECURITY ALERT: {$currentVisit['name']} (Visit #$visitId) is blacklisted. Gate entry blocked.";
            logAudit($pdo, (int)$_SESSION['user_id'], "Blocked blacklisted QR scan for Visit #$visitId");
        } else {
            $nowIst = date('Y-m-d H:i:s');
            $effectiveAction = $scanAction;

            // Default QR scan behavior: 1st scan -> Check In, 2nd scan -> Check Out
            if ($scanAction === 'toggle') {
                if ($currentVisit['status'] === 'checked_in') {
                    $effectiveAction = 'checkout';
                } elseif (in_array($currentVisit['status'], ['pending', 'approved'], true)) {
                    $effectiveAction = 'checkin';
                } else {
                    $effectiveAction = 'lookup';
                }
            }

            if ($effectiveAction === 'checkin') {
                if ($currentVisit['status'] === 'rejected') {
                    $scanError = "Visit #$visitId was rejected and cannot be checked in.";
                } elseif ($currentVisit['status'] === 'checked_out') {
                    $scanError = "Visit #$visitId is already checked out.";
                } elseif ($currentVisit['status'] === 'checked_in') {
                    $scanMessage = "Visit #$visitId is already checked in.";
                } else {
                    $pdo->prepare("UPDATE visits SET status = 'checked_in', check_in_time = COALESCE(check_in_time, ?) WHERE visit_id = ?")
                        ->execute([$nowIst, $visitId]);
                    logAudit($pdo, (int)$_SESSION['user_id'], "QR 1st Scan Check-In processed for Visit #$visitId");
                    $scanMessage = "1st QR Scan: Visit #$visitId checked in at $nowIst IST. Scan again to check out.";
                }
            } elseif ($effectiveAction === 'checkout') {
                if ($currentVisit['status'] === 'checked_out') {
                    $scanMessage = "Visit #$visitId has already completed check-out.";
                } elseif ($currentVisit['status'] !== 'checked_in') {
                    $scanError = "Visit #$visitId is currently '{$currentVisit['status']}' and must be checked in before check-out.";
                } else {
                    $pdo->prepare("UPDATE visits SET status = 'checked_out', check_out_time = ? WHERE visit_id = ?")
                        ->execute([$nowIst, $visitId]);
                    logAudit($pdo, (int)$_SESSION['user_id'], "QR 2nd Scan Check-Out processed for Visit #$visitId");
                    $scanMessage = "2nd QR Scan: Visit #$visitId checked out at $nowIst IST.";
                }
            } elseif ($scanAction === 'toggle' && $currentVisit['status'] === 'checked_out') {
                $scanMessage = "Visit #$visitId is already checked out.";
            } elseif ($scanAction === 'toggle' && $currentVisit['status'] === 'rejected') {
                $scanError = "Visit #$visitId was rejected and cannot be checked in.";
            }
        }

        // Always fetch latest complete visitor + visit details
        $stmt = $pdo->prepare("
            SELECT v.visit_id, v.purpose, v.status, v.check_in_time, v.check_out_time,
                   vis.visitor_id, vis.name, vis.phone, vis.email, vis.organization, vis.is_blacklisted,
                   COALESCE(u.name, v.custom_host_name, 'Unassigned') AS host_name
            FROM visits v
            JOIN visitors vis ON v.visitor_id = vis.visitor_id
            LEFT JOIN users u ON v.host_id = u.user_id
            WHERE v.visit_id = ?
            LIMIT 1
        ");
        $stmt->execute([$visitId]);
        $visitorDetails = $stmt->fetch();
    }
}

renderPageStart('Live QR Scanner');
?>
<div class="vms-bg-layer vms-bg-layer--light"></div>

<style>
  .qr-grid {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(340px, 1fr));
    gap: 1.25rem;
  }
  .scanner-panel {
    border-radius: 14px;
    background: linear-gradient(160deg, #0f172a, #1e293b);
    color: #f8fafc;
    border: 1px solid #334155;
  }
  #qrReaderBox {
    width: 100%;
    min-height: 250px;
    border-radius: 10px;
    overflow: hidden;
    background: #020617;
    border: 2px solid #2563eb;
    margin-bottom: 0.85rem;
  }
  .visitor-detail-grid {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 0.75rem;
    font-size: 0.9rem;
  }
  .detail-tile {
    background: #f8fafc;
    border: 1px solid #e2e8f0;
    border-radius: 8px;
    padding: 0.65rem 0.8rem;
  }
  .detail-tile small {
    display: block;
    color: var(--muted);
    font-size: 0.74rem;
    text-transform: uppercase;
    font-weight: 700;
    margin-bottom: 0.15rem;
  }
  .detail-tile strong {
    color: #0f172a;
    word-break: break-word;
  }
</style>

<div class="qr-grid">
  <!-- Left: Camera + File QR Scanner + Manual Fallback -->
  <div class="card scanner-panel">
    <div style="display:flex; justify-content:space-between; align-items:center; gap:0.5rem; margin-bottom:0.35rem;">
      <h2 style="font-size:1.15rem; margin:0; color:#ffffff;">Live QR Gate Scanner</h2>
      <span id="scannerStatusBadge" style="font-size:0.74rem; font-weight:700; padding:0.22rem 0.6rem; border-radius:999px; background:rgba(37,99,235,0.25); color:#93c5fd;">
        Initializing...
      </span>
    </div>
    <p style="color:#94a3b8; font-size:0.85rem; margin-bottom:0.9rem;">
      1st QR scan checks in the visitor; 2nd QR scan checks out the visitor automatically.
    </p>

    <div id="qrReaderBox"></div>

    <div style="display:flex; flex-wrap:wrap; gap:0.5rem; margin-bottom:0.9rem; align-items:center;">
      <select id="scanModeSelect" style="width:auto; flex:1; padding:0.45rem 0.65rem; font-size:0.84rem;">
        <option value="toggle" <?= $lastScanMode === 'toggle' ? 'selected' : '' ?>>Auto Scan: 1st Scan = Check In, 2nd Scan = Check Out</option>
        <option value="lookup" <?= $lastScanMode === 'lookup' ? 'selected' : '' ?>>View Only (Fetch Visitor Info Without Changing Status)</option>
      </select>
      <label for="qrFileInput" class="btn btn-sm" style="margin:0; cursor:pointer;">Scan QR Image</label>
      <input type="file" id="qrFileInput" accept="image/*" style="display:none;">
    </div>

    <form id="qrLookupForm" method="POST" action="">
      <?= csrfInputField() ?>
      <input type="hidden" id="scanActionInput" name="scan_action" value="<?= htmlspecialchars($lastScanMode, ENT_QUOTES, 'UTF-8') ?>">
      <div class="form-group" style="margin-bottom:0.75rem;">
        <label for="qr_payload" style="color:#e2e8f0;">QR Code Payload / Visit ID *</label>
        <input type="text" id="qr_payload" name="qr_payload" value="<?= htmlspecialchars($_POST['qr_payload'] ?? '', ENT_QUOTES, 'UTF-8') ?>" placeholder="e.g., 12 or #VMS-0012" required>
      </div>
      <div style="display:flex; gap:0.5rem; flex-wrap:wrap;">
        <button type="submit" onclick="document.getElementById('scanActionInput').value='toggle';" class="btn btn-sm">Scan / Toggle Check-In &amp; Out</button>
        <button type="submit" onclick="document.getElementById('scanActionInput').value='lookup';" class="btn btn-sm btn-dark">Inspect Only</button>
      </div>
    </form>
  </div>

  <!-- Right: Scanned Visitor Details & Manual Override -->
  <div class="card" style="border-radius:14px;">
    <h3 style="font-size:1.08rem; margin:0 0 0.75rem;">Scanned Visitor Information</h3>

    <?php if ($scanError): ?>
      <div class="alert-error"><?= htmlspecialchars($scanError, ENT_QUOTES, 'UTF-8') ?></div>
    <?php endif; ?>
    <?php if ($scanMessage): ?>
      <div class="alert-success"><?= htmlspecialchars($scanMessage, ENT_QUOTES, 'UTF-8') ?></div>
    <?php endif; ?>

    <?php if ($visitorDetails): ?>
      <div class="visitor-detail-grid">
        <div class="detail-tile">
          <small>Visitor Name</small>
          <strong><?= htmlspecialchars($visitorDetails['name'], ENT_QUOTES, 'UTF-8') ?></strong>
        </div>
        <div class="detail-tile">
          <small>Visit ID</small>
          <strong>#<?= (int)$visitorDetails['visit_id'] ?></strong>
        </div>
        <div class="detail-tile">
          <small>Mobile Number</small>
          <strong><?= htmlspecialchars($visitorDetails['phone'], ENT_QUOTES, 'UTF-8') ?></strong>
        </div>
        <div class="detail-tile">
          <small>Email Address</small>
          <strong><?= htmlspecialchars($visitorDetails['email'] ?: '—', ENT_QUOTES, 'UTF-8') ?></strong>
        </div>
        <div class="detail-tile">
          <small>Organization</small>
          <strong><?= htmlspecialchars($visitorDetails['organization'] ?: '—', ENT_QUOTES, 'UTF-8') ?></strong>
        </div>
        <div class="detail-tile">
          <small>Meeting Host</small>
          <strong><?= htmlspecialchars($visitorDetails['host_name'], ENT_QUOTES, 'UTF-8') ?></strong>
        </div>
        <div class="detail-tile">
          <small>Purpose of Visit</small>
          <strong><?= htmlspecialchars($visitorDetails['purpose'], ENT_QUOTES, 'UTF-8') ?></strong>
        </div>
        <div class="detail-tile">
          <small>Current Gate Status</small>
          <span class="status status-<?= htmlspecialchars($visitorDetails['status'], ENT_QUOTES, 'UTF-8') ?>">
            <?= htmlspecialchars(str_replace('_', ' ', $visitorDetails['status']), ENT_QUOTES, 'UTF-8') ?>
          </span>
        </div>
        <div class="detail-tile">
          <small>Check-In Time (IST)</small>
          <strong><?= htmlspecialchars($visitorDetails['check_in_time'] ?: 'Not Checked In', ENT_QUOTES, 'UTF-8') ?></strong>
        </div>
        <div class="detail-tile">
          <small>Check-Out Time (IST)</small>
          <strong><?= htmlspecialchars($visitorDetails['check_out_time'] ?: 'Not Checked Out', ENT_QUOTES, 'UTF-8') ?></strong>
        </div>
      </div>

      <form method="POST" action="" style="display:flex; gap:0.6rem; flex-wrap:wrap; margin-top:1rem; padding-top:0.85rem; border-top:1px solid var(--border);">
        <?= csrfInputField() ?>
        <input type="hidden" name="qr_payload" value="<?= (int)$visitorDetails['visit_id'] ?>">
        <button type="submit" name="scan_action" value="checkin" class="btn btn-sm btn-success">Force Check In</button>
        <button type="submit" name="scan_action" value="checkout" class="btn btn-sm btn-danger">Force Check Out</button>
      </form>
    <?php else: ?>
      <p style="color:var(--muted); font-size:0.9rem;">
        Scan a QR code with your camera, upload a QR pass image, or type a Visit ID: the first scan checks the visitor in, and the second scan checks the visitor out.
      </p>
    <?php endif; ?>
  </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/html5-qrcode@2.3.8/html5-qrcode.min.js"></script>
<script>
  (function () {
    const badgeEl     = document.getElementById("scannerStatusBadge");
    const inputEl     = document.getElementById("qr_payload");
    const actionInput = document.getElementById("scanActionInput");
    const modeSelect  = document.getElementById("scanModeSelect");
    const formEl      = document.getElementById("qrLookupForm");
    const fileInput   = document.getElementById("qrFileInput");
    let submitted     = false;

    function handleDecodedText(decodedText) {
      if (submitted || !decodedText) return;
      submitted = true;
      inputEl.value = decodedText.trim();
      actionInput.value = modeSelect ? modeSelect.value : "toggle";
      if (badgeEl) badgeEl.textContent = "QR Detected — Updating...";
      formEl.submit();
    }

    if (!window.Html5Qrcode) {
      if (badgeEl) badgeEl.textContent = "Manual / Image Mode";
      return;
    }

    const html5Qr = new Html5Qrcode("qrReaderBox");

    html5Qr.start(
      { facingMode: "environment" },
      { fps: 10, qrbox: { width: 210, height: 210 } },
      (decodedText) => {
        html5Qr.stop().catch(() => {});
        handleDecodedText(decodedText);
      },
      () => {}
    ).then(() => {
      if (badgeEl) badgeEl.textContent = "Camera Live";
    }).catch(() => {
      if (badgeEl) badgeEl.textContent = "Camera Blocked — Upload or Type ID";
    });

    if (fileInput) {
      fileInput.addEventListener("change", async (e) => {
        const file = e.target.files && e.target.files[0];
        if (!file) return;
        try {
          await html5Qr.stop().catch(() => {});
          const decoded = await html5Qr.scanFile(file, true);
          handleDecodedText(decoded);
        } catch (err) {
          alert("Could not read a QR code from that image. Please try a clearer QR image or enter the Visit ID.");
        }
      });
    }
  })();
</script>
<?php renderPageEnd(); ?>