-- =======================================================
-- Database Schema: campus_events_db
-- Platform: Campus Events & Activities Management System
-- Stack: PHP + MySQL
-- =======================================================

CREATE DATABASE IF NOT EXISTS `campus_events_db` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE `campus_events_db`;

-- 1. Users Table (Students & Admins)
CREATE TABLE IF NOT EXISTS `users` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `full_name` VARCHAR(100) NOT NULL,
    `email` VARCHAR(120) NOT NULL UNIQUE,
    `password` VARCHAR(255) NOT NULL,
    `roll_number` VARCHAR(30) UNIQUE NULL,
    `department` VARCHAR(50) DEFAULT 'BCA',
    `semester` VARCHAR(20) DEFAULT 'Semester 5',
    `phone` VARCHAR(20) NULL,
    `role` ENUM('student', 'admin') DEFAULT 'student',
    `profile_pic` VARCHAR(255) DEFAULT 'default_avatar.png',
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

-- 2. Venues Table (Campus Guide / Event Locations)
CREATE TABLE IF NOT EXISTS `venues` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `venue_name` VARCHAR(120) NOT NULL,
    `building_block` VARCHAR(80) NOT NULL,
    `floor_level` VARCHAR(50) NOT NULL,
    `landmark` VARCHAR(200) NOT NULL,
    `seating_capacity` INT NOT NULL DEFAULT 100,
    `facilities` TEXT NULL COMMENT 'Comma-separated: AC, Projector, Mic, WiFi, Sound System',
    `status` ENUM('available', 'maintenance') DEFAULT 'available',
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

-- 3. Clubs & Chapters Table
CREATE TABLE IF NOT EXISTS `clubs` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `club_name` VARCHAR(120) NOT NULL,
    `category` VARCHAR(60) NOT NULL COMMENT 'Technical, Cultural, Sports, Social, Literary',
    `logo` VARCHAR(255) DEFAULT 'default_club.png',
    `banner_image` VARCHAR(255) NULL,
    `description` TEXT NOT NULL,
    `faculty_advisor` VARCHAR(100) NOT NULL,
    `lead_student_id` INT NULL,
    `contact_email` VARCHAR(120) NOT NULL,
    `is_recruiting` TINYINT(1) DEFAULT 1,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (`lead_student_id`) REFERENCES `users`(`id`) ON DELETE SET NULL
) ENGINE=InnoDB;

-- 4. Club Memberships / Recruitment Requests Table
CREATE TABLE IF NOT EXISTS `club_memberships` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `club_id` INT NOT NULL,
    `user_id` INT NOT NULL,
    `applied_role` VARCHAR(80) DEFAULT 'General Member',
    `statement_of_purpose` TEXT NULL,
    `status` ENUM('pending', 'interview_scheduled', 'approved', 'rejected') DEFAULT 'pending',
    `applied_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (`club_id`) REFERENCES `clubs`(`id`) ON DELETE CASCADE,
    FOREIGN KEY (`user_id`) REFERENCES `users`(`id`) ON DELETE CASCADE,
    UNIQUE KEY `unique_club_user` (`club_id`, `user_id`)
) ENGINE=InnoDB;

-- 5. Events & Activities Table (The Core Module)
CREATE TABLE IF NOT EXISTS `events` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `title` VARCHAR(200) NOT NULL,
    `event_type` ENUM('event', 'workshop', 'competition', 'club_activity', 'seminar') NOT NULL,
    `club_id` INT NOT NULL,
    `venue_id` INT NOT NULL,
    `banner_image` VARCHAR(255) NULL,
    `description` TEXT NOT NULL,
    `event_date` DATE NOT NULL,
    `start_time` TIME NOT NULL,
    `end_time` TIME NOT NULL,
    `registration_deadline` DATETIME NOT NULL,
    `max_seats` INT NOT NULL DEFAULT 100,
    
    -- Dynamic Fields for Workshops
    `trainer_name` VARCHAR(100) NULL,
    `trainer_designation` VARCHAR(120) NULL,
    `workshop_topics` TEXT NULL,
    `workshop_resource_link` VARCHAR(255) NULL,
    
    -- Dynamic Fields for Competitions
    `competition_rules` TEXT NULL,
    `rounds_info` TEXT NULL COMMENT 'JSON or text describing round progression',
    `winner_first_id` INT NULL,
    `winner_second_id` INT NULL,
    `winner_third_id` INT NULL,
    
    -- General Status & Flags
    `status` ENUM('upcoming', 'ongoing', 'completed', 'cancelled') DEFAULT 'upcoming',
    `certificates_released` TINYINT(1) DEFAULT 0,
    `needs_volunteers` TINYINT(1) DEFAULT 1,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (`club_id`) REFERENCES `clubs`(`id`) ON DELETE CASCADE,
    FOREIGN KEY (`venue_id`) REFERENCES `venues`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB;

-- 6. Event Registrations & Passes Table
CREATE TABLE IF NOT EXISTS `event_registrations` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `event_id` INT NOT NULL,
    `user_id` INT NOT NULL,
    `pass_pin` VARCHAR(4) NOT NULL COMMENT '4-digit unique security PIN for gate check-in',
    `status` ENUM('registered', 'checked_in', 'cancelled') DEFAULT 'registered',
    `is_waitlist` TINYINT(1) DEFAULT 0,
    `confirmation_status` ENUM('none', 'pending_confirmation', 'confirmed', 'expired') DEFAULT 'none',
    `confirmation_deadline` DATETIME NULL,
    `waitlist_position` INT DEFAULT 0,
    `checkin_time` DATETIME NULL,
    `certificate_issued` TINYINT(1) DEFAULT 0,
    `registered_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (`event_id`) REFERENCES `events`(`id`) ON DELETE CASCADE,
    FOREIGN KEY (`user_id`) REFERENCES `users`(`id`) ON DELETE CASCADE,
    UNIQUE KEY `unique_event_user` (`event_id`, `user_id`)
) ENGINE=InnoDB;

-- 6b. Crisis Broadcast History Table
CREATE TABLE IF NOT EXISTS `event_broadcasts` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `event_id` INT NOT NULL,
    `admin_id` INT NOT NULL,
    `broadcast_type` ENUM('venue_change', 'time_change', 'delay', 'relocation', 'urgent_instruction') NOT NULL,
    `title` VARCHAR(200) NOT NULL,
    `message` TEXT NOT NULL,
    `previous_value` VARCHAR(255) NULL,
    `new_value` VARCHAR(255) NULL,
    `old_venue_id` INT NULL,
    `new_venue_id` INT NULL,
    `is_active` TINYINT(1) DEFAULT 1,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (`event_id`) REFERENCES `events`(`id`) ON DELETE CASCADE,
    FOREIGN KEY (`admin_id`) REFERENCES `users`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB;

-- 6c. Event Multi-Round Stages & Qualifications Tables
CREATE TABLE IF NOT EXISTS `event_rounds` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `event_id` INT NOT NULL,
    `round_number` INT NOT NULL,
    `round_name` VARCHAR(150) NOT NULL,
    `stage_type` VARCHAR(50) NOT NULL DEFAULT 'round_1',
    `event_datetime` VARCHAR(100) NOT NULL,
    `venue` VARCHAR(150) NOT NULL,
    `instructions` TEXT NULL,
    `rules` TEXT NULL,
    `passing_score` INT DEFAULT 60,
    `max_score` INT DEFAULT 100,
    `is_published` TINYINT(1) DEFAULT 0,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (`event_id`) REFERENCES `events`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS `competition_qualifications` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `registration_id` INT NOT NULL,
    `round_id` INT NOT NULL,
    `score` INT DEFAULT 0,
    `feedback` TEXT NULL,
    `status` ENUM('pending', 'qualified', 'eliminated', 'winner', 'runner_up') DEFAULT 'pending',
    `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (`registration_id`) REFERENCES `event_registrations`(`id`) ON DELETE CASCADE,
    FOREIGN KEY (`round_id`) REFERENCES `event_rounds`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB;

-- 7. Event Feedback Table
CREATE TABLE IF NOT EXISTS `event_feedback` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `event_id` INT NOT NULL,
    `user_id` INT NOT NULL,
    `rating` TINYINT NOT NULL COMMENT '1 to 5 Stars',
    `comments` TEXT NULL,
    `submitted_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (`event_id`) REFERENCES `events`(`id`) ON DELETE CASCADE,
    FOREIGN KEY (`user_id`) REFERENCES `users`(`id`) ON DELETE CASCADE,
    UNIQUE KEY `unique_event_feedback` (`event_id`, `user_id`)
) ENGINE=InnoDB;

-- 8. Volunteer Openings Table
CREATE TABLE IF NOT EXISTS `volunteer_openings` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `event_id` INT NOT NULL,
    `role_title` VARCHAR(100) NOT NULL,
    `slots_required` INT NOT NULL DEFAULT 5,
    `duty_description` TEXT NOT NULL,
    `reporting_time` TIME NOT NULL,
    `status` ENUM('open', 'filled', 'closed') DEFAULT 'open',
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (`event_id`) REFERENCES `events`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB;

-- 9. Volunteer Applications & Official OD (On-Duty) Slips Table
CREATE TABLE IF NOT EXISTS `volunteer_applications` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `opening_id` INT NOT NULL,
    `event_id` INT NOT NULL,
    `user_id` INT NOT NULL,
    `od_reference_code` VARCHAR(20) UNIQUE NULL COMMENT 'e.g. OD-2026-BCA-001',
    `status` ENUM('pending', 'approved', 'rejected', 'duty_completed') DEFAULT 'pending',
    `od_issued` TINYINT(1) DEFAULT 0,
    `applied_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (`opening_id`) REFERENCES `volunteer_openings`(`id`) ON DELETE CASCADE,
    FOREIGN KEY (`event_id`) REFERENCES `events`(`id`) ON DELETE CASCADE,
    FOREIGN KEY (`user_id`) REFERENCES `users`(`id`) ON DELETE CASCADE,
    UNIQUE KEY `unique_user_opening` (`opening_id`, `user_id`)
) ENGINE=InnoDB;

-- 10. Help & Support Tickets Table
CREATE TABLE IF NOT EXISTS `support_tickets` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `user_id` INT NOT NULL,
    `event_id` INT NULL,
    `category` ENUM('registration_issue', 'checkin_pin_issue', 'venue_query', 'general_query', 'volunteer_od', 'certificate', 'lost_found', 'other') NOT NULL,
    `subject` VARCHAR(150) NOT NULL,
    `message` TEXT NOT NULL,
    `admin_reply` TEXT NULL,
    `status` ENUM('open', 'in_progress', 'resolved') DEFAULT 'open',
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (`user_id`) REFERENCES `users`(`id`) ON DELETE CASCADE,
    FOREIGN KEY (`event_id`) REFERENCES `events`(`id`) ON DELETE SET NULL
) ENGINE=InnoDB;

-- 11. Club Followers Table (Interactive Club Subscription)
CREATE TABLE IF NOT EXISTS `club_follows` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `club_id` INT NOT NULL,
    `user_id` INT NOT NULL,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (`club_id`) REFERENCES `clubs`(`id`) ON DELETE CASCADE,
    FOREIGN KEY (`user_id`) REFERENCES `users`(`id`) ON DELETE CASCADE,
    UNIQUE KEY `unique_club_follow` (`club_id`, `user_id`)
) ENGINE=InnoDB;

-- 12. Club Official Announcements Table
CREATE TABLE IF NOT EXISTS `club_announcements` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `club_id` INT NOT NULL,
    `title` VARCHAR(200) NOT NULL,
    `content` TEXT NOT NULL,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (`club_id`) REFERENCES `clubs`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB;

-- 13. Campus Lost & Found Table with Match & Claim Engine
CREATE TABLE IF NOT EXISTS `lost_found_items` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `type` ENUM('lost', 'found') NOT NULL,
    `user_id` INT NOT NULL,
    `event_id` INT NULL,
    `category` VARCHAR(60) NOT NULL,
    `item_name` VARCHAR(150) NOT NULL,
    `description` TEXT NOT NULL,
    `location` VARCHAR(150) NOT NULL,
    `item_date` DATE NOT NULL,
    `photo` VARCHAR(255) NULL,
    `deposit_location` VARCHAR(150) NULL,
    `security_question` VARCHAR(255) NULL,
    `status` ENUM('reported', 'searching', 'claim_requested', 'under_verification', 'returned') DEFAULT 'reported',
    `claimed_by_user_id` INT NULL,
    `claim_answer` TEXT NULL,
    `claim_notes` TEXT NULL,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (`user_id`) REFERENCES `users`(`id`) ON DELETE CASCADE,
    FOREIGN KEY (`event_id`) REFERENCES `events`(`id`) ON DELETE SET NULL,
    FOREIGN KEY (`claimed_by_user_id`) REFERENCES `users`(`id`) ON DELETE SET NULL
) ENGINE=InnoDB;

-- =======================================================
-- SEED DATA (Ready-to-Use realistic campus records)
-- =======================================================

-- Default Admin & Student Accounts
-- Passwords are set to: password123 (hashed with password_hash BCRYPT)
INSERT INTO `users` (`id`, `full_name`, `email`, `password`, `roll_number`, `department`, `semester`, `phone`, `role`) VALUES
(1, 'System Administrator', 'admin@campus.edu', '$2y$10$TjOhNsnHrC9tpTz3OGYsbOhGfoLpuruBDa1vI6gMMmBnywsdhvpli', 'ADMIN-01', 'Admin Dept', 'Staff', '9876543210', 'admin'),
(2, 'Rahul Sharma', 'rahul@student.edu', '$2y$10$TjOhNsnHrC9tpTz3OGYsbOhGfoLpuruBDa1vI6gMMmBnywsdhvpli', '23BCA101', 'BCA', 'Semester 5', '9876543211', 'student'),
(3, 'Priya Patel', 'priya@student.edu', '$2y$10$TjOhNsnHrC9tpTz3OGYsbOhGfoLpuruBDa1vI6gMMmBnywsdhvpli', '23BCA102', 'BCA', 'Semester 5', '9876543212', 'student');

-- Campus Venues
INSERT INTO `venues` (`id`, `venue_name`, `building_block`, `floor_level`, `landmark`, `seating_capacity`, `facilities`, `status`) VALUES
(1, 'APJ Abdul Kalam Auditorium', 'Block C (Main Academic Wing)', '2nd Floor', 'Opposite Central Library Entrance', 350, 'AC, Projector, Mic, High-Speed WiFi, Surround Audio, Podiums', 'available'),
(2, 'Advanced Computing Lab 3', 'Block B (IT & Computer Science)', 'Ground Floor', 'Next to Server Room & BCA HOD Office', 60, 'AC, Projector, High-End Workstations, Gigabit LAN, Whiteboard', 'available'),
(3, 'Chanakya Seminar Hall', 'Block A (Administrative Block)', '1st Floor', 'Adjacent to Conference Hall', 120, 'AC, Smart Board, Projector, Wireless Mics, Video Conferencing', 'available'),
(4, 'Open Air Theatre (OAT)', 'Campus Central Quadrangle', 'Ground Level', 'Behind Student Canteen', 800, 'Stage Lighting, PA Sound System, Open Seating', 'available');

-- Campus Clubs
INSERT INTO `clubs` (`id`, `club_name`, `category`, `description`, `faculty_advisor`, `contact_email`, `is_recruiting`) VALUES
(1, 'ByteCraft - The Coding Society', 'Technical', 'The official programming and technical innovation club for BCA and IT students. Organizes hackathons, coding bootcamps, and project showcases.', 'Dr. S. K. Mehta (HOD, CS)', 'bytecraft@campus.edu', 1),
(2, 'Aura Cultural Committee', 'Cultural', 'Fosters artistic talents in music, dance, theatre, and stage productions for annual college fests and inter-university youth festivals.', 'Prof. Ananya Sen', 'aura@campus.edu', 1),
(3, 'Rotaract Club of Campus', 'Social & Leadership', 'A youth-led humanitarian service organization focusing on campus sustainability, blood donation drives, and leadership workshops.', 'Dr. V. Raman', 'rotaract@campus.edu', 1);

-- Sample Activities / Events
INSERT INTO `events` (`id`, `title`, `event_type`, `club_id`, `venue_id`, `description`, `event_date`, `start_time`, `end_time`, `registration_deadline`, `max_seats`, `trainer_name`, `trainer_designation`, `workshop_topics`, `workshop_resources`, `competition_rules`, `rounds_info`, `status`, `certificates_released`, `needs_volunteers`) VALUES
(1, 'Full-Stack PHP & Modern Web Bootcamp', 'workshop', 1, 2, 'Hands-on intensive masterclass covering modern PHP, MySQL database optimizations, and API integrations. Certificates will be awarded upon completion.', CURDATE() + INTERVAL 3 DAY, '10:00:00', '16:00:00', NOW() + INTERVAL 2 DAY, 50, 'Mr. Amit Verma', 'Senior Backend Architect @ CloudTech', '1. Modern PHP & PDO\n2. Secure Database Modeling\n3. Authentication & Sessions\n4. Real-time AJAX Integration', 'https://github.com/campus-events/php-bootcamp-2026,Full-Stack-PHP-Masterclass-Slides.pdf,CheatSheet-PDO-Security.pdf', NULL, NULL, 'upcoming', 0, 1),

(2, 'CodeClash 2026: Speed Programming Battle', 'competition', 1, 2, 'Showcase your algorithmic thinking and fast problem-solving skills in our flagship inter-department coding contest. Winners receive cash prizes and trophies!', CURDATE() + INTERVAL 5 DAY, '14:00:00', '18:00:00', NOW() + INTERVAL 4 DAY, 60, NULL, NULL, NULL, NULL, '1. Individual participation only\n2. Languages allowed: C, C++, Java, Python, PHP\n3. Plagiarism leads to immediate disqualification.', 'Round 1: Screening Quiz (30 mins)\nRound 2: Problem Solving (90 mins)\nFinal Round: Live Speed Duel', 'upcoming', 0, 1),

(3, 'AI in Cyber Defense & Ethical Hacking', 'seminar', 1, 1, 'Distinguished guest seminar by industry security analysts on how Artificial Intelligence is transforming threat detection and ethical vulnerability assessment.', CURDATE() + INTERVAL 7 DAY, '11:00:00', '13:30:00', NOW() + INTERVAL 6 DAY, 250, 'Dr. Rajeev Nambiar', 'Cyber Intelligence Specialist', 'Threat Vectors, AI defense models, Career paths in InfoSec', NULL, NULL, NULL, 'upcoming', 0, 1),

(4, 'Dhwani: Inter-Branch Acoustic & Solo Singing', 'competition', 2, 4, 'Annual musical showcase celebrating raw musical talent across all semesters. Live audience voting and expert judge evaluation.', CURDATE() + INTERVAL 10 DAY, '17:00:00', '20:30:00', NOW() + INTERVAL 8 DAY, 300, NULL, NULL, NULL, NULL, '1. Time limit: 4 minutes per performer\n2. Only acoustic instruments allowed\n3. Karaoke tracks must be submitted 24 hours prior.', 'Round 1: Department Auditions\nFinals: Live OAT Showcase', 'upcoming', 0, 1);

-- Volunteer Openings for the Workshop
INSERT INTO `volunteer_openings` (`id`, `event_id`, `role_title`, `slots_required`, `duty_description`, `reporting_time`, `status`) VALUES
(1, 1, 'Lab Tech & Workstation Coordinator', 4, 'Assist participants in setting up local server environments and verify check-in PIN passes at the lab door.', '09:15:00', 'open'),
(2, 1, 'Registration & Welcome Desk Officer', 2, 'Verify student identity, manage seating badges, and coordinate workshop refreshment distribution.', '09:30:00', 'open'),
(3, 2, 'Invigilator & Proctor Volunteer', 3, 'Ensure no malpractice during competition rounds and record submission times.', '13:30:00', 'open');

-- Club Announcements
INSERT INTO `club_announcements` (`id`, `club_id`, `title`, `content`) VALUES
(1, 1, 'Hackathon 2026 Registration Open', 'ByteCraft is thrilled to announce 24-hour Intra-College Hackathon! Form teams of 3 and register before Friday.'),
(2, 1, 'Git & GitHub Workshop Materials Released', 'Workshop slides and starter boilerplates are now uploaded for registered attendees.'),
(3, 2, 'Annual Fest Auditions Next Monday', 'Calling all singers, dancers, and stage actors for Auditions at OAT.');

-- Lost & Found Sample Data
INSERT INTO `lost_found_items` (`id`, `type`, `user_id`, `event_id`, `category`, `item_name`, `description`, `location`, `item_date`, `deposit_location`, `security_question`, `status`) VALUES
(1, 'lost', 2, 1, 'Electronics', 'Boat Airdopes (Black Case)', 'Lost matte black wireless earbuds case near CS Lab 3 during workshop break. Has a blue sticker on back.', 'Advanced Computing Lab 3', CURDATE(), NULL, NULL, 'searching'),
(2, 'found', 3, 1, 'Electronics', 'Black Earbuds Charging Case', 'Found black wireless earbud case on desk 14 in CS Lab 3 after afternoon session.', 'Advanced Computing Lab 3', CURDATE(), 'CS Lab 3 Instructor Desk (Prof. Sharma)', 'What color was the sticker on the back of the case?', 'reported'),
(3, 'lost', 3, 2, 'ID Card & Keys', 'College ID Card & Bike Key', 'Lost blue lanyard with BCA ID card and Honda bike key near Canteen / Quadrangle.', 'Campus Central Quadrangle', CURDATE() - INTERVAL 1 DAY, NULL, NULL, 'searching');
