<?php
/**
 * Student Panel Unified Progression & Asset Helper
 * Provides shared tournament progression logic and robust event image resolution.
 * Strictly enforces student privacy, official publishing checks, and automatic unlocking.
 */

if (!function_exists('getStudentEventImageUrl')) {
    /**
     * Resolves the exact image used by the Admin Panel for an event.
     * Guarantees 100% parity with Admin Events & Dashboard display.
     *
     * @param array|string $event Event row array or banner_image string
     * @param string $eventType Event category
     * @return string Valid browser image URL
     */
    function getStudentEventImageUrl($event, $eventType = 'event') {
        $baseUrl = defined('BASE_URL') ? BASE_URL : '';
        $projectRoot = dirname(__DIR__);

        // If string was passed instead of array, normalize to array
        if (!is_array($event)) {
            $event = [
                'banner_image' => (string)$event,
                'event_type'   => $eventType,
                'title'        => '',
                'description'  => ''
            ];
        }

        $banner = trim($event['banner_image'] ?? '');

        // 1. If banner is an external URL
        if (preg_match('#^https?://#i', $banner)) {
            return $banner;
        }

        // 2. If banner is a direct local path (e.g. assets/images/events/code_clash.jpg)
        if (!empty($banner)) {
            $cleaned = ltrim($banner, '/\\');
            if (file_exists($projectRoot . '/' . $cleaned) && is_file($projectRoot . '/' . $cleaned)) {
                return $baseUrl . '/' . $cleaned;
            }
            $baseName = basename($cleaned);
            if (file_exists($projectRoot . '/assets/images/events/' . $baseName) && is_file($projectRoot . '/assets/images/events/' . $baseName)) {
                return $baseUrl . '/assets/images/events/' . $baseName;
            }
            if (file_exists($projectRoot . '/uploads/events/' . $baseName) && is_file($projectRoot . '/uploads/events/' . $baseName)) {
                return $baseUrl . '/uploads/events/' . $baseName;
            }

            // Check normalized match in assets/images/events/ (handles codeclash.jpg vs code_clash.jpg)
            $normalized = str_replace(['_', '-'], '', strtolower($baseName));
            $eventImgDir = $projectRoot . '/assets/images/events/';
            if (is_dir($eventImgDir)) {
                $dirFiles = @scandir($eventImgDir);
                if ($dirFiles) {
                    foreach ($dirFiles as $df) {
                        if ($df === '.' || $df === '..') continue;
                        if (str_replace(['_', '-'], '', strtolower($df)) === $normalized && is_file($eventImgDir . $df)) {
                            return $baseUrl . '/assets/images/events/' . $df;
                        }
                    }
                }
            }
        }

        // 3. Use the canonical getEventImage() from config/db.php (identical to Admin Panel)
        if (function_exists('getEventImage')) {
            $adminImg = getEventImage($event);
            if (!empty($adminImg)) {
                return $adminImg;
            }
        }

        // 4. Fallback to category SVG
        $type = strtolower($event['event_type'] ?? $eventType);
        $catSvg = 'default.svg';
        if ($type === 'workshop') $catSvg = 'workshop.svg';
        elseif ($type === 'competition') $catSvg = 'competition.svg';
        elseif ($type === 'seminar') $catSvg = 'seminar.svg';
        elseif ($type === 'cultural') $catSvg = 'cultural.svg';
        elseif ($type === 'club_activity' || $type === 'club') $catSvg = 'club.svg';

        if (file_exists($projectRoot . '/assets/images/events/' . $catSvg)) {
            return $baseUrl . '/assets/images/events/' . $catSvg;
        }

        return $baseUrl . '/assets/images/events/default.svg';
    }
}

if (!function_exists('getStudentCompetitionProgression')) {
    /**
     * Calculates the exact round-by-round progression for a student in a competition event.
     * Synchronizes across Event Details, Dedicated Rounds Tracking, and Overview views.
     *
     * @param PDO $pdo Active PDO connection
     * @param int $eventId Event ID
     * @param int $registrationId Student's event_registrations ID
     * @return array Progression dataset
     */
    function getStudentCompetitionProgression($pdo, $eventId, $registrationId) {
        $eventId = (int)$eventId;
        $registrationId = (int)$registrationId;

        // Fetch configured rounds in ascending chronological order
        $rStmt = $pdo->prepare("
            SELECT * 
            FROM event_rounds 
            WHERE event_id = ? 
            ORDER BY round_number ASC
        ");
        $rStmt->execute([$eventId]);
        $rounds = $rStmt->fetchAll(PDO::FETCH_ASSOC);

        // Fetch student's qualification records for this registration
        $qualsByRoundId = [];
        if ($registrationId > 0) {
            $qStmt = $pdo->prepare("
                SELECT * 
                FROM competition_qualifications 
                WHERE registration_id = ?
            ");
            $qStmt->execute([$registrationId]);
            foreach ($qStmt->fetchAll(PDO::FETCH_ASSOC) as $qr) {
                $qualsByRoundId[(int)$qr['round_id']] = $qr;
            }
        }

        $processedRounds = [];
        $completedCount = 0;
        $totalRounds = count($rounds);
        $isEliminated = false;
        $nextRoundUnlocked = true; // Round 1 is unlocked for verified registered participants
        $currentUnlockedRound = null;
        $hasResultAwaited = false;
        $lastQualifiedRound = null;

        foreach ($rounds as $idx => $round) {
            $rId = (int)$round['id'];
            $eval = $qualsByRoundId[$rId] ?? null;
            $isPublished = ((int)($round['is_published'] ?? 0) === 1);
            $passScore = isset($round['passing_score']) ? (int)$round['passing_score'] : 60;
            $maxScore = isset($round['max_score']) ? (int)$round['max_score'] : 100;

            $roundData = [
                'round'            => $round,
                'round_number'     => (int)$round['round_number'],
                'round_name'       => $round['round_name'],
                'stage_type'       => $round['stage_type'] ?? 'round_1',
                'event_datetime'   => $round['event_datetime'] ?? '',
                'venue'            => $round['venue'] ?? '',
                'instructions'     => $round['instructions'] ?? '',
                'rules'            => $round['rules'] ?? '',
                'passing_score'    => $passScore,
                'max_score'        => $maxScore,
                'is_published'     => $isPublished,
                'eval'             => $eval,
                'status'           => 'locked', // 'qualified' | 'eliminated' | 'awaited' | 'unlocked' | 'locked'
                'status_label'     => 'Locked',
                'status_theme'     => 'slate',
                'score_display'    => null,
                'feedback_display' => null,
            ];

            if ($isEliminated) {
                // If student was eliminated in an earlier round: strictly lock all subsequent rounds
                $roundData['status'] = 'locked';
                $roundData['status_label'] = 'Stage Locked';
                $roundData['status_theme'] = 'slate';
            } else {
                if ($eval) {
                    if ($isPublished) {
                        // Official results published by Admin
                        $evalStatus = strtolower($eval['status'] ?? 'pending');
                        $evalScore = ($eval['score'] !== null && $eval['score'] !== '') ? (int)$eval['score'] : null;

                        // Check qualification status
                        $isQualified = false;
                        if ($evalStatus === 'eliminated') {
                            $isQualified = false;
                        } elseif ($evalStatus === 'qualified' || $evalStatus === 'winner' || $evalStatus === 'runner_up') {
                            $isQualified = true;
                        } elseif ($evalScore !== null) {
                            $isQualified = ($evalScore >= $passScore);
                        }

                        if ($isQualified) {
                            $roundData['status'] = 'qualified';
                            $roundData['status_label'] = 'Completed & Qualified';
                            $roundData['status_theme'] = 'emerald';
                            $roundData['score_display'] = $evalScore;
                            $roundData['feedback_display'] = $eval['feedback'] ?? '';
                            $completedCount++;
                            $lastQualifiedRound = $round;
                            $nextRoundUnlocked = true; // Automatically unlocks the next stage!
                        } else {
                            $roundData['status'] = 'eliminated';
                            $roundData['status_label'] = 'Eliminated';
                            $roundData['status_theme'] = 'rose';
                            $roundData['score_display'] = $evalScore;
                            $roundData['feedback_display'] = $eval['feedback'] ?? '';
                            $completedCount++;
                            $isEliminated = true;
                            $nextRoundUnlocked = false; // Locks all future stages
                        }
                    } else {
                        // Evaluation exists in admin, but results are NOT published yet!
                        // Strict requirement: Hide marks and feedback until admin publishes
                        $roundData['status'] = 'awaited';
                        $roundData['status_label'] = 'Result Awaited';
                        $roundData['status_theme'] = 'amber';
                        $roundData['score_display'] = null;
                        $roundData['feedback_display'] = null;
                        $hasResultAwaited = true;
                        $nextRoundUnlocked = false; // Next round cannot unlock until results are published
                    }
                } else {
                    // No evaluation submitted yet for this stage
                    if ($nextRoundUnlocked) {
                        $now = time();
                        $roundEnded = false;
                        if (!empty($round['event_datetime'])) {
                            $rTime = strtotime($round['event_datetime']);
                            if ($rTime && $now > $rTime) {
                                $roundEnded = true;
                            }
                        }
                        if ($roundEnded) {
                            $roundData['status'] = 'awaited';
                            $roundData['status_label'] = 'Evaluation Pending';
                            $roundData['status_theme'] = 'amber';
                            $hasResultAwaited = true;
                            $nextRoundUnlocked = false;
                        } else {
                            $roundData['status'] = 'unlocked';
                            $roundData['status_label'] = 'Currently Unlocked / Ready to Compete';
                            $roundData['status_theme'] = 'cyan';
                            if (!$currentUnlockedRound) {
                                $currentUnlockedRound = $round;
                            }
                            $nextRoundUnlocked = false; // Only this immediate next round is currently active/unlocked
                        }
                    } else {
                        $roundData['status'] = 'locked';
                        $roundData['status_label'] = 'Locked';
                        $roundData['status_theme'] = 'slate';
                    }
                }
            }

            $processedRounds[] = $roundData;
        }

        $progressPercent = $totalRounds > 0 ? (int)round(($completedCount / $totalRounds) * 100) : 0;

        return [
            'has_rounds'             => ($totalRounds > 0),
            'total_rounds'           => $totalRounds,
            'completed_count'        => $completedCount,
            'progress_percent'       => $progressPercent,
            'is_eliminated'          => $isEliminated,
            'next_round_unlocked'    => $nextRoundUnlocked,
            'current_unlocked_round' => $currentUnlockedRound,
            'last_qualified_round'   => $lastQualifiedRound,
            'has_result_awaited'     => $hasResultAwaited,
            'rounds'                 => $processedRounds,
        ];
    }
}

if (!function_exists('getStudentEventLifecycleStatus')) {
    /**
     * Resolves realistic, high-fidelity event lifecycle and student participation status.
     * Prevents false "Completed" statuses for absent or unparticipated students.
     *
     * @param array $event Event row data
     * @param array|null $userRegistration Event registration row data
     * @param array|null $compProgression Progression dataset from getStudentCompetitionProgression()
     * @return array Lifecycle status details
     */
    function getStudentEventLifecycleStatus($event, $userRegistration, $compProgression = null) {
        $now = time();
        $today = date('Y-m-d');
        $nowTime = date('H:i:s');
        $eventDate = $event['event_date'] ?? $today;
        $startTime = $event['start_time'] ?? '00:00:00';
        $endTime   = $event['end_time'] ?? '23:59:59';
        $eventStart = strtotime($eventDate . ' ' . $startTime);
        $eventEnd   = strtotime($eventDate . ' ' . $endTime);
        $eventStatus = strtolower($event['status'] ?? 'upcoming');
        $isCompetition = (($event['event_type'] ?? '') === 'competition');

        $isLive = ($eventStatus === 'ongoing' || ($eventDate === $today && $nowTime >= $startTime && $nowTime <= $endTime));
        $isEnded = ($eventStatus === 'completed' || $eventDate < $today || ($eventDate === $today && $nowTime > $endTime));
        $isUpcoming = (!$isEnded && !$isLive);

        $isRegistered = !empty($userRegistration);
        $isCheckedIn = ($isRegistered && ($userRegistration['status'] ?? '') === 'checked_in');

        // Case 1: Student is NOT registered
        if (!$isRegistered) {
            if ($isLive) {
                return [
                    'status_key'   => 'in_progress',
                    'label'        => 'In Progress',
                    'badge_theme'  => 'emerald',
                    'badge_icon'   => 'fa-solid fa-tower-broadcast animate-pulse',
                    'description'  => 'This event is currently ongoing on campus.',
                    'achievement'  => null,
                    'is_live'      => true,
                    'is_ended'     => false,
                    'is_upcoming'  => false,
                    'is_attended'  => false,
                    'is_completed' => false,
                    'can_feedback' => false,
                ];
            } elseif ($isEnded) {
                return [
                    'status_key'   => 'ended',
                    'label'        => 'Event Concluded',
                    'badge_theme'  => 'slate',
                    'badge_icon'   => 'fa-solid fa-flag-checkered',
                    'description'  => 'This event has finished.',
                    'achievement'  => null,
                    'is_live'      => false,
                    'is_ended'     => true,
                    'is_upcoming'  => false,
                    'is_attended'  => false,
                    'is_completed' => false,
                    'can_feedback' => false,
                ];
            } else {
                return [
                    'status_key'   => 'upcoming',
                    'label'        => 'Upcoming',
                    'badge_theme'  => 'indigo',
                    'badge_icon'   => 'fa-solid fa-calendar',
                    'description'  => 'Event has not started. Registration is open.',
                    'achievement'  => null,
                    'is_live'      => false,
                    'is_ended'     => false,
                    'is_upcoming'  => true,
                    'is_attended'  => false,
                    'is_completed' => false,
                    'can_feedback' => false,
                ];
            }
        }

        // Case 2: Student IS registered
        $currentUserId = (int)($userRegistration['user_id'] ?? 0);
        $winner1 = (int)($event['winner_first_id'] ?? 0);
        $winner2 = (int)($event['winner_second_id'] ?? 0);
        $winner3 = (int)($event['winner_third_id'] ?? 0);

        // Upcoming event
        if ($isUpcoming && !$isCheckedIn) {
            return [
                'status_key'   => 'registered',
                'label'        => 'Registered',
                'badge_theme'  => 'cyan',
                'badge_icon'   => 'fa-solid fa-ticket',
                'description'  => 'Registration confirmed. Event participation has not started. 4-digit gate check-in PIN is active.',
                'achievement'  => null,
                'is_live'      => false,
                'is_ended'     => false,
                'is_upcoming'  => true,
                'is_attended'  => false,
                'is_completed' => false,
                'can_feedback' => false,
            ];
        }

        // Live / In Progress
        if ($isLive) {
            return [
                'status_key'   => 'in_progress',
                'label'        => 'In Progress',
                'badge_theme'  => 'emerald',
                'badge_icon'   => 'fa-solid fa-tower-broadcast animate-pulse',
                'description'  => $isCheckedIn ? 'Event is currently ongoing. You are checked in and actively participating.' : 'Event is live now. Please check in at the venue desk with your Gate PIN.',
                'achievement'  => null,
                'is_live'      => true,
                'is_ended'     => false,
                'is_upcoming'  => false,
                'is_attended'  => $isCheckedIn,
                'is_completed' => false,
                'can_feedback' => false,
            ];
        }

        // Event has ended
        if ($isEnded) {
            // Absent: registered but did NOT check in
            if (!$isCheckedIn) {
                return [
                    'status_key'   => 'not_attended',
                    'label'        => 'Not Attended',
                    'badge_theme'  => 'rose',
                    'badge_icon'   => 'fa-solid fa-user-xmark',
                    'description'  => 'You were registered for this event, but attendance was not recorded at the venue desk.',
                    'achievement'  => null,
                    'is_live'      => false,
                    'is_ended'     => true,
                    'is_upcoming'  => false,
                    'is_attended'  => false,
                    'is_completed' => false,
                    'can_feedback' => false,
                ];
            }

            // Attended Multi-Round Competition
            if ($isCompetition) {
                // 1. Eliminated check
                if ($compProgression && !empty($compProgression['is_eliminated'])) {
                    $elimRoundName = 'Preliminary Stage';
                    if (!empty($compProgression['rounds'])) {
                        foreach ($compProgression['rounds'] as $rnd) {
                            if ($rnd['status'] === 'eliminated') {
                                $elimRoundName = $rnd['round_name'];
                                break;
                            }
                        }
                    }
                    return [
                        'status_key'   => 'eliminated',
                        'label'        => 'Eliminated',
                        'badge_theme'  => 'rose',
                        'badge_icon'   => 'fa-solid fa-circle-xmark',
                        'description'  => 'Tournament journey concluded. Eliminated in ' . $elimRoundName . '.',
                        'achievement'  => 'eliminated',
                        'elim_round'   => $elimRoundName,
                        'is_live'      => false,
                        'is_ended'     => true,
                        'is_upcoming'  => false,
                        'is_attended'  => true,
                        'is_completed' => false,
                        'can_feedback' => true,
                    ];
                }

                // 2. Official Winner check (1st Place)
                if ($winner1 > 0 && $winner1 === $currentUserId) {
                    return [
                        'status_key'   => 'winner',
                        'label'        => '🏆 Winner (1st Place)',
                        'badge_theme'  => 'amber',
                        'badge_icon'   => 'fa-solid fa-trophy',
                        'description'  => 'Congratulations! You secured 1st Place Champion in this tournament.',
                        'achievement'  => 'winner',
                        'is_live'      => false,
                        'is_ended'     => true,
                        'is_upcoming'  => false,
                        'is_attended'  => true,
                        'is_completed' => true,
                        'can_feedback' => true,
                    ];
                }

                // 3. Official Runner-Up check (2nd Place)
                if ($winner2 > 0 && $winner2 === $currentUserId) {
                    return [
                        'status_key'   => 'runner_up',
                        'label'        => '🥈 Runner-Up (2nd Place)',
                        'badge_theme'  => 'slate',
                        'badge_icon'   => 'fa-solid fa-medal',
                        'description'  => 'Congratulations! You secured 2nd Place Runner-Up in this tournament.',
                        'achievement'  => 'runner_up',
                        'is_live'      => false,
                        'is_ended'     => true,
                        'is_upcoming'  => false,
                        'is_attended'  => true,
                        'is_completed' => true,
                        'can_feedback' => true,
                    ];
                }

                // 4. Official 3rd Place check (only if officially recorded)
                if ($winner3 > 0 && $winner3 === $currentUserId) {
                    return [
                        'status_key'   => 'third_place',
                        'label'        => '🥉 2nd Runner-Up (3rd Place)',
                        'badge_theme'  => 'amber',
                        'badge_icon'   => 'fa-solid fa-award',
                        'description'  => 'Congratulations! You secured 3rd Place Finalist in this tournament.',
                        'achievement'  => 'third_place',
                        'is_live'      => false,
                        'is_ended'     => true,
                        'is_upcoming'  => false,
                        'is_attended'  => true,
                        'is_completed' => true,
                        'can_feedback' => true,
                    ];
                }

                // 5. Result Awaited check: If final results have not been published or stage results pending
                $hasOfficialWinners = ($winner1 > 0 || $winner2 > 0 || $winner3 > 0 || !empty($event['certificates_released']));
                $hasAwaitedRound = ($compProgression && !empty($compProgression['has_result_awaited']));

                if (!$hasOfficialWinners || $hasAwaitedRound) {
                    return [
                        'status_key'   => 'result_awaited',
                        'label'        => 'Result Awaited',
                        'badge_theme'  => 'amber',
                        'badge_icon'   => 'fa-solid fa-hourglass-half',
                        'description'  => 'You participated in this tournament. Final results and jury evaluation are currently under review.',
                        'achievement'  => 'awaited',
                        'is_live'      => false,
                        'is_ended'     => true,
                        'is_upcoming'  => false,
                        'is_attended'  => true,
                        'is_completed' => false,
                        'can_feedback' => false,
                    ];
                }

                // 6. Attended all required stages and completed as Participant
                return [
                    'status_key'   => 'completed',
                    'label'        => 'Completed',
                    'badge_theme'  => 'emerald',
                    'badge_icon'   => 'fa-solid fa-circle-check',
                    'description'  => 'You have fulfilled all tournament participation requirements.',
                    'achievement'  => 'participant',
                    'is_live'      => false,
                    'is_ended'     => true,
                    'is_upcoming'  => false,
                    'is_attended'  => true,
                    'is_completed' => true,
                    'can_feedback' => true,
                ];
            }

            // Attended non-competition event (workshop, seminar, etc.)
            return [
                'status_key'   => 'completed',
                'label'        => 'Completed',
                'badge_theme'  => 'emerald',
                'badge_icon'   => 'fa-solid fa-circle-check',
                'description'  => 'Event concluded and your verified attendance has been recorded.',
                'achievement'  => 'completed',
                'is_live'      => false,
                'is_ended'     => true,
                'is_upcoming'  => false,
                'is_attended'  => true,
                'is_completed' => true,
                'can_feedback' => true,
            ];
        }

        // Active registration for upcoming event
        return [
            'status_key'   => 'registered',
            'label'        => 'Registered',
            'badge_theme'  => 'cyan',
            'badge_icon'   => 'fa-solid fa-ticket',
            'description'  => 'Registration verified. Your Entry Pass is ready.',
            'achievement'  => null,
            'is_live'      => false,
            'is_ended'     => false,
            'is_upcoming'  => true,
            'is_attended'  => $isCheckedIn,
            'is_completed' => false,
            'can_feedback' => false,
        ];
    }
}
