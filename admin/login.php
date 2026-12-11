<?php
// admin/login.php - Admin Portal Direct Login Endpoint
require_once __DIR__ . '/../config/db.php';
if (isAdmin()) {
    redirect(BASE_URL . '/admin/dashboard.php');
} else {
    redirect(BASE_URL . '/auth/login.php?portal=admin');
}
