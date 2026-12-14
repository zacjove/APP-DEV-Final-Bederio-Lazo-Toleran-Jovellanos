<?php
$stmt = db()->prepare('SELECT u.student_id, u.name, u.email, u.phone, u.no_show_count, u.status, u.created_at, r.role_name FROM users u JOIN roles r ON r.id = u.role_id WHERE u.id = ?');
$stmt->execute([$user['id']]); $profile = $stmt->fetch();
?>
<section class="panel"><h2>Account Information</h2><dl class="detail-list"><dt>Full Name</dt><dd><?= e($profile['name']) ?></dd><dt>Role</dt><dd><?= e(ucfirst($profile['role_name'])) ?></dd><dt>Student ID</dt><dd><?= e($profile['student_id'] ?: 'Not applicable') ?></dd><dt>Email</dt><dd><?= e($profile['email']) ?></dd><dt>Phone</dt><dd><?= e($profile['phone'] ?: 'Not provided') ?></dd><dt>Account Status</dt><dd><span class="badge badge-<?= e(status_class($profile['status'])) ?>"><?= e(status_label($profile['status'])) ?></span></dd><dt>No-show Count</dt><dd><?= (int)$profile['no_show_count'] ?></dd><dt>Registered</dt><dd><?= e(date('M d, Y', strtotime($profile['created_at']))) ?></dd></dl></section>
<div class="notice">For account name, email, or password changes, contact the bookstore administrator. This project version keeps profile editing limited to avoid unauthorized account changes.</div>
