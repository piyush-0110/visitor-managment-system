<?php
require_once '../config/db.php';
require_once '../includes/auth.php';
require_once '../includes/layout.php';
require_once '../includes/phone_libphonenumber.php';
requireLogin();

$currentUserId = (int)$_SESSION['user_id'];

$totalVisitors = (int)$pdo->query("SELECT COUNT(*) FROM visitors")->fetchColumn();
$activeInside  = (int)$pdo->query("SELECT COUNT(*) FROM visits WHERE status = 'checked_in'")->fetchColumn();
$pendingCount  = (int)$pdo->query("SELECT COUNT(*) FROM visits WHERE status = 'pending'")->fetchColumn();
$todayVisits   = (int)$pdo->query("SELECT COUNT(*) FROM visits WHERE DATE(check_in_time) = CURDATE()")->fetchColumn();

$rawCounts = $pdo->query("SELECT status, COUNT(*) AS cnt FROM visits GROUP BY status")->fetchAll(PDO::FETCH_KEY_PAIR);
$pieData = [
    'pending'     => (int)($rawCounts['pending'] ?? 0),
    'approved'    => (int)($rawCounts['approved'] ?? 0),
    'checked_in'  => (int)($rawCounts['checked_in'] ?? 0),
    'checked_out' => (int)($rawCounts['checked_out'] ?? 0),
    'rejected'    => (int)($rawCounts['rejected'] ?? 0),
];

$notifStmt = $pdo->prepare("SELECT notification_id, message, created_at FROM notifications WHERE user_id = ? AND is_read = 0 ORDER BY notification_id DESC");
$notifStmt->execute([$currentUserId]);
$unreadNotifs = $notifStmt->fetchAll();

$recentVisits = $pdo->query("
    SELECT v.visit_id, vis.name AS visitor_name, vis.phone, vis.organization,
           COALESCE(u.name, v.custom_host_name) AS host_name,
           v.purpose, v.status, v.check_in_time
    FROM visits v
    JOIN visitors vis ON v.visitor_id = vis.visitor_id
    LEFT JOIN users u ON v.host_id = u.user_id
    ORDER BY v.visit_id DESC
    LIMIT 10
")->fetchAll();

renderPageStart('Dashboard');
?>
<div class="vms-bg-layer vms-bg-layer--light"></div>

<div style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:0.75rem; margin-bottom:1.25rem;">
  <div>
    <h2 style="font-size:1.2rem; font-weight:700; margin:0;">Welcome back, <?= htmlspecialchars($_SESSION['name']) ?></h2>
    <small style="color:var(--muted);">IST Time: <?= date('d M Y, h:i A') ?></small>
  </div>
  <span id="notifBadge" style="background:var(--danger-soft); color:#991b1b; padding:0.35rem 0.85rem; border-radius:999px; font-size:0.82rem; font-weight:700;">
    <?= count($unreadNotifs) ?> Unread Alerts
  </span>
</div>

<div class="stats-grid">
  <div class="card stat-card success">
    <div class="stat-label">Currently Inside</div>
    <div class="stat-value"><?= $activeInside ?></div>
  </div>
  <div class="card stat-card warning">
    <div class="stat-label">Pending Approvals</div>
    <div class="stat-value"><?= $pendingCount ?></div>
  </div>
  <div class="card stat-card">
    <div class="stat-label">Today's Check-Ins</div>
    <div class="stat-value"><?= $todayVisits ?></div>
  </div>
  <div class="card stat-card slate">
    <div class="stat-label">Total Registered Visitors</div>
    <div class="stat-value"><?= $totalVisitors ?></div>
  </div>
</div>

<div style="display:grid; grid-template-columns: repeat(auto-fit, minmax(320px, 1fr)); gap:1.25rem; margin-bottom:1.5rem;">
  <div class="card" style="margin-bottom:0;">
    <h3 style="font-size:1.02rem; margin-bottom:0.65rem;">Visit Status Pie Chart</h3>
    <div style="max-width:300px; margin:0 auto;">
      <canvas id="visitStatusPieChart"></canvas>
    </div>
  </div>

  <div id="notifPanel" class="card" style="margin-bottom:0; border-left:4px solid var(--primary);">
    <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:0.65rem;">
      <h3 style="font-size:1.02rem; margin:0;">Host Arrival Notifications</h3>
      <?php if (!empty($unreadNotifs)): ?>
        <button type="button" id="markReadBtn" class="btn btn-sm btn-dark">Mark All Read</button>
      <?php endif; ?>
    </div>
    <div id="notifList">
      <?php if (empty($unreadNotifs)): ?>
        <p style="color:var(--muted); font-size:0.9rem;">No new visitor arrival notifications.</p>
      <?php else: ?>
        <ul style="list-style:none; display:flex; flex-direction:column; gap:0.5rem; padding:0; margin:0;">
          <?php foreach ($unreadNotifs as $n): ?>
            <li style="background:#f8fafc; padding:0.65rem 0.9rem; border-radius:8px; border:1px solid var(--border); display:flex; justify-content:space-between; align-items:center; gap:0.75rem;">
              <span style="font-size:0.88rem;"><?= htmlspecialchars($n['message']) ?></span>
              <small style="color:var(--muted); white-space:nowrap;"><?= htmlspecialchars($n['created_at']) ?></small>
            </li>
          <?php endforeach; ?>
        </ul>
      <?php endif; ?>
    </div>
  </div>
</div>

<div class="card">
  <h3 style="font-size:1.05rem; margin-bottom:0.75rem;">Recent Visitor Activity</h3>
  <div class="table-wrap">
    <table>
      <thead>
        <tr>
          <th>ID</th>
          <th>Visitor</th>
          <th>Organization</th>
          <th>Host</th>
          <th>Purpose</th>
          <th>Status</th>
          <th>Check-In (IST)</th>
        </tr>
      </thead>
      <tbody>
        <?php foreach ($recentVisits as $row): ?>
          <tr>
            <td><strong>#<?= (int)$row['visit_id'] ?></strong></td>
            <td><strong><?= htmlspecialchars($row['visitor_name']) ?></strong><br><small style="color:var(--muted)"><?= htmlspecialchars($row['phone']) ?></small></td>
            <td><?= htmlspecialchars($row['organization'] ?: '—') ?></td>
            <td><?= htmlspecialchars($row['host_name'] ?: '—') ?></td>
            <td><?= htmlspecialchars($row['purpose']) ?></td>
            <td><span class="status status-<?= htmlspecialchars($row['status']) ?>"><?= htmlspecialchars(str_replace('_', ' ', $row['status'])) ?></span></td>
            <td><?= htmlspecialchars($row['check_in_time'] ?: '—') ?></td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/chart.js@4.6.3/dist/chart.umd.min.js"></script>
<script>
  const pieCtx = document.getElementById("visitStatusPieChart");
  if (pieCtx && window.Chart) {
    new Chart(pieCtx, {
      type: "pie",
      data: {
        labels: ["Pending", "Approved", "Checked In", "Checked Out", "Rejected"],
        datasets: [{
          data: [
            <?= $pieData['pending'] ?>,
            <?= $pieData['approved'] ?>,
            <?= $pieData['checked_in'] ?>,
            <?= $pieData['checked_out'] ?>,
            <?= $pieData['rejected'] ?>
          ],
          backgroundColor: ["#f59e0b", "#2563eb", "#16a34a", "#64748b", "#dc2626"]
        }]
      },
      options: {
        responsive: true,
        plugins: { legend: { position: "bottom" } }
      }
    });
  }

  const markBtn = document.getElementById("markReadBtn");
  if (markBtn) {
    markBtn.addEventListener("click", async () => {
      const res = await fetch("/api/mark_notifications.php", { method: "POST" });
      const data = await res.json();
      if (data.status === "ok") {
        document.getElementById("notifList").innerHTML = '<p style="color:var(--muted); font-size:0.9rem;">All notifications marked as read.</p>';
        document.getElementById("notifBadge").textContent = "0 Unread Alerts";
        markBtn.remove();
      }
    });
  }
</script>

<?php renderPageEnd(); ?>