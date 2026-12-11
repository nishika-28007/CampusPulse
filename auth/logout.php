<?php
require_once __DIR__ . '/../config/db.php';
sendNoCacheHeaders();

$roleParam = isset($_GET['role']) ? strtolower(trim((string)$_GET['role'])) : '';
$referer   = (string)($_SERVER['HTTP_REFERER'] ?? '');

if (!in_array($roleParam, ['admin', 'student'], true)) {
    if (preg_match('#/admin(?:/|$)#i', $referer)) {
        $roleParam = 'admin';
    } elseif (preg_match('#/student(?:/|$)#i', $referer)) {
        $roleParam = 'student';
    }
}

if ($roleParam === 'admin' || $roleParam === 'student') {
    destroyPortalSession($roleParam);
    startPortalSession($roleParam);
    session_regenerate_id(true);
    $_SESSION['flash'] = [
        'type'    => 'info',
        'message' => 'You have been signed out of the ' . ucfirst($roleParam) . ' portal safely.'
    ];
    session_write_close();
    redirect(BASE_URL . '/auth/login.php?portal=' . $roleParam);
}

// Fallback: sign out both if no role context was specified
destroyPortalSession('admin');
destroyPortalSession('student');
startPortalSession('student');
session_regenerate_id(true);
$_SESSION['flash'] = [
    'type'    => 'info',
    'message' => 'You have been signed out safely. Please log in again.'
];
session_write_close();
redirect(BASE_URL . '/auth/login.php');
