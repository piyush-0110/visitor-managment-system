<?php
require_once '../config/db.php';
require_once '../includes/auth.php';
require_once '../includes/layout.php';
require_once '../includes/phone_libphonenumber.php';
requireLogin();

$countryRules = getVmsPhoneRegions();
$hosts = $pdo->query("SELECT user_id, name, role FROM users ORDER BY name ASC")->fetchAll();
$nowIstInput = date('Y-m-d\TH:i');
$message = '';
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $name         = trim($_POST['name'] ?? '');
    $countryCode  = trim($_POST['country_code'] ?? '+91');
    $rawPhone     = $_POST['phone'] ?? '';
    $email        = trim($_POST['email'] ?? '');
    $organization = trim($_POST['organization'] ?? '');
    $hostId       = (int)($_POST['host_id'] ?? 0);
    $visitDateRaw = trim($_POST['visit_date'] ?? '');
    $purpose      = trim($_POST['purpose'] ?? '');

    $phoneCheck = validatePhoneWithLibPhoneNumber($countryCode, $rawPhone);
    $dtIst = DateTime::createFromFormat('Y-m-d\TH:i', $visitDateRaw, new DateTimeZone('Asia/Kolkata'));

    if (!$phoneCheck['valid']) {
        $error = $phoneCheck['error'];
    } elseif (!$dtIst) {
        $error = "Please choose a valid appointment date & time in IST.";
    } elseif ($name && $hostId > 0 && $purpose) {
        $phone = $phoneCheck['formatted'];
        $visitDateSql = $dtIst->format('Y-m-d H:i:s');

        $stmt = $pdo->prepare("SELECT visitor_id FROM visitors WHERE phone = ? OR phone = ?");
        $stmt->execute([$phone, $phoneCheck['digits']]);
        $vis = $stmt->fetch();

        if ($vis) {
            $visitorId = (int)$vis['visitor_id'];
        } else {
            $pdo->prepare("INSERT INTO visitors (name, phone, email, organization) VALUES (?, ?, ?, ?)")
                ->execute([$name, $phone, $email, $organization]);
            $visitorId = (int)$pdo->lastInsertId();
        }

        $pdo->prepare("INSERT INTO appointments (visitor_id, host_id, visit_date, purpose, status) VALUES (?, ?, ?, ?, 'scheduled')")
            ->execute([$visitorId, $hostId, $visitDateSql, $purpose]);

        $pdo->prepare("INSERT INTO notifications (user_id, message) VALUES (?, ?)")
            ->execute([$hostId, "Appointment scheduled with $name [$phone] on " . $dtIst->format('d M Y, h:i A') . " IST. Purpose: $purpose"]);

        logAudit($pdo, (int)$_SESSION['user_id'], "Created IST appointment for $name ($phone) on $visitDateSql");
        $message = "Appointment scheduled for " . $dtIst->format('d M Y, h:i A') . " IST.";
    } else {
        $error = "Please complete all required appointment fields.";
    }
}

$appointments = $pdo->query("
    SELECT a.appointment_id, a.visit_date, a.purpose, a.status,
           vis.name AS visitor_name, vis.phone, vis.organization, u.name AS host_name
    FROM appointments a
    JOIN visitors vis ON a.visitor_id = vis.visitor_id
    LEFT JOIN users u ON a.host_id = u.user_id
    ORDER BY a.visit_date DESC
")->fetchAll();

renderPageStart('Appointments');
?>
<div class="vms-bg-layer vms-bg-layer--light"></div>

<style>
  .appt-phone-field .vms-phone-control {
    display: flex;
    gap: 0.45rem;
    align-items: stretch;
    width: 100%;
  }
  .appt-phone-field .vms-code-select {
    flex: 0 0 132px;
    width: 132px;
    min-width: 112px;
    padding-left: 0.5rem;
    padding-right: 0.4rem;
    font-size: 0.85rem;
  }
  .appt-phone-field .vms-phone-control input[type="tel"] {
    flex: 1 1 auto;
    min-width: 0;
    width: 100%;
  }
</style>

<div class="card" style="max-width:900px; margin:0 auto 1.5rem; border-radius:14px;">
  <img src="/assets/media/vms_lobby_art.png" alt="Appointment check-in reception" class="vms-banner-img">
  <div style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:0.5rem; margin-bottom:1rem;">
    <div>
      <h2 style="font-size:1.18rem; margin:0;">Schedule Visitor Appointment</h2>
      <p style="color:var(--muted); font-size:0.86rem; margin:0.2rem 0 0;">All appointment times are recorded in Indian Standard Time (IST).</p>
    </div>
    <span style="background:#eff6ff; color:#1d4ed8; padding:0.3rem 0.7rem; border-radius:999px; font-size:0.78rem; font-weight:700;">
      IST: <?= date('d M Y, h:i A') ?>
    </span>
  </div>

  <?php if ($error): ?><div class="alert-error"><?= htmlspecialchars($error) ?></div><?php endif; ?>
  <?php if ($message): ?><div class="alert-success"><?= htmlspecialchars($message) ?></div><?php endif; ?>

  <form method="POST" action="">
        <?= csrfInputField() ?>
    <div style="display:grid; grid-template-columns:repeat(auto-fit, minmax(250px, 1fr)); gap:1rem;">
      <div class="form-group">
        <label for="appt_name">Visitor Name *</label>
        <input type="text" id="appt_name" name="name" required>
      </div>
      <div class="form-group appt-phone-field">
        <label for="appt_phone">Phone Number *</label>
        <?php renderPhoneControl('appt_country_code', 'appt_phone', $countryRules, '+91'); ?>
      </div>
      <div class="form-group">
        <label for="appt_host">Host *</label>
        <select id="appt_host" name="host_id" required>
          <option value="">-- Select Host --</option>
          <?php foreach ($hosts as $h): ?>
            <option value="<?= (int)$h['user_id'] ?>"><?= htmlspecialchars($h['name']) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="form-group">
        <label for="visit_date">Date &amp; Time (IST) *</label>
        <input type="datetime-local" id="visit_date" name="visit_date" value="<?= htmlspecialchars($nowIstInput) ?>" required>
      </div>
      <div class="form-group">
        <label for="appt_org">Organization</label>
        <input type="text" id="appt_org" name="organization" placeholder="Optional">
      </div>
      <div class="form-group">
        <label for="appt_email">Email</label>
        <input type="email" id="appt_email" name="email" placeholder="Optional">
      </div>
      <div class="form-group" style="grid-column:1 / -1;">
        <label for="appt_purpose">Purpose *</label>
        <input type="text" id="appt_purpose" name="purpose" required>
      </div>
    </div>
    <button type="submit" class="btn">Save Appointment</button>
  </form>
</div>

<div class="card">
  <h3 style="font-size:1.05rem; margin-bottom:0.75rem;">Upcoming &amp; Past Appointments (IST)</h3>
  <div class="table-wrap">
    <table>
      <thead>
        <tr>
          <th>#</th>
          <th>Visitor</th>
          <th>Phone</th>
          <th>Host</th>
          <th>Scheduled Time (IST)</th>
          <th>Purpose</th>
          <th>Status</th>
        </tr>
      </thead>
      <tbody>
        <?php foreach ($appointments as $a): ?>
          <tr>
            <td>#<?= (int)$a['appointment_id'] ?></td>
            <td><strong><?= htmlspecialchars($a['visitor_name']) ?></strong></td>
            <td><?= htmlspecialchars($a['phone']) ?></td>
            <td><?= htmlspecialchars($a['host_name'] ?: '—') ?></td>
            <td><?= htmlspecialchars($a['visit_date']) ?></td>
            <td><?= htmlspecialchars($a['purpose']) ?></td>
            <td><span class="status status-<?= htmlspecialchars($a['status']) ?>"><?= htmlspecialchars($a['status']) ?></span></td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</div>

<script>
  const aCode = document.getElementById("appt_country_code");
  const aPhone = document.getElementById("appt_phone");
  function syncApptPhone() {
    const opt = aCode.options[aCode.selectedIndex];
    const digits = parseInt(opt.getAttribute("data-digits") || "10", 10);
    const sample = opt.getAttribute("data-sample") || "";
    aPhone.maxLength = digits;
    aPhone.minLength = digits;
    aPhone.placeholder = sample ? `e.g., ${sample}` : `${digits} digits`;
    aPhone.value = aPhone.value.replace(/\D+/g, "").slice(0, digits);
  }
  aCode.addEventListener("change", syncApptPhone);
  aPhone.addEventListener("input", syncApptPhone);
  syncApptPhone();
</script>
<?php renderPageEnd(); ?>