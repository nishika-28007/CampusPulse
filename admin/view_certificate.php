<?php
// admin/view_certificate.php - Admin Certificate Preview Wrapper
require_once __DIR__ . '/../config/db.php';
checkAdminAuth();
define('CAMPUSPULSE_ADMIN_DOC_PREVIEW', true);
require_once __DIR__ . '/../student/certificate.php';
