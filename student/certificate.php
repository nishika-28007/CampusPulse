<?php
/**
 * Standalone Printable E-Certificate View
 * Strictly Isolated Printable Layout with @media print
 * Matches Coursera / University of Michigan Academic Credential Standard
 */
require_once __DIR__ . '/../config/db.php';
if (defined('CAMPUSPULSE_ADMIN_DOC_PREVIEW') && CAMPUSPULSE_ADMIN_DOC_PREVIEW === true) {
    $currentUser = checkAdminAuth();
    $isAdmin = true;
} elseif (!isStudent() && isAdmin()) {
    $currentUser = checkAdminAuth();
    $isAdmin = true;
} else {
    require_once __DIR__ . '/../includes/auth_check.php';
    $isAdmin = false;
}
$currentUserId = isset($currentUser['id']) ? (int)$currentUser['id'] : 0;

$certCode = trim($_GET['cert_code'] ?? $_GET['code'] ?? '');
$certId = (int)($_GET['cert_id'] ?? 0);
$registrationId = (int)($_GET['registration_id'] ?? 0);
$eventId = (int)($_GET['event_id'] ?? 0);
$targetUserId = (int)($_GET['student_id'] ?? $_GET['user_id'] ?? 0);
$genericId = (int)($_GET['id'] ?? 0);

if (!$certId && !$registrationId && $genericId > 0) {
    $chkCert = $pdo->prepare("SELECT id FROM certificates WHERE id = ?");
    $chkCert->execute([$genericId]);
    if ($chkCert->fetchColumn()) {
        $certId = $genericId;
    } else {
        $registrationId = $genericId;
    }
}

// Validation: if no specific certificate is requested, redirect to the Student Certificates listing page
if ($certCode === '' && !$certId && !$registrationId && !$eventId) {
    redirect($isAdmin ? BASE_URL . '/admin/certificates.php' : BASE_URL . '/student/certificates.php');
    exit;
}

$cert = null;

// 1. Query by certificate_code
if ($certCode !== '') {
    $stmt = $pdo->prepare("
        SELECT c.*, c.id AS cert_table_id, c.certificate_code, c.certificate_type, c.title AS cert_title,
               c.achievement_desc, c.issue_date, c.user_id AS student_user_id, c.recipient_name,
               e.id AS event_id, e.title AS event_title, e.event_date, e.event_type, e.trainer_name,
               u.full_name AS student_name, u.roll_number, u.department,
               cl.club_name, cl.faculty_advisor
        FROM certificates c
        JOIN events e ON c.event_id = e.id
        JOIN users u ON c.user_id = u.id
        JOIN clubs cl ON e.club_id = cl.id
        WHERE c.certificate_code = ?
    ");
    $stmt->execute([$certCode]);
    $cert = $stmt->fetch();
}
// 2. Query by certificate table id
elseif ($certId > 0) {
    $stmt = $pdo->prepare("
        SELECT c.*, c.id AS cert_table_id, c.certificate_code, c.certificate_type, c.title AS cert_title,
               c.achievement_desc, c.issue_date, c.user_id AS student_user_id, c.recipient_name,
               e.id AS event_id, e.title AS event_title, e.event_date, e.event_type, e.trainer_name,
               u.full_name AS student_name, u.roll_number, u.department,
               cl.club_name, cl.faculty_advisor
        FROM certificates c
        JOIN events e ON c.event_id = e.id
        JOIN users u ON c.user_id = u.id
        JOIN clubs cl ON e.club_id = cl.id
        WHERE c.id = ?
    ");
    $stmt->execute([$certId]);
    $cert = $stmt->fetch();
}
// 3. Query by registration_id
elseif ($registrationId > 0) {
    // Check certificates table first (prioritize winner/runner_up if multiple)
    $stmt = $pdo->prepare("
        SELECT c.*, c.id AS cert_table_id, c.certificate_code, c.certificate_type, c.title AS cert_title,
               c.achievement_desc, c.issue_date, c.user_id AS student_user_id, c.recipient_name,
               e.id AS event_id, e.title AS event_title, e.event_date, e.event_type, e.trainer_name,
               u.full_name AS student_name, u.roll_number, u.department,
               cl.club_name, cl.faculty_advisor
        FROM certificates c
        JOIN events e ON c.event_id = e.id
        JOIN users u ON c.user_id = u.id
        JOIN clubs cl ON e.club_id = cl.id
        WHERE c.registration_id = ?
        ORDER BY CASE WHEN c.certificate_type = 'winner' THEN 1 WHEN c.certificate_type = 'runner_up' THEN 2 ELSE 3 END, c.id DESC
        LIMIT 1
    ");
    $stmt->execute([$registrationId]);
    $cert = $stmt->fetch();

    // Fallback: Check verified event_registrations record
    if (!$cert) {
        $stmtLegacy = $pdo->prepare("
            SELECT er.*, er.id AS registration_id, er.user_id AS student_user_id,
                   e.id AS event_id, e.title AS event_title, e.event_date, e.event_type, e.trainer_name,
                   u.full_name AS student_name, u.roll_number, u.department,
                   cl.club_name, cl.faculty_advisor
            FROM event_registrations er
            JOIN events e ON er.event_id = e.id
            JOIN users u ON er.user_id = u.id
            JOIN clubs cl ON e.club_id = cl.id
            WHERE er.id = ? 
              AND er.status = 'checked_in'
              AND (er.certificate_issued = 1 OR e.certificates_released = 1)
        ");
        $stmtLegacy->execute([$registrationId]);
        $cert = $stmtLegacy->fetch();
        if ($cert) {
            $cert['certificate_type'] = 'participation';
            $cert['certificate_code'] = 'CERT-' . date('Y', strtotime($cert['event_date'])) . '-' . str_pad($cert['registration_id'], 5, '0', STR_PAD_LEFT);
            $cert['issue_date'] = $cert['event_date'];
        }
    }
}
// 4. Query by event_id & user_id
elseif ($eventId > 0) {
    $uid = ($isAdmin && $targetUserId > 0) ? $targetUserId : $currentUserId;
    if ($uid > 0) {
        $stmt = $pdo->prepare("
            SELECT c.*, c.id AS cert_table_id, c.certificate_code, c.certificate_type, c.title AS cert_title,
                   c.achievement_desc, c.issue_date, c.user_id AS student_user_id, c.recipient_name,
                   e.id AS event_id, e.title AS event_title, e.event_date, e.event_type, e.trainer_name,
                   u.full_name AS student_name, u.roll_number, u.department,
                   cl.club_name, cl.faculty_advisor
            FROM certificates c
            JOIN events e ON c.event_id = e.id
            JOIN users u ON c.user_id = u.id
            JOIN clubs cl ON e.club_id = cl.id
            WHERE c.event_id = ? AND c.user_id = ?
            ORDER BY CASE WHEN c.certificate_type = 'winner' THEN 1 WHEN c.certificate_type = 'runner_up' THEN 2 ELSE 3 END
            LIMIT 1
        ");
        $stmt->execute([$eventId, $uid]);
        $cert = $stmt->fetch();
    }
}

// If no matching certificate record found
if (!$cert) {
    http_response_code(404);
    die("<div style='font-family:sans-serif; padding:40px; text-align:center; color:#e11d48; background:#0f172a; min-height:100vh;'>
        <h2 style='color:#f8fafc; margin-bottom:10px;'>Certificate Unavailable</h2>
        <p style='color:#94a3b8; margin-bottom:20px;'>Your gate attendance has not been verified yet, or event certificates have not been released by organizers.</p>
        <a href='" . ($isAdmin ? BASE_URL . "/admin/certificates.php" : BASE_URL . "/student/overview.php") . "' style='display:inline-block; padding:10px 20px; background:#0284c7; color:#ffffff; text-decoration:none; border-radius:8px; font-weight:bold;'>Back to Overview</a>
    </div>");
}

// Revocation security check
if (!empty($cert['is_revoked'])) {
    http_response_code(403);
    die("<div style='font-family:sans-serif; padding:40px; text-align:center; color:#e11d48; background:#0f172a; min-height:100vh;'>
        <h2 style='color:#f8fafc; margin-bottom:10px;'>Certificate Revoked</h2>
        <p style='color:#94a3b8; margin-bottom:20px;'>This digital certificate has been formally revoked and is no longer valid.</p>
        <a href='" . ($isAdmin ? BASE_URL . "/admin/certificates.php" : BASE_URL . "/student/overview.php") . "' style='display:inline-block; padding:10px 20px; background:#0284c7; color:#ffffff; text-decoration:none; border-radius:8px; font-weight:bold;'>Back to Overview</a>
    </div>");
}

// Authorization check: Ensure certificate belongs to logged-in student (Admin can view any)
$ownerId = (int)($cert['student_user_id'] ?? $cert['user_id'] ?? 0);
if (!$isAdmin && $ownerId !== $currentUserId) {
    http_response_code(403);
    die("<div style='font-family:sans-serif; padding:40px; text-align:center; color:#e11d48; background:#0f172a; min-height:100vh;'>
        <h2 style='color:#f8fafc; margin-bottom:10px;'>Access Denied</h2>
        <p style='color:#94a3b8; margin-bottom:20px;'>You do not have authorization to access another student's credential.</p>
        <a href='" . BASE_URL . "/student/overview.php' style='display:inline-block; padding:10px 20px; background:#0284c7; color:#ffffff; text-decoration:none; border-radius:8px; font-weight:bold;'>Back to Overview</a>
    </div>");
}

$certificateId = !empty($cert['certificate_code']) ? $cert['certificate_code'] : ('CERT-' . date('Y', strtotime($cert['event_date'])) . '-' . str_pad($cert['registration_id'] ?? $cert['id'] ?? 1, 5, '0', STR_PAD_LEFT));
$eventYear = date('Y', strtotime($cert['event_date']));
$formattedDate = date('M d, Y', strtotime($cert['issue_date'] ?? $cert['event_date']));
$certType = strtolower($cert['certificate_type'] ?? 'participation');
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Official Certificate | <?= htmlspecialchars($cert['student_name']) ?></title>
    <!-- Google Fonts for authentic Coursera/Michigan Typography -->
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Cinzel:wght@600;700;800;900&family=EB+Garamond:ital,wght@0,400;0,500;0,600;0,700;0,800;1,400&family=Montserrat:wght@400;500;600;700;800;900&family=Playfair+Display:ital,wght@0,500;0,600;0,700;0,800;1,400&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    
    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        body {
            font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, "Helvetica Neue", Arial, sans-serif;
            background-color: #0b0f19;
            color: #1e293b;
            min-height: 100vh;
            display: flex;
            flex-direction: column;
            align-items: center;
            justify-content: center;
            padding: 30px 15px;
        }

        /* Top Action Bar */
        .top-action-bar {
            width: 100%;
            max-width: 1080px;
            display: flex;
            align-items: center;
            justify-content: space-between;
            margin-bottom: 24px;
            background: #141b2d;
            padding: 14px 22px;
            border-radius: 16px;
            border: 1px solid rgba(168, 85, 247, 0.25);
            box-shadow: 0 10px 30px rgba(0, 0, 0, 0.5);
        }

        .bar-left {
            display: flex;
            align-items: center;
            gap: 10px;
            color: #e2e8f0;
            font-size: 13px;
            font-weight: 700;
        }

        .bar-right {
            display: flex;
            align-items: center;
            gap: 12px;
        }

        .btn-action {
            padding: 10px 20px;
            border-radius: 10px;
            font-size: 12px;
            font-weight: 800;
            text-transform: uppercase;
            letter-spacing: 0.5px;
            text-decoration: none;
            cursor: pointer;
            border: none;
            transition: all 0.2s cubic-bezier(0.16, 1, 0.3, 1);
            display: inline-flex;
            align-items: center;
            gap: 8px;
        }

        .btn-back {
            background-color: rgba(255, 255, 255, 0.08);
            color: #cbd5e1;
            border: 1px solid rgba(255, 255, 255, 0.15);
        }

        .btn-back:hover {
            background-color: rgba(255, 255, 255, 0.15);
            color: #ffffff;
        }

        .btn-print {
            background: linear-gradient(135deg, #0284c7 0%, #2563eb 100%);
            color: #ffffff;
            box-shadow: 0 4px 15px rgba(2, 132, 199, 0.4);
        }

        .btn-print:hover {
            transform: translateY(-2px);
            box-shadow: 0 6px 20px rgba(2, 132, 199, 0.6);
        }

        /* ========================================================
           CERTIFICATE CONTAINER (COURSERA / MICHIGAN RATIO & LAYOUT)
           ======================================================== */
        .cert-canvas-wrapper {
            width: 100%;
            max-width: 1080px;
            box-shadow: 0 25px 60px -15px rgba(0, 0, 0, 0.8), 0 0 35px rgba(0, 0, 0, 0.5);
            border-radius: 4px;
            position: relative;
            background: #ffffff;
        }

        .certificate-sheet {
            width: 100%;
            aspect-ratio: 1.414 / 1; /* Standard A4 Landscape Aspect Ratio */
            min-height: 720px;
            background: #ffffff;
            position: relative;
            overflow: hidden;
            padding: 38px 46px;
            display: flex;
            flex-direction: column;
            justify-content: space-between;
        }

        /* Classical Double-Line Outer Frame with Corner Notches */
        .cert-outer-border {
            position: absolute;
            inset: 16px;
            border: 2px solid #6b7280;
            pointer-events: none;
            z-index: 5;
        }

        .cert-inner-border {
            position: absolute;
            inset: 22px;
            border: 1px solid #9ca3af;
            pointer-events: none;
            z-index: 5;
        }

        /* Corner Square Ornaments */
        .corner-notch {
            position: absolute;
            width: 12px;
            height: 12px;
            border: 2px solid #4b5563;
            background: #ffffff;
            z-index: 6;
        }
        .corner-tl { top: 11px; left: 11px; }
        .corner-tr { top: 11px; right: 11px; }
        .corner-bl { bottom: 11px; left: 11px; }
        .corner-br { bottom: 11px; right: 11px; }

        /* Central Geometric Rosette / Guilloche Watermark */
        .guilloche-watermark {
            position: absolute;
            top: 50%;
            left: 45%;
            transform: translate(-50%, -50%);
            width: 580px;
            height: 580px;
            pointer-events: none;
            z-index: 1;
            opacity: 0.07;
        }

        /* Certificate Main Content Grid */
        .cert-content-grid {
            position: relative;
            z-index: 10;
            height: 100%;
            display: flex;
            flex-direction: column;
            justify-content: space-between;
        }

        /* Header Section: Logo + University */
        .cert-brand-header {
            display: flex;
            align-items: center;
            gap: 18px;
            margin-top: 10px;
            margin-left: 10px;
        }

        .brand-monogram {
            width: 64px;
            height: 64px;
            background: #00274c; /* Michigan Navy */
            color: #ffcb05;      /* Michigan Maize Gold */
            display: flex;
            align-items: center;
            justify-content: center;
            font-family: 'Cinzel', serif;
            font-weight: 900;
            font-size: 38px;
            line-height: 1;
            border-radius: 4px;
            box-shadow: 0 4px 10px rgba(0, 39, 76, 0.25);
            letter-spacing: -1px;
            border: 2px solid #00274c;
        }

        .brand-text {
            display: flex;
            flex-direction: column;
        }

        .brand-university-title {
            font-family: 'Cinzel', serif;
            font-size: 26px;
            font-weight: 800;
            color: #00274c;
            letter-spacing: 1px;
            line-height: 1.1;
        }

        .brand-subline {
            font-family: 'Montserrat', sans-serif;
            font-size: 11px;
            font-weight: 700;
            color: #4b5563;
            letter-spacing: 2px;
            text-transform: uppercase;
            margin-top: 3px;
        }

        /* Left Body Block */
        .cert-body-left {
            max-width: 650px;
            margin-left: 10px;
            margin-top: 30px;
            margin-bottom: 25px;
        }

        .cert-issue-date {
            font-family: 'EB Garamond', serif;
            font-size: 14px;
            color: #4b5563;
            font-style: italic;
            margin-bottom: 16px;
        }

        .cert-recipient-name {
            font-family: 'EB Garamond', Georgia, serif;
            font-size: 42px;
            font-weight: 700;
            color: #0f172a;
            line-height: 1.15;
            letter-spacing: 0.5px;
            margin-bottom: 12px;
            text-transform: capitalize;
        }

        .cert-statement-text {
            font-family: 'EB Garamond', Georgia, serif;
            font-size: 15px;
            color: #475569;
            margin-bottom: 14px;
            font-style: italic;
        }

        .cert-event-heading {
            font-family: 'EB Garamond', Georgia, serif;
            font-size: 25px;
            font-weight: 700;
            color: #00274c;
            line-height: 1.25;
            margin-bottom: 10px;
        }

        .cert-offered-line {
            font-family: 'Montserrat', sans-serif;
            font-size: 11.5px;
            color: #475569;
            font-weight: 500;
            line-height: 1.5;
        }

        .cert-offered-line strong {
            color: #0f172a;
            font-weight: 700;
        }

        /* Bottom Row: Signatures on Left, Verification on Right */
        .cert-bottom-row {
            display: flex;
            align-items: flex-end;
            justify-content: space-between;
            margin-left: 10px;
            margin-right: 10px;
            margin-bottom: 8px;
        }

        .signature-group {
            display: flex;
            align-items: flex-end;
            gap: 45px;
        }

        .sig-container {
            width: 220px;
        }

        .sig-svg-image {
            height: 48px;
            margin-bottom: -6px;
            display: block;
        }

        .sig-hr-line {
            height: 1px;
            background: #94a3b8;
            margin-bottom: 6px;
            width: 100%;
        }

        .sig-signer-name {
            font-family: 'Montserrat', sans-serif;
            font-size: 11px;
            font-weight: 700;
            color: #0f172a;
            line-height: 1.2;
        }

        .sig-signer-role {
            font-family: 'Montserrat', sans-serif;
            font-size: 9.5px;
            color: #64748b;
            line-height: 1.3;
            margin-top: 1px;
        }

        /* Right Side: Verification Link & Details */
        .cert-verification-area {
            text-align: right;
            max-width: 320px;
        }

        .verify-heading {
            font-family: 'Montserrat', sans-serif;
            font-size: 10px;
            font-weight: 700;
            color: #64748b;
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }

        .verify-link-text {
            font-family: ui-monospace, SFMono-Regular, Menlo, Monaco, Consolas, monospace;
            font-size: 11px;
            font-weight: 800;
            color: #0284c7;
            text-decoration: underline;
            margin-top: 2px;
            display: inline-block;
        }

        .verify-blurb {
            font-family: 'Montserrat', sans-serif;
            font-size: 9px;
            color: #64748b;
            line-height: 1.4;
            margin-top: 5px;
        }

        /* Legal Fine Print at Bottom */
        .cert-disclaimer-footer {
            font-family: 'Montserrat', sans-serif;
            font-size: 8px;
            color: #94a3b8;
            text-align: center;
            line-height: 1.4;
            padding-top: 10px;
            border-top: 1px solid #f1f5f9;
            margin-left: 10px;
            margin-right: 10px;
        }

        /* ========================================================
           RIGHT VERTICAL PENNANT / CHEVRON RIBBON (COURSERA EMBLEM)
           ======================================================== */
        .cert-pennant-ribbon {
            position: absolute;
            top: 16px;
            right: 55px;
            width: 220px;
            height: 520px;
            background: #eef2f7;
            border-left: 1px solid #d1d5db;
            border-right: 1px solid #d1d5db;
            clip-path: polygon(0 0, 100% 0, 100% 86%, 50% 100%, 0 86%);
            z-index: 8;
            display: flex;
            flex-direction: column;
            align-items: center;
            padding-top: 40px;
            box-shadow: 0 4px 15px rgba(0, 0, 0, 0.05);
        }

        .pennant-type-text {
            font-family: 'Montserrat', sans-serif;
            font-size: 14px;
            font-weight: 700;
            color: #1e293b;
            text-transform: uppercase;
            letter-spacing: 2.5px;
            text-align: center;
            line-height: 1.4;
        }

        /* Official Circular Embossed Seal */
        .pennant-seal-box {
            margin-top: 90px;
            width: 154px;
            height: 154px;
            position: relative;
            display: flex;
            align-items: center;
            justify-content: center;
        }

        .pennant-seal-svg {
            width: 100%;
            height: 100%;
            display: block;
        }

        /* ========================================================
           DISTINCT VISUAL THEMES FOR 1ST, 2ND, AND PARTICIPATION
           ======================================================== */
        /* 1ST PLACE WINNER (GOLD / CHAMPION THEME) */
        .cert-theme-winner .cert-outer-border { border-color: #d97706 !important; border-width: 3px !important; }
        .cert-theme-winner .cert-inner-border { border-color: #f59e0b !important; }
        .cert-theme-winner .corner-notch { border-color: #b45309 !important; background: #fef3c7 !important; box-shadow: 0 0 10px rgba(245, 158, 11, 0.6) !important; }
        .cert-theme-winner .cert-pennant-ribbon {
            background: linear-gradient(180deg, #fffbeb 0%, #fef3c7 45%, #fde68a 100%) !important;
            border-left: 2px solid #f59e0b !important;
            border-right: 2px solid #f59e0b !important;
            box-shadow: 0 8px 30px rgba(217, 119, 6, 0.35) !important;
        }
        .cert-theme-winner .pennant-type-text { color: #78350f !important; font-weight: 900 !important; }

        /* 2ND PLACE RUNNER-UP (SILVER / MERIT THEME) */
        .cert-theme-runner_up .cert-outer-border { border-color: #475569 !important; border-width: 3px !important; }
        .cert-theme-runner_up .cert-inner-border { border-color: #94a3b8 !important; }
        .cert-theme-runner_up .corner-notch { border-color: #334155 !important; background: #f1f5f9 !important; box-shadow: 0 0 10px rgba(148, 163, 184, 0.6) !important; }
        .cert-theme-runner_up .cert-pennant-ribbon {
            background: linear-gradient(180deg, #ffffff 0%, #f1f5f9 45%, #cbd5e1 100%) !important;
            border-left: 2px solid #94a3b8 !important;
            border-right: 2px solid #94a3b8 !important;
            box-shadow: 0 8px 30px rgba(100, 116, 139, 0.3) !important;
        }
        .cert-theme-runner_up .pennant-type-text { color: #0f172a !important; font-weight: 900 !important; }

        /* PARTICIPATION (UNIVERSITY ROYAL BLUE / CYAN THEME) */
        .cert-theme-participation .cert-outer-border { border-color: #0284c7 !important; border-width: 2.5px !important; }
        .cert-theme-participation .cert-inner-border { border-color: #38bdf8 !important; }
        .cert-theme-participation .corner-notch { border-color: #0369a1 !important; background: #e0f2fe !important; }
        .cert-theme-participation .cert-pennant-ribbon {
            background: linear-gradient(180deg, #f0fdf4 0%, #f8fafc 45%, #e0f2fe 100%) !important;
            border-left: 2px solid #38bdf8 !important;
            border-right: 2px solid #38bdf8 !important;
            box-shadow: 0 8px 25px rgba(2, 132, 199, 0.2) !important;
        }
        .cert-theme-participation .pennant-type-text { color: #0c4a6e !important; font-weight: 900 !important; }

        /* Prominent Eyebrow Badges */
        .badge-cert-header {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            padding: 5px 16px;
            border-radius: 9999px;
            font-family: 'Montserrat', sans-serif;
            font-size: 11px;
            font-weight: 900;
            letter-spacing: 1.5px;
            text-transform: uppercase;
            margin-bottom: 10px;
        }
        .badge-cert-winner {
            background: linear-gradient(135deg, #fef3c7 0%, #fde68a 100%);
            color: #78350f;
            border: 1.5px solid #f59e0b;
            box-shadow: 0 4px 14px rgba(245, 158, 11, 0.35);
        }
        .badge-cert-runnerup {
            background: linear-gradient(135deg, #f8fafc 0%, #e2e8f0 100%);
            color: #0f172a;
            border: 1.5px solid #94a3b8;
            box-shadow: 0 4px 14px rgba(100, 116, 139, 0.25);
        }
        .badge-cert-participation {
            background: linear-gradient(135deg, #e0f2fe 0%, #bae6fd 100%);
            color: #0369a1;
            border: 1.5px solid #38bdf8;
            box-shadow: 0 4px 14px rgba(2, 132, 199, 0.2);
        }

        /* ========================================================
           STRICT @media print STYLES FOR CRISP HIGH-RES PDF & PRINT
           ======================================================== */
        @media print {
            .no-print {
                display: none !important;
            }

            body {
                background: #ffffff !important;
                padding: 0 !important;
                margin: 0 !important;
                min-height: 0 !important;
                height: 100vh;
                display: flex;
                align-items: center;
                justify-content: center;
                -webkit-print-color-adjust: exact !important;
                print-color-adjust: exact !important;
            }

            .cert-canvas-wrapper {
                box-shadow: none !important;
                max-width: 100% !important;
                width: 100% !important;
                height: 100% !important;
                border-radius: 0 !important;
            }

            .certificate-sheet {
                border: none !important;
                page-break-inside: avoid !important;
                page-break-after: avoid !important;
                width: 100% !important;
                height: 100vh !important;
            }

            @page {
                size: A4 landscape;
                margin: 0;
            }
        }
    </style>
</head>
<body>

    <!-- Top Action Bar (Disappears on Print) -->
    <div class="top-action-bar no-print">
        <div class="bar-left">
            <i class="fa-solid fa-graduation-cap text-cyan-400 text-lg"></i>
            <span>Verified Academic Event Certificate &bull; <?= htmlspecialchars($cert['student_name']) ?></span>
            <?php if ($certType === 'winner'): ?>
                <span style="display:inline-block; margin-left:8px; padding:2px 8px; border-radius:6px; background:rgba(245,158,11,0.2); color:#fbbf24; border:1px solid rgba(245,158,11,0.4); font-size:11px; font-weight:800;">1ST PLACE WINNER</span>
            <?php elseif ($certType === 'runner_up'): ?>
                <span style="display:inline-block; margin-left:8px; padding:2px 8px; border-radius:6px; background:rgba(148,163,184,0.2); color:#e2e8f0; border:1px solid rgba(148,163,184,0.4); font-size:11px; font-weight:800;">2ND PLACE RUNNER-UP</span>
            <?php endif; ?>
        </div>

        <div class="bar-right">
            <?php if ($isAdmin): ?>
                <a href="<?= BASE_URL ?>/admin/certificates.php" class="btn-action btn-back">
                    <i class="fa-solid fa-arrow-left"></i>
                    <span>Back to Admin</span>
                </a>
            <?php else: ?>
                <a href="<?= BASE_URL ?>/student/overview.php" class="btn-action btn-back">
                    <i class="fa-solid fa-arrow-left"></i>
                    <span>Back to Overview</span>
                </a>
            <?php endif; ?>

            <button onclick="window.print()" class="btn-action btn-print">
                <i class="fa-solid fa-print"></i>
                <span>Print / Save as PDF</span>
            </button>
        </div>
    </div>

    <!-- Main Certificate Canvas Wrapper -->
    <div class="cert-canvas-wrapper">
        <div class="certificate-sheet cert-theme-<?= $certType ?>">
            
            <!-- Double-Line Classic Certificate Frame with Corner Accents -->
            <div class="cert-outer-border"></div>
            <div class="cert-inner-border"></div>
            <div class="corner-notch corner-tl"></div>
            <div class="corner-notch corner-tr"></div>
            <div class="corner-notch corner-bl"></div>
            <div class="corner-notch corner-br"></div>

            <!-- Central Guilloche Rosette Watermark Pattern (SVG) -->
            <svg class="guilloche-watermark" viewBox="0 0 500 500" xmlns="http://www.w3.org/2000/svg">
                <g fill="none" stroke="#00274c" stroke-width="0.8">
                    <?php for ($i = 0; $i < 36; $i++): ?>
                        <ellipse cx="250" cy="250" rx="210" ry="85" transform="rotate(<?= $i * 10 ?> 250 250)" />
                    <?php endfor; ?>
                    <circle cx="250" cy="250" r="140" stroke-width="1.2" />
                    <circle cx="250" cy="250" r="95" stroke-width="0.8" stroke-dasharray="4 2" />
                    <circle cx="250" cy="250" r="50" stroke-width="1.2" />
                </g>
            </svg>

            <!-- Right-Side Vertical Chevron Pennant Ribbon -->
            <div class="cert-pennant-ribbon">
                <div class="pennant-type-text">
                    <?php if ($certType === 'winner'): ?>
                        <div style="font-size:26px; line-height:1; margin-bottom:4px;">🏆</div>
                        1ST PLACE<br>WINNER
                    <?php elseif ($certType === 'runner_up'): ?>
                        <div style="font-size:26px; line-height:1; margin-bottom:4px;">🥈</div>
                        2ND PLACE<br>RUNNER-UP
                    <?php else: ?>
                        <div style="font-size:24px; line-height:1; margin-bottom:4px;">🎓</div>
                        OFFICIAL<br>PARTICIPANT
                    <?php endif; ?>
                </div>

                <!-- Official Circular Seal -->
                <div class="pennant-seal-box">
                    <svg class="pennant-seal-svg" viewBox="0 0 200 200" xmlns="http://www.w3.org/2000/svg">
                        <!-- Outer Hatched Ring -->
                        <circle cx="100" cy="100" r="94" fill="none" stroke="<?= $certType === 'winner' ? '#b45309' : ($certType === 'runner_up' ? '#475569' : '#0284c7') ?>" stroke-width="2" />
                        <circle cx="100" cy="100" r="90" fill="none" stroke="<?= $certType === 'winner' ? '#f59e0b' : ($certType === 'runner_up' ? '#94a3b8' : '#38bdf8') ?>" stroke-width="1" stroke-dasharray="2 2" />
                        <circle cx="100" cy="100" r="76" fill="none" stroke="<?= $certType === 'winner' ? '#b45309' : ($certType === 'runner_up' ? '#475569' : '#0284c7') ?>" stroke-width="1.5" />
                        
                        <!-- Circular Curved Text -->
                        <path id="sealTextPath" d="M 100, 100 m -64, 0 a 64,64 0 1,1 128,0 a 64,64 0 1,1 -128,0" fill="none" />
                        <text font-family="Montserrat, sans-serif" font-size="8.5" font-weight="900" fill="<?= $certType === 'winner' ? '#78350f' : ($certType === 'runner_up' ? '#1e293b' : '#0c4a6e') ?>" letter-spacing="1.5">
                            <textPath href="#sealTextPath" startOffset="0%">
                                <?php if ($certType === 'winner'): ?>
                                    • 1ST PLACE WINNER • CAMPUSPULSE HONORS •
                                <?php elseif ($certType === 'runner_up'): ?>
                                    • 2ND PLACE RUNNER-UP • MERIT DISTINCTION •
                                <?php else: ?>
                                    • VERIFIED CREDENTIAL • CAMPUSPULSE •
                                <?php endif; ?>
                            </textPath>
                        </text>

                        <!-- Inner Circle & Logo -->
                        <circle cx="100" cy="100" r="48" fill="#ffffff" stroke="<?= $certType === 'winner' ? '#b45309' : ($certType === 'runner_up' ? '#475569' : '#00274c') ?>" stroke-width="1.8" />
                        <circle cx="100" cy="100" r="44" fill="none" stroke="<?= $certType === 'winner' ? '#f59e0b' : ($certType === 'runner_up' ? '#cbd5e1' : '#ffcb05') ?>" stroke-width="1.2" />
                        
                        <!-- Center Monogram -->
                        <?php if ($certType === 'winner'): ?>
                            <text x="100" y="96" font-family="'Cinzel', serif" font-size="20" font-weight="900" fill="#b45309" text-anchor="middle">
                                1ST
                            </text>
                            <text x="100" y="112" font-family="'Montserrat', sans-serif" font-size="7" font-weight="900" fill="#78350f" text-anchor="middle" letter-spacing="1">
                                WINNER
                            </text>
                        <?php elseif ($certType === 'runner_up'): ?>
                            <text x="100" y="96" font-family="'Cinzel', serif" font-size="20" font-weight="900" fill="#334155" text-anchor="middle">
                                2ND
                            </text>
                            <text x="100" y="112" font-family="'Montserrat', sans-serif" font-size="6.5" font-weight="900" fill="#475569" text-anchor="middle" letter-spacing="1">
                                RUNNER-UP
                            </text>
                        <?php else: ?>
                            <text x="100" y="98" font-family="'Cinzel', serif" font-size="20" font-weight="900" fill="#00274c" text-anchor="middle">
                                CP
                            </text>
                            <text x="100" y="112" font-family="'Montserrat', sans-serif" font-size="6.5" font-weight="900" fill="#0284c7" text-anchor="middle" letter-spacing="1">
                                VERIFIED
                            </text>
                        <?php endif; ?>
                    </svg>
                </div>
            </div>

            <!-- Certificate Foreground Content Grid -->
            <div class="cert-content-grid">
                
                <!-- 1. Header: Monogram + University Branding -->
                <div class="cert-brand-header">
                    <div class="brand-monogram">M</div>
                    <div class="brand-text">
                        <div class="brand-university-title">CAMPUSPULSE UNIVERSITY</div>
                        <div class="brand-subline">OFFICE OF ACADEMIC AFFAIRS &amp; EVENT ACCREDITATION</div>
                    </div>
                </div>

                <!-- 2. Main Body: Recipient, Statement & Event -->
                <div class="cert-body-left">
                    <div class="cert-issue-date"><?= $formattedDate ?></div>
                    
                    <?php if ($certType === 'winner'): ?>
                        <div>
                            <span class="badge-cert-header badge-cert-winner">
                                <i class="fa-solid fa-trophy" style="color:#d97706; font-size:13px;"></i>
                                <span>🏆 1ST PLACE WINNER &bull; TOURNAMENT CHAMPION</span>
                            </span>
                        </div>
                        <h1 class="cert-recipient-name" style="color:#0f172a;"><?= htmlspecialchars($cert['student_name']) ?></h1>
                        <div class="cert-statement-text" style="font-size:15px; line-height:1.45; margin-bottom:8px; color:#1e293b; font-weight:600;">
                            <?= !empty($cert['achievement_desc']) ? htmlspecialchars($cert['achievement_desc']) : 'In recognition of outstanding technical excellence, problem-solving mastery, and triumphant 1st Place victory in' ?>
                        </div>
                        <h2 class="cert-event-heading" style="color:#92400e; font-size:26px;"><?= htmlspecialchars($cert['event_title']) ?></h2>

                    <?php elseif ($certType === 'runner_up'): ?>
                        <div>
                            <span class="badge-cert-header badge-cert-runnerup">
                                <i class="fa-solid fa-medal" style="color:#475569; font-size:13px;"></i>
                                <span>🥈 2ND PLACE RUNNER-UP &bull; MERIT AWARD</span>
                            </span>
                        </div>
                        <h1 class="cert-recipient-name" style="color:#0f172a;"><?= htmlspecialchars($cert['student_name']) ?></h1>
                        <div class="cert-statement-text" style="font-size:15px; line-height:1.45; margin-bottom:8px; color:#1e293b; font-weight:600;">
                            <?= !empty($cert['achievement_desc']) ? htmlspecialchars($cert['achievement_desc']) : 'In recognition of exemplary competitive performance, distinguished innovation, and 2nd Place runner-up finish in' ?>
                        </div>
                        <h2 class="cert-event-heading" style="color:#334155; font-size:26px;"><?= htmlspecialchars($cert['event_title']) ?></h2>

                    <?php else: ?>
                        <div>
                            <span class="badge-cert-header badge-cert-participation">
                                <i class="fa-solid fa-graduation-cap" style="color:#0284c7; font-size:13px;"></i>
                                <span>🎓 OFFICIAL CERTIFICATE OF PARTICIPATION</span>
                            </span>
                        </div>
                        <h1 class="cert-recipient-name"><?= htmlspecialchars($cert['student_name']) ?></h1>
                        <div class="cert-statement-text" style="font-size:15px; line-height:1.45; margin-bottom:8px;">
                            <?= !empty($cert['achievement_desc']) ? htmlspecialchars($cert['achievement_desc']) : 'has successfully participated and completed' ?>
                        </div>
                        <h2 class="cert-event-heading" style="color:#0369a1;"><?= htmlspecialchars($cert['event_title']) ?></h2>
                    <?php endif; ?>

                    <p class="cert-offered-line">
                        an official campus event authorized by <strong>CampusPulse University</strong> and conducted through <strong><?= htmlspecialchars($cert['club_name']) ?></strong>.
                    </p>
                </div>

                <!-- 3. Bottom: Signatures, Verification & Legal Notice -->
                <div>
                    <div class="cert-bottom-row">
                        <!-- Signatures on Left -->
                        <div class="signature-group">
                            <div class="sig-container">
                                <!-- Realistic Handwritten Cursive Signature Vector -->
                                <svg class="sig-svg-image" viewBox="0 0 200 50" xmlns="http://www.w3.org/2000/svg">
                                    <path d="M 15 35 Q 25 10 40 28 T 65 20 Q 80 38 95 18 T 130 25 Q 145 10 160 30 T 185 22" fill="none" stroke="#00274c" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" />
                                    <path d="M 28 22 Q 45 42 70 32" fill="none" stroke="#00274c" stroke-width="1.6" stroke-linecap="round" />
                                    <path d="M 85 28 Q 110 45 145 28" fill="none" stroke="#00274c" stroke-width="1.4" stroke-linecap="round" />
                                </svg>
                                <div class="sig-hr-line"></div>
                                <div class="sig-signer-name"><?= htmlspecialchars($cert['faculty_advisor'] ?? 'Charles Severance') ?></div>
                                <div class="sig-signer-role">Faculty Advisor &amp; Coordinator, <?= htmlspecialchars($cert['club_name']) ?></div>
                                <div class="sig-signer-role">CampusPulse University</div>
                            </div>
                        </div>

                        <!-- Verification Area on Right -->
                        <div class="cert-verification-area">
                            <div class="verify-heading">Verify at:</div>
                            <a href="<?= BASE_URL ?>/student/certificate.php?cert_code=<?= urlencode($certificateId) ?>" class="verify-link-text">
                                campusedu.org/verify/<?= htmlspecialchars($certificateId) ?>
                            </a>
                            <p class="verify-blurb">
                                CampusPulse has confirmed the identity of this individual and their verified participation in this event.
                            </p>
                        </div>
                    </div>

                    <!-- Fine Legal Disclaimer -->
                    <div class="cert-disclaimer-footer">
                        This certificate attests to the learner's participation and successful completion of an event conducted under CampusPulse regulations. It does not constitute formal degree enrollment at any university and does not itself grant academic degree credit. Institutions or organizations may, at their discretion, recognize this learning toward their own programs or credentials.
                    </div>
                </div>

            </div>

        </div>
    </div>

</body>
</html>
