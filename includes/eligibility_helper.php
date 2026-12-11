<?php
/**
 * includes/eligibility_helper.php
 * Shared Event Eligibility configuration, formatting, and DB-backed validation helpers.
 */

if (!function_exists('getSupportedCampusCourses')) {
    /**
     * Returns all supported student courses/departments from CampusPulse DB and registration options.
     */
    function getSupportedCampusCourses(PDO $pdo, array $extraCourses = []): array {
        $defaults = ['BCA', 'B.Tech CS/IT', 'BBA', 'B.Sc IT', 'MCA'];
        $dbCourses = [];
        try {
            $dbCourses = $pdo->query("
                SELECT DISTINCT TRIM(department) AS dept
                FROM users
                WHERE role = 'student' AND department IS NOT NULL AND TRIM(department) != ''
                ORDER BY dept ASC
            ")->fetchAll(PDO::FETCH_COLUMN);
        } catch (Exception $e) {
            $dbCourses = [];
        }

        $merged = array_merge($defaults, $dbCourses, $extraCourses);
        $unique = [];
        $seen   = [];
        foreach ($merged as $c) {
            $val = trim((string)$c);
            if ($val === '') continue;
            $key = strtolower($val);
            if (!isset($seen[$key])) {
                $seen[$key] = true;
                $unique[] = $val;
            }
        }
        return $unique;
    }
}

if (!function_exists('getSupportedCampusSemesters')) {
    /**
     * Returns all supported student semesters from CampusPulse DB and registration options.
     */
    function getSupportedCampusSemesters(PDO $pdo, array $extraSemesters = []): array {
        $defaults = ['Semester 1', 'Semester 2', 'Semester 3', 'Semester 4', 'Semester 5', 'Semester 6'];
        $dbSems = [];
        try {
            $dbSems = $pdo->query("
                SELECT DISTINCT TRIM(semester) AS sem
                FROM users
                WHERE role = 'student' AND semester IS NOT NULL AND TRIM(semester) != ''
                ORDER BY sem ASC
            ")->fetchAll(PDO::FETCH_COLUMN);
        } catch (Exception $e) {
            $dbSems = [];
        }

        $merged = array_merge($defaults, $dbSems, $extraSemesters);
        $unique = [];
        $seen   = [];
        foreach ($merged as $s) {
            $val = trim((string)$s);
            if ($val === '') continue;
            $key = strtolower($val);
            if (!isset($seen[$key])) {
                $seen[$key] = true;
                $unique[] = $val;
            }
        }
        natsort($unique);
        return array_values($unique);
    }
}

if (!function_exists('decodeEligibilityList')) {
    /**
     * Decodes a stored JSON (or comma-separated) list of courses/semesters safely.
     */
    function decodeEligibilityList(?string $raw): array {
        if ($raw === null || trim($raw) === '') {
            return [];
        }
        $decoded = json_decode($raw, true);
        if (!is_array($decoded)) {
            $decoded = explode(',', $raw);
        }
        $out  = [];
        $seen = [];
        foreach ($decoded as $item) {
            $val = trim((string)$item);
            if ($val === '') continue;
            $key = strtolower($val);
            if (!isset($seen[$key])) {
                $seen[$key] = true;
                $out[] = $val;
            }
        }
        return $out;
    }
}

if (!function_exists('normalizeEligibilityPayload')) {
    /**
     * Validates and normalizes Admin Event Eligibility POST data.
     */
    function normalizeEligibilityPayload(PDO $pdo, array $post): array {
        $modePreset = trim((string)($post['eligibility_mode'] ?? ''));

        if (in_array($modePreset, ['all_all', 'selected_all', 'all_selected', 'selected_selected'], true)) {
            [$courseMode, $semesterMode] = explode('_', $modePreset);
        } else {
            $courseMode   = (($post['eligibility_course_mode'] ?? 'all') === 'selected') ? 'selected' : 'all';
            $semesterMode = (($post['eligibility_semester_mode'] ?? 'all') === 'selected') ? 'selected' : 'all';
        }

        $rawCourses   = isset($post['eligibility_courses']) && is_array($post['eligibility_courses']) ? $post['eligibility_courses'] : [];
        $rawSemesters = isset($post['eligibility_semesters']) && is_array($post['eligibility_semesters']) ? $post['eligibility_semesters'] : [];

        $allowedCourses   = getSupportedCampusCourses($pdo);
        $allowedSemesters = getSupportedCampusSemesters($pdo);

        $courseLookup = [];
        foreach ($allowedCourses as $ac) {
            $courseLookup[strtolower($ac)] = $ac;
        }
        $semLookup = [];
        foreach ($allowedSemesters as $as) {
            $semLookup[strtolower($as)] = $as;
        }

        $selectedCourses = [];
        foreach ($rawCourses as $rc) {
            $k = strtolower(trim((string)$rc));
            if ($k !== '' && isset($courseLookup[$k]) && !in_array($courseLookup[$k], $selectedCourses, true)) {
                $selectedCourses[] = $courseLookup[$k];
            }
        }

        $selectedSemesters = [];
        foreach ($rawSemesters as $rs) {
            $k = strtolower(trim((string)$rs));
            if ($k !== '' && isset($semLookup[$k]) && !in_array($semLookup[$k], $selectedSemesters, true)) {
                $selectedSemesters[] = $semLookup[$k];
            }
        }

        if ($courseMode === 'selected' && empty($selectedCourses)) {
            return [
                'valid' => false,
                'error' => 'Please select at least one course for event eligibility, or choose "All Courses".',
            ];
        }
        if ($semesterMode === 'selected' && empty($selectedSemesters)) {
            return [
                'valid' => false,
                'error' => 'Please select at least one semester for event eligibility, or choose "All Semesters".',
            ];
        }

        return [
            'valid'          => true,
            'course_mode'    => $courseMode,
            'courses'        => $courseMode === 'selected' ? $selectedCourses : [],
            'courses_json'   => $courseMode === 'selected' ? json_encode($selectedCourses, JSON_UNESCAPED_UNICODE) : null,
            'semester_mode'  => $semesterMode,
            'semesters'      => $semesterMode === 'selected' ? $selectedSemesters : [],
            'semesters_json' => $semesterMode === 'selected' ? json_encode($selectedSemesters, JSON_UNESCAPED_UNICODE) : null,
        ];
    }
}

if (!function_exists('parseEventEligibility')) {
    /**
     * Parses an event row's eligibility configuration with safe defaults for legacy events.
     */
    function parseEventEligibility(array $event): array {
        $courseMode   = (($event['eligibility_course_mode'] ?? 'all') === 'selected') ? 'selected' : 'all';
        $semesterMode = (($event['eligibility_semester_mode'] ?? 'all') === 'selected') ? 'selected' : 'all';

        $courses   = $courseMode === 'selected' ? decodeEligibilityList($event['eligibility_courses'] ?? null) : [];
        $semesters = $semesterMode === 'selected' ? decodeEligibilityList($event['eligibility_semesters'] ?? null) : [];

        // If marked selected but list is empty, safely fall back to all
        if ($courseMode === 'selected' && empty($courses)) {
            $courseMode = 'all';
        }
        if ($semesterMode === 'selected' && empty($semesters)) {
            $semesterMode = 'all';
        }

        return [
            'course_mode'   => $courseMode,
            'courses'       => $courses,
            'semester_mode' => $semesterMode,
            'semesters'     => $semesters,
            'mode_key'      => $courseMode . '_' . $semesterMode,
            'is_restricted' => ($courseMode === 'selected' || $semesterMode === 'selected'),
        ];
    }
}

if (!function_exists('formatEventEligibilitySummary')) {
    /**
     * Formats human-readable event eligibility criteria (e.g., "BCA – Semester 5").
     */
    function formatEventEligibilitySummary(array $event): string {
        $cfg = parseEventEligibility($event);
        $coursePart = $cfg['course_mode'] === 'selected'
            ? implode(', ', $cfg['courses'])
            : 'All Courses';
        $semPart = $cfg['semester_mode'] === 'selected'
            ? implode(', ', $cfg['semesters'])
            : 'All Semesters';

        return $coursePart . ' – ' . $semPart;
    }
}

if (!function_exists('checkStudentEventEligibility')) {
    /**
     * Authoritatively fetches student department & semester from DB and validates eligibility.
     */
    function checkStudentEventEligibility(PDO $pdo, int $userId, array $event): array {
        $cfg     = parseEventEligibility($event);
        $summary = formatEventEligibilitySummary($event);

        $stmt = $pdo->prepare("SELECT id, department, semester, role FROM users WHERE id = ? LIMIT 1");
        $stmt->execute([$userId]);
        $student = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$student) {
            return [
                'eligible'            => false,
                'student_course'      => '',
                'student_semester'    => '',
                'requirement_summary' => $summary,
                'is_restricted'       => $cfg['is_restricted'],
                'title'               => 'Registration Not Available',
                'reason'              => 'Unable to verify your student academic profile for eligibility.',
            ];
        }

        $studentCourse   = trim((string)($student['department'] ?? ''));
        $studentSemester = trim((string)($student['semester'] ?? ''));

        if (!$cfg['is_restricted']) {
            return [
                'eligible'            => true,
                'student_course'      => $studentCourse,
                'student_semester'    => $studentSemester,
                'requirement_summary' => $summary,
                'is_restricted'       => false,
                'title'               => 'Eligible',
                'reason'              => '',
            ];
        }

        $courseMatch = true;
        if ($cfg['course_mode'] === 'selected') {
            $allowedCourseKeys = array_map('strtolower', $cfg['courses']);
            $courseMatch = ($studentCourse !== '' && in_array(strtolower($studentCourse), $allowedCourseKeys, true));
        }

        $semMatch = true;
        if ($cfg['semester_mode'] === 'selected') {
            $allowedSemKeys = array_map('strtolower', $cfg['semesters']);
            $semMatch = ($studentSemester !== '' && in_array(strtolower($studentSemester), $allowedSemKeys, true));
        }

        if ($courseMatch && $semMatch) {
            return [
                'eligible'            => true,
                'student_course'      => $studentCourse,
                'student_semester'    => $studentSemester,
                'requirement_summary' => $summary,
                'is_restricted'       => true,
                'title'               => 'Eligible',
                'reason'              => '',
            ];
        }

        $reqPhrase = trim(
            ($cfg['course_mode'] === 'selected' ? implode(' / ', $cfg['courses']) : 'All Courses')
            . ' '
            . ($cfg['semester_mode'] === 'selected' ? implode(' / ', $cfg['semesters']) : 'All Semesters')
        );
        $profileTxt = trim($studentCourse . ($studentCourse !== '' && $studentSemester !== '' ? ' ' : '') . $studentSemester);

        $reason = "This event is available only for {$reqPhrase} students. Your current course and semester"
            . ($profileTxt !== '' ? " ({$profileTxt})" : '')
            . " do not match the eligibility requirements.";

        return [
            'eligible'            => false,
            'student_course'      => $studentCourse,
            'student_semester'    => $studentSemester,
            'requirement_summary' => $summary,
            'is_restricted'       => true,
            'title'               => 'Registration Not Available',
            'reason'              => $reason,
        ];
    }
}
