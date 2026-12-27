<?php
require_once __DIR__ . '/includes/admin-auth.php';
$pdo = getDB();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    requireValidCsrf();
    $act = (string) ($_POST['act'] ?? '');
    $id  = (int) ($_POST['id'] ?? 0);

    if ($act === 'approve_review' && $id > 0) {
        $pdo->prepare('UPDATE reviews SET is_approved = 1 - is_approved WHERE id = ?')->execute([$id]);
        logAdminAction((int) $admin['id'], 'REVIEW_TOGGLE', "Toggled approval for review #{$id}");
        setFlash('success', 'Review moderation status updated.');
    } elseif ($act === 'delete_review' && $id > 0) {
        $pdo->prepare('DELETE FROM reviews WHERE id = ?')->execute([$id]);
        logAdminAction((int) $admin['id'], 'REVIEW_DELETE', "Deleted product review #{$id}");
        setFlash('success', 'Review deleted permanently.');
    } elseif ($act === 'mark_replied' && $id > 0) {
        $pdo->prepare('UPDATE contact_messages SET status = "replied" WHERE id = ?')->execute([$id]);
        logAdminAction((int) $admin['id'], 'CONTACT_REPLIED', "Marked contact message #{$id} as handled");
        setFlash('success', 'Enquiry marked as handled.');
    } elseif ($act === 'delete_message' && $id > 0) {
        if (!in_array($admin['role'], ['super_admin', 'manager'], true)) {
            setFlash('error', 'Only Super Admins and Managers can delete contact enquiries or subscribers.');
        } else {
            $pdo->prepare('DELETE FROM contact_messages WHERE id = ?')->execute([$id]);
            logAdminAction((int) $admin['id'], 'CONTACT_DELETE', "Deleted contact message / subscriber #{$id}");
            setFlash('success', 'Enquiry / subscriber record deleted permanently.');
        }
    }
    header('Location: reviews.php');
    exit;
}

$perPage   = 20;
$rPage     = max(1, (int) ($_GET['rpage'] ?? 1));
$mPage     = max(1, (int) ($_GET['mpage'] ?? 1));

$totalReviews = (int) $pdo->query('SELECT COUNT(*) FROM reviews')->fetchColumn();
$rTotalPages  = max(1, (int) ceil($totalReviews / $perPage));
if ($rPage > $rTotalPages) $rPage = $rTotalPages;
$rOffset = ($rPage - 1) * $perPage;

$rStmt = $pdo->prepare('SELECT r.*, p.name AS product_name FROM reviews r LEFT JOIN products p ON p.id = r.product_id ORDER BY r.id DESC LIMIT ? OFFSET ?');
$rStmt->bindValue(1, $perPage, PDO::PARAM_INT);
$rStmt->bindValue(2, $rOffset, PDO::PARAM_INT);
$rStmt->execute();
$reviews = $rStmt->fetchAll();

$totalMessages = (int) $pdo->query('SELECT COUNT(*) FROM contact_messages')->fetchColumn();
$mTotalPages   = max(1, (int) ceil($totalMessages / $perPage));
if ($mPage > $mTotalPages) $mPage = $mTotalPages;
$mOffset = ($mPage - 1) * $perPage;

$mStmt = $pdo->prepare('SELECT * FROM contact_messages ORDER BY id DESC LIMIT ? OFFSET ?');
$mStmt->bindValue(1, $perPage, PDO::PARAM_INT);
$mStmt->bindValue(2, $mOffset, PDO::PARAM_INT);
$mStmt->execute();
$messages = $mStmt->fetchAll();

$canDeleteMessages = in_array($admin['role'], ['super_admin', 'manager'], true);
$adminTitle = 'Reviews & Contact Enquiries';
include __DIR__ . '/includes/admin-header.php';
?>
<div class="admin-panel">
  <h3 style="margin:0 0 12px;">Product Reviews Moderation (<?= $totalReviews ?>)</h3>
  <div class="admin-table-wrap">
    <table class="admin-table">
      <thead><tr><th>Product</th><th>Reviewer</th><th>Rating</th><th>Comment</th><th>Status</th><th>Action</th></tr></thead>
      <tbody>
        <?php if (empty($reviews)): ?>
          <tr><td colspan="6" style="color:#6C5D57;">No customer product reviews yet.</td></tr>
        <?php else: foreach ($reviews as $r): ?>
          <tr>
            <td><?= e($r['product_name'] ?: 'Deleted Product') ?></td>
            <td><?= e($r['reviewer_name']) ?></td>
            <td><?= (int) $r['rating'] ?>/5</td>
            <td><strong><?= e($r['title']) ?></strong><br><?= e($r['comment']) ?></td>
            <td><?= (int) $r['is_approved'] ? 'Approved' : 'Pending' ?></td>
            <td>
              <div class="admin-action-row">
                <form method="post" style="margin:0;"><?= csrfField() ?><input type="hidden" name="act" value="approve_review"><input type="hidden" name="id" value="<?= (int) $r['id'] ?>"><button type="submit" class="btn-adm btn-adm-outline btn-adm-sm"><?= (int) $r['is_approved'] ? 'Hide' : 'Approve' ?></button></form>
                <form method="post" style="margin:0;" onsubmit="return confirm('Delete this product review permanently?');"><?= csrfField() ?><input type="hidden" name="act" value="delete_review"><input type="hidden" name="id" value="<?= (int) $r['id'] ?>"><button type="submit" class="btn-adm btn-adm-danger btn-adm-sm">Delete</button></form>
              </div>
            </td>
          </tr>
        <?php endforeach; endif; ?>
      </tbody>
    </table>
  </div>
  <?php if ($rTotalPages > 1): ?>
    <div class="admin-pagination">
      <span>Page <?= $rPage ?> of <?= $rTotalPages ?></span>
      <?php if ($rPage > 1): ?><a class="btn-adm btn-adm-outline btn-adm-sm" href="reviews.php?rpage=<?= $rPage - 1 ?>&amp;mpage=<?= $mPage ?>">Previous</a><?php endif; ?>
      <?php if ($rPage < $rTotalPages): ?><a class="btn-adm btn-adm-outline btn-adm-sm" href="reviews.php?rpage=<?= $rPage + 1 ?>&amp;mpage=<?= $mPage ?>">Next</a><?php endif; ?>
    </div>
  <?php endif; ?>
</div>

<div class="admin-panel">
  <h3 style="margin:0 0 12px;">Concierge Enquiries &amp; Catalogue Subscribers (<?= $totalMessages ?>)</h3>
  <div class="admin-table-wrap">
    <table class="admin-table">
      <thead><tr><th>Type</th><th>Contact</th><th>Subject / Message</th><th>Status</th><th>Action</th></tr></thead>
      <tbody>
        <?php if (empty($messages)): ?>
          <tr><td colspan="5" style="color:#6C5D57;">No concierge enquiries or subscribers yet.</td></tr>
        <?php else: foreach ($messages as $m): ?>
          <tr>
            <td><?= e(ucfirst($m['message_type'])) ?></td>
            <td><?= e($m['name'] ?: 'Subscriber') ?><br><span style="font-size:12px; color:#6C5D57;"><?= e($m['email']) ?> <?= e($m['phone']) ?></span></td>
            <td><strong><?= e($m['subject']) ?></strong><br><?= e($m['message']) ?></td>
            <td><?= e(ucfirst($m['status'])) ?></td>
            <td>
              <div class="admin-action-row">
                <?php if ($m['status'] !== 'replied'): ?>
                  <form method="post" style="margin:0;"><?= csrfField() ?><input type="hidden" name="act" value="mark_replied"><input type="hidden" name="id" value="<?= (int) $m['id'] ?>"><button type="submit" class="btn-adm btn-adm-outline btn-adm-sm">Mark Handled</button></form>
                <?php endif; ?>
                <?php if ($canDeleteMessages): ?>
                  <form method="post" style="margin:0;" onsubmit="return confirm('Delete this contact enquiry / subscriber record permanently?');"><?= csrfField() ?><input type="hidden" name="act" value="delete_message"><input type="hidden" name="id" value="<?= (int) $m['id'] ?>"><button type="submit" class="btn-adm btn-adm-danger btn-adm-sm">Delete</button></form>
                <?php endif; ?>
              </div>
            </td>
          </tr>
        <?php endforeach; endif; ?>
      </tbody>
    </table>
  </div>
  <?php if ($mTotalPages > 1): ?>
    <div class="admin-pagination">
      <span>Page <?= $mPage ?> of <?= $mTotalPages ?></span>
      <?php if ($mPage > 1): ?><a class="btn-adm btn-adm-outline btn-adm-sm" href="reviews.php?rpage=<?= $rPage ?>&amp;mpage=<?= $mPage - 1 ?>">Previous</a><?php endif; ?>
      <?php if ($mPage < $mTotalPages): ?><a class="btn-adm btn-adm-outline btn-adm-sm" href="reviews.php?rpage=<?= $rPage ?>&amp;mpage=<?= $mPage + 1 ?>">Next</a><?php endif; ?>
    </div>
  <?php endif; ?>
</div>
<?php include __DIR__ . '/includes/admin-footer.php'; ?>
