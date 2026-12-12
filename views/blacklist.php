<?php
require_once '../config/db.php';
require_once '../includes/auth.php';
require_once '../includes/layout.php';
require_once '../includes/phone_libphonenumber.php';
requireLogin(['admin', 'security']);

$countryRules = getVmsPhoneRegions();
$message = '';
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (isset($_POST['add_blacklist'])) {
        $visitorName = trim($_POST['visitor_name'] ?? '');
        $countryCode = trim($_POST['country_code'] ?? '+91');
        $rawPhone    = $_POST['phone'] ?? '';
        $reason      = trim($_POST['reason'] ?? '');

        $phoneCheck = validatePhoneWithLibPhoneNumber($countryCode, $rawPhone);
        if (!$phoneCheck['valid']) {
            $error = $phoneCheck['error'];
        } elseif ($reason === '') {
            $error = "Please provide a reason for blacklisting.";
        } else {
            $formatted = $phoneCheck['formatted'];
            $digitsOnly = $phoneCheck['digits'];
            $pdo->prepare("INSERT INTO blacklist (added_by, visitor_name, phone, reason) VALUES (?, ?, ?, ?)")
                ->execute([(int)$_SESSION['user_id'], $visitorName ?: null, $formatted, $reason]);
            $pdo->prepare("UPDATE visitors SET is_blacklisted = 1 WHERE phone = ? OR phone = ?")
                ->execute([$formatted, $digitsOnly]);
            logAudit($pdo, (int)$_SESSION['user_id'], "Added $formatted to blacklist ($reason)");
            $message = "$formatted added to blacklist.";
        }
    } elseif (isset($_POST['remove_id'])) {
        $blId = (int)$_POST['remove_id'];
        $row = $pdo->prepare("SELECT phone FROM blacklist WHERE blacklist_id = ?");
        $row->execute([$blId]);
        $item = $row->fetch();
        $pdo->prepare("DELETE FROM blacklist WHERE blacklist_id = ?")->execute([$blId]);
        if ($item) {
            $pdo->prepare("UPDATE visitors SET is_blacklisted = 0 WHERE phone = ?")->execute([$item['phone']]);
        }
        logAudit($pdo, (int)$_SESSION['user_id'], "Removed blacklist entry #$blId");
        $message = "Blacklist entry removed.";
    }
}

$entries = $pdo->query("SELECT * FROM blacklist ORDER BY blacklist_id DESC")->fetchAll();
renderPageStart('Security Blacklist');
?>
<div class="vms-bg-layer vms-bg-layer--light"></div>

<div class="card" style="border-radius:14px; margin-bottom:1.5rem;">
  <h2 style="font-size:1.18rem; margin:0 0 0.25rem;">Security Blacklist</h2>
  <p style="color:var(--muted); font-size:0.86rem; margin-bottom:1rem;">Block restricted phone numbers using the same international phone format as visitor registration.</p>

  <?php if ($error): ?><div class="alert-error"><?= htmlspecialchars($error) ?></div><?php endif; ?>
  <?php if ($message): ?><div class="alert-success"><?= htmlspecialchars($message) ?></div><?php endif; ?>

  <form method="POST" style="display:grid; grid-template-columns:repeat(auto-fit, minmax(220px, 1fr)); gap:0.9rem; align-items:end;">
    <input type="hidden" name="add_blacklist" value="1">
    <div>
      <label for="bl_name">Visitor Name</label>
      <input type="text" id="bl_name" name="visitor_name" placeholder="Optional">
    </div>
    <div>
      <label for="bl_phone">Phone Number *</label>
      <?php renderPhoneControl('bl_country_code', 'bl_phone', $countryRules, '+91'); ?>
    </div>
    <div>
      <label for="bl_reason">Reason *</label>
      <input type="text" id="bl_reason" name="reason" placeholder="Security violation / unauthorized entry" required>
    </div>
    <button type="submit" class="btn btn-danger">Add to Blacklist</button>
  </form>
</div>

<div class="card" style="border-radius:14px;">
  <h3 style="font-size:1.05rem; margin-bottom:0.75rem;">Blacklisted Numbers</h3>
  <div class="table-wrap">
    <table>
      <thead>
        <tr>
          <th>#</th>
          <th>Name</th>
          <th>Phone</th>
          <th>Reason</th>
          <th>Added At (IST)</th>
          <th>Action</th>
        </tr>
      </thead>
      <tbody>
        <?php foreach ($entries as $e): ?>
          <tr>
            <td>#<?= (int)$e['blacklist_id'] ?></td>
            <td><?= htmlspecialchars($e['visitor_name'] ?: '—') ?></td>
            <td><strong><?= htmlspecialchars($e['phone']) ?></strong></td>
            <td><?= htmlspecialchars($e['reason']) ?></td>
            <td><?= htmlspecialchars($e['created_at']) ?></td>
            <td>
              <form method="POST" onsubmit="return confirm('Remove from blacklist?');">
                <input type="hidden" name="remove_id" value="<?= (int)$e['blacklist_id'] ?>">
                <button type="submit" class="btn btn-sm btn-dark">Remove</button>
              </form>
            </td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</div>

<script>
  const bCode = document.getElementById("bl_country_code");
  const bPhone = document.getElementById("bl_phone");
  function syncBlPhone() {
    const opt = bCode.options[bCode.selectedIndex];
    const digits = parseInt(opt.getAttribute("data-digits") || "10", 10);
    const sample = opt.getAttribute("data-sample") || "";
    bPhone.maxLength = digits;
    bPhone.minLength = digits;
    bPhone.placeholder = sample ? `e.g., ${sample}` : `${digits} digits`;
    bPhone.value = bPhone.value.replace(/\D+/g, "").slice(0, digits);
  }
  bCode.addEventListener("change", syncBlPhone);
  bPhone.addEventListener("input", syncBlPhone);
  syncBlPhone();
</script>
<?php renderPageEnd(); ?>