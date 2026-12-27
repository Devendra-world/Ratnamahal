<?php
$requiredRoles = ['super_admin'];
require_once __DIR__ . '/includes/admin-auth.php';
$logs = getDB()->query(
    'SELECT l.*, a.username FROM admin_activity_logs l LEFT JOIN admins a ON a.id = l.admin_id ORDER BY l.id DESC LIMIT 100'
)->fetchAll();
$adminTitle = 'Admin Activity Logs';
include __DIR__ . '/includes/admin-header.php';
?>
<div class="admin-panel">
  <div class="admin-table-wrap">
    <table class="admin-table">
      <thead><tr><th>Timestamp</th><th>Admin</th><th>Action</th><th>Description</th><th>IP</th></tr></thead>
      <tbody>
        <?php foreach ($logs as $log): ?>
          <tr>
            <td><?= e($log['created_at']) ?></td>
            <td><?= e($log['username'] ?: 'System') ?></td>
            <td><strong><?= e($log['action_type']) ?></strong></td>
            <td><?= e($log['description']) ?></td>
            <td><?= e($log['ip_address']) ?></td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</div>
<?php include __DIR__ . '/includes/admin-footer.php'; ?>
