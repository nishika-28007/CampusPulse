<?php
/**
 * CampusPulse Event Date, Time & Registration Conflict Validation Helpers
 * Enforces Asia/Kolkata timezone, college schedule rules (07:00 AM - 09:00 PM),
 * past date/time prevention, and complete datetime interval overlap checks.
 */

if (!defined('CAMPUS_TIMEZONE')) {
    define('CAMPUS_TIMEZONE', 'Asia/Kolkata');
}
if (!defined('CAMPUS_EVENT_EARLIEST_TIME')) {
    define('CAMPUS_EVENT_EARLIEST_TIME', '07:00:00');
}
if (!defined('CAMPUS_EVENT_LATEST_TIME')) {
    define('CAMPUS_EVENT_LATEST_TIME', '21:00:00');
}

function getCampusTimezone(): DateTimeZone {
    return new DateTimeZone(CAMPUS_TIMEZONE);
}

function getCampusNow(): DateTimeImmutable {
    return new DateTimeImmutable('now', getCampusTimezone());
}

function normalizeCampusDate(string $dateStr): ?string {
    $dateStr = trim($dateStr);
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $dateStr)) {
        return null;
    }
    $dt = DateTimeImmutable::createFromFormat('!Y-m-d', $dateStr, getCampusTimezone());
    if (!$dt || $dt->format('Y-m-d') !== $dateStr) {
        return null;
    }
    return $dateStr;
}

function normalizeCampusTime(string $timeStr): ?string {
    $timeStr = trim($timeStr);
    if (!preg_match('/^([01]\d|2[0-3]):([0-5]\d)(?::([0-5]\d))?$/', $timeStr, $m)) {
        return null;
    }
    $sec = isset($m[3]) ? (int)$m[3] : 0;
    return sprintf('%02d:%02d:%02d', (int)$m[1], (int)$m[2], $sec);
}

function normalizeCampusDateTime(?string $dtStr): ?DateTimeImmutable {
    if ($dtStr === null) {
        return null;
    }
    $dtStr = trim(str_replace('T', ' ', $dtStr));
    if ($dtStr === '') {
        return null;
    }
    $tz = getCampusTimezone();
    foreach (['Y-m-d H:i:s', 'Y-m-d H:i'] as $fmt) {
        $dt = DateTimeImmutable::createFromFormat($fmt, $dtStr, $tz);
        if ($dt instanceof DateTimeImmutable) {
            return $dt;
        }
    }
    return null;
}

/**
 * Builds start and end DateTimeImmutable objects for an event in Asia/Kolkata.
 */
function buildEventDateTimeRange(string $eventDate, string $startTime, string $endTime, bool $allowOvernight = false): ?array {
    $normDate = normalizeCampusDate($eventDate);
    $normStart = normalizeCampusTime($startTime);
    $normEnd = normalizeCampusTime($endTime);
    if ($normDate === null || $normStart === null || $normEnd === null) {
        return null;
    }

    $tz = getCampusTimezone();
    $startDt = DateTimeImmutable::createFromFormat('Y-m-d H:i:s', $normDate . ' ' . $normStart, $tz);
    $endDt = DateTimeImmutable::createFromFormat('Y-m-d H:i:s', $normDate . ' ' . $normEnd, $tz);
    if (!$startDt || !$endDt) {
        return null;
    }

    if ($allowOvernight && $endDt <= $startDt) {
        $endDt = $endDt->modify('+1 day');
    }

    return [
        'event_date' => $normDate,
        'start_time' => $normStart,
        'end_time'   => $normEnd,
        'start'      => $startDt,
        'end'        => $endDt,
    ];
}

/**
 * Validates admin event date, start/end time, college schedule window, and deadline.
 */
function validateAdminEventDateTime(
    string $eventDate,
    string $startTime,
    string $endTime,
    bool $isSpecialSchedule = false,
    bool $isAuthorizedAdmin = false,
    ?string $registrationDeadline = null
): array {
    $normDate = normalizeCampusDate($eventDate);
    if ($normDate === null) {
        return ['valid' => false, 'error' => 'Please select a valid event date.'];
    }

    $normStart = normalizeCampusTime($startTime);
    $normEnd = normalizeCampusTime($endTime);
    if ($normStart === null || $normEnd === null) {
        return ['valid' => false, 'error' => 'Please enter valid start and end times for the event.'];
    }

    $now = getCampusNow();
    $todayStr = $now->format('Y-m-d');

    if ($normDate < $todayStr) {
        return [
            'valid' => false,
            'error' => "Event date cannot be in the past. Please select today's date or a future date."
        ];
    }

    $range = buildEventDateTimeRange($normDate, $normStart, $normEnd, false);
    if (!$range) {
        return ['valid' => false, 'error' => 'Invalid event date or time combination.'];
    }

    if ($range['end'] <= $range['start']) {
        return [
            'valid' => false,
            'error' => 'Event end time must be later than its start time.'
        ];
    }

    if ($normDate === $todayStr && $range['start'] <= $now) {
        return [
            'valid' => false,
            'error' => 'This event time has already passed. Please select a future time.'
        ];
    }

    $specialApproved = ($isAuthorizedAdmin && $isSpecialSchedule);
    if (!$specialApproved) {
        if (
            $normStart < CAMPUS_EVENT_EARLIEST_TIME ||
            $normStart > CAMPUS_EVENT_LATEST_TIME ||
            $normEnd < CAMPUS_EVENT_EARLIEST_TIME ||
            $normEnd > CAMPUS_EVENT_LATEST_TIME
        ) {
            return [
                'valid' => false,
                'error' => 'Please select a valid event time between 07:00 AM and 09:00 PM.'
            ];
        }
    }

    $deadlineInput = trim((string)($registrationDeadline ?? ''));
    if ($deadlineInput === '') {
        $deadlineDt = $range['start'];
    } else {
        $deadlineDt = normalizeCampusDateTime($deadlineInput);
        if (!$deadlineDt) {
            return ['valid' => false, 'error' => 'Please enter a valid registration deadline.'];
        }
        if ($deadlineDt > $range['end']) {
            return ['valid' => false, 'error' => 'Registration deadline cannot be after the event ends.'];
        }
    }

    return [
        'valid'                 => true,
        'error'                 => '',
        'event_date'            => $normDate,
        'start_time'            => $normStart,
        'end_time'              => $normEnd,
        'registration_deadline' => $deadlineDt->format('Y-m-d H:i:s'),
        'is_special_schedule'   => $specialApproved ? 1 : 0,
    ];
}

/**
 * Checks whether a student already has an active registration overlapping with the target event.
 * Uses strict half-open datetime interval overlap: existingStart < targetEnd AND existingEnd > targetStart.
 */
function findStudentOverlappingRegistration(PDO $pdo, int $userId, array $targetEvent): ?array {
    $targetRange = buildEventDateTimeRange(
        (string)($targetEvent['event_date'] ?? ''),
        (string)($targetEvent['start_time'] ?? ''),
        (string)($targetEvent['end_time'] ?? ''),
        true
    );
    if (!$targetRange) {
        return null;
    }

    $targetEventId = (int)($targetEvent['id'] ?? 0);
    $targetStartSql = $targetRange['start']->format('Y-m-d H:i:s');
    $targetEndSql   = $targetRange['end']->format('Y-m-d H:i:s');

    $stmt = $pdo->prepare("
        SELECT e.id, e.title, e.event_date, e.start_time, e.end_time
        FROM event_registrations er
        JOIN events e ON er.event_id = e.id
        WHERE er.user_id = ?
          AND er.is_deleted = 0
          AND er.is_waitlist = 0
          AND er.status NOT IN ('cancelled', 'expired', 'waitlisted')
          AND e.id != ?
          AND e.is_deleted = 0
          AND e.status != 'cancelled'
          AND TIMESTAMP(e.event_date, e.start_time) < ?
          AND (
              CASE
                  WHEN e.end_time <= e.start_time THEN TIMESTAMP(DATE_ADD(e.event_date, INTERVAL 1 DAY), e.end_time)
                  ELSE TIMESTAMP(e.event_date, e.end_time)
              END
          ) > ?
        ORDER BY e.event_date ASC, e.start_time ASC
        LIMIT 1
    ");
    $stmt->execute([$userId, $targetEventId, $targetEndSql, $targetStartSql]);
    $candidate = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$candidate) {
        return null;
    }

    // Double-check in PHP using Asia/Kolkata DateTimeImmutable objects
    $existingRange = buildEventDateTimeRange(
        (string)$candidate['event_date'],
        (string)$candidate['start_time'],
        (string)$candidate['end_time'],
        true
    );
    if ($existingRange && $existingRange['start'] < $targetRange['end'] && $existingRange['end'] > $targetRange['start']) {
        return $candidate;
    }

    return null;
}

/**
 * Validates all student registration preconditions in PHP backend.
 */
function validateStudentEventRegistration(PDO $pdo, int $userId, array $event): array {
    $eventId = (int)($event['id'] ?? 0);
    if ($eventId <= 0 || !empty($event['is_deleted'])) {
        return [
            'allowed'    => false,
            'flash_type' => 'error',
            'error'      => 'Registration is closed because this event is no longer active.'
        ];
    }

    $status = strtolower((string)($event['status'] ?? 'upcoming'));
    if ($status === 'cancelled') {
        return [
            'allowed'    => false,
            'flash_type' => 'error',
            'error'      => 'Registration is closed because this event has been cancelled.'
        ];
    }
    if ($status === 'completed') {
        return [
            'allowed'    => false,
            'flash_type' => 'error',
            'error'      => 'This event has already ended. Registration is closed.'
        ];
    }
    if ($status === 'ongoing') {
        return [
            'allowed'    => false,
            'flash_type' => 'error',
            'error'      => 'This event has already started. Registration is closed.'
        ];
    }
    if ($status !== 'upcoming') {
        return [
            'allowed'    => false,
            'flash_type' => 'error',
            'error'      => 'Registration is currently closed for this event.'
        ];
    }

    $range = buildEventDateTimeRange(
        (string)($event['event_date'] ?? ''),
        (string)($event['start_time'] ?? ''),
        (string)($event['end_time'] ?? ''),
        true
    );
    if (!$range) {
        return [
            'allowed'    => false,
            'flash_type' => 'error',
            'error'      => 'Event schedule is invalid. Registration is currently unavailable.'
        ];
    }

    $now = getCampusNow();
    if ($range['event_date'] < $now->format('Y-m-d')) {
        return [
            'allowed'    => false,
            'flash_type' => 'error',
            'error'      => 'This event date has already passed. Registration is closed.'
        ];
    }
    if ($range['start'] <= $now) {
        return [
            'allowed'    => false,
            'flash_type' => 'error',
            'error'      => 'This event has already started or finished. Registration is closed.'
        ];
    }

    if (!empty($event['registration_deadline'])) {
        $deadlineDt = normalizeCampusDateTime((string)$event['registration_deadline']);
        if ($deadlineDt && $deadlineDt < $now) {
            return [
                'allowed'    => false,
                'flash_type' => 'error',
                'error'      => 'Registration deadline for this event has passed. Registration is closed.'
            ];
        }
    }

    // Check active registration or waitlist entry first
    $regStmt = $pdo->prepare("
        SELECT id, status, is_waitlist
        FROM event_registrations
        WHERE event_id = ? AND user_id = ? AND is_deleted = 0 AND status NOT IN ('cancelled', 'expired')
        LIMIT 1
    ");
    $regStmt->execute([$eventId, $userId]);
    $existingActive = $regStmt->fetch(PDO::FETCH_ASSOC);
    if ($existingActive) {
        $isWl = (($existingActive['status'] ?? '') === 'waitlisted' || !empty($existingActive['is_waitlist']));
        return [
            'allowed'    => false,
            'flash_type' => 'info',
            'error'      => $isWl
                ? 'You are already on the Waitlist for this event.'
                : 'You are already registered for this activity.'
        ];
    }

    // Check course & semester eligibility from DB profile (server-authoritative)
    if (function_exists('checkStudentEventEligibility')) {
        $elig = checkStudentEventEligibility($pdo, $userId, $event);
        if (empty($elig['eligible'])) {
            return [
                'allowed'           => false,
                'flash_type'        => 'error',
                'error'             => $elig['reason'],
                'eligibility_error' => $elig,
            ];
        }
    }

    // Check overlapping active confirmed registrations using full date-time ranges
    $conflict = findStudentOverlappingRegistration($pdo, $userId, $event);
    if ($conflict) {
        return [
            'allowed'        => false,
            'flash_type'     => 'error',
            'error'          => 'You are already registered for another event during this time. Please select a different event.',
            'conflict_event' => $conflict,
        ];
    }

    // Check capacity (active confirmed seats only; if full, allow joining Waitlist)
    $capStmt = $pdo->prepare("
        SELECT COUNT(*)
        FROM event_registrations
        WHERE event_id = ? AND is_deleted = 0 AND is_waitlist = 0 AND status IN ('registered', 'approved', 'checked_in')
    ");
    $capStmt->execute([$eventId]);
    $bookedSeats = (int)$capStmt->fetchColumn();
    $maxSeats    = (int)($event['max_seats'] ?? 0);
    if ($bookedSeats >= $maxSeats) {
        return [
            'allowed'      => true,
            'is_waitlist'  => true,
            'booked_seats' => $bookedSeats,
            'max_seats'    => $maxSeats,
            'flash_type'   => 'info',
            'error'        => ''
        ];
    }

    return [
        'allowed'      => true,
        'is_waitlist'  => false,
        'booked_seats' => $bookedSeats,
        'max_seats'    => $maxSeats,
        'flash_type'   => 'success',
        'error'        => ''
    ];
}

/**
 * Formats an event date and start/end time range in Asia/Kolkata 12-hour AM/PM format.
 */
function formatCampusScheduleSummary(string $eventDate, string $startTime, string $endTime): string {
    $tz = getCampusTimezone();
    $normDate = normalizeCampusDate($eventDate) ?: $eventDate;
    $normStart = normalizeCampusTime($startTime) ?: $startTime;
    $normEnd = normalizeCampusTime($endTime) ?: $endTime;

    $startDt = DateTimeImmutable::createFromFormat('Y-m-d H:i:s', $normDate . ' ' . $normStart, $tz);
    $endDt   = DateTimeImmutable::createFromFormat('Y-m-d H:i:s', $normDate . ' ' . $normEnd, $tz);
    if (!$startDt || !$endDt) {
        return trim($eventDate . ' ' . $startTime . ' - ' . $endTime);
    }

    return $startDt->format('d M Y') . ', ' . $startDt->format('h:i A') . ' - ' . $endDt->format('h:i A');
}

/**
 * Notifies all active registered students when an admin changes an event's date or time.
 * Reuses user_notifications, skips cancelled/deleted registrations, and prevents duplicate alerts.
 */
function notifyRegisteredStudentsScheduleChange(PDO $pdo, array $oldEvent, array $newEvent): int {
    $eventId = (int)($newEvent['id'] ?? $oldEvent['id'] ?? 0);
    if ($eventId <= 0) {
        return 0;
    }

    $oldDate  = normalizeCampusDate((string)($oldEvent['event_date'] ?? '')) ?? (string)($oldEvent['event_date'] ?? '');
    $oldStart = normalizeCampusTime((string)($oldEvent['start_time'] ?? '')) ?? (string)($oldEvent['start_time'] ?? '');
    $oldEnd   = normalizeCampusTime((string)($oldEvent['end_time'] ?? '')) ?? (string)($oldEvent['end_time'] ?? '');

    $newDate  = normalizeCampusDate((string)($newEvent['event_date'] ?? '')) ?? (string)($newEvent['event_date'] ?? '');
    $newStart = normalizeCampusTime((string)($newEvent['start_time'] ?? '')) ?? (string)($newEvent['start_time'] ?? '');
    $newEnd   = normalizeCampusTime((string)($newEvent['end_time'] ?? '')) ?? (string)($newEvent['end_time'] ?? '');

    // Avoid sending notifications if schedule did not change
    if ($oldDate === $newDate && $oldStart === $newStart && $oldEnd === $newEnd) {
        return 0;
    }

    $eventTitle   = trim((string)($newEvent['title'] ?? $oldEvent['title'] ?? 'Campus Event'));
    $oldFormatted = formatCampusScheduleSummary($oldDate, $oldStart, $oldEnd);
    $newFormatted = formatCampusScheduleSummary($newDate, $newStart, $newEnd);

    $title   = "Schedule Updated: " . $eventTitle;
    $message = "This event schedule has been updated by the administrator. Event: {$eventTitle}. Previous: {$oldFormatted}. Updated: {$newFormatted}.";
    $baseUrl = defined('BASE_URL') ? BASE_URL : '';
    $link    = $baseUrl . '/student/event_detail.php?id=' . $eventId;

    // Notify only active student registrations (exclude cancelled, expired, soft-deleted)
    $regStmt = $pdo->prepare("
        SELECT DISTINCT er.user_id
        FROM event_registrations er
        WHERE er.event_id = ?
          AND er.is_deleted = 0
          AND er.status NOT IN ('cancelled', 'expired')
    ");
    $regStmt->execute([$eventId]);
    $userIds = $regStmt->fetchAll(PDO::FETCH_COLUMN);

    if (empty($userIds)) {
        return 0;
    }

    $chkStmt = $pdo->prepare("
        SELECT id
        FROM user_notifications
        WHERE user_id = ?
          AND type = 'event_schedule_update'
          AND reference_id = ?
          AND message = ?
          AND is_read = 0
        LIMIT 1
    ");
    $insStmt = $pdo->prepare("
        INSERT INTO user_notifications (user_id, type, title, message, link, reference_id, is_read)
        VALUES (?, 'event_schedule_update', ?, ?, ?, ?, 0)
    ");

    $notified = 0;
    foreach ($userIds as $uid) {
        $uid = (int)$uid;
        if ($uid <= 0) {
            continue;
        }
        $chkStmt->execute([$uid, $eventId, $message]);
        if (!$chkStmt->fetchColumn()) {
            $insStmt->execute([$uid, $title, $message, $link, $eventId]);
            $notified++;
        }
    }

    return $notified;
}

/**
 * Validates Volunteer Opening reporting time (and optional end time) in Asia/Kolkata.
 * Respects existing authorized-admin special schedule (events.is_special_schedule).
 */
function validateVolunteerOpeningTime(
    string $reportingTime,
    ?array $event = null,
    ?string $endTime = null,
    bool $isAuthorizedAdmin = false
): array {
    $normReporting = normalizeCampusTime($reportingTime);
    if ($normReporting === null) {
        return ['valid' => false, 'error' => 'Please enter a valid volunteer reporting time.'];
    }

    $tz = getCampusTimezone();
    $now = getCampusNow();
    $todayStr = $now->format('Y-m-d');

    $specialApproved = ($isAuthorizedAdmin && !empty($event['is_special_schedule']));
    $targetDate = $todayStr;

    if ($event !== null) {
        if (!empty($event['is_deleted']) || strtolower((string)($event['status'] ?? '')) === 'cancelled') {
            return ['valid' => false, 'error' => 'Cannot create a volunteer opening for a cancelled or inactive event.'];
        }

        $eventDate = normalizeCampusDate((string)($event['event_date'] ?? ''));
        $eventStart = normalizeCampusTime((string)($event['start_time'] ?? ''));
        if ($eventDate === null || $eventStart === null) {
            return ['valid' => false, 'error' => 'Selected event has an invalid date or start time.'];
        }

        if ($eventDate < $todayStr) {
            return ['valid' => false, 'error' => 'Cannot create a volunteer opening for a past event date.'];
        }

        $targetDate = $eventDate;
        $reportingDt = DateTimeImmutable::createFromFormat('Y-m-d H:i:s', $eventDate . ' ' . $normReporting, $tz);
        $eventStartDt = DateTimeImmutable::createFromFormat('Y-m-d H:i:s', $eventDate . ' ' . $eventStart, $tz);

        if (!$reportingDt || !$eventStartDt) {
            return ['valid' => false, 'error' => 'Invalid reporting time or event schedule.'];
        }

        if ($eventDate === $todayStr && $reportingDt <= $now) {
            return ['valid' => false, 'error' => 'Reporting time has already passed. Please select a future time.'];
        }

        if (!$specialApproved && ($normReporting < CAMPUS_EVENT_EARLIEST_TIME || $normReporting > CAMPUS_EVENT_LATEST_TIME)) {
            return [
                'valid' => false,
                'error' => 'Please select a valid reporting time between 07:00 AM and 09:00 PM.'
            ];
        }

        if ($reportingDt > $eventStartDt) {
            return [
                'valid' => false,
                'error' => 'Reporting time (' . $reportingDt->format('h:i A') . ') cannot be later than the event start time (' . $eventStartDt->format('h:i A') . ').'
            ];
        }
    } else {
        $reportingDt = DateTimeImmutable::createFromFormat('Y-m-d H:i:s', $todayStr . ' ' . $normReporting, $tz);
        if (!$reportingDt) {
            return ['valid' => false, 'error' => 'Please enter a valid volunteer reporting time.'];
        }
        if ($reportingDt <= $now) {
            return ['valid' => false, 'error' => 'Reporting time has already passed. Please select a future time.'];
        }
        if (!$specialApproved && ($normReporting < CAMPUS_EVENT_EARLIEST_TIME || $normReporting > CAMPUS_EVENT_LATEST_TIME)) {
            return [
                'valid' => false,
                'error' => 'Please select a valid reporting time between 07:00 AM and 09:00 PM.'
            ];
        }
    }

    if ($endTime !== null && trim($endTime) !== '') {
        $normEnd = normalizeCampusTime($endTime);
        if ($normEnd === null) {
            return ['valid' => false, 'error' => 'Please enter a valid volunteer shift end time.'];
        }
        $endDt = DateTimeImmutable::createFromFormat('Y-m-d H:i:s', $targetDate . ' ' . $normEnd, $tz);
        if (!$endDt || $endDt <= $reportingDt) {
            return ['valid' => false, 'error' => 'Volunteer shift end time must be later than the reporting time.'];
        }
        if (!$specialApproved && ($normEnd < CAMPUS_EVENT_EARLIEST_TIME || $normEnd > CAMPUS_EVENT_LATEST_TIME)) {
            return [
                'valid' => false,
                'error' => 'Please select volunteer shift times between 07:00 AM and 09:00 PM.'
            ];
        }
    }

    return [
        'valid'          => true,
        'error'          => '',
        'reporting_time' => $normReporting,
    ];
}

/**
 * Renders a user-friendly 12-hour AM/PM time picker (Hour, Minute, AM/PM)
 * synced to a hidden 24-hour HH:MM input for backend compatibility.
 */
function render12HourTimePicker(string $inputName, string $inputId, string $default24 = '09:00', string $theme = 'dark', bool $optional = false): string {
    $norm = normalizeCampusTime($default24);
    $hhmm = $norm ? substr($norm, 0, 5) : ($optional ? '' : '09:00');
    $selH = '';
    $selM = '';
    $selAp = 'AM';
    if ($hhmm !== '') {
        [$h24, $m24] = array_map('intval', explode(':', $hhmm));
        $selAp = ($h24 >= 12) ? 'PM' : 'AM';
        $h12 = $h24 % 12;
        if ($h12 === 0) $h12 = 12;
        $selH = sprintf('%02d', $h12);
        $selM = sprintf('%02d', $m24);
    }

    $selCls = $theme === 'light'
        ? 'px-2 py-2 bg-slate-50 border border-slate-200 rounded-xl text-slate-800 text-xs font-mono font-semibold focus:outline-none focus:border-indigo-500 cursor-pointer'
        : 'px-2 py-2.5 rounded-xl bg-[#070b16] border border-white/10 text-white text-xs font-mono font-semibold focus:outline-none focus:border-purple-500 focus:ring-1 focus:ring-purple-500/30 cursor-pointer';

    $hOpts = $optional ? '<option value="">--</option>' : '';
    for ($h = 1; $h <= 12; $h++) {
        $val = sprintf('%02d', $h);
        $selected = ($val === $selH) ? ' selected' : '';
        $hOpts .= "<option value=\"{$val}\"{$selected}>{$val}</option>";
    }

    $mOpts = $optional ? '<option value="">--</option>' : '';
    for ($m = 0; $m < 60; $m++) {
        $val = sprintf('%02d', $m);
        $selected = ($val === $selM) ? ' selected' : '';
        $mOpts .= "<option value=\"{$val}\"{$selected}>{$val}</option>";
    }

    $amSel = ($selAp === 'AM') ? ' selected' : '';
    $pmSel = ($selAp === 'PM') ? ' selected' : '';

    $safeName = htmlspecialchars($inputName, ENT_QUOTES, 'UTF-8');
    $safeId   = htmlspecialchars($inputId, ENT_QUOTES, 'UTF-8');
    $safeVal  = htmlspecialchars($hhmm, ENT_QUOTES, 'UTF-8');

    return "<div class=\"cp-time12-wrap flex items-center gap-1\" data-target=\"{$safeId}\">"
        . "<input type=\"hidden\" name=\"{$safeName}\" id=\"{$safeId}\" value=\"{$safeVal}\">"
        . "<select id=\"{$safeId}_h\" aria-label=\"Hour\" class=\"{$selCls} flex-1 min-w-[52px]\">{$hOpts}</select>"
        . "<span class=\"text-slate-400 font-bold\">:</span>"
        . "<select id=\"{$safeId}_m\" aria-label=\"Minute\" class=\"{$selCls} flex-1 min-w-[52px]\">{$mOpts}</select>"
        . "<select id=\"{$safeId}_ap\" aria-label=\"AM or PM\" class=\"{$selCls} w-[60px] shrink-0\">"
        . "<option value=\"AM\"{$amSel}>AM</option>"
        . "<option value=\"PM\"{$pmSel}>PM</option>"
        . "</select>"
        . "</div>";
}
