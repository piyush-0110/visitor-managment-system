<?php
require_once '../config/db.php';
require_once '../includes/auth.php';
require_once '../includes/layout.php';
requireLogin();

$currentUserId = (int)$_SESSION['user_id'];
$statusFilter  = $_GET['status'] ?? 'all';
$allowedFilters = ['all', 'pending', 'approved', 'checked_in', 'checked_out', 'rejected'];
if (!in_array($statusFilter, $allowedFilters, true)) {
    $statusFilter = 'all';
}

// Fetch KPI metrics
$totalVisitors = (int)$pdo->query("SELECT COUNT(*) FROM visitors")->fetchColumn();
$activeInside  = (int)$pdo->query("SELECT COUNT(*) FROM visits WHERE status = 'checked_in'")->fetchColumn();
$pendingCount  = (int)$pdo->query("SELECT COUNT(*) FROM visits WHERE status = 'pending'")->fetchColumn();
$todayVisits   = (int)$pdo->query("SELECT COUNT(*) FROM visits WHERE DATE(check_in_time) = CURDATE()")->fetchColumn();

// Fetch status counts for visual distribution bars
$statusCounts = $pdo->query("SELECT status, COUNT(*) AS total FROM visits GROUP BY status")->fetchAll(PDO::FETCH_KEY_PAIR);

// Fetch unread notifications for the logged-in user
$notifStmt = $pdo->prepare("
    SELECT notification_id, message, created_at
    FROM notifications
    WHERE user_id = ? AND is_read = 0
    ORDER BY notification_id DESC
");
$notifStmt->execute([$currentUserId]);
$unreadNotifs = $notifStmt->fetchAll();

// Fetch recent visits (supports both registered and custom 'Other' hosts)
$stmt = $pdo->query("
    SELECT v.visit_id, vis.name AS visitor_name, vis.phone, vis.organization,
           COALESCE(u.name, v.custom_host_name) AS host_name,
           v.purpose, v.status, v.check_in_time, v.check_out_time
    FROM visits v
    JOIN visitors vis ON v.visitor_id = vis.visitor_id
    LEFT JOIN users u ON v.host_id = u.user_id
    ORDER BY v.visit_id DESC
    LIMIT 15
");
$recentVisits = $stmt->fetchAll();

renderPageStart('Dashboard');
?>

<style>
    .dash-top-bar {
        display: flex;
        justify-content: space-between;
        align-items: center;
        flex-wrap: wrap;
        gap: 0.75rem;
        margin-bottom: 1.35rem;
    }
    .dash-actions {
        display: flex;
        align-items: center;
        flex-wrap: wrap;
        gap: 0.6rem;
    }
    .dash-mid-grid {
        display: grid;
        grid-template-columns: repeat(2, minmax(0, 1fr));
        gap: 1.25rem;
        margin-bottom: 1.75rem;
    }
    .dash-bar-row {
        margin-bottom: 0.75rem;
    }
    .dash-bar-label {
        display: flex;
        justify-content: space-between;
        font-size: 0.86rem;
        margin-bottom: 0.3rem;
    }
    .dash-bar-track {
        height: 8px;
        background: #e2e8f0;
        border-radius: 999px;
        overflow: hidden;
    }
    .dash-bar-fill {
        height: 100%;
        border-radius: 999px;
        transition: width 0.25s ease;
    }
    .dash-filter-group {
        display: flex;
        flex-wrap: wrap;
        gap: 0.4rem;
    }
    .dash-filter-btn {
        padding: 0.32rem 0.7rem;
        border-radius: 999px;
        border: 1px solid var(--border);
        background: #ffffff;
        color: #334155;
        font-size: 0.78rem;
        font-weight: 600;
        cursor: pointer;
    }
    .dash-filter-btn.active,
    .dash-filter-btn:hover {
        background: var(--primary);
        color: #ffffff;
        border-color: var(--primary);
    }
    .dash-search-input {
        padding: 0.38rem 0.75rem;
        border-radius: 8px;
        border: 1px solid var(--border);
        font-size: 0.84rem;
        min-width: 210px;
    }
    @media (max-width: 820px) {
        .dash-mid-grid {
            grid-template-columns: 1fr;
        }
    }
</style>

<div class="dash-top-bar">
    <div>
        <h2 style="font-size: 1.2rem; font-weight: 700; margin-bottom: 0.15rem;">Welcome back, <?= htmlspecialchars($_SESSION['name']) ?></h2>
        <p style="color: var(--muted); font-size: 0.86rem; margin: 0;">Real-time gate overview, host arrival alerts, and recent visitor activity.</p>
    </div>
    <div class="dash-actions">
        <span id="notifBadge" style="background: var(--danger-soft); color: #991b1b; padding: 0.38rem 0.85rem; border-radius: 999px; font-size: 0.82rem; font-weight: 700;">
            <?= count($unreadNotifs) ?> Unread Alerts
        </span>
        <a href="/views/register_visitor.php" class="btn btn-sm">+ New Visitor Entry</a>
        <a href="/views/qr_scanner.php" class="btn btn-sm btn-dark">Scan QR Pass</a>
    </div>
</div>

<!-- 4 Colored KPI Cards -->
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

<!-- 2-Column Middle Grid: Visit Status Breakdown + Host Arrival Notifications -->
<div class="dash-mid-grid">
    <div class="card" style="margin-bottom: 0;">
        <h3 style="font-size: 1rem; margin-bottom: 0.25rem;">Visit Status Overview</h3>
        <p style="color: var(--muted); font-size: 0.83rem; margin-bottom: 1rem;">Distribution of visits across approval and gate stages.</p>

        <?php
        $maxStatusVal = max(1, max($statusCounts ?: [1]));
        $statusMeta = [
            'pending'     => ['Pending Approval', '#d97706'],
            'approved'    => ['Approved (Pass Ready)', '#2563eb'],
            'checked_in'  => ['Checked In', '#16a34a'],
            'checked_out' => ['Checked Out', '#64748b'],
            'rejected'    => ['Rejected', '#dc2626'],
        ];
        foreach ($statusMeta as $code => [$label, $barColor]):
            $val = (int)($statusCounts[$code] ?? 0);
            $pct = min(100, round(($val / $maxStatusVal) * 100));
        ?>
            <div class="dash-bar-row">
                <div class="dash-bar-label">
                    <span><?= htmlspecialchars($label) ?></span>
                    <strong><?= $val ?></strong>
                </div>
                <div class="dash-bar-track">
                    <div class="dash-bar-fill" style="width: <?= $pct ?>%; background: <?= $barColor ?>;"></div>
                </div>
            </div>
        <?php endforeach; ?>
    </div>

    <div id="notifPanel" class="card" style="margin-bottom: 0; border-left: 4px solid var(--primary);">
        <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 0.65rem;">
            <h3 style="font-size: 1rem;">Host Arrival Notifications</h3>
            <?php if (!empty($unreadNotifs)): ?>
                <button type="button" id="markReadBtn" class="btn btn-sm btn-dark">Mark All Read</button>
            <?php endif; ?>
        </div>

        <div id="notifList">
            <?php if (empty($unreadNotifs)): ?>
                <p style="color: var(--muted); font-size: 0.9rem;">No new visitor arrival notifications.</p>
            <?php else: ?>
                <ul style="list-style: none; display: flex; flex-direction: column; gap: 0.5rem;">
                    <?php foreach ($unreadNotifs as $n): ?>
                        <li style="background: #f8fafc; padding: 0.7rem 0.95rem; border-radius: 8px; border: 1px solid var(--border); display: flex; justify-content: space-between; align-items: center; gap: 0.75rem;">
                            <span style="font-size: 0.88rem;"><?= htmlspecialchars($n['message']) ?></span>
                            <small style="color: var(--muted); white-space: nowrap;"><?= htmlspecialchars($n['created_at']) ?></small>
                        </li>
                    <?php endforeach; ?>
                </ul>
            <?php endif; ?>
        </div>
    </div>
</div>

<!-- Recent Visitor Activity Table with Status Filter Pills & Live Search -->
<div class="card">
    <div style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 0.75rem; margin-bottom: 0.85rem;">
        <h3 style="font-size: 1.05rem; margin: 0;">Recent Visitor Activity</h3>
        <div style="display: flex; flex-wrap: wrap; gap: 0.5rem; align-items: center;">
            <input type="search" id="dashTableSearch" class="dash-search-input" placeholder="Search visitor, org, or host...">
            <div class="dash-filter-group" id="dashStatusFilters">
                <button type="button" class="dash-filter-btn active" data-filter="all">All</button>
                <button type="button" class="dash-filter-btn" data-filter="pending">Pending</button>
                <button type="button" class="dash-filter-btn" data-filter="approved">Approved</button>
                <button type="button" class="dash-filter-btn" data-filter="checked_in">Checked In</button>
                <button type="button" class="dash-filter-btn" data-filter="checked_out">Checked Out</button>
            </div>
        </div>
    </div>

    <div class="table-wrap">
        <table id="dashActivityTable">
            <thead>
                <tr>
                    <th>ID</th>
                    <th>Visitor</th>
                    <th>Organization</th>
                    <th>Host</th>
                    <th>Purpose</th>
                    <th>Status</th>
                    <th>Check-In</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($recentVisits)): ?>
                    <tr><td colspan="7" style="text-align: center; color: var(--muted);">No visitor records yet.</td></tr>
                <?php else: ?>
                    <?php foreach ($recentVisits as $row): ?>
                        <tr data-status="<?= htmlspecialchars($row['status']) ?>">
                            <td><strong>#<?= (int)$row['visit_id'] ?></strong></td>
                            <td>
                                <strong><?= htmlspecialchars($row['visitor_name']) ?></strong><br>
                                <small style="color: var(--muted);"><?= htmlspecialchars($row['phone']) ?></small>
                            </td>
                            <td><?= htmlspecialchars($row['organization'] ?: '—') ?></td>
                            <td><?= htmlspecialchars($row['host_name'] ?: '—') ?></td>
                            <td><?= htmlspecialchars($row['purpose']) ?></td>
                            <td><span class="status status-<?= htmlspecialchars($row['status']) ?>"><?= htmlspecialchars(str_replace('_', ' ', $row['status'])) ?></span></td>
                            <td><?= htmlspecialchars($row['check_in_time'] ?: '—') ?></td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<script>
    const markBtn = document.getElementById("markReadBtn");
    if (markBtn) {
        markBtn.addEventListener("click", async () => {
            const res = await fetch("/api/mark_notifications.php", { method: "POST" });
            const data = await res.json();
            if (data.status === "ok") {
                document.getElementById("notifList").innerHTML =
                    '<p style="color: var(--muted); font-size: 0.9rem;">All notifications marked as read.</p>';
                document.getElementById("notifBadge").textContent = "0 Unread Alerts";
                markBtn.remove();
            }
        });
    }

    let activeStatusFilter = "all";
    const filterButtons = document.querySelectorAll("#dashStatusFilters .dash-filter-btn");
    const searchInput   = document.getElementById("dashTableSearch");
    const tableRows     = document.querySelectorAll("#dashActivityTable tbody tr[data-status]");

    function filterActivityRows() {
        const query = (searchInput ? searchInput.value : "").toLowerCase().trim();
        tableRows.forEach(row => {
            const rowStatus = row.getAttribute("data-status");
            const matchesStatus = (activeStatusFilter === "all" || rowStatus === activeStatusFilter);
            const matchesText = (!query || row.textContent.toLowerCase().includes(query));
            row.style.display = (matchesStatus && matchesText) ? "" : "none";
        });
    }

    filterButtons.forEach(btn => {
        btn.addEventListener("click", () => {
            filterButtons.forEach(b => b.classList.remove("active"));
            btn.classList.add("active");
            activeStatusFilter = btn.getAttribute("data-filter");
            filterActivityRows();
        });
    });

    if (searchInput) {
        searchInput.addEventListener("input", filterActivityRows);
    }
</script>

<?php renderPageEnd(); ?>