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

$totalVisits    = (int)$pdo->query("SELECT COUNT(*) FROM visits")->fetchColumn();
$checkedInCnt   = (int)$pdo->query("SELECT COUNT(*) FROM visits WHERE status = 'checked_in'")->fetchColumn();
$checkedOutCnt  = (int)$pdo->query("SELECT COUNT(*) FROM visits WHERE status = 'checked_out'")->fetchColumn();
$blacklistedCnt = (int)$pdo->query("SELECT COUNT(*) FROM blacklist")->fetchColumn();

renderPageStart('Python Reports');
?>
<div class="vms-bg-layer vms-bg-layer--light"></div>

<div class="card" style="border-radius:14px; background:linear-gradient(135deg, #0f172a, #1e3a8a); color:#ffffff; margin-bottom:1.5rem;">
  <h2 style="font-size:1.25rem; margin:0 0 0.35rem; color:#ffffff;">Analytics &amp; Python Report Exports</h2>
  <p style="margin:0; font-size:0.9rem; color:#cbd5e1;">Generate downloadable CSV and PDF visitor summaries as of <?= date('d M Y, h:i A') ?> IST.</p>
</div>

<div class="stats-grid">
  <div class="card stat-card"><div class="stat-label">Total Visits</div><div class="stat-value"><?= $totalVisits ?></div></div>
  <div class="card stat-card success"><div class="stat-label">Checked In</div><div class="stat-value"><?= $checkedInCnt ?></div></div>
  <div class="card stat-card slate"><div class="stat-label">Checked Out</div><div class="stat-value"><?= $checkedOutCnt ?></div></div>
  <div class="card stat-card warning"><div class="stat-label">Blacklisted Entries</div><div class="stat-value"><?= $blacklistedCnt ?></div></div>
</div>

<div class="card" style="border-radius:14px;">
  <h3 style="font-size:1.08rem; margin:0 0 0.5rem;">Export Reports</h3>
  <p style="color:var(--muted); font-size:0.88rem; margin-bottom:1.1rem;">Download formatted reports generated from your database in IST.</p>
  <div style="display:flex; flex-wrap:wrap; gap:0.75rem;">
    <a href="/api/export_report.php?format=csv" class="btn">Download CSV Report</a>
    <a href="/api/export_report.php?format=pdf" class="btn btn-dark">Download PDF Report</a>
  </div>
</div>
<?php renderPageEnd(); ?>