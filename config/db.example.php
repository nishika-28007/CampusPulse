<?php
/**
 * Database Configuration & Helper Functions
 * Platform: Campus Events & Activities Management System
 */

date_default_timezone_set('Asia/Kolkata');

// Database Credentials
define('DB_HOST', 'localhost');
define('DB_USER', 'YOUR_DB_USER');
define('DB_PASS', 'YOUR_DB_PASSWORD');
define('DB_NAME', 'campus_events_db');

// Dynamic Base URL Auto-Detector (Works for both XAMPP and php -S localhost:8000)
if (!defined('BASE_URL')) {
    $scriptDir = str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? ''));
    $parts = array_values(array_filter(explode('/', trim($scriptDir, '/'))));
    while (!empty($parts) && in_array(end($parts), ['student', 'admin', 'auth', 'includes', 'config'])) {
        array_pop($parts);
    }
    $base = !empty($parts) ? '/' . implode('/', $parts) : '';
    define('BASE_URL', $base);
}

function detectPortalSessionContext(): string {
    if (defined('CAMPUSPULSE_PORTAL_CONTEXT')) {
        return (string)CAMPUSPULSE_PORTAL_CONTEXT;
    }
    $scriptName = str_replace('\\', '/', (string)($_SERVER['SCRIPT_NAME'] ?? ''));
    if (preg_match('#/admin(?:/|$)#i', $scriptName)) {
        return 'admin';
    }
    if (preg_match('#/student(?:/|$)#i', $scriptName)) {
        return 'student';
    }
    if (preg_match('#/auth(?:/|$)#i', $scriptName)) {
        return 'auth';
    }
    return 'public';
}

function getPortalSessionCookieName(string $portal): string {
    return $portal === 'admin' ? 'CP_ADMIN_V2' : 'CP_STUDENT_V2';
}

function getSessionCookieOptions(): array {
    return [
        'lifetime' => 86400 * 7,
        'path'     => '/',
        'httponly' => true,
        'samesite' => 'Lax',
    ];
}

function startPortalSession(string $portal): void {
    $targetName = getPortalSessionCookieName($portal);
    if (session_status() === PHP_SESSION_ACTIVE) {
        if (session_name() === $targetName) {
            return;
        }
        session_write_close();
    }
    if (!headers_sent()) {
        ini_set('session.use_strict_mode', '1');
        ini_set('session.use_only_cookies', '1');
        ini_set('session.gc_maxlifetime', '604800');
        session_name($targetName);
        session_set_cookie_params(getSessionCookieOptions());
    }
    session_start();
}

$__cpPortalCtx = detectPortalSessionContext();
if ($__cpPortalCtx === 'admin' || $__cpPortalCtx === 'student') {
    startPortalSession($__cpPortalCtx);
}

try {
    $pdo = new PDO("mysql:host=" . DB_HOST . ";dbname=" . DB_NAME . ";charset=utf8mb4", DB_USER, DB_PASS, [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES   => false,
    ]);
    $pdo->exec("SET time_zone = '+05:30'");
} catch (PDOException $e) {
    error_log('CampusPulse database connection failed: ' . $e->getMessage());
    http_response_code(503);
    die("<div style='font-family:sans-serif; padding:24px; background:#0c1224; color:#e2e8f0; border-radius:12px; margin:24px; border:1px solid rgba(255,255,255,0.1);'>
        <h3 style='margin:0 0 8px;'>CampusPulse is temporarily unavailable</h3>
        <p style='margin:0;color:#94a3b8;'>Please try again in a few moments. If this continues, contact campus administration.</p>
    </div>");
}

// Auto-heal seed account password hashes if database contains the corrupted seed hash
try {
    $badSeedHash   = '$2y$10$TKh8H1.PfQx37YgCzwiKb.KjNyWgaHb9cbcoQgdIVFlYg7B77UdFm';
    $validSeedHash = '$2y$10$TjOhNsnHrC9tpTz3OGYsbOhGfoLpuruBDa1vI6gMMmBnywsdhvpli';
    $pdo->prepare("UPDATE users SET password = ? WHERE password = ?")->execute([$validSeedHash, $badSeedHash]);

    // Auto-heal missing columns to ensure 100% schema alignment with schema.sql
    $roundCols = $pdo->query("DESCRIBE event_rounds")->fetchAll(PDO::FETCH_COLUMN);
    if (!in_array('stage_type', $roundCols)) {
        $pdo->exec("ALTER TABLE event_rounds ADD COLUMN stage_type VARCHAR(50) DEFAULT 'round_1'");
    }
    if (!in_array('event_datetime', $roundCols)) {
        $pdo->exec("ALTER TABLE event_rounds ADD COLUMN event_datetime VARCHAR(100) NULL");
    }
    if (!in_array('venue', $roundCols)) {
        $pdo->exec("ALTER TABLE event_rounds ADD COLUMN venue VARCHAR(150) NULL");
    }
    if (!in_array('instructions', $roundCols)) {
        $pdo->exec("ALTER TABLE event_rounds ADD COLUMN instructions TEXT NULL");
    }
    if (!in_array('rules', $roundCols)) {
        $pdo->exec("ALTER TABLE event_rounds ADD COLUMN rules TEXT NULL");
    }
    if (!in_array('passing_score', $roundCols)) {
        $pdo->exec("ALTER TABLE event_rounds ADD COLUMN passing_score INT DEFAULT 60");
    }
    if (!in_array('max_score', $roundCols)) {
        $pdo->exec("ALTER TABLE event_rounds ADD COLUMN max_score INT DEFAULT 100");
    }
    if (!in_array('is_published', $roundCols)) {
        $pdo->exec("ALTER TABLE event_rounds ADD COLUMN is_published TINYINT(1) DEFAULT 0");
    }

    $qualCols = $pdo->query("DESCRIBE competition_qualifications")->fetchAll(PDO::FETCH_COLUMN);
    if (!in_array('registration_id', $qualCols)) {
        $pdo->exec("ALTER TABLE competition_qualifications ADD COLUMN registration_id INT NULL");
    }
    if (!in_array('feedback', $qualCols)) {
        $pdo->exec("ALTER TABLE competition_qualifications ADD COLUMN feedback TEXT NULL");
    }

    $volCols = $pdo->query("DESCRIBE volunteer_applications")->fetchAll(PDO::FETCH_COLUMN);
    if (!in_array('duty_status', $volCols)) {
        $pdo->exec("ALTER TABLE volunteer_applications ADD COLUMN duty_status ENUM('assigned','checked_in','verified','no_show') DEFAULT 'assigned'");
    }
    if (!in_array('duty_verified_at', $volCols)) {
        $pdo->exec("ALTER TABLE volunteer_applications ADD COLUMN duty_verified_at DATETIME NULL");
    }

    $regCols = $pdo->query("DESCRIBE event_registrations")->fetchAll(PDO::FETCH_COLUMN);
    if (!in_array('is_waitlist', $regCols)) {
        $pdo->exec("ALTER TABLE event_registrations ADD COLUMN is_waitlist TINYINT(1) DEFAULT 0");
    }
    if (!in_array('confirmation_status', $regCols)) {
        $pdo->exec("ALTER TABLE event_registrations ADD COLUMN confirmation_status ENUM('none', 'pending_confirmation', 'confirmed', 'expired') DEFAULT 'none'");
    }
    if (!in_array('confirmation_deadline', $regCols)) {
        $pdo->exec("ALTER TABLE event_registrations ADD COLUMN confirmation_deadline DATETIME NULL");
    }
    if (!in_array('waitlist_position', $regCols)) {
        $pdo->exec("ALTER TABLE event_registrations ADD COLUMN waitlist_position INT DEFAULT 0");
    }

    $bcCols = $pdo->query("DESCRIBE event_broadcasts")->fetchAll(PDO::FETCH_COLUMN);
    if (!in_array('is_active', $bcCols)) {
        $pdo->exec("ALTER TABLE event_broadcasts ADD COLUMN is_active TINYINT(1) DEFAULT 1");
    }
    if (!in_array('old_venue_id', $bcCols)) {
        $pdo->exec("ALTER TABLE event_broadcasts ADD COLUMN old_venue_id INT NULL");
    }
    if (!in_array('new_venue_id', $bcCols)) {
        $pdo->exec("ALTER TABLE event_broadcasts ADD COLUMN new_venue_id INT NULL");
    }

    $eventCols = $pdo->query("DESCRIBE events")->fetchAll(PDO::FETCH_COLUMN);
    if (!in_array('is_special_schedule', $eventCols)) {
        $pdo->exec("ALTER TABLE events ADD COLUMN is_special_schedule TINYINT(1) NOT NULL DEFAULT 0");
    }

    // Existing admin/student UI already offers these values; expand live ENUMs only when missing.
    $eventType = (string)$pdo->query("SELECT COLUMN_TYPE FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'events' AND COLUMN_NAME = 'event_type'")->fetchColumn();
    if ($eventType && strpos($eventType, 'cultural') === false) {
        $pdo->exec("ALTER TABLE events MODIFY event_type ENUM('event','workshop','competition','club_activity','seminar','cultural') NOT NULL");
    }
    $ticketCat = (string)$pdo->query("SELECT COLUMN_TYPE FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'support_tickets' AND COLUMN_NAME = 'category'")->fetchColumn();
    if ($ticketCat && strpos($ticketCat, 'volunteer_od') === false) {
        $pdo->exec("ALTER TABLE support_tickets MODIFY category ENUM('registration_issue','checkin_pin_issue','venue_query','general_query','volunteer_od','certificate','lost_found','other') NOT NULL");
    }
    $regStatusType = (string)$pdo->query("SELECT COLUMN_TYPE FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'event_registrations' AND COLUMN_NAME = 'status'")->fetchColumn();
    if ($regStatusType && strpos($regStatusType, 'approved') === false) {
        $pdo->exec("ALTER TABLE event_registrations MODIFY status ENUM('registered','approved','checked_in','cancelled','waitlisted') DEFAULT 'registered'");
    }

    // Auto-heal lost_found_items status ENUM & audit columns
    $lfStatusType = (string)$pdo->query("SELECT COLUMN_TYPE FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'lost_found_items' AND COLUMN_NAME = 'status'")->fetchColumn();
    if ($lfStatusType && (strpos($lfStatusType, 'approved') === false || strpos($lfStatusType, 'rejected') === false)) {
        $pdo->exec("ALTER TABLE lost_found_items MODIFY COLUMN status ENUM('reported', 'searching', 'claim_requested', 'under_verification', 'approved', 'rejected', 'returned') DEFAULT 'reported'");
    }
    $lfCols = $pdo->query("DESCRIBE lost_found_items")->fetchAll(PDO::FETCH_COLUMN);
    if (!in_array('contact_preference', $lfCols)) {
        $pdo->exec("ALTER TABLE lost_found_items ADD COLUMN contact_preference VARCHAR(100) NULL AFTER location");
    }
    if (!in_array('admin_notes', $lfCols)) {
        $pdo->exec("ALTER TABLE lost_found_items ADD COLUMN admin_notes TEXT NULL AFTER claim_notes");
    }
    if (!in_array('reviewed_by', $lfCols)) {
        $pdo->exec("ALTER TABLE lost_found_items ADD COLUMN reviewed_by INT NULL AFTER admin_notes");
    }
    if (!in_array('reviewed_at', $lfCols)) {
        $pdo->exec("ALTER TABLE lost_found_items ADD COLUMN reviewed_at DATETIME NULL AFTER reviewed_by");
    }

    // Event Eligibility columns (backward compatible: default All Courses / All Semesters)
    $evCols = $pdo->query("DESCRIBE events")->fetchAll(PDO::FETCH_COLUMN);
    if (!in_array('eligibility_course_mode', $evCols)) {
        $pdo->exec("ALTER TABLE events ADD COLUMN eligibility_course_mode VARCHAR(20) NOT NULL DEFAULT 'all'");
    }
    if (!in_array('eligibility_courses', $evCols)) {
        $pdo->exec("ALTER TABLE events ADD COLUMN eligibility_courses TEXT NULL DEFAULT NULL");
    }
    if (!in_array('eligibility_semester_mode', $evCols)) {
        $pdo->exec("ALTER TABLE events ADD COLUMN eligibility_semester_mode VARCHAR(20) NOT NULL DEFAULT 'all'");
    }
    if (!in_array('eligibility_semesters', $evCols)) {
        $pdo->exec("ALTER TABLE events ADD COLUMN eligibility_semesters TEXT NULL DEFAULT NULL");
    }

    // Dedicated student notifications table
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS user_notifications (
            id INT AUTO_INCREMENT PRIMARY KEY,
            user_id INT NOT NULL,
            type VARCHAR(50) DEFAULT 'certificate',
            title VARCHAR(200) NOT NULL,
            message TEXT NOT NULL,
            link VARCHAR(255) NULL,
            reference_id INT NULL,
            is_read TINYINT(1) DEFAULT 0,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            KEY idx_user (user_id),
            KEY idx_user_unread (user_id, is_read),
            KEY idx_user_ref (user_id, type, reference_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
    ");
} catch (Exception $e) {
    error_log('CampusPulse schema align: ' . $e->getMessage());
}

// ----------------------------------------------------
// Global Helper Functions
// ----------------------------------------------------

function sanitize($data) {
    return htmlspecialchars(trim($data), ENT_QUOTES, 'UTF-8');
}

function sendNoCacheHeaders(): void {
    if (!headers_sent()) {
        header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
        header('Pragma: no-cache');
        header('Expires: Sat, 26 Jul 1997 05:00:00 GMT');
    }
}

function buildAuthSignature(array $user): string {
    return hash('sha256', (int)($user['id'] ?? 0) . '|' . (string)($user['role'] ?? '') . '|' . (string)($user['password'] ?? ''));
}

function clearAuthenticatedSession(): void {
    unset(
        $_SESSION['auth_user_id'],
        $_SESSION['auth_role'],
        $_SESSION['auth_email'],
        $_SESSION['auth_signature'],
        $_SESSION['user_id'],
        $_SESSION['user_name'],
        $_SESSION['user_email'],
        $_SESSION['user_role'],
        $_SESSION['user_roll'],
        $_SESSION['user_dept']
    );
}

function establishAuthenticatedSession(array $user): void {
    $targetPortal = (($user['role'] ?? '') === 'admin') ? 'admin' : 'student';
    startPortalSession($targetPortal);

    // Clear any stale legacy cookies on old paths so they never interfere
    if (!headers_sent()) {
        $legacyName = ($targetPortal === 'admin') ? 'CP_ADMIN_SESSID' : 'CP_STUDENT_SESSID';
        if (isset($_COOKIE[$legacyName])) {
            setcookie($legacyName, '', ['expires' => time() - 42000, 'path' => '/']);
            $subPath = (defined('BASE_URL') && BASE_URL !== '') ? rtrim(BASE_URL, '/') . '/' : '/';
            setcookie($legacyName, '', ['expires' => time() - 42000, 'path' => $subPath]);
        }
    }

    // Reset only this role-specific session cleanly
    $_SESSION = [];
    if (session_status() === PHP_SESSION_ACTIVE && !empty($_COOKIE[getPortalSessionCookieName($targetPortal)])) {
        session_regenerate_id(false);
    }

    $_SESSION['auth_user_id']   = (int)$user['id'];
    $_SESSION['auth_role']      = (string)$user['role'];
    $_SESSION['auth_email']     = (string)$user['email'];
    $_SESSION['auth_signature'] = buildAuthSignature($user);

    // Synced display/legacy keys (never trusted without auth_signature verification)
    $_SESSION['user_id']    = (int)$user['id'];
    $_SESSION['user_name']  = (string)$user['full_name'];
    $_SESSION['user_email'] = (string)$user['email'];
    $_SESSION['user_role']  = (string)$user['role'];
    $_SESSION['user_roll']  = $user['roll_number'] ?? null;
    $_SESSION['user_dept']  = $user['department'] ?? null;
}

function getAuthenticatedUser(): ?array {
    global $pdo;
    static $cachedKey = null;
    static $cachedUser = null;

    if (session_status() !== PHP_SESSION_ACTIVE) {
        return null;
    }

    $authId   = isset($_SESSION['auth_user_id']) ? (int)$_SESSION['auth_user_id'] : 0;
    $authRole = (string)($_SESSION['auth_role'] ?? '');
    $authSig  = (string)($_SESSION['auth_signature'] ?? '');

    if ($authId <= 0 || ($authRole !== 'student' && $authRole !== 'admin') || $authSig === '') {
        return null;
    }

    $reqKey = session_name() . '|' . $authId . '|' . $authRole . '|' . $authSig;
    if ($cachedKey === $reqKey && $cachedUser !== null) {
        return $cachedUser;
    }

    $stmt = $pdo->prepare("SELECT * FROM users WHERE id = ? LIMIT 1");
    $stmt->execute([$authId]);
    $user = $stmt->fetch(PDO::FETCH_ASSOC);

    if (
        !$user ||
        ($user['role'] ?? '') !== $authRole ||
        !hash_equals(buildAuthSignature($user), $authSig) ||
        (int)($_SESSION['user_id'] ?? 0) !== (int)$user['id'] ||
        (string)($_SESSION['user_role'] ?? '') !== (string)$user['role']
    ) {
        clearAuthenticatedSession();
        $cachedKey = null;
        $cachedUser = null;
        return null;
    }

    $cachedKey = $reqKey;
    $cachedUser = $user;
    return $user;
}

function getPortalAuthenticatedUser(string $portal): ?array {
    $targetName = getPortalSessionCookieName($portal);
    $expectedRole = ($portal === 'admin') ? 'admin' : 'student';

    if (session_status() === PHP_SESSION_ACTIVE && session_name() === $targetName) {
        $u = getAuthenticatedUser();
        return ($u && ($u['role'] ?? '') === $expectedRole) ? $u : null;
    }

    if (empty($_COOKIE[$targetName])) {
        return null;
    }

    $prevActive = (session_status() === PHP_SESSION_ACTIVE);
    $prevName   = $prevActive ? session_name() : null;

    if ($prevActive) {
        session_write_close();
    }

    startPortalSession($portal);
    $u = getAuthenticatedUser();
    $matched = ($u && ($u['role'] ?? '') === $expectedRole) ? $u : null;
    session_write_close();

    if ($prevActive && $prevName !== null) {
        $prevPortal = ($prevName === getPortalSessionCookieName('admin')) ? 'admin' : 'student';
        startPortalSession($prevPortal);
    }

    return $matched;
}

function destroyPortalSession(string $portal): void {
    startPortalSession($portal);
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $params = session_get_cookie_params();
        setcookie(session_name(), '', [
            'expires'  => time() - 42000,
            'path'     => $params['path'] ?? '/',
            'domain'   => $params['domain'] ?? '',
            'secure'   => (bool)($params['secure'] ?? false),
            'httponly' => (bool)($params['httponly'] ?? true),
            'samesite' => $params['samesite'] ?? 'Lax',
        ]);
    }
    if (session_status() === PHP_SESSION_ACTIVE) {
        session_destroy();
    }
}

function isLoggedIn() {
    return getAuthenticatedUser() !== null;
}

function isAdmin() {
    return getPortalAuthenticatedUser('admin') !== null;
}

function isStudent(): bool {
    return getPortalAuthenticatedUser('student') !== null;
}

function redirect($path) {
    if (!headers_sent()) {
        header("Location: " . $path);
        exit();
    }
    echo '<script type="text/javascript">window.location.href = ' . json_encode($path) . ';</script>';
    echo '<noscript><meta http-equiv="refresh" content="0;url=' . htmlspecialchars($path, ENT_QUOTES, 'UTF-8') . '"></noscript>';
    exit();
}

function generatePassPin() {
    return str_pad(mt_rand(1000, 9999), 4, '0', STR_PAD_LEFT);
}

function generateOdRefCode($userId) {
    return 'OD-' . date('Y') . '-' . str_pad($userId, 4, '0', STR_PAD_LEFT) . '-' . mt_rand(10, 99);
}

function setFlash($type, $message) {
    $_SESSION['flash'] = [
        'type' => $type,
        'message' => $message
    ];
}

function getFlash() {
    if (isset($_SESSION['flash'])) {
        $flash = $_SESSION['flash'];
        unset($_SESSION['flash']);
        return $flash;
    }
    return null;
}

function renderRoleAccessDenied(string $requiredRole, array $currentUser): void {
    sendNoCacheHeaders();
    http_response_code(403);

    $isReqAdmin = ($requiredRole === 'admin');
    $title      = $isReqAdmin ? '403 Access Denied — Administrator Privileges Required' : '403 Access Denied — Student Portal Only';
    $message    = $isReqAdmin
        ? 'You are currently signed in as a Student (' . htmlspecialchars($currentUser['full_name']) . '). Administrator access is denied and no Admin session was created.'
        : 'You are currently signed in as Administrator (' . htmlspecialchars($currentUser['full_name']) . '). Student portal routes are restricted to student accounts; your Admin session remains active.';
    $backUrl    = $isReqAdmin ? (BASE_URL . '/student/overview.php') : (BASE_URL . '/admin/dashboard.php');
    $backLabel  = $isReqAdmin ? 'Back to Student Dashboard' : 'Back to Admin Dashboard';
    $logoutUrl  = BASE_URL . '/auth/logout.php?role=' . ($isReqAdmin ? 'student' : 'admin');

    echo "<!doctype html><html lang='en'><head><meta charset='UTF-8'><meta name='viewport' content='width=device-width,initial-scale=1.0'><title>{$title} | CampusPulse</title></head>"
        . "<body style='margin:0;min-height:100vh;display:grid;place-items:center;background:#070b16;color:#f1f5f9;font-family:system-ui,-apple-system,sans-serif;padding:24px;'>"
        . "<div style='max-width:520px;width:100%;background:#0c1224;border:1px solid rgba(244,63,94,0.4);border-radius:24px;padding:32px;box-shadow:0 24px 60px rgba(0,0,0,0.6);'>"
        . "<div style='display:inline-block;padding:6px 12px;border-radius:999px;background:rgba(244,63,94,0.16);color:#fda4af;font-size:12px;font-weight:800;letter-spacing:0.08em;text-transform:uppercase;margin-bottom:14px;'>Access Denied &bull; HTTP 403</div>"
        . "<h1 style='margin:0 0 12px;font-size:22px;font-weight:800;color:#ffffff;'>{$title}</h1>"
        . "<p style='margin:0 0 24px;font-size:14px;line-height:1.6;color:#cbd5e1;'>{$message}</p>"
        . "<div style='display:flex;flex-wrap:wrap;gap:12px;'>"
        . "<a href='{$backUrl}' style='padding:12px 18px;border-radius:12px;background:#00d2ff;color:#06111c;font-weight:800;font-size:13px;text-decoration:none;'>{$backLabel}</a>"
        . "<a href='{$logoutUrl}' style='padding:12px 18px;border-radius:12px;background:rgba(255,255,255,0.06);color:#e2e8f0;border:1px solid rgba(255,255,255,0.14);font-weight:700;font-size:13px;text-decoration:none;'>Sign Out</a>"
        . "</div></div></body></html>";
    exit();
}

function checkAdminAuth() {
    sendNoCacheHeaders();
    startPortalSession('admin');
    $user = getAuthenticatedUser();
    if (!$user || ($user['role'] ?? '') !== 'admin') {
        if ($user) {
            clearAuthenticatedSession();
        }
        setFlash('error', 'Admin access required. Please sign in with admin credentials.');
        redirect(BASE_URL . '/auth/login.php?portal=admin');
    }
    return $user;
}

function checkStudentAuth() {
    sendNoCacheHeaders();
    startPortalSession('student');
    $user = getAuthenticatedUser();
    if (!$user || ($user['role'] ?? '') !== 'student') {
        if ($user) {
            clearAuthenticatedSession();
        }
        setFlash('error', 'Please log in to access your student portal.');
        redirect(BASE_URL . '/auth/login.php?portal=student');
    }
    return $user;
}

function getCurrentUser() {
    return getAuthenticatedUser();
}

function dbCount(PDO $pdo, string $sql, array $params = []): int {
    $stmt = empty($params) ? $pdo->query($sql) : $pdo->prepare($sql);
    if (!empty($params)) {
        $stmt->execute($params);
    }
    return (int)$stmt->fetchColumn();
}

function mapBroadcastType(string $type): string {
    $map = [
        'venue_change' => 'venue_change',
        'time_change' => 'time_delay',
        'time_delay' => 'time_delay',
        'delay' => 'time_delay',
        'urgent_instruction' => 'emergency_alert',
        'emergency_alert' => 'emergency_alert',
        'announcement' => 'announcement',
        'relocation' => 'venue_change',
    ];
    return $map[$type] ?? 'announcement';
}

function occupiedSeatCount(PDO $pdo, int $eventId): int {
    $stmt = $pdo->prepare("
        SELECT COUNT(*) FROM event_registrations
        WHERE event_id = ?
          AND is_deleted = 0
          AND is_waitlist = 0
          AND status IN ('registered', 'approved', 'checked_in')
    ");
    $stmt->execute([$eventId]);
    return (int)$stmt->fetchColumn();
}

function expireStaleSeatOffers(PDO $pdo, int $eventId): void {
    $stmt = $pdo->prepare("
        UPDATE event_registrations
        SET status = 'waitlisted',
            confirmation_status = 'expired',
            is_waitlist = 1
        WHERE event_id = ?
          AND status = 'confirmation_pending'
          AND confirmation_expires_at IS NOT NULL
          AND confirmation_expires_at < NOW()
    ");
    $stmt->execute([$eventId]);
}

function promoteNextWaitlisted(PDO $pdo, int $eventId): bool {
    expireStaleSeatOffers($pdo, $eventId);

    $capStmt = $pdo->prepare("SELECT max_seats FROM events WHERE id = ?");
    $capStmt->execute([$eventId]);
    $cap = (int)$capStmt->fetchColumn();
    if ($cap <= 0 || occupiedSeatCount($pdo, $eventId) >= $cap) {
        return false;
    }

    $pendingStmt = $pdo->prepare("
        SELECT COUNT(*) FROM event_registrations
        WHERE event_id = ? AND status = 'confirmation_pending'
    ");
    $pendingStmt->execute([$eventId]);
    if ((int)$pendingStmt->fetchColumn() > 0) {
        return false;
    }

    $nextStmt = $pdo->prepare("
        SELECT id FROM event_registrations
        WHERE event_id = ?
          AND (status = 'waitlisted' OR (is_waitlist = 1 AND status NOT IN ('cancelled', 'expired', 'checked_in', 'seat_confirmed', 'registered', 'confirmation_pending')))
        ORDER BY waitlist_position ASC, id ASC
        LIMIT 1
    ");
    $nextStmt->execute([$eventId]);
    $nextId = $nextStmt->fetchColumn();
    if (!$nextId) {
        return false;
    }

    $deadline = date('Y-m-d H:i:s', strtotime('+15 minutes'));
    $upd = $pdo->prepare("
        UPDATE event_registrations
        SET status = 'confirmation_pending',
            confirmation_status = 'pending_confirmation',
            confirmation_deadline = ?,
            confirmation_expires_at = ?
        WHERE id = ?
    ");
    $upd->execute([$deadline, $deadline, (int)$nextId]);
    return true;
}

function registrationStatusMeta(array $row): array {
    $status = $row['status'] ?? 'registered';
    if (!empty($row['is_waitlist']) && $status === 'registered') {
        $status = 'waitlisted';
    }
    $map = [
        'registered' => ['label' => 'Registered', 'class' => 'bg-blue-500/20 text-blue-300 border-blue-500/30', 'icon' => '🔵'],
        'checked_in' => ['label' => 'Checked In', 'class' => 'bg-emerald-500/20 text-emerald-300 border-emerald-500/30', 'icon' => '🟢'],
        'waitlisted' => ['label' => 'Waitlisted', 'class' => 'bg-amber-500/20 text-amber-300 border-amber-500/30', 'icon' => '🟡'],
        'confirmation_pending' => ['label' => 'Confirm Seat', 'class' => 'bg-cyan-500/20 text-cyan-300 border-cyan-500/30', 'icon' => '⏳'],
        'seat_confirmed' => ['label' => 'Confirmed', 'class' => 'bg-blue-500/20 text-blue-300 border-blue-500/30', 'icon' => '🔵'],
        'cancelled' => ['label' => 'Cancelled', 'class' => 'bg-rose-500/20 text-rose-300 border-rose-500/30', 'icon' => '🔴'],
        'expired' => ['label' => 'Expired', 'class' => 'bg-rose-500/20 text-rose-300 border-rose-500/30', 'icon' => '🔴'],
        'completed' => ['label' => 'Completed', 'class' => 'bg-emerald-500/20 text-emerald-300 border-emerald-500/30', 'icon' => '✅'],
    ];
    $meta = $map[$status] ?? ['label' => ucfirst(str_replace('_', ' ', $status)), 'class' => 'bg-slate-500/20 text-slate-300 border-white/10', 'icon' => '•'];
    $meta['key'] = $status;
    return $meta;
}

function getEventImage($event) {
    if (!empty($event['banner_image'])) {
        if (filter_var($event['banner_image'], FILTER_VALIDATE_URL)) {
            return $event['banner_image'];
        }
        $localPath = __DIR__ . '/../uploads/events/' . $event['banner_image'];
        if (file_exists($localPath)) {
            return BASE_URL . '/uploads/events/' . $event['banner_image'];
        }
        $assetPath = __DIR__ . '/../assets/images/events/' . $event['banner_image'];
        if (file_exists($assetPath)) {
            return BASE_URL . '/assets/images/events/' . $event['banner_image'];
        }
    }

    $title = strtolower($event['title'] ?? '');
    $desc  = strtolower($event['description'] ?? '');
    $type  = strtolower($event['event_type'] ?? 'event');
    $text  = $title . ' ' . $desc;

    // Title / Topic Specific Mappings
    if (preg_match('/\bai\b|artificial intelligence|cyber|cybersecurity|ethical hacking/', $text)) {
        return 'https://images.unsplash.com/photo-1677442136019-21780efad99a?auto=format&fit=crop&w=800&q=80';
    }
    if (preg_match('/\bjava\b|quiz|programming quiz/', $text)) {
        return 'https://images.unsplash.com/photo-1517694712202-14dd9538aa97?auto=format&fit=crop&w=800&q=80';
    }
    if (preg_match('/kalanjali|cultural|dance|folk|sangeet|stage performance/', $text)) {
        return 'https://images.unsplash.com/photo-1514525253161-7a46d19cd819?auto=format&fit=crop&w=800&q=80';
    }
    if (preg_match('/dhwani|acoustic|singing|solo singing|music|concert|band/', $text)) {
        return 'https://images.unsplash.com/photo-1511671782779-c97d3d27a1d4?auto=format&fit=crop&w=800&q=80';
    }
    if (preg_match('/php|full-stack|web|webdev|frontend|backend|bootcamp/', $text)) {
        return 'https://images.unsplash.com/photo-1555066931-4365d14bab8c?auto=format&fit=crop&w=800&q=80';
    }
    if (preg_match('/codeclash|coding battle|speed programming|hackathon|code clash/', $text)) {
        return 'https://images.unsplash.com/photo-1504384308090-c894fdcc538d?auto=format&fit=crop&w=800&q=80';
    }
    if (preg_match('/career|guidance|seminar|keynote|leadership|placement/', $text)) {
        return 'https://images.unsplash.com/photo-1475721027785-f74eccf877e2?auto=format&fit=crop&w=800&q=80';
    }
    if (preg_match('/photography|camera|creative|photo/', $text)) {
        return 'https://images.unsplash.com/photo-1516035069371-29a1b244cc32?auto=format&fit=crop&w=800&q=80';
    }
    if (preg_match('/tech battle|robotics|hardware|gadget/', $text)) {
        return 'https://images.unsplash.com/photo-1485827404703-89b55fcc595e?auto=format&fit=crop&w=800&q=80';
    }

    $defaults = [
        'workshop'    => 'https://images.unsplash.com/photo-1531482615713-2afd69097998?auto=format&fit=crop&w=800&q=80',
        'competition' => 'https://images.unsplash.com/photo-1517245386807-bb43f82c33c4?auto=format&fit=crop&w=800&q=80',
        'seminar'     => 'https://images.unsplash.com/photo-1475721027785-f74eccf877e2?auto=format&fit=crop&w=800&q=80',
        'cultural'    => 'https://images.unsplash.com/photo-1514525253161-7a46d19cd819?auto=format&fit=crop&w=800&q=80',
        'club_activity'=> 'https://images.unsplash.com/photo-1522071820081-009f0129c71c?auto=format&fit=crop&w=800&q=80'
    ];

    return $defaults[$type] ?? 'https://images.unsplash.com/photo-1523580494863-6f3031224c94?auto=format&fit=crop&w=800&q=80';
}

require_once __DIR__ . '/../includes/eligibility_helper.php';
require_once __DIR__ . '/../includes/event_datetime_helper.php';

