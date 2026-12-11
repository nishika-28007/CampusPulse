<?php
// admin/view_od.php - Admin OD Slip Preview Wrapper
require_once __DIR__ . '/../config/db.php';
checkAdminAuth();
define('CAMPUSPULSE_ADMIN_DOC_PREVIEW', true);
require_once __DIR__ . '/../student/print_od.php';
