<?php
require_once '../config/db.php';
require_once '../includes/auth.php';
require_once '../includes/layout.php';
require_once '../includes/phone_libphonenumber.php';
requireLogin();

$pdo->exec("
    CREATE TABLE IF NOT EXISTS organizations (
        org_id INT AUTO_INCREMENT PRIMARY KEY,
        name VARCHAR(180) NOT NULL UNIQUE,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
    )
");

$defaultOrgs = [
    'Acropolis Institute of Technology & Research',
    'RGPV University',
    'Corporate / Industry Partner',
    'Government / Official Guest',
    'Parent / Guardian',
    'Academic / Guest Faculty',
];
$insDefaultOrg = $pdo->prepare("INSERT IGNORE INTO organizations (name) VALUES (?)");
foreach ($defaultOrgs as $defOrg) {
    $insDefaultOrg->execute([$defOrg]);
}

$countryRules = getVmsPhoneRegions();
$orgOptions = $pdo->query("SELECT name FROM organizations ORDER BY name ASC")->fetchAll(PDO::FETCH_COLUMN);
$hosts = $pdo->query("SELECT user_id, name, role FROM users ORDER BY name ASC")->fetchAll();

$message = '';
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $name           = trim($_POST['name'] ?? '');
    $countryCode    = trim($_POST['country_code'] ?? '+91');
    $rawPhone       = $_POST['phone'] ?? '';
    $email          = trim($_POST['email'] ?? '');
    $orgSelection   = $_POST['organization_select'] ?? '';
    $customOrgName  = trim($_POST['custom_organization'] ?? '');
    $hostSelection  = $_POST['host_id'] ?? '';
    $customHostName = trim($_POST['custom_host_name'] ?? '');
    $purpose        = trim($_POST['purpose'] ?? '');

    $isOtherOrg     = ($orgSelection === 'other');
    $organization   = $isOtherOrg ? $customOrgName : trim($orgSelection);
    $validOrg       = !$isOtherOrg || ($customOrgName !== '');

    $isOtherHost    = ($hostSelection === 'other');
    $hostId         = $isOtherHost ? null : (int)$hostSelection;
    $validHost      = $isOtherHost ? ($customHostName !== '') : ($hostId > 0);

    $phoneCheck = validatePhoneWithLibPhoneNumber($countryCode, $rawPhone);

    if (!$phoneCheck['valid']) {
        $error = $phoneCheck['error'];
    } elseif (!$validOrg) {
        $error = "Please enter a custom organization name when 'Other' is selected.";
    } elseif ($name && $validHost && $purpose) {
        if ($organization !== '') {
            $pdo->prepare("INSERT IGNORE INTO organizations (name) VALUES (?)")->execute([$organization]);
        }

        $phone = $phoneCheck['formatted'];
        $digitsOnly = $phoneCheck['digits'];

        $stmt = $pdo->prepare("SELECT visitor_id, is_blacklisted FROM visitors WHERE phone = ? OR phone = ? OR phone LIKE ?");
        $stmt->execute([$phone, $digitsOnly, '%' . $digitsOnly]);
        $existing = $stmt->fetch();

        if ($existing && (int)$existing['is_blacklisted'] === 1) {
            $error = "SECURITY ALERT: This visitor ($phone) is blacklisted and cannot be registered.";
            logAudit($pdo, (int)$_SESSION['user_id'], "Blocked blacklisted visitor attempt: $name ($phone)");
        } else {
            if ($existing) {
                $visitorId = (int)$existing['visitor_id'];
                if ($organization !== '') {
                    $pdo->prepare("UPDATE visitors SET name = ?, phone = ?, organization = ? WHERE visitor_id = ?")
                        ->execute([$name, $phone, $organization, $visitorId]);
                }
            } else {
                $pdo->prepare("INSERT INTO visitors (name, phone, email, organization) VALUES (?, ?, ?, ?)")
                    ->execute([$name, $phone, $email, $organization]);
                $visitorId = (int)$pdo->lastInsertId();
            }

            $pdo->prepare("INSERT INTO visits (visitor_id, host_id, custom_host_name, purpose, status) VALUES (?, ?, ?, ?, 'pending')")
                ->execute([$visitorId, $hostId, $isOtherHost ? $customHostName : null, $purpose]);
            $visitId = (int)$pdo->lastInsertId();

            if (!$isOtherHost && $hostId) {
                $orgSuffix = $organization !== '' ? " ($organization)" : "";
                $notifMsg = "New visitor $name$orgSuffix [$phone] is waiting at reception. Purpose: $purpose (Visit #$visitId)";
                $pdo->prepare("INSERT INTO notifications (user_id, message) VALUES (?, ?)")->execute([$hostId, $notifMsg]);
            }

            logAudit($pdo, (int)$_SESSION['user_id'], "Registered visitor #$visitorId ($name) for Visit #$visitId");
            $message = "Visitor registered successfully! Visit ID #$visitId is awaiting gate approval.";
        }
    } else {
        $error = "Please fill in all required fields.";
    }
}

renderPageStart('Register Visitor');
?>
<div class="vms-bg-layer vms-bg-layer--light"></div>

<div class="card" style="max-width:860px; margin:0 auto; border-radius:14px; background:rgba(255,255,255,0.96);">
  <img src="/assets/media/vms_lobby_art.png" alt="Reception desk and smart check-in gate" class="vms-banner-img">
  <h2 style="font-size:1.2rem; margin-bottom:0.25rem;">Visitor Registration</h2>
  <p style="color:var(--muted); font-size:0.88rem; margin-bottom:1.25rem;">Register walk-in visitors with international phone validation and host alerts.</p>

  <?php if ($error): ?><div class="alert-error"><?= htmlspecialchars($error) ?></div><?php endif; ?>
  <?php if ($message): ?><div class="alert-success"><?= htmlspecialchars($message) ?></div><?php endif; ?>

  <form id="visitorForm" method="POST" action="">
        <?= csrfInputField() ?>
    <div style="display:grid; grid-template-columns:repeat(auto-fit, minmax(240px, 1fr)); gap:1rem;">
      <div class="form-group">
        <label for="name">Full Name *</label>
        <input type="text" id="name" name="name" placeholder="Enter visitor full name" required>
      </div>

      <div class="form-group">
        <label for="phone">Phone Number *</label>
        <?php renderPhoneControl('reg_country_code', 'phone', $countryRules, '+91'); ?>
      </div>

      <div class="form-group">
        <label for="organizationSelect">Organization / Institution</label>
        <select id="organizationSelect" name="organization_select">
          <option value="">-- Select Organization --</option>
          <?php foreach ($orgOptions as $org): ?>
            <option value="<?= htmlspecialchars($org) ?>"><?= htmlspecialchars($org) ?></option>
          <?php endforeach; ?>
          <option value="other">Other (Enter Custom Organization)</option>
        </select>
        <div id="customOrgGroup" style="display:none; margin-top:0.5rem;">
          <input type="text" id="customOrganization" name="custom_organization" placeholder="Enter custom organization name">
        </div>
      </div>

      <div class="form-group">
        <label for="email">Email Address</label>
        <input type="email" id="email" name="email" placeholder="visitor@example.com">
      </div>

      <div class="form-group">
        <label for="host_id">Whom to Meet? (Host) *</label>
        <select id="host_id" name="host_id" required>
          <option value="">-- Select Host --</option>
          <?php foreach ($hosts as $h): ?>
            <option value="<?= (int)$h['user_id'] ?>"><?= htmlspecialchars($h['name']) ?> (<?= ucfirst($h['role']) ?>)</option>
          <?php endforeach; ?>
          <option value="other">Other (Enter Name Manually)</option>
        </select>
        <div id="customHostGroup" style="display:none; margin-top:0.5rem;">
          <input type="text" id="custom_host_name" name="custom_host_name" placeholder="Enter host name">
        </div>
      </div>

      <div class="form-group">
        <label for="purpose">Purpose of Visit *</label>
        <input type="text" id="purpose" name="purpose" placeholder="e.g., Faculty Meeting / Project Viva" required>
      </div>
    </div>
    <button type="submit" class="btn" style="margin-top:0.75rem;">Register Visitor</button>
  </form>
</div>

<script>
  const hostSelect = document.getElementById("host_id");
  const customHostGroup = document.getElementById("customHostGroup");
  const customHostInput = document.getElementById("custom_host_name");
  hostSelect.addEventListener("change", () => {
    const isOther = hostSelect.value === "other";
    customHostGroup.style.display = isOther ? "block" : "none";
    customHostInput.required = isOther;
    if (!isOther) customHostInput.value = "";
  });

  const orgSelect = document.getElementById("organizationSelect");
  const customOrgGroup = document.getElementById("customOrgGroup");
  const customOrgInput = document.getElementById("customOrganization");
  orgSelect.addEventListener("change", () => {
    const isOther = orgSelect.value === "other";
    customOrgGroup.style.display = isOther ? "block" : "none";
    customOrgInput.required = isOther;
    if (!isOther) customOrgInput.value = "";
  });

  const codeEl = document.getElementById("reg_country_code");
  const phoneEl = document.getElementById("phone");
  function syncPhone() {
    const opt = codeEl.options[codeEl.selectedIndex];
    const digits = parseInt(opt.getAttribute("data-digits") || "10", 10);
    const sample = opt.getAttribute("data-sample") || "";
    phoneEl.maxLength = digits;
    phoneEl.minLength = digits;
    phoneEl.placeholder = sample ? `e.g., ${sample}` : `${digits} digits`;
    phoneEl.value = phoneEl.value.replace(/\D+/g, "").slice(0, digits);
  }
  codeEl.addEventListener("change", syncPhone);
  phoneEl.addEventListener("input", syncPhone);
  syncPhone();
</script>
<?php renderPageEnd(); ?>