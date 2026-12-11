<?php
// student/read_notif.php - Mark notification as read and redirect to target
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/auth_check.php';
require_once __DIR__ . '/../includes/notification_helper.php';

$action = $_GET['action'] ?? '';

// Handle "Mark All as Read"
if ($action === 'mark_all') {
    $upd = $pdo->prepare("UPDATE user_notifications SET is_read = 1 WHERE user_id = ?");
    $upd->execute([$currentUser['id']]);
    
    // Redirect back to referring page or student overview
    $referer = $_SERVER['HTTP_REFERER'] ?? (BASE_URL . '/student/overview.php');
    redirect($referer);
}

// Handle Single Notification Click
$notifId = intval($_GET['id'] ?? 0);
if ($notifId > 0) {
    // Fetch notification ensuring it strictly belongs to logged-in student (Privacy Rule 9)
    $stmt = $pdo->prepare("SELECT * FROM user_notifications WHERE id = ? AND user_id = ?");
    $stmt->execute([$notifId, $currentUser['id']]);
    $notif = $stmt->fetch();

    if ($notif) {
        // Mark as read
        $upd = $pdo->prepare("UPDATE user_notifications SET is_read = 1 WHERE id = ? AND user_id = ?");
        $upd->execute([$notifId, $currentUser['id']]);

        // Redirect to target destination (e.g., student/certificate.php?registration_id=X)
        if (!empty($notif['link'])) {
            redirect(normalizeNotificationLink((string)$notif['link']));
        }
    }
}

redirect(BASE_URL . '/student/overview.php');
