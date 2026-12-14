<?php
$stmt = db()->prepare('SELECT * FROM notifications WHERE user_id = ? ORDER BY created_at DESC LIMIT 100');
$stmt->execute([$user['id']]); $notifications = $stmt->fetchAll();
?>
<section class="panel">
    <?php if (!$notifications): ?><div class="empty-state"><h2>No notifications</h2><p>Order confirmations and availability updates will appear here.</p></div><?php else: ?>
        <?php foreach ($notifications as $notification): ?>
            <div style="padding:13px 0;border-bottom:1px solid var(--line);display:flex;justify-content:space-between;gap:14px;align-items:flex-start">
                <div><div class="product-meta" style="justify-content:flex-start"><strong><?= e($notification['title']) ?></strong><span class="badge badge-<?= e(status_class($notification['status'])) ?>"><?= e(status_label($notification['status'])) ?></span></div><p style="margin:5px 0;color:#475467;font-size:13px"><?= e($notification['message']) ?></p><span class="muted small"><?= e(date('M d, Y h:i A', strtotime($notification['created_at']))) ?> · <?= e(strtoupper($notification['channel'])) ?></span></div>
                <?php if ($notification['status'] !== 'read'): ?><form method="post" action="<?= e(url('notifications')) ?>"><?= csrf_field() ?><input type="hidden" name="action" value="mark_notification_read"><input type="hidden" name="notification_id" value="<?= (int)$notification['id'] ?>"><button class="btn btn-small btn-secondary">Mark Read</button></form><?php endif; ?>
            </div>
        <?php endforeach; ?>
    <?php endif; ?>
</section>
