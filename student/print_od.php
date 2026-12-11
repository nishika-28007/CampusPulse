<?php
// student/print_od.php - Official Academic On-Duty (OD) Printable & Downloadable Certificate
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

$dutyId = intval($_GET['id'] ?? 0);

if ($dutyId <= 0) {
    die("Invalid OD Slip request.");
}

// Fetch Duty Record
$sql = "
    SELECT va.*, vo.role_title, vo.reporting_time, vo.duty_description,
           e.title AS event_title, e.event_date, e.start_time, e.end_time,
           v.venue_name, v.building_block, c.club_name, c.faculty_advisor,
           u.full_name, u.roll_number, u.department, u.semester, u.email
    FROM volunteer_applications va
    JOIN volunteer_openings vo ON va.opening_id = vo.id
    JOIN events e ON va.event_id = e.id
    JOIN venues v ON e.venue_id = v.id
    JOIN clubs c ON e.club_id = c.id
    JOIN users u ON va.user_id = u.id
    WHERE va.id = ?
";
$stmt = $pdo->prepare($sql);
$stmt->execute([$dutyId]);
$duty = $stmt->fetch();

if (!$duty) {
    die("Official OD record not found.");
}

// Security: Student can only view their own OD slip unless admin
if (!$isAdmin && $duty['user_id'] != $currentUser['id']) {
    die("Unauthorized access to this OD slip.");
}

// Ensure application is not rejected
if ($duty['status'] === 'rejected') {
    die("This volunteer duty application was rejected. Official OD slip is void.");
}

$odCode = !empty($duty['od_reference_code']) ? $duty['od_reference_code'] : 'OD-' . date('Y') . '-' . str_pad($duty['id'], 5, '0', STR_PAD_LEFT);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Official_OD_Slip_<?= htmlspecialchars($odCode) ?></title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        * {
            box-sizing: border-box;
            margin: 0;
            padding: 0;
        }
        body {
            font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, "Helvetica Neue", Arial, sans-serif;
            background: #0f111a;
            color: #1e293b;
            min-height: 100vh;
            padding: 30px 15px;
            display: flex;
            flex-direction: column;
            align-items: center;
        }

        /* Action Toolbar */
        .no-print-toolbar {
            width: 100%;
            max-width: 820px;
            margin-bottom: 20px;
            display: flex;
            align-items: center;
            justify-content: space-between;
            background: #1a1d2e;
            padding: 14px 20px;
            border-radius: 14px;
            border: 1px solid rgba(168, 85, 247, 0.3);
            box-shadow: 0 10px 25px rgba(0, 0, 0, 0.5);
        }
        .toolbar-info {
            color: #e2e8f0;
            font-size: 13px;
            font-weight: 600;
            display: flex;
            align-items: center;
            gap: 8px;
        }
        .toolbar-btns {
            display: flex;
            align-items: center;
            gap: 10px;
        }
        .btn-print {
            background: linear-gradient(135deg, #06b6d4 0%, #3b82f6 100%);
            color: #ffffff;
            border: none;
            padding: 9px 18px;
            border-radius: 10px;
            font-size: 13px;
            font-weight: 800;
            cursor: pointer;
            display: inline-flex;
            align-items: center;
            gap: 7px;
            transition: all 0.2s ease;
            box-shadow: 0 4px 14px rgba(6, 182, 212, 0.35);
        }
        .btn-print:hover {
            transform: translateY(-2px);
            box-shadow: 0 6px 18px rgba(6, 182, 212, 0.5);
        }
        .btn-close {
            background: rgba(255, 255, 255, 0.08);
            color: #cbd5e1;
            border: 1px solid rgba(255, 255, 255, 0.15);
            padding: 9px 16px;
            border-radius: 10px;
            font-size: 13px;
            font-weight: 700;
            cursor: pointer;
            transition: all 0.2s ease;
        }
        .btn-close:hover {
            background: rgba(255, 255, 255, 0.15);
            color: #ffffff;
        }

        /* Certificate Sheet (Standard A4 / Letter) */
        .od-certificate {
            width: 100%;
            max-width: 820px;
            background: #ffffff;
            border-radius: 8px;
            box-shadow: 0 15px 40px rgba(0, 0, 0, 0.6);
            padding: 45px 50px;
            position: relative;
            overflow: hidden;
            border: 1px solid #e2e8f0;
        }

        /* Watermark */
        .od-certificate:before {
            content: "CAMPUSPULSE";
            position: absolute;
            top: 50%;
            left: 50%;
            transform: translate(-50%, -50%) rotate(-30deg);
            font-size: 80px;
            font-weight: 900;
            color: rgba(148, 163, 184, 0.07);
            letter-spacing: 0.15em;
            pointer-events: none;
            z-index: 0;
            user-select: none;
        }

        .cert-header {
            position: relative;
            z-index: 1;
            display: flex;
            align-items: center;
            justify-content: space-between;
            border-bottom: 3px double #0f172a;
            padding-bottom: 20px;
            margin-bottom: 25px;
        }
        .cert-brand {
            display: flex;
            align-items: center;
            gap: 14px;
        }
        .cert-logo {
            width: 54px;
            height: 54px;
            background: #0f172a;
            color: #38bdf8;
            border-radius: 12px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 24px;
        }
        .cert-institute h1 {
            font-size: 19px;
            font-weight: 900;
            color: #0f172a;
            letter-spacing: -0.01em;
            text-transform: uppercase;
        }
        .cert-institute p {
            font-size: 11px;
            color: #64748b;
            font-weight: 600;
            text-transform: uppercase;
            letter-spacing: 0.05em;
            margin-top: 2px;
        }
        .cert-ref-badge {
            text-align: right;
        }
        .cert-ref-title {
            font-size: 10px;
            text-transform: uppercase;
            color: #64748b;
            font-weight: 700;
            letter-spacing: 0.05em;
        }
        .cert-ref-code {
            font-family: ui-monospace, SFMono-Regular, Menlo, Monaco, Consolas, monospace;
            font-size: 15px;
            font-weight: 900;
            color: #047857;
            background: #ecfdf5;
            padding: 4px 10px;
            border-radius: 6px;
            border: 1px solid #a7f3d0;
            display: inline-block;
            margin-top: 4px;
        }

        /* Certificate Title */
        .cert-title-block {
            position: relative;
            z-index: 1;
            text-align: center;
            margin-bottom: 25px;
        }
        .cert-main-title {
            font-size: 16px;
            font-weight: 900;
            text-transform: uppercase;
            letter-spacing: 0.08em;
            color: #0f172a;
            border-bottom: 2px solid #0f172a;
            display: inline-block;
            padding-bottom: 4px;
        }
        .cert-sub-title {
            font-size: 11px;
            color: #475569;
            font-weight: 600;
            margin-top: 6px;
        }

        /* Details Grid */
        .cert-grid {
            position: relative;
            z-index: 1;
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 20px;
            background: #f8fafc;
            border: 1px solid #e2e8f0;
            border-radius: 8px;
            padding: 20px 24px;
            margin-bottom: 22px;
        }
        .field-group {
            margin-bottom: 10px;
        }
        .field-group:last-child {
            margin-bottom: 0;
        }
        .field-label {
            font-size: 10px;
            text-transform: uppercase;
            font-weight: 700;
            color: #64748b;
            letter-spacing: 0.04em;
        }
        .field-value {
            font-size: 13px;
            font-weight: 800;
            color: #0f172a;
            margin-top: 2px;
        }
        .field-value.mono {
            font-family: ui-monospace, SFMono-Regular, Menlo, Monaco, Consolas, monospace;
        }

        /* Duty Details Box */
        .duty-box {
            position: relative;
            z-index: 1;
            background: #f1f5f9;
            border-left: 4px solid #3b82f6;
            border-radius: 0 8px 8px 0;
            padding: 16px 20px;
            margin-bottom: 22px;
        }
        .duty-box h3 {
            font-size: 13px;
            font-weight: 900;
            color: #1e3a8a;
            margin-bottom: 6px;
            display: flex;
            align-items: center;
            gap: 6px;
        }
        .duty-box p {
            font-size: 12px;
            color: #334155;
            line-height: 1.5;
        }

        /* Legal / Faculty Notice */
        .faculty-notice {
            position: relative;
            z-index: 1;
            background: #fffbeb;
            border: 1px solid #fef3c7;
            border-radius: 8px;
            padding: 12px 16px;
            font-size: 11px;
            color: #92400e;
            line-height: 1.5;
            margin-bottom: 35px;
        }

        /* Signatures Footer */
        .cert-footer {
            position: relative;
            z-index: 1;
            display: flex;
            align-items: flex-end;
            justify-content: space-between;
            padding-top: 15px;
        }
        .sig-block {
            text-align: center;
            width: 200px;
        }
        .sig-line {
            height: 1px;
            background: #94a3b8;
            margin-bottom: 8px;
        }
        .sig-name {
            font-size: 12px;
            font-weight: 800;
            color: #0f172a;
        }
        .sig-title {
            font-size: 10px;
            color: #64748b;
            font-weight: 600;
            text-transform: uppercase;
        }
        .verified-stamp {
            border: 2px dashed #059669;
            color: #059669;
            padding: 8px 16px;
            border-radius: 8px;
            text-align: center;
            font-weight: 900;
            font-size: 12px;
            letter-spacing: 0.05em;
            text-transform: uppercase;
            display: inline-flex;
            flex-direction: column;
            align-items: center;
        }

        /* Print Media Styles */
        @media print {
            body {
                background: #ffffff !important;
                padding: 0 !important;
                margin: 0 !important;
            }
            .no-print-toolbar {
                display: none !important;
            }
            .od-certificate {
                box-shadow: none !important;
                border: none !important;
                max-width: 100% !important;
                padding: 30px !important;
            }
            @page {
                margin: 1.5cm;
                size: portrait;
            }
        }
    </style>
</head>
<body>

    <!-- On-Screen Action Toolbar -->
    <div class="no-print-toolbar">
        <div class="toolbar-info">
            <i class="fa-solid fa-file-circle-check text-cyan-400"></i>
            <span>Verified On-Duty Attendance Exemption Certificate</span>
        </div>
        <div class="toolbar-btns">
            <button onclick="window.print()" class="btn-print">
                <i class="fa-solid fa-print"></i>
                <span>Print / Save as PDF</span>
            </button>
            <button onclick="window.close()" class="btn-close">
                <i class="fa-solid fa-xmark"></i>
                <span>Close</span>
            </button>
        </div>
    </div>

    <!-- Official Certificate Container -->
    <div class="od-certificate">
        
        <!-- Header -->
        <div class="cert-header">
            <div class="cert-brand">
                <div class="cert-logo">
                    <i class="fa-solid fa-graduation-cap"></i>
                </div>
                <div class="cert-institute">
                    <h1>CampusPulse University</h1>
                    <p>Office of Student Affairs &bull; Event Management Council</p>
                </div>
            </div>
            <div class="cert-ref-badge">
                <div class="cert-ref-title">OD Authorization Ref</div>
                <div class="cert-ref-code"><?= htmlspecialchars($odCode) ?></div>
            </div>
        </div>

        <!-- Title -->
        <div class="cert-title-block">
            <div class="cert-main-title">Official On-Duty (OD) Attendance Exemption Slip</div>
            <div class="cert-sub-title">Issued under Institutional Regulations for Co-Curricular & Event Organizing Duties</div>
        </div>

        <!-- Student & Date Details -->
        <div class="cert-grid">
            <div>
                <div class="field-group">
                    <div class="field-label">Student Name</div>
                    <div class="field-value"><?= htmlspecialchars($duty['full_name']) ?></div>
                </div>
                <div class="field-group">
                    <div class="field-label">Roll Number & Dept</div>
                    <div class="field-value mono"><?= htmlspecialchars($duty['roll_number']) ?> &bull; <?= htmlspecialchars($duty['department']) ?> (Sem <?= htmlspecialchars($duty['semester']) ?>)</div>
                </div>
                <div class="field-group">
                    <div class="field-label">Student Email</div>
                    <div class="field-value mono"><?= htmlspecialchars($duty['email']) ?></div>
                </div>
            </div>

            <div>
                <div class="field-group">
                    <div class="field-label">Date of Official Duty</div>
                    <div class="field-value"><?= date('l, d F Y', strtotime($duty['event_date'])) ?></div>
                </div>
                <div class="field-group">
                    <div class="field-label">Duty / Reporting Hours</div>
                    <div class="field-value"><?= date('h:i A', strtotime($duty['reporting_time'] ?? $duty['start_time'])) ?> to <?= date('h:i A', strtotime($duty['end_time'])) ?></div>
                </div>
                <div class="field-group">
                    <div class="field-label">Assigned Venue / Location</div>
                    <div class="field-value"><?= htmlspecialchars($duty['venue_name']) ?> (<?= htmlspecialchars($duty['building_block']) ?>)</div>
                </div>
            </div>
        </div>

        <!-- Duty Particulars -->
        <div class="duty-box">
            <h3><i class="fa-solid fa-briefcase"></i> Duty Particulars & Role Assignment</h3>
            <p>
                <strong>Role:</strong> <?= htmlspecialchars($duty['role_title']) ?><br>
                <strong>Event:</strong> <?= htmlspecialchars($duty['event_title']) ?> &bull; <strong>Organizing Body:</strong> <?= htmlspecialchars($duty['club_name']) ?><br>
                <?php if (!empty($duty['duty_description'])): ?>
                    <strong>Scope of Work:</strong> <?= htmlspecialchars($duty['duty_description']) ?><br>
                <?php endif; ?>
                <strong>Duty Status:</strong> <span style="color:#047857; font-weight:800;">VERIFIED & COMPLETED</span>
            </p>
        </div>

        <!-- Faculty Directive -->
        <div class="faculty-notice">
            <strong>DIRECTIVE FOR COURSE INSTRUCTORS & DEPARTMENT HEADS:</strong><br>
            The above student was formally deployed on official institutional duties on behalf of CampusPulse and the event organizing committee during lecture/lab hours. In accordance with university academic regulations, kindly grant full academic attendance exemption (On-Duty Attendance) for all missed sessions on this date.
        </div>

        <!-- Signatures -->
        <div class="cert-footer">
            <div class="sig-block">
                <div class="sig-line"></div>
                <div class="sig-name"><?= htmlspecialchars($duty['faculty_advisor'] ?? 'Faculty Coordinator') ?></div>
                <div class="sig-title">Faculty Event Advisor</div>
            </div>

            <div class="verified-stamp">
                <i class="fa-solid fa-circle-check" style="font-size: 20px; margin-bottom: 4px;"></i>
                <span>Digitally Verified</span>
                <span style="font-size: 8px; opacity: 0.85;">Office of Student Affairs</span>
            </div>

            <div class="sig-block">
                <div class="sig-line"></div>
                <div class="sig-name">Dean / Student Council</div>
                <div class="sig-title">Authorized Signatory</div>
            </div>
        </div>

    </div>

</body>
</html>
