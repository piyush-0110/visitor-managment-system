<?php
require_once '../config/db.php';
require_once '../includes/auth.php';
require_once '../includes/layout.php';
requireLogin(['admin', 'security']);

$visitorDetails = null;
$scanError = '';
$scanMessage = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $rawPayload = trim($_POST['qr_payload'] ?? '');
    $doCheckIn  = isset($_POST['do_checkin']);
    $visitId = 0;

    if (preg_match('/^\d+$/', $rawPayload)) {
        $visitId = (int)$rawPayload;
    } elseif (preg_match('/visit[_\s-]?id["\']?\s*[:=]\s*["\']?(\d+)/i', $rawPayload, $m)) {
        $visitId = (int)$m[1];
    }

    if ($visitId <= 0) {
        $scanError = "Could not detect a valid Visit ID from QR payload.";
    } else {
        if ($doCheckIn) {
            $pdo->prepare("UPDATE visits SET status = 'checked_in', check_in_time = COALESCE(check_in_time, ?) WHERE visit_id = ? AND status IN ('pending', 'approved')")
                ->execute([date('Y-m-d H:i:s'), $visitId]);
            logAudit($pdo, (int)$_SESSION['user_id'], "QR check-in processed for Visit #$visitId");
            $scanMessage = "Visit #$visitId checked in via QR scanner.";
        }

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

        if (!$visitorDetails) {
            $scanError = "No visit record found for Visit #$visitId.";
        }
    }
}

renderPageStart('Live QR Scanner');
?>
<div class="vms-bg-layer vms-bg-layer--light"></div>

<div style="display:grid; grid-template-columns:repeat(auto-fit, minmax(340px, 1fr)); gap:1.25rem;">
  <div class="card" style="border-radius:14px; background:#0f172a; color:#f8fafc;">
    <h2 style="font-size:1.15rem; margin:0 0 0.3rem; color:#ffffff;">Live QR Gate Scanner</h2>
    <p style="color:#94a3b8; font-size:0.86rem; margin-bottom:1rem;">Scan a visitor QR pass or enter the Visit ID below to inspect full visitor details.</p>

    <video id="qrPreview" style="width:100%; max-height:240px; border-radius:10px; background:#020617; border:2px solid #2563eb; margin-bottom:0.85rem;" autoplay playsinline muted></video>

    <form id="qrLookupForm" method="POST" action="">
        <?= csrfInputField() ?>
      <div class="form-group">
        <label for="qr_payload" style="color:#e2e8f0;">QR Code Payload / Visit ID *</label>
        <input type="text" id="qr_payload" name="qr_payload" placeholder="e.g., 104 or {&quot;visit_id&quot;:104}" required>
      </div>
      <div style="display:flex; gap:0.6rem; flex-wrap:wrap;">
        <button type="submit" name="lookup_only" value="1" class="btn btn-sm">Inspect Visitor</button>
        <button type="submit" name="do_checkin" value="1" class="btn btn-sm btn-dark">Inspect &amp; Check In</button>
      </div>
    </form>
  </div>

  <div class="card" style="border-radius:14px;">
    <h3 style="font-size:1.08rem; margin:0 0 0.75rem;">Scanned Visitor Information</h3>

    <?php if ($scanError): ?>
      <div class="alert-error"><?= htmlspecialchars($scanError) ?></div>
    <?php endif; ?>
    <?php if ($scanMessage): ?>
      <div class="alert-success"><?= htmlspecialchars($scanMessage) ?></div>
    <?php endif; ?>

    <?php if ($visitorDetails): ?>
      <div style="display:grid; grid-template-columns:1fr 1fr; gap:0.75rem; font-size:0.9rem;">
        <div><strong>Visitor Name:</strong><br><?= htmlspecialchars($visitorDetails['name']) ?></div>
        <div><strong>Visit ID:</strong><br>#<?= (int)$visitorDetails['visit_id'] ?></div>
        <div><strong>Phone:</strong><br><?= htmlspecialchars($visitorDetails['phone']) ?></div>
        <div><strong>Email:</strong><br><?= htmlspecialchars($visitorDetails['email'] ?: '—') ?></div>
        <div><strong>Organization:</strong><br><?= htmlspecialchars($visitorDetails['organization'] ?: '—') ?></div>
        <div><strong>Host:</strong><br><?= htmlspecialchars($visitorDetails['host_name']) ?></div>
        <div><strong>Purpose:</strong><br><?= htmlspecialchars($visitorDetails['purpose']) ?></div>
        <div><strong>Status:</strong><br><span class="status status-<?= htmlspecialchars($visitorDetails['status']) ?>"><?= htmlspecialchars($visitorDetails['status']) ?></span></div>
        <div><strong>Check-In (IST):</strong><br><?= htmlspecialchars($visitorDetails['check_in_time'] ?: '—') ?></div>
        <div><strong>Check-Out (IST):</strong><br><?= htmlspecialchars($visitorDetails['check_out_time'] ?: '—') ?></div>
      </div>
    <?php else: ?>
      <p style="color:var(--muted); font-size:0.9rem;">Scan a QR code or submit a Visit ID to display complete visitor details here.</p>
    <?php endif; ?>
  </div>
</div>

<script>
  (async function () {
    const videoEl = document.getElementById("qrPreview");
    const inputEl = document.getElementById("qr_payload");
    const formEl = document.getElementById("qrLookupForm");
    if (!videoEl || !navigator.mediaDevices || !navigator.mediaDevices.getUserMedia) return;

    try {
      const stream = await navigator.mediaDevices.getUserMedia({ video: { facingMode: "environment" } });
      videoEl.srcObject = stream;
      if ("BarcodeDetector" in window) {
        const detector = new BarcodeDetector({ formats: ["qr_code"] });
        setInterval(async () => {
          if (videoEl.readyState < 2) return;
          const codes = await detector.detect(videoEl);
          if (codes && codes.length > 0 && codes[0].rawValue) {
            inputEl.value = codes[0].rawValue;
            formEl.submit();
          }
        }, 700);
      }
    } catch (e) {
      // Camera permission denied or unavailable; manual Visit ID input remains ready
    }
  })();
</script>
<?php renderPageEnd(); ?>