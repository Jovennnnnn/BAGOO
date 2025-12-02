<?php
require_once 'includes/config.php';

// Check if user is logged in
if (!isLoggedIn()) {
    header('Location: user-login.php');
    exit;
}

// Check if user is janitor
if (!isJanitor()) {
    header('Location: admin-dashboard.php');
    exit;
}

// Determine janitor id from session
$janitorId = intval($_SESSION['janitor_id'] ?? $_SESSION['user_id'] ?? $_SESSION['id'] ?? 0);

// AJAX GET endpoints for alerts
if ($_SERVER['REQUEST_METHOD'] === 'GET' && isset($_GET['action'])) {
    header('Content-Type: application/json; charset=utf-8');

    // Alerts / notifications relevant to this janitor
    if ($_GET['action'] === 'get_alerts') {
        $alerts = [];
        try {
            // Notifications directly addressed to this janitor
            $stmt = $conn->prepare("SELECT n.created_at, n.title, n.message, n.bin_id, b.bin_code, n.is_read
                                    FROM notifications n
                                    LEFT JOIN bins b ON n.bin_id = b.bin_id
                                    WHERE n.janitor_id = ? OR (n.janitor_id IS NULL AND n.bin_id IN (SELECT bin_id FROM bins WHERE assigned_to = ?))
                                    ORDER BY n.created_at DESC
                                    LIMIT 200");
            if ($stmt) {
                $stmt->bind_param("ii", $janitorId, $janitorId);
                $stmt->execute();
                $res = $stmt->get_result();
                while ($row = $res->fetch_assoc()) $alerts[] = $row;
                $stmt->close();
            }
        } catch (Exception $e) { /* ignore */ }

        echo json_encode(['success' => true, 'alerts' => $alerts]);
        exit;
    }
}
// end GET endpoints

// Fetch initial alerts for page
$recent_alerts = [];
try {
    if ($janitorId > 0) {
        $stmt = $conn->prepare("SELECT n.created_at, n.title, n.message, n.bin_id, b.bin_code, b.location, n.is_read
                                FROM notifications n
                                LEFT JOIN bins b ON n.bin_id = b.bin_id
                                WHERE n.janitor_id = ? OR (n.janitor_id IS NULL AND n.bin_id IN (SELECT bin_id FROM bins WHERE assigned_to = ?))
                                ORDER BY n.created_at DESC
                                LIMIT 200");
        if ($stmt) {
            $stmt->bind_param("ii", $janitorId, $janitorId);
            $stmt->execute();
            $res = $stmt->get_result();
            while ($row = $res->fetch_assoc()) $recent_alerts[] = $row;
            $stmt->close();
        }
    }
} catch (Exception $e) {
    // ignore
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Alerts - Trashbin Management</title>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
  <link rel="stylesheet" href="css/bootstrap.min.css">
  <link rel="stylesheet" href="css/janitor-dashboard.css">
</head>
<body>
  <div id="scrollProgress" class="scroll-progress"></div>
  <?php include_once __DIR__ . '/includes/header-admin.php'; ?>

  <div class="dashboard">
    <div class="background-circle background-circle-1"></div>
    <div class="background-circle background-circle-2"></div>
    <div class="background-circle background-circle-3"></div>

    <!-- Sidebar -->
    <aside class="sidebar" id="sidebar">
      <div class="sidebar-header">
        <h6 class="sidebar-title">Menu</h6>
      </div>
      <a href="janitor-dashboard.php" class="sidebar-item">
        <i class="fa-solid fa-chart-pie"></i><span>Dashboard</span>
      </a>
      <a href="janitor-assigned-bins.php" class="sidebar-item">
        <i class="fa-solid fa-trash-alt"></i><span>Assigned Bins</span>
      </a>
      <a href="janitor-alerts.php" class="sidebar-item active">
        <i class="fa-solid fa-bell"></i><span>Alerts</span>
      </a>
      <a href="janitor-profile.php" class="sidebar-item">
        <i class="fa-solid fa-user"></i><span>My Profile</span>
      </a>
    </aside>

    <!-- Main content -->
    <main class="content">
      <div class="section-header d-flex justify-content-between align-items-center">
        <div>
          <h1 class="page-title">Alerts</h1>
          <p class="page-subtitle">Notifications about assigned bins and system messages.</p>
        </div>
        <div>
          <button class="btn btn-sm btn-outline-secondary" id="markAllReadBtn"><i class="fas fa-check-double"></i> Mark All Read</button>
          <button class="btn btn-sm btn-outline-danger ms-2" id="clearAlertsBtn"><i class="fas fa-trash-alt me-1"></i>Clear All</button>
          <div class="dropdown ms-2 d-inline-block">
            <button class="btn btn-sm filter-btn dropdown-toggle" type="button" id="filterAlertsDropdown" data-bs-toggle="dropdown" aria-expanded="false">
              <i class="fas fa-filter me-1"></i>Filter
            </button>
            <ul id="filterAlertsMenu" class="dropdown-menu dropdown-menu-end" aria-labelledby="filterAlertsDropdown">
              <li><a class="dropdown-item active" href="#" data-filter="all">All</a></li>
              <li><a class="dropdown-item" href="#" data-filter="unread">Unread</a></li>
              <li><a class="dropdown-item" href="#" data-filter="read">Read</a></li>
            </ul>
          </div>
        </div>
      </div>

      <div class="card">
        <div class="card-body p-0">
          <div class="table-responsive">
            <table class="table mb-0">
              <thead>
                <tr><th>Time</th><th>Title</th><th class="d-none d-md-table-cell">Message</th><th class="d-none d-lg-table-cell">Target</th><th class="text-end">Action</th></tr>
              </thead>
              <tbody id="alertsBody">
                <tr><td colspan="5" class="text-center py-4 text-muted">Loading...</td></tr>
              </tbody>
            </table>
          </div>
        </div>
      </div>
    </main>
  </div>

  <?php include_once __DIR__ . '/includes/footer-admin.php'; ?>

  <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
  <script>
  (function(){
    const JANITOR_ID = <?php echo intval($janitorId); ?>;
    const JANITOR_NAME = <?php echo json_encode($_SESSION['name'] ?? 'Janitor'); ?>;

    function encodeAttr(s) {
      if (s === null || s === undefined) return '';
      return encodeURIComponent(String(s));
    }

    function escapeHtml(s) {
      if (s === null || s === undefined) return '';
      return String(s)
        .replaceAll('&', '&amp;')
        .replaceAll('<', '&lt;')
        .replaceAll('>', '&gt;')
        .replaceAll('"', '&quot;')
        .replaceAll("'", '&#039;');
    }

    // Alerts loader
    async function loadAlerts() {
      try {
        const resp = await fetch(window.location.pathname + '?action=get_alerts', { credentials: 'same-origin' });
        if (!resp.ok) throw new Error('Network error');
        const json = await resp.json();
        const tbody = document.getElementById('alertsBody');
        tbody.innerHTML = '';
        if (!json.success || !json.alerts || !json.alerts.length) {
          tbody.innerHTML = '<tr><td colspan="5" class="text-center py-4 text-muted">No alerts found</td></tr>';
          return;
        }
        json.alerts.forEach(a => {
          const time = a.created_at || 'N/A';
          const title = a.title || 'Notification';
          const message = a.message || '';
          const target = a.bin_code || (a.bin_id ? ('Bin #' + a.bin_id) : '-');
          const isRead = parseInt(a.is_read || 0, 10) === 1;

          const actionHtml = isRead
            ? '<span class="text-muted small">Acknowledged</span>'
            : `<button class="btn btn-sm btn-success ack-btn" data-bin-id="${parseInt(a.bin_id||0,10)}" data-title="${encodeAttr(title)}" data-message="${encodeAttr(message)}">Acknowledge</button>`;

          tbody.insertAdjacentHTML('beforeend', `
            <tr class="${isRead ? 'table-light' : ''}">
              <td>${escapeHtml(time)}</td>
              <td>${escapeHtml(title)}</td>
              <td class="d-none d-md-table-cell"><small class="text-muted">${escapeHtml(message)}</small></td>
              <td class="d-none d-lg-table-cell">${escapeHtml(target)}</td>
              <td class="text-end">${actionHtml}</td>
            </tr>
          `);
        });
      } catch (e) {
        console.warn('Failed to load alerts', e);
        document.getElementById('alertsBody').innerHTML = '<tr><td colspan="5" class="text-center py-4 text-muted">Failed to load alerts</td></tr>';
      }
    }

    // Acknowledge handler
    document.addEventListener('click', function(e) {
      const btn = e.target.closest && e.target.closest('.ack-btn');
      if (!btn) return;
      e.preventDefault();
      const binId = btn.getAttribute('data-bin-id') || '';
      const origTitle = decodeURIComponent(btn.getAttribute('data-title') || '') || '';
      const title = origTitle ? `Acknowledged: ${origTitle}` : `Acknowledged alert${binId ? ' (Bin ' + binId + ')' : ''}`;
      const message = origTitle
        ? `${JANITOR_NAME} has acknowledged the alert about "${origTitle}".`
        : `${JANITOR_NAME} has acknowledged an alert${binId ? ' for bin ' + binId : ''}.`;

      btn.disabled = true;
      btn.textContent = 'Acknowledging...';

      const payload = new URLSearchParams();
      payload.append('action', 'mark_read');
      if (binId) payload.append('bin_id', binId);
      if (JANITOR_ID) payload.append('janitor_id', JANITOR_ID);
      payload.append('title', title);
      payload.append('message', message);
      payload.append('notification_type', 'acknowledgement');

      fetch('notifications.php', {
        method: 'POST',
        credentials: 'same-origin',
        headers: {'Content-Type':'application/x-www-form-urlencoded'},
        body: payload.toString()
      }).then(r => r.json()).then(data => {
        if (data && data.success) {
          const row = btn.closest('tr');
          if (row) {
            row.classList.add('table-light');
            btn.remove();
            const lastCell = row.querySelector('td.text-end');
            if (lastCell && !lastCell.querySelector('.ack-label')) {
              const span = document.createElement('span'); span.className = 'ack-label text-muted small'; span.textContent = 'Acknowledged';
              lastCell.appendChild(span);
            }
          }
        } else {
          btn.disabled = false;
          btn.textContent = 'Acknowledge';
          alert((data && data.message) ? data.message : 'Failed to acknowledge alert');
        }
      }).catch(err => {
        console.warn('Acknowledge error', err);
        btn.disabled = false;
        btn.textContent = 'Acknowledge';
        alert('Server error while acknowledging alert');
      });
    });

    document.addEventListener('DOMContentLoaded', function() {
      loadAlerts();

      // Mark all read
      document.getElementById('markAllReadBtn').addEventListener('click', function(e) {
        e.preventDefault();
        fetch('notifications.php?action=mark_all_read&for=janitor', { method:'POST', credentials:'same-origin' })
          .then(() => loadAlerts()).catch(()=>loadAlerts());
      });

      // Alerts filter dropdown
      document.querySelectorAll('#filterAlertsMenu .dropdown-item').forEach(item => {
        item.addEventListener('click', function(e) {
          e.preventDefault();
          const filter = this.getAttribute('data-filter') || 'all';
          document.querySelectorAll('#filterAlertsMenu .dropdown-item').forEach(it => it.classList.remove('active'));
          this.classList.add('active');

          const tbody = document.getElementById('alertsBody');
          if (!tbody) return;
          tbody.querySelectorAll('tr').forEach(r => r.style.display = '');

          if (filter === 'read') {
            tbody.querySelectorAll('tr').forEach(r => { if (!r.classList.contains('table-light')) r.style.display = 'none'; });
          } else if (filter === 'unread') {
            tbody.querySelectorAll('tr').forEach(r => { if (r.classList.contains('table-light')) r.style.display = 'none'; });
          }

          const existing = tbody.querySelector('tr.no-results');
          if (existing) existing.remove();

          const visible = Array.from(tbody.querySelectorAll('tr')).filter(r => r.style.display !== 'none').length;
          if (visible === 0) {
            tbody.insertAdjacentHTML('beforeend', '<tr class="no-results"><td colspan="5" class="text-center py-4 text-muted">No notifications found</td></tr>');
          }
        });
      });

      // Auto-refresh alerts every 5 seconds
      setInterval(() => {
        fetch(window.location.pathname + '?action=get_alerts', {
            method: 'GET',
            credentials: 'same-origin'
        })
        .then(res => res.json())
        .then(data => {
            if (!data.success) return;

            const tbody = document.getElementById("alertsBody");
            tbody.innerHTML = "";

            if (data.alerts.length === 0) {
                tbody.innerHTML = `
                    <tr><td colspan="5" class="text-center py-4 text-muted">
                        No alerts found
                    </td></tr>`;
                return;
            }

            data.alerts.forEach(a => {
                const isRead = parseInt(a.is_read) === 1;
                const action = isRead
                    ? `<span class="text-muted small">Acknowledged</span>`
                    : `<button class="btn btn-sm btn-success ack-btn"
                         data-bin-id="${a.bin_id}"
                         data-title="${encodeAttr(a.title)}"
                         data-message="${encodeAttr(a.message)}">
                            Acknowledge
                       </button>`;

                tbody.insertAdjacentHTML('beforeend', `
                    <tr class="${isRead ? "table-light" : ""}">
                        <td>${escapeHtml(a.created_at)}</td>
                        <td>${escapeHtml(a.title)}</td>
                        <td class="d-none d-md-table-cell"><small class="text-muted">${escapeHtml(a.message)}</small></td>
                        <td class="d-none d-lg-table-cell">${escapeHtml(a.bin_code ?? ("Bin " + a.bin_id))}</td>
                        <td class="text-end">${action}</td>
                    </tr>
                `);
            });
        })
        .catch(err => console.log("Auto-refresh error:", err));
      }, 5000);
    });

  })();
  </script>
  <script src="js/scroll-progress.js"></script>
</body>
</html>
