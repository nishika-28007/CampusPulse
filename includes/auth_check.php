<?php
/**
 * Student Portal Session & Role Security Check
 */
require_once __DIR__ . '/../config/db.php';

$currentUser   = checkStudentAuth();
$currentUserId = (int)$currentUser['id'];
