<?php
require_once 'includes/config.php';

if (!isLoggedIn()) {
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        header('Content-Type: application/json; charset=utf-8');
        http_response_code(401);
        echo json_encode(['success' => false, 'message' => 'Unauthorized']);
        exit;
    } else {
        header('Location: admin-login.php');
        exit;
    }
}

function e($s) {
    return htmlspecialchars((string)$s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    header('Content-Type: application/json; charset=utf-8');
    try {
        $action = $_POST['action'];

        if ($action === 'mark_all_read') {
            if (isset($pdo) && $pdo instanceof PDO) {
                $stmt = $pdo->prepare("UPDATE notifications SET is_read = 1, read_at = NOW() WHERE is_read = 0");
                $stmt->execute();
            } else {
                $conn->query("UPDATE notifications SET is_read = 1, read_at = NOW() WHERE is_read = 0");
            }
            echo json_encode(['success' => true, 'message' => 'All notifications marked as read']);
            exit;
        }

        if ($action === 'mark_read' && !empty($_POST['notification_id'])) {
            $id = (int)$_POST['notification_id'];
            if ($id <= 0) throw new Exception('Invalid notification id');
            
            if (isset($pdo) && $pdo instanceof PDO) {
                $stmt = $pdo->prepare("UPDATE notifications SET is_read = 1, read_at = NOW() WHERE notification_id = ?");
                $stmt->execute([$id]);
            } else {
                $stmt = $conn->prepare("UPDATE notifications SET is_read = 1, read_at = NOW() WHERE notification_id = ?");
                $stmt->bind_param("i", $id);
                $stmt->execute();
                $stmt->close();
            }
            echo json_encode(['success' => true, 'message' => 'Notification marked as read', 'notification_id' => $id]);
            exit;
        }

        if ($action === 'delete' && !empty($_POST['notification_id'])) {
            $id = (int)$_POST['notification_id'];
            if ($id <= 0) throw new Exception('Invalid notification id');
            
            if (isset($pdo) && $pdo instanceof PDO) {
                $stmt = $pdo->prepare("DELETE FROM notifications WHERE notification_id = ?");
                $stmt->execute([$id]);
            } else {
                $stmt = $conn->prepare("DELETE FROM notifications WHERE notification_id = ?");
                $stmt->bind_param("i", $id);
                $stmt->execute();
                $stmt->close();
            }
            echo json_encode(['success' => true, 'message' => 'Notification deleted', 'notification_id' => $id]);
            exit;
        }

        if ($action === 'clear_all') {
            if (isset($pdo) && $pdo instanceof PDO) {
                $stmt = $pdo->prepare("DELETE FROM notifications");
                $stmt->execute();
            } else {
                $conn->query("DELETE FROM notifications");
            }
            echo json_encode(['success' => true, 'message' => 'All notifications cleared']);
            exit;
        }

        throw new Exception('Unknown action');
    } catch (Exception $e) {
        http_response_code(400);
        echo json_encode(['success' => false, 'message' => $e->getMessage()]);
        exit;
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width,initial-scale=1">
  <title>Notifications - Trashbin Admin</title>
  <link rel="stylesheet" href="css/bootstrap.min.css">
  <link rel="stylesheet" href="css/janitor-dashboard.css">
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
  <style>
    #notifToastContainer { position: fixed; top: 1rem; right: 1rem; z-index: 2000; }
    #notificationsTableBody td.text-end { display: flex !important; justify-content: flex-end !important; gap: 8px !important; }
  </style>
</head>
<body>
<?php include_once __DIR__ . '/includes/header-admin.php'; ?>

<div class="dashboard">
  <div class="background-circle background-circle-1"></div>
  <div class="background-circle background-circle-2"></div>
  <div class="background-circle background-circle-3"></div>
  
  <aside class="sidebar" id="sidebar">
    <div class="sidebar-header d-none d-md-block">
      <h6 class="sidebar-title">Menu</h6>
    </div>
    <a href="admin-dashboard.php" class="sidebar-item">
      <i class="fa-solid fa-chart-pie"></i><span>Dashboard</span>
    </a>
    <a href="notifications.php" class="sidebar-item active">
      <i class="fa-solid fa-bell"></i><span>Notifications</span>
    </a>
  </aside>

  <main class="content">
    <div class="section-header d-flex justify-content-between align-items-start">
      <div>
        <h1 class="page-title">Notifications & Logs</h1>
        <p class="page-subtitle">System notifications and activity logs</p>
      </div>
      <div class="d-flex gap-2 align-items-center">
        <button class="btn btn-sm btn-outline-secondary" id="markAllReadBtn"><i class="fas fa-check-double me-1"></i>Mark All as Read</button>
        <button class="btn btn-sm btn-outline-danger" id="clearNotificationsBtn"><i class="fas fa-trash-alt me-1"></i>Clear All</button>
      </div>
    </div>

    <div id="notifToastContainer" aria-live="polite" aria-atomic="true"></div>

    <div class="card mt-3">
      <div class="card-body p-0">
        <div class="table-responsive">
          <table class="table mb-0">
            <thead>
              <tr>
                <th>Time</th>
                <th>Type</th>
                <th>Title</th>
                <th class="d-none d-md-table-cell">Message</th>
                <th class="d-none d-lg-table-cell">Target</th>
                <th class="text-end">Action</th>
              </tr>
            </thead>
            <tbody id="notificationsTableBody">
              <tr><td colspan="6" class="text-center py-4 text-muted">Loading...</td></tr>
            </tbody>
          </table>
        </div>
      </div>
    </div>
  </main>
</div>

<?php include_once __DIR__ . '/includes/footer-admin.php'; ?>

<script src="https://code.jquery.com/jquery-3.7.1.min.js"></script>
<script src="js/bootstrap.bundle.min.js"></script>
<script>
(function() {
  function showToast(msg, type = 'info') {
    const id = 'toast-' + Math.random().toString(36).slice(2, 9);
    const bg = { info: 'bg-info', success: 'bg-success', danger: 'bg-danger', warning: 'bg-warning' }[type] || 'bg-secondary';
    const html = `<div id="${id}" class="toast ${bg} text-white" role="status" data-bs-delay="3000">
      <div class="d-flex"><div class="toast-body">${msg}</div><button type="button" class="btn-close btn-close-white me-2 m-auto" data-bs-dismiss="toast"></button></div>
    </div>`;
    $('#notifToastContainer').append(html);
    new bootstrap.Toast(document.getElementById(id)).show();
  }

  function loadNotifications() {
    $.get('ajax/get-notifications-admin.php', function(resp) {
      const tbody = $('#notificationsTableBody');
      if (!resp || !resp.success || !resp.notifications) {
        tbody.html('<tr><td colspan="6" class="text-center py-4 text-muted">No notifications found</td></tr>');
        return;
      }
      tbody.empty();
      if (resp.notifications.length === 0) {
        tbody.html('<tr><td colspan="6" class="text-center py-4 text-muted">No notifications found</td></tr>');
        return;
      }
      resp.notifications.forEach(n => {
        const isRead = n.is_read == 1 ? 'table-light' : '';
        const time = n.created_at ? new Date(n.created_at).toLocaleString() : '-';
        const target = n.bin_code ? n.bin_code : (n.janitor_name ? n.janitor_name : '-');
        tbody.append(`
          <tr class="${isRead}" data-id="${n.notification_id}">
            <td>${time}</td>
            <td>${n.notification_type}</td>
            <td>${n.title}</td>
            <td class="d-none d-md-table-cell"><small class="text-muted">${n.message}</small></td>
            <td class="d-none d-lg-table-cell">${target}</td>
            <td class="text-end">
              ${n.is_read == 0 ? `<button class="btn btn-sm btn-success mark-read-btn me-2" data-id="${n.notification_id}"><i class="fas fa-check me-1"></i>Read</button>` : '<span class="text-muted small">Read</span>'}
              <button class="btn btn-sm btn-outline-danger delete-btn me-2" data-id="${n.notification_id}"><i class="fas fa-trash-alt me-1"></i>Delete</button>
            </td>
          </tr>
        `);
      });
    }, 'json');
  }

  $(document).on('click', '.mark-read-btn', function() {
    const id = $(this).data('id');
    $.post('notifications.php', { action: 'mark_read', notification_id: id }, function(r) {
      if (r.success) { loadNotifications(); showToast('Marked as read', 'success'); }
    }, 'json');
  });

  $(document).on('click', '.delete-btn', function() {
    const id = $(this).data('id');
    if (!confirm('Delete?')) return;
    $.post('notifications.php', { action: 'delete', notification_id: id }, function(r) {
      if (r.success) { loadNotifications(); showToast('Deleted', 'success'); }
    }, 'json');
  });

  $('#markAllReadBtn').on('click', function() {
    if (!confirm('Mark all as read?')) return;
    $.post('notifications.php', { action: 'mark_all_read' }, function(r) {
      if (r.success) { loadNotifications(); showToast('All marked as read', 'success'); }
    }, 'json');
  });

  $('#clearNotificationsBtn').on('click', function() {
    if (!confirm('Clear all?')) return;
    $.post('notifications.php', { action: 'clear_all' }, function(r) {
      if (r.success) { loadNotifications(); showToast('Cleared', 'success'); }
    }, 'json');
  });

  loadNotifications();
  setInterval(loadNotifications, 5000);
})();
</script>
</body>
</html>