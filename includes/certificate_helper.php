<?php
// includes/certificate_helper.php - Automated Certificate Generation Engine
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/notification_helper.php';

/**
 * Automatically generates verifiable certificates for an event:
 * - Identifies Winner (1st place) and Runner-Up (2nd place) for competitions.
 * - Generates Participation certificates for verified attendees.
 * - Enforces duplicate prevention using unique keys and stable codes.
 * - Dispatches notifications via user_notifications.
 */
function generateEventCertificates($pdo, $eventId) {
    $evStmt = $pdo->prepare("SELECT * FROM events WHERE id = ?");
    $evStmt->execute([$eventId]);
    $event = $evStmt->fetch();
    if (!$event) return 0;

    $issuedCount = 0;
    $eventYear = date('Y', strtotime($event['event_date']));
    $issueDate = date('Y-m-d');

    // 1. Mark event certificates as released
    $pdo->prepare("UPDATE events SET certificates_released = 1 WHERE id = ?")->execute([$eventId]);

    // 2. COMPETITION LOGIC: Determine Winner, Runner-Up, and Eligible Participants
    if ($event['event_type'] === 'competition') {
        
        // Find highest round that actually has scored qualifications
        $finalRoundStmt = $pdo->prepare("
            SELECT DISTINCT r.id, r.round_number, r.round_name 
            FROM event_rounds r
            JOIN competition_qualifications cq ON cq.round_id = r.id
            WHERE r.event_id = ?
            ORDER BY r.round_number DESC 
            LIMIT 1
        ");
        $finalRoundStmt->execute([$eventId]);
        $finalRound = $finalRoundStmt->fetch();

        // If no round has scored qualifications yet, fall back to highest round definition
        if (!$finalRound) {
            $fallbackRoundStmt = $pdo->prepare("SELECT id, round_number, round_name FROM event_rounds WHERE event_id = ? ORDER BY round_number DESC LIMIT 1");
            $fallbackRoundStmt->execute([$eventId]);
            $finalRound = $fallbackRoundStmt->fetch();
        }

        $winnerUserId   = $event['winner_first_id'] ? (int)$event['winner_first_id'] : null;
        $runnerUpUserId = $event['winner_second_id'] ? (int)$event['winner_second_id'] : null;

        if ($finalRound) {
            // Rank contestants by final round score DESC
            $rankStmt = $pdo->prepare("
                SELECT cq.*, er.user_id, er.id as reg_id, u.full_name
                FROM competition_qualifications cq
                JOIN event_registrations er ON cq.registration_id = er.id
                JOIN users u ON er.user_id = u.id
                WHERE cq.round_id = ?
                ORDER BY cq.score DESC, cq.id ASC
            ");
            $rankStmt->execute([$finalRound['id']]);
            $ranked = $rankStmt->fetchAll();

            if (!$winnerUserId && isset($ranked[0])) {
                $winnerUserId = (int)$ranked[0]['user_id'];
            }
            if (!$runnerUpUserId && isset($ranked[1])) {
                $runnerUpUserId = (int)$ranked[1]['user_id'];
            }
        }

        // Persist discovered winners in events record
        if ($winnerUserId) {
            $pdo->prepare("UPDATE events SET winner_first_id = ? WHERE id = ?")->execute([$winnerUserId, $eventId]);
        }
        if ($runnerUpUserId) {
            $pdo->prepare("UPDATE events SET winner_second_id = ? WHERE id = ?")->execute([$runnerUpUserId, $eventId]);
        }

        // A. Issue WINNER Certificate (1st Place)
        if ($winnerUserId) {
            $wStmt = $pdo->prepare("SELECT er.id as reg_id, u.full_name FROM event_registrations er JOIN users u ON er.user_id = u.id WHERE er.event_id = ? AND er.user_id = ? LIMIT 1");
            $wStmt->execute([$eventId, $winnerUserId]);
            $wData = $wStmt->fetch();

            if ($wData) {
                $certCode = 'CP-WIN-' . $eventYear . '-' . str_pad($eventId, 3, '0', STR_PAD_LEFT) . str_pad($winnerUserId, 3, '0', STR_PAD_LEFT);
                $desc = "In recognition of outstanding technical excellence, problem-solving mastery, and triumphant 1st Place victory in " . $event['title'] . ".";

                $insCert = $pdo->prepare("
                    INSERT INTO certificates (certificate_code, event_id, registration_id, user_id, certificate_type, title, recipient_name, event_title, achievement_desc, issue_date)
                    VALUES (?, ?, ?, ?, 'winner', 'Certificate of Achievement — 1st Place Winner', ?, ?, ?, ?)
                    ON DUPLICATE KEY UPDATE recipient_name = VALUES(recipient_name), event_title = VALUES(event_title), achievement_desc = VALUES(achievement_desc), issue_date = VALUES(issue_date)
                ");
                $insCert->execute([$certCode, $eventId, $wData['reg_id'], $winnerUserId, $wData['full_name'], $event['title'], $desc, $issueDate]);
                $pdo->prepare("UPDATE event_registrations SET certificate_issued = 1 WHERE id = ?")->execute([$wData['reg_id']]);
                sendCertificateNotification($pdo, $winnerUserId, $eventId, $wData['reg_id'], $event['title'], '1st Place Winner 🏆');
                $issuedCount++;
            }
        }

        // B. Issue RUNNER-UP Certificate (2nd Place)
        if ($runnerUpUserId && $runnerUpUserId !== $winnerUserId) {
            $rStmt = $pdo->prepare("SELECT er.id as reg_id, u.full_name FROM event_registrations er JOIN users u ON er.user_id = u.id WHERE er.event_id = ? AND er.user_id = ? LIMIT 1");
            $rStmt->execute([$eventId, $runnerUpUserId]);
            $rData = $rStmt->fetch();

            if ($rData) {
                $certCode = 'CP-RUN-' . $eventYear . '-' . str_pad($eventId, 3, '0', STR_PAD_LEFT) . str_pad($runnerUpUserId, 3, '0', STR_PAD_LEFT);
                $desc = "In recognition of exemplary competitive performance, distinguished innovation, and 2nd Place runner-up finish in " . $event['title'] . ".";

                $insCert = $pdo->prepare("
                    INSERT INTO certificates (certificate_code, event_id, registration_id, user_id, certificate_type, title, recipient_name, event_title, achievement_desc, issue_date)
                    VALUES (?, ?, ?, ?, 'runner_up', 'Certificate of Achievement — 2nd Place Runner-Up', ?, ?, ?, ?)
                    ON DUPLICATE KEY UPDATE recipient_name = VALUES(recipient_name), event_title = VALUES(event_title), achievement_desc = VALUES(achievement_desc), issue_date = VALUES(issue_date)
                ");
                $insCert->execute([$certCode, $eventId, $rData['reg_id'], $runnerUpUserId, $rData['full_name'], $event['title'], $desc, $issueDate]);
                $pdo->prepare("UPDATE event_registrations SET certificate_issued = 1 WHERE id = ?")->execute([$rData['reg_id']]);
                sendCertificateNotification($pdo, $runnerUpUserId, $eventId, $rData['reg_id'], $event['title'], '2nd Place Runner-Up 🥈');
                $issuedCount++;
            }
        }

        // C. Issue PARTICIPATION Certificates for Eligible Contestants
        // Eligible if: verified checked-in OR participated in evaluated competition stages
        $partStmt = $pdo->prepare("
            SELECT DISTINCT er.id as reg_id, er.user_id, u.full_name
            FROM event_registrations er
            JOIN users u ON er.user_id = u.id
            LEFT JOIN competition_qualifications cq ON cq.registration_id = er.id
            WHERE er.event_id = ? 
              AND er.is_deleted = 0
              AND (er.status = 'checked_in' OR cq.id IS NOT NULL)
        ");
        $partStmt->execute([$eventId]);
        $partList = $partStmt->fetchAll();

        foreach ($partList as $pt) {
            $certCode = 'CP-PAR-' . $eventYear . '-' . str_pad($eventId, 3, '0', STR_PAD_LEFT) . str_pad($pt['user_id'], 3, '0', STR_PAD_LEFT);
            $desc = "For active and dedicated participation, competitive spirit, and successful completion of competition stages in " . $event['title'] . ".";

            $insCert = $pdo->prepare("
                INSERT INTO certificates (certificate_code, event_id, registration_id, user_id, certificate_type, title, recipient_name, event_title, achievement_desc, issue_date)
                VALUES (?, ?, ?, ?, 'participation', 'Certificate of Participation', ?, ?, ?, ?)
                ON DUPLICATE KEY UPDATE recipient_name = VALUES(recipient_name), event_title = VALUES(event_title), achievement_desc = VALUES(achievement_desc), issue_date = VALUES(issue_date)
            ");
            $insCert->execute([$certCode, $eventId, $pt['reg_id'], $pt['user_id'], $pt['full_name'], $event['title'], $desc, $issueDate]);
            $pdo->prepare("UPDATE event_registrations SET certificate_issued = 1 WHERE id = ?")->execute([$pt['reg_id']]);
            sendCertificateNotification($pdo, $pt['user_id'], $eventId, $pt['reg_id'], $event['title'], 'Participation 🎓');
            $issuedCount++;
        }

    } else {
        // NON-COMPETITION (Workshops, Seminars, Cultural Activities)
        // Strictly verified attendees: must have status = 'checked_in'
        $attStmt = $pdo->prepare("
            SELECT er.id as reg_id, er.user_id, u.full_name
            FROM event_registrations er
            JOIN users u ON er.user_id = u.id
            WHERE er.event_id = ? AND er.status = 'checked_in' AND er.is_deleted = 0
        ");
        $attStmt->execute([$eventId]);
        $attendees = $attStmt->fetchAll();

        foreach ($attendees as $att) {
            $certCode = 'CP-PAR-' . $eventYear . '-' . str_pad($eventId, 3, '0', STR_PAD_LEFT) . str_pad($att['user_id'], 3, '0', STR_PAD_LEFT);
            $desc = "For active participation, engagement, and successful completion of the verified campus session for " . $event['title'] . ".";

            $insCert = $pdo->prepare("
                INSERT INTO certificates (certificate_code, event_id, registration_id, user_id, certificate_type, title, recipient_name, event_title, achievement_desc, issue_date)
                VALUES (?, ?, ?, ?, 'participation', 'Certificate of Participation', ?, ?, ?, ?)
                ON DUPLICATE KEY UPDATE recipient_name = VALUES(recipient_name), event_title = VALUES(event_title), achievement_desc = VALUES(achievement_desc), issue_date = VALUES(issue_date)
            ");
            $insCert->execute([$certCode, $eventId, $att['reg_id'], $att['user_id'], $att['full_name'], $event['title'], $desc, $issueDate]);
            $pdo->prepare("UPDATE event_registrations SET certificate_issued = 1 WHERE id = ?")->execute([$att['reg_id']]);
            sendCertificateNotification($pdo, $att['user_id'], $eventId, $att['reg_id'], $event['title'], 'Participation 🎓');
            $issuedCount++;
        }
    }

    return $issuedCount;
}

/**
 * Dispatches notification to student with duplicate prevention
 */
function sendCertificateNotification($pdo, $userId, $eventId, $regId, $eventTitle, $typeBadge) {
    $title   = "Official Certificate Ready! ($typeBadge)";
    $message = "Your $typeBadge certificate for '" . $eventTitle . "' has been officially released. You can now view, verify, and download your credential.";
    $link    = normalizeNotificationLink('/student/certificate.php?registration_id=' . (int)$regId);

    notifySingleStudent($pdo, (int)$userId, 'certificate', $title, $message, $link, (int)$eventId);
}
