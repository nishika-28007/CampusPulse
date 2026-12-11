<?php
/**
 * includes/notification_helper.php
 * Unified student notification dispatcher and metadata resolver.
 */

if (!function_exists('normalizeNotificationLink')) {
    /**
     * Ensures notification links resolve to valid web URLs under BASE_URL.
     */
    function normalizeNotificationLink(string $link): string {
        $base = defined('BASE_URL') ? rtrim(BASE_URL, '/') : '/campus_events';
        $trimmed = trim($link);
        if ($trimmed === '') {
            return $base . '/student/overview.php';
        }
        if (preg_match('#^https?://#i', $trimmed)) {
            return $trimmed;
        }
        // Repair broken filesystem-style links saved by CLI/scratch scripts
        if (preg_match('#/(student|admin|auth)/(.+)$#', $trimmed, $m)) {
            return $base . '/' . $m[1] . '/' . $m[2];
        }
        if ($base !== '' && strpos($trimmed, $base . '/') === 0) {
            return $trimmed;
        }
        return $base . '/' . ltrim($trimmed, '/');
    }
}

if (!function_exists('notifySingleStudent')) {
    /**
     * Inserts a notification for a single student with unread-duplicate prevention.
     */
    function notifySingleStudent(
        PDO $pdo,
        int $userId,
        string $type,
        string $title,
        string $message,
        string $link,
        int $referenceId = 0
    ): bool {
        if ($userId <= 0 || trim($title) === '' || trim($message) === '') {
            return false;
        }

        $safeLink = normalizeNotificationLink($link);
        $refVal   = $referenceId > 0 ? $referenceId : null;

        try {
            $chk = $pdo->prepare("
                SELECT id
                FROM user_notifications
                WHERE user_id = ?
                  AND type = ?
                  AND COALESCE(reference_id, 0) = ?
                  AND title = ?
                  AND is_read = 0
                LIMIT 1
            ");
            $chk->execute([$userId, $type, $referenceId, $title]);
            if ($chk->fetchColumn()) {
                return false;
            }

            $ins = $pdo->prepare("
                INSERT INTO user_notifications (user_id, type, title, message, link, reference_id, is_read)
                VALUES (?, ?, ?, ?, ?, ?, 0)
            ");
            return $ins->execute([$userId, $type, $title, $message, $safeLink, $refVal]);
        } catch (Exception $e) {
            error_log('CampusPulse notifySingleStudent: ' . $e->getMessage());
            return false;
        }
    }
}

if (!function_exists('notifyAllStudents')) {
    /**
     * Broadcasts a notification to all active student accounts.
     */
    function notifyAllStudents(
        PDO $pdo,
        string $type,
        string $title,
        string $message,
        string $link,
        int $referenceId = 0
    ): int {
        if (trim($title) === '' || trim($message) === '') {
            return 0;
        }

        try {
            $studentIds = $pdo->query("SELECT id FROM users WHERE role = 'student'")->fetchAll(PDO::FETCH_COLUMN);
            $count = 0;
            foreach ($studentIds as $sid) {
                if (notifySingleStudent($pdo, (int)$sid, $type, $title, $message, $link, $referenceId)) {
                    $count++;
                }
            }
            return $count;
        } catch (Exception $e) {
            error_log('CampusPulse notifyAllStudents: ' . $e->getMessage());
            return 0;
        }
    }
}

if (!function_exists('getNotificationMeta')) {
    /**
     * Returns consistent UI badge, icon, label, and CTA metadata for each notification type.
     */
    function getNotificationMeta(string $type): array {
        $map = [
            'certificate' => [
                'label'        => 'Certificate Released',
                'action_label' => 'Open Certificate',
                'icon'         => 'fa-graduation-cap',
                'badge_class'  => 'bg-emerald-500/20 text-emerald-300 border border-emerald-500/30',
                'banner_class' => 'bg-emerald-950/45 border-emerald-400/40',
                'icon_class'   => 'bg-emerald-500/20 text-emerald-300 border-emerald-500/40',
                'btn_class'    => 'bg-emerald-400 hover:bg-emerald-300 text-slate-950',
            ],
            'volunteer_opening' => [
                'label'        => 'Volunteer Opening',
                'action_label' => 'Apply for Duty',
                'icon'         => 'fa-handshake-angle',
                'badge_class'  => 'bg-teal-500/20 text-teal-300 border border-teal-500/30',
                'banner_class' => 'bg-teal-950/45 border-teal-400/40',
                'icon_class'   => 'bg-teal-500/20 text-teal-300 border-teal-500/40',
                'btn_class'    => 'bg-teal-400 hover:bg-teal-300 text-slate-950',
            ],
            'volunteer_update' => [
                'label'        => 'Volunteer & OD',
                'action_label' => 'View OD Status',
                'icon'         => 'fa-stamp',
                'badge_class'  => 'bg-emerald-500/20 text-emerald-300 border border-emerald-500/30',
                'banner_class' => 'bg-emerald-950/45 border-emerald-400/40',
                'icon_class'   => 'bg-emerald-500/20 text-emerald-300 border-emerald-500/40',
                'btn_class'    => 'bg-emerald-400 hover:bg-emerald-300 text-slate-950',
            ],
            'new_event' => [
                'label'        => 'New Event',
                'action_label' => 'View Event',
                'icon'         => 'fa-calendar-plus',
                'badge_class'  => 'bg-cyan-500/20 text-cyan-300 border border-cyan-500/30',
                'banner_class' => 'bg-cyan-950/45 border-cyan-400/40',
                'icon_class'   => 'bg-cyan-500/20 text-cyan-300 border-cyan-500/40',
                'btn_class'    => 'bg-cyan-400 hover:bg-cyan-300 text-slate-950',
            ],
            'event_schedule_update' => [
                'label'        => 'Schedule Update',
                'action_label' => 'View Updated Event',
                'icon'         => 'fa-calendar-day',
                'badge_class'  => 'bg-amber-500/20 text-amber-300 border border-amber-500/30',
                'banner_class' => 'bg-amber-950/50 border-amber-400/40',
                'icon_class'   => 'bg-amber-500/20 text-amber-300 border-amber-500/40',
                'btn_class'    => 'bg-amber-400 hover:bg-amber-300 text-slate-950',
            ],
            'event_reminder' => [
                'label'        => 'Event Reminder',
                'action_label' => 'View Schedule',
                'icon'         => 'fa-clock',
                'badge_class'  => 'bg-purple-500/20 text-purple-300 border border-purple-500/35',
                'banner_class' => 'bg-indigo-950/55 border-purple-400/45',
                'icon_class'   => 'bg-purple-500/20 text-purple-300 border-purple-500/40',
                'btn_class'    => 'bg-purple-400 hover:bg-purple-300 text-slate-950',
            ],
            'event_broadcast' => [
                'label'        => 'Event Alert',
                'action_label' => 'Open Event',
                'icon'         => 'fa-tower-broadcast',
                'badge_class'  => 'bg-rose-500/20 text-rose-300 border border-rose-500/30',
                'banner_class' => 'bg-rose-950/45 border-rose-400/40',
                'icon_class'   => 'bg-rose-500/20 text-rose-300 border-rose-500/40',
                'btn_class'    => 'bg-rose-400 hover:bg-rose-300 text-slate-950',
            ],
            'event_update' => [
                'label'        => 'Competition Update',
                'action_label' => 'View Progress',
                'icon'         => 'fa-trophy',
                'badge_class'  => 'bg-purple-500/20 text-purple-300 border border-purple-500/30',
                'banner_class' => 'bg-purple-950/45 border-purple-400/40',
                'icon_class'   => 'bg-purple-500/20 text-purple-300 border-purple-500/40',
                'btn_class'    => 'bg-purple-400 hover:bg-purple-300 text-slate-950',
            ],
            'waitlist_accepted' => [
                'label'        => 'Waitlist Accepted',
                'action_label' => 'View Digital Pass',
                'icon'         => 'fa-ticket',
                'badge_class'  => 'bg-emerald-500/20 text-emerald-300 border border-emerald-500/30',
                'banner_class' => 'bg-emerald-950/45 border-emerald-400/40',
                'icon_class'   => 'bg-emerald-500/20 text-emerald-300 border-emerald-500/40',
                'btn_class'    => 'bg-emerald-400 hover:bg-emerald-300 text-slate-950',
            ],
            'waitlist_rejected' => [
                'label'        => 'Waitlist Update',
                'action_label' => 'Browse Events',
                'icon'         => 'fa-circle-info',
                'badge_class'  => 'bg-rose-500/20 text-rose-300 border border-rose-500/30',
                'banner_class' => 'bg-rose-950/45 border-rose-400/40',
                'icon_class'   => 'bg-rose-500/20 text-rose-300 border-rose-500/40',
                'btn_class'    => 'bg-rose-400 hover:bg-rose-300 text-slate-950',
            ],
            'club_announcement' => [
                'label'        => 'Club Notice',
                'action_label' => 'Open Clubs',
                'icon'         => 'fa-bullhorn',
                'badge_class'  => 'bg-indigo-500/20 text-indigo-300 border border-indigo-500/30',
                'banner_class' => 'bg-indigo-950/45 border-indigo-400/40',
                'icon_class'   => 'bg-indigo-500/20 text-indigo-300 border-indigo-500/40',
                'btn_class'    => 'bg-indigo-400 hover:bg-indigo-300 text-slate-950',
            ],
            'club_created' => [
                'label'        => 'New Club Chapter',
                'action_label' => 'Explore Club',
                'icon'         => 'fa-people-roof',
                'badge_class'  => 'bg-purple-500/20 text-purple-300 border border-purple-500/30',
                'banner_class' => 'bg-purple-950/45 border-purple-400/40',
                'icon_class'   => 'bg-purple-500/20 text-purple-300 border-purple-500/40',
                'btn_class'    => 'bg-purple-400 hover:bg-purple-300 text-slate-950',
            ],
            'club_membership' => [
                'label'        => 'Club Membership',
                'action_label' => 'View Club Status',
                'icon'         => 'fa-user-check',
                'badge_class'  => 'bg-purple-500/20 text-purple-300 border border-purple-500/30',
                'banner_class' => 'bg-purple-950/45 border-purple-400/40',
                'icon_class'   => 'bg-purple-500/20 text-purple-300 border-purple-500/40',
                'btn_class'    => 'bg-purple-400 hover:bg-purple-300 text-slate-950',
            ],
            'lost_found' => [
                'label'        => 'Lost & Found',
                'action_label' => 'View Lost & Found',
                'icon'         => 'fa-boxes-packing',
                'badge_class'  => 'bg-amber-500/20 text-amber-300 border border-amber-500/30',
                'banner_class' => 'bg-amber-950/45 border-amber-400/40',
                'icon_class'   => 'bg-amber-500/20 text-amber-300 border-amber-500/40',
                'btn_class'    => 'bg-amber-400 hover:bg-amber-300 text-slate-950',
            ],
        ];

        return $map[$type] ?? [
            'label'        => ucfirst(str_replace('_', ' ', $type ?: 'Update')),
            'action_label' => 'View Details',
            'icon'         => 'fa-bell',
            'badge_class'  => 'bg-cyan-500/20 text-cyan-300 border border-cyan-500/30',
            'banner_class' => 'bg-cyan-950/45 border-cyan-400/40',
            'icon_class'   => 'bg-cyan-500/20 text-cyan-300 border-cyan-500/40',
            'btn_class'    => 'bg-cyan-400 hover:bg-cyan-300 text-slate-950',
        ];
    }
}

if (!function_exists('syncUpcomingEventReminders')) {
    /**
     * Generates non-duplicate Today & Tomorrow reminders in user_notifications
     * for the logged-in student's active event registrations (Asia/Kolkata timezone).
     * Automatically updates when event schedule changes and removes stale reminders
     * for cancelled, deleted, or inactive registrations/events.
     */
    function syncUpcomingEventReminders(PDO $pdo, int $userId): void {
        if ($userId <= 0) {
            return;
        }

        try {
            $tz          = new DateTimeZone('Asia/Kolkata');
            $now         = new DateTimeImmutable('now', $tz);
            $todayYmd    = $now->format('Y-m-d');
            $tomorrowYmd = $now->modify('+1 day')->format('Y-m-d');

            $stmt = $pdo->prepare("
                SELECT e.id AS event_id, e.title, e.event_date, e.start_time, e.end_time,
                       v.venue_name, v.building_block,
                       er.pass_pin, er.status AS reg_status,
                       (
                           SELECT vo.reporting_time
                           FROM volunteer_applications va
                           JOIN volunteer_openings vo ON va.opening_id = vo.id
                           WHERE va.event_id = e.id
                             AND va.user_id = er.user_id
                             AND va.is_deleted = 0
                             AND va.status != 'rejected'
                             AND vo.is_deleted = 0
                           ORDER BY va.id DESC
                           LIMIT 1
                       ) AS reporting_time
                FROM event_registrations er
                JOIN events e ON er.event_id = e.id
                JOIN venues v ON e.venue_id = v.id
                WHERE er.user_id = ?
                  AND er.is_deleted = 0
                  AND er.status NOT IN ('cancelled', 'expired', 'waitlisted')
                  AND e.is_deleted = 0
                  AND e.status NOT IN ('cancelled', 'completed')
                  AND e.event_date IN (?, ?)
                ORDER BY e.event_date ASC, e.start_time ASC
            ");
            $stmt->execute([$userId, $todayYmd, $tomorrowYmd]);
            $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

            $activeEventIds = [];
            foreach ($rows as $row) {
                $activeEventIds[] = (int)$row['event_id'];
            }

            // Clear reminders for registrations/events that are cancelled, deleted, or no longer today/tomorrow
            if (empty($activeEventIds)) {
                $pdo->prepare("DELETE FROM user_notifications WHERE user_id = ? AND type = 'event_reminder'")
                    ->execute([$userId]);
                return;
            }

            $placeholders = implode(',', array_fill(0, count($activeEventIds), '?'));
            $delStale = $pdo->prepare("
                DELETE FROM user_notifications
                WHERE user_id = ?
                  AND type = 'event_reminder'
                  AND COALESCE(reference_id, 0) NOT IN ($placeholders)
            ");
            $delStale->execute(array_merge([$userId], $activeEventIds));

            $dupChk = $pdo->prepare("
                SELECT id
                FROM user_notifications
                WHERE user_id = ?
                  AND type = 'event_reminder'
                  AND reference_id = ?
                  AND title = ?
                  AND message = ?
                LIMIT 1
            ");
            $delOldUnread = $pdo->prepare("
                DELETE FROM user_notifications
                WHERE user_id = ?
                  AND type = 'event_reminder'
                  AND reference_id = ?
                  AND is_read = 0
            ");
            $insStmt = $pdo->prepare("
                INSERT INTO user_notifications (user_id, type, title, message, link, reference_id, is_read)
                VALUES (?, 'event_reminder', ?, ?, ?, ?, 0)
            ");

            foreach ($rows as $ev) {
                $eventId  = (int)$ev['event_id'];
                $dayLabel = ($ev['event_date'] === $todayYmd) ? 'Today' : 'Tomorrow';
                $dateFmt  = DateTimeImmutable::createFromFormat('Y-m-d', $ev['event_date'], $tz);
                $dateTxt  = $dateFmt ? $dateFmt->format('D, d M Y') : $ev['event_date'];
                $timeTxt  = date('h:i A', strtotime($ev['start_time'])) . ' - ' . date('h:i A', strtotime($ev['end_time']));
                $repTxt   = !empty($ev['reporting_time']) ? ' | Reporting: ' . date('h:i A', strtotime($ev['reporting_time'])) : '';
                $pinTxt   = !empty($ev['pass_pin']) ? ' | Gate PIN: ' . $ev['pass_pin'] : '';

                $title   = "Reminder ({$dayLabel}): {$ev['title']}";
                $message = "{$dateTxt}, {$timeTxt}{$repTxt} at {$ev['venue_name']} ({$ev['building_block']}){$pinTxt}.";
                $link    = normalizeNotificationLink('/student/event_detail.php?id=' . $eventId);

                // If exact reminder (same day label + latest schedule) already exists (read or unread), never duplicate
                $dupChk->execute([$userId, $eventId, $title, $message]);
                if ($dupChk->fetchColumn()) {
                    continue;
                }

                // Remove outdated unread reminder for same event (e.g., schedule updated or Tomorrow -> Today transition)
                $delOldUnread->execute([$userId, $eventId]);
                $insStmt->execute([$userId, $title, $message, $link, $eventId]);
            }
        } catch (Exception $e) {
            error_log('CampusPulse syncUpcomingEventReminders: ' . $e->getMessage());
        }
    }
}
