<?php
require_once '../config/db.php';
require_once '../includes/auth.php';
require_once '../includes/layout.php';
requireLogin(['admin', 'security']);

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

$pdo->exec("
    CREATE TABLE IF NOT EXISTS organizations (
        org_id INT AUTO_INCREMENT PRIMARY KEY,
        name VARCHAR(180) NOT NULL UNIQUE,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
    )
");

// Direct CSV / PDF report export handler so it never returns 404 on Render
if (isset($_GET['download']) && in_array($_GET['download'], ['csv', 'pdf'], true)) {
    $rows = $pdo->query("
        SELECT v.visit_id, vis.name AS visitor_name, vis.phone, vis.organization,
               COALESCE(u.name, v.custom_host_name, 'Unassigned') AS host_name,
               v.purpose, v.status, v.check_in_time, v.check_out_time
        FROM visits v
        JOIN visitors vis ON v.visitor_id = vis.visitor_id
        LEFT JOIN users u ON v.host_id = u.user_id
        ORDER BY v.visit_id DESC
    ")->fetchAll(PDO::FETCH_ASSOC);

    if ($_GET['download'] === 'csv') {
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="vms_report_ist_' . date('Ymd_His') . '.csv"');
        $out = fopen('php://output', 'w');
        fputput_header:
        fputcsv($out, ['Visit ID', 'Visitor Name', 'Phone', 'Organization', 'Host', 'Purpose', 'Status', 'Check-In (IST)', 'Check-Out (IST)']);
        foreach ($rows as $r) {
            fputcsv($out, [
                $r['visit_id'],
                $r['visitor_name'],
                $r['phone'],
                $r['organization'] ?: '',
                $r['host_name'],
                $r['purpose'],
                $r['status'],
                $r['check_in_time'] ?: '',
                $r['check_out_time'] ?: ''
            ]);
        }
        fclose($out);
        exit;
    }

    // Minimal valid single-page PDF generator
    $lines = ["Smart VMS Report (IST) - " . date('d M Y h:i A'), "----------------------------------------"];
    foreach ($rows as $r) {
        $line = sprintf(
            "#%d | %s | %s | %s | %s",
            $r['visit_id'],
            $r['visitor_name'],
            $r['organization'] ?: 'No Org',
            $r['status'],
            $r['check_in_time'] ?: 'N/A'
        );
        $lines[] = preg_replace('/[^\x20-\x7E]/', '', substr($line, 0, 95));
    }

    $streamContent = "BT\n/F1 10 Tf\n40 760 Td\n14 TL\n";
    foreach ($lines as $idx => $txt) {
        $escaped = str_replace(['\\', '(', ')'], ['\\\\', '\\(', '\\)'], $txt);
        $streamContent .= ($idx === 0 ? "" : "T*\n") . "({$escaped}) Tj\n";
    }
    $streamContent .= "ET\n";

    $pdf  = "%PDF-1.4\n";
    $pdf .= "1 0 obj\n<< /Type /Catalog /Pages 2 0 R >>\nendobj\n";
    $pdf .= "2 0 obj\n<< /Type /Pages /Kids [3 0 R] /Count 1 >>\nendobj\n";
    $pdf .= "3 0 obj\n<< /Type /Page /Parent 2 0 R /MediaBox [0 0 612 792] /Contents 4 0 R /Resources << /Font << /F1 5 0 R >> >> >>\nendobj\n";
    $pdf .= "4 0 obj\n<< /Length " . strlen($streamContent) . " >>\nstream\n" . $streamContent . "endstream\nendobj\n";
    $pdf .= "5 0 obj\n<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica >>\nendobj\n";
    $pdf .= "xref\n0 6\n0000000000 65535 f \ntrailer\n<< /Size 6 /Root 1 0 R >>\nstartxref\n0\n%%EOF";

    header('Content-Type: application/pdf');
    header('Content-Disposition: attachment; filename="vms_report_ist_' . date('Ymd_His') . '.pdf"');
    header('Content-Length: ' . strlen($pdf));
    echo $pdf;
    exit;
}

$message = '';
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (isset($_POST['add_org'])) {
        $orgName = trim($_POST['org_name'] ?? '');
        if ($orgName === '') {
            $error = "Please enter an organization name.";
        } else {
            $pdo->prepare("INSERT IGNORE INTO organizations (name) VALUES (?)")->execute([$orgName]);
            logAudit($pdo, (int)$_SESSION['user_id'], "Added organization '$orgName'");
            $message = "Organization '$orgName' saved.";
        }
    } elseif (isset($_POST['delete_org_id'])) {
        $orgId = (int)$_POST['delete_org_id'];
        $row = $pdo->prepare("SELECT name FROM organizations WHERE org_id = ?");
        $row->execute([$orgId]);
        $orgRow = $row->fetch();
        $pdo->prepare("DELETE FROM organizations WHERE org_id = ?")->execute([$orgId]);
        if ($orgRow) {
            logAudit($pdo, (int)$_SESSION['user_id'], "Deleted organization '{$orgRow['name']}'");
        }
        $message = "Organization removed.";
    }
}

$totalVisits    = (int)$pdo->query("SELECT COUNT(*) FROM visits")->fetchColumn();
$checkedInCnt   = (int)$pdo->query("SELECT COUNT(*) FROM visits WHERE status = 'checked_in'")->fetchColumn();
$checkedOutCnt  = (int)$pdo->query("SELECT COUNT(*) FROM visits WHERE status = 'checked_out'")->fetchColumn();
$blacklistedCnt = (int)$pdo->query("SELECT COUNT(*) FROM blacklist")->fetchColumn();
$organizations  = $pdo->query("SELECT * FROM organizations ORDER BY name ASC")->fetchAll();

renderPageStart('Organization & Report');
?>
<div class="vms-bg-layer vms-bg-layer--light"></div>

<div class="card" style="border-radius:14px; background:linear-gradient(135deg, #0f172a, #1e3a8a); color:#ffffff; margin-bottom:1.5rem;">
  <h2 style="font-size:1.25rem; margin:0 0 0.35rem; color:#ffffff;">Organization &amp; Report</h2>
  <p style="margin:0; font-size:0.9rem; color:#cbd5e1;">Manage visitor organizations and download CSV or PDF reports as of <?= date('d M Y, h:i A') ?> IST.</p>
</div>

<?php if ($error): ?><div class="alert-error"><?= htmlspecialchars($error) ?></div><?php endif; ?>
<?php if ($message): ?><div class="alert-success"><?= htmlspecialchars($message) ?></div><?php endif; ?>

<div class="stats-grid">
  <div class="card stat-card"><div class="stat-label">Total Visits</div><div class="stat-value"><?= $totalVisits ?></div></div>
  <div class="card stat-card success"><div class="stat-label">Checked In</div><div class="stat-value"><?= $checkedInCnt ?></div></div>
  <div class="card stat-card slate"><div class="stat-label">Checked Out</div><div class="stat-value"><?= $checkedOutCnt ?></div></div>
  <div class="card stat-card warning"><div class="stat-label">Blacklisted Entries</div><div class="stat-value"><?= $blacklistedCnt ?></div></div>
</div>

<div class="card" style="border-radius:14px; margin-bottom:1.5rem;">
  <h3 style="font-size:1.08rem; margin:0 0 0.5rem;">Export Reports</h3>
  <p style="color:var(--muted); font-size:0.88rem; margin-bottom:1.1rem;">Download formatted reports generated from your database in IST.</p>
  <div style="display:flex; flex-wrap:wrap; gap:0.75rem;">
    <a href="?download=csv" class="btn">Download CSV Report</a>
    <a href="?download=pdf" class="btn btn-dark">Download PDF Report</a>
  </div>
</div>

<div class="card" style="border-radius:14px; margin-bottom:1.5rem;">
  <h3 style="font-size:1.08rem; margin:0 0 0.75rem;">Add Organization</h3>
  <form method="POST" style="display:flex; flex-wrap:wrap; gap:0.75rem; align-items:end;">
        <?= csrfInputField() ?>
    <input type="hidden" name="add_org" value="1">
    <div style="flex:1 1 260px;">
      <label for="org_name">Organization Name *</label>
      <input type="text" id="org_name" name="org_name" placeholder="Enter organization or college name" required>
    </div>
    <button type="submit" class="btn">Add Organization</button>
  </form>
</div>

<div class="card" style="border-radius:14px;">
  <h3 style="font-size:1.08rem; margin:0 0 0.75rem;">Saved Organizations (Delete Organization)</h3>
  <div class="table-wrap">
    <table>
      <thead>
        <tr>
          <th>#</th>
          <th>Organization Name</th>
          <th>Action</th>
        </tr>
      </thead>
      <tbody>
        <?php if (empty($organizations)): ?>
          <tr><td colspan="3" style="text-align:center; color:var(--muted);">No organizations added yet.</td></tr>
        <?php else: ?>
          <?php foreach ($organizations as $o): ?>
            <tr>
              <td>#<?= (int)$o['org_id'] ?></td>
              <td><strong><?= htmlspecialchars($o['name']) ?></strong></td>
              <td>
                <form method="POST" onsubmit="return confirm('Delete organization \'<?= htmlspecialchars(addslashes($o['name'])) ?>\'?');">
                  <input type="hidden" name="delete_org_id" value="<?= (int)$o['org_id'] ?>">
                  <button type="submit" class="btn btn-sm btn-danger">Delete Organization</button>
                </form>
              </td>
            </tr>
          <?php endforeach; ?>
        <?php endif; ?>
      </tbody>
    </table>
  </div>
</div>
<?php renderPageEnd(); ?>