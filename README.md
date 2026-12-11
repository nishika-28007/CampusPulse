# CampusPulse — College Event Management System

CampusPulse is a PHP and MySQL web application designed for managing college events, workshops, competitions, student clubs, volunteer On-Duty (OD) slips, digital certificates, campus venues, lost & found reports, and support tickets through dedicated Admin and Student portals.

---

## 1. Project Overview

CampusPulse centralizes campus event operations in a unified platform running on a local XAMPP (Apache + MySQL + PHP) stack. The application separates **Student Portal** and **Admin Operations Control Center** workflows using isolated portal sessions (`CP_STUDENT_V2` and `CP_ADMIN_V2`), allowing students to discover events, obtain 4-digit gate check-in PIN passes, track competition rounds, and download printable certificates or OD slips, while administrators manage event lifecycles, waitlists, check-ins, scoring, and campus services.

---

## 2. Project Objectives

- Centralize campus event discovery, registration, and seat capacity control in one portal.
- Replace manual gate verification with 4-digit pass PINs and an admin check-in desk.
- Automate waitlist seat offers and expiration handling when seats become available.
- Support multi-round competitions with published stage schedules, scores, and progression status.
- Streamline volunteer recruitment, duty verification, and printable On-Duty (OD) slips.
- Automate generation and release of verifiable Winner, Runner-Up, and Participation e-certificates.
- Provide integrated campus utilities for clubs, venue navigation, lost & found claim verification, and helpdesk tickets.

---

## 3. Key Features

- **Dual-Portal Authentication & Session Isolation:** Role-separated login (`auth/login.php`), student registration (`auth/register.php`), BCRYPT password hashing, and signed portal sessions (`admin` vs `student`).
- **4-Digit Gate Pass & Waitlist Engine:** Unique 4-digit check-in PIN per registration, live seat occupancy tracking, automatic waitlist placement, and timed seat confirmation offers (`pending_confirmation`).
- **Course & Semester Eligibility Validation:** Configurable eligibility rules per event (`includes/eligibility_helper.php`) and schedule/time-window validation (`includes/event_datetime_helper.php`) in `Asia/Kolkata` timezone.
- **Crisis & Schedule Broadcasts:** Admin broadcasts for venue changes, time delays, or urgent alerts displayed to registered participants.
- **Multi-Round Competition Tracking:** Round creation (`event_rounds`), score evaluation (`competition_qualifications`), feedback, and published results.
- **Automated Digital Certificates:** Generation of Winner, Runner-Up, and Participation certificates (`includes/certificate_helper.php`) with unique reference codes and print-ready layout.
- **Volunteer Management & OD Slips:** Role openings, student applications, duty verification, and printable OD slips (`student/print_od.php`).
- **Clubs & Chapters Hub:** Club directory, follow/unfollow subscriptions, official announcements, and membership applications.
- **Lost & Found Claim Verification:** Item reporting with security questions, claim requests, and admin verification/handover tracking.
- **In-App Notifications & Helpdesk:** Unified student notifications (`user_notifications`), today/tomorrow event reminders, and coordinator support ticket handling.

---

## 4. Admin Module

Located in `admin/`:

- **Operations Dashboard (`admin/dashboard.php`):** Live activity overview, counts for recent registrations, pending volunteers, open support tickets, pending lost & found reviews, and checked-in volunteer duties.
- **Events & Central Workspace (`admin/events.php`, `admin/manage_events.php`, `admin/event_workspace.php`):** Create, edit, and soft-delete events (`event`, `workshop`, `competition`, `club_activity`, `seminar`, `cultural`), manage workshop/competition metadata, set course/semester eligibility, and send event broadcasts.
- **Venues Management (`admin/manage_venues.php`):** Add and manage campus venues, building blocks, floor levels, landmarks, seating capacities, and facilities.
- **Participants & Gate Check-In (`admin/participants.php`, `admin/checkin_desk.php`):** View registrations and waitlists, perform spot registrations, verify 4-digit gate PINs, and update participant status.
- **Multi-Round Results (`admin/results.php`):** Configure competition rounds, enter scores and feedback, publish round results, and assign qualification statuses (`pending`, `qualified`, `eliminated`, `winner`, `runner_up`).
- **Volunteers & OD Slips (`admin/volunteers.php`, `admin/volunteer_desk.php`, `admin/view_od.php`):** Create volunteer openings, approve/reject applications, verify completed duties, and preview/issue OD slips.
- **Certificates Hub (`admin/certificates.php`, `admin/view_certificate.php`):** Release and preview Winner, Runner-Up, and Participation certificates for events.
- **Clubs & Societies (`admin/clubs.php`, `admin/manage_clubs.php`):** Manage campus clubs, recruitment status, announcements, and membership requests.
- **Lost & Found Moderation (`admin/lost_found.php`):** Review claim answers, approve/reject claims, record admin notes, and mark items returned.
- **Support Desk (`admin/support.php`, `admin/support_desk.php`):** Track and reply to student support tickets across categories (`registration_issue`, `checkin_pin_issue`, `venue_query`, `volunteer_od`, `certificate`, `lost_found`, etc.).

---

## 5. Student Module

Located in `student/`:

- **Student Overview (`student/overview.php`):** Personalized dashboard displaying active passes with 4-digit PINs, pending waitlist seat confirmations, notifications, and upcoming events.
- **Event Discovery & Registration (`student/events.php`, `student/event_detail.php`):** Filter events by category, inspect venue/trainer/rules details, register or join waitlists, confirm offered seats, and submit post-event star ratings and feedback.
- **Multi-Round Tracking (`student/round_tracking.php`):** View published competition rounds, scores, evaluator feedback, and qualification progress.
- **Clubs & Chapters (`student/clubs.php`):** Follow clubs, read club announcements, and apply for club membership or auditions.
- **Volunteer & OD Center (`student/volunteer_od.php`, `student/print_od.php`):** Apply for open volunteer roles and print/download verified Academic On-Duty (OD) slips.
- **Certificates (`student/certificates.php`, `student/certificate.php`):** Browse issued certificates and open printable e-certificate views (`@media print`).
- **Lost & Found Resolver (`student/lost_found.php`):** Report lost or found items, upload item photos, and submit verification claims.
- **Campus Venue Guide (`student/campus_guide.php`):** Browse campus venues with building, floor, landmark, seating capacity, facilities, and upcoming event counts.
- **Help & Support (`student/support.php`):** Submit support tickets linked to events or general queries and view coordinator replies.

---

## 6. Technologies Used

- **Backend:** PHP 8.x (PDO with prepared statements, BCRYPT password hashing, role-isolated PHP sessions)
- **Database:** MySQL / MariaDB (`campus_events_db`)
- **Frontend:** HTML5, Tailwind CSS (CDN), Custom CSS (`assets/css/custom.css`), Vanilla JavaScript
- **Icons & Typography:** Font Awesome 6.5.2 (CDN), Google Fonts (`DM Sans`, `Plus Jakarta Sans`, `Space Grotesk`)
- **Local Server Stack:** XAMPP (Apache + MySQL/MariaDB)
- **Integration Smoke Test Script:** Python 3 (`test_campus_events_suite.py` using `urllib` and `http.cookiejar`)

---

## 7. Project Folder Structure

```text
campus_events/
├── admin/                      # Admin Operations Control Center pages
│   ├── certificates.php
│   ├── checkin_desk.php
│   ├── clubs.php
│   ├── dashboard.php
│   ├── event_workspace.php
│   ├── events.php
│   ├── index.php
│   ├── login.php
│   ├── lost_found.php
│   ├── manage_clubs.php
│   ├── manage_events.php
│   ├── manage_venues.php
│   ├── overview.php
│   ├── participants.php
│   ├── results.php
│   ├── support.php
│   ├── support_desk.php
│   ├── view_certificate.php
│   ├── view_od.php
│   ├── volunteer_desk.php
│   └── volunteers.php
├── assets/                     # Static stylesheets and event/lost-found media
│   ├── css/custom.css
│   └── images/
│       ├── events/
│       └── lost_found/
├── auth/                       # Authentication & registration endpoints
│   ├── login.php
│   ├── logout.php
│   └── register.php
├── config/                     # Database & session configuration
│   └── db.example.php          # Template to copy to config/db.php locally
├── includes/                   # Shared layouts, auth checks, and domain helpers
│   ├── admin_footer.php
│   ├── admin_header.php
│   ├── admin_sidebar.php
│   ├── auth_check.php
│   ├── certificate_helper.php
│   ├── eligibility_helper.php
│   ├── event_datetime_helper.php
│   ├── footer.php
│   ├── header.php
│   ├── notification_helper.php
│   └── sidebar.php
├── student/                    # Student Portal pages
│   ├── campus_guide.php
│   ├── certificate.php
│   ├── certificates.php
│   ├── clubs.php
│   ├── event_detail.php
│   ├── events.php
│   ├── lost_found.php
│   ├── overview.php
│   ├── print_od.php
│   ├── progression_helper.php
│   ├── read_notif.php
│   ├── round_tracking.php
│   ├── support.php
│   └── volunteer_od.php
├── .gitignore
├── index.php                   # Public landing page with dual-portal entry
├── README.md
├── schema.sql                  # Database schema and sample seed data
└── test_campus_events_suite.py # Local HTTP integration smoke test script
```

---

## 8. Installation and Setup

1. Install **XAMPP** (with Apache and MySQL/MariaDB + PHP 8.x).
2. Clone or copy this repository into your XAMPP `htdocs` directory:
   ```bash
   git clone https://github.com/nishika-28007/CampusPulse.git campus_events
   ```
   Target path on Windows XAMPP: `C:\xampp\htdocs\campus_events\` (or `C:\xampp_new\htdocs\campus_events\`).
3. Create your local database configuration file from the example template:
   ```bash
   cp config/db.example.php config/db.php
   ```
   *(On Windows PowerShell: `Copy-Item config/db.example.php config/db.php`)*

---

## 9. Database Configuration

1. Start **Apache** and **MySQL** from the XAMPP Control Panel.
2. Open **phpMyAdmin** at `http://localhost/phpmyadmin`.
3. Import `schema.sql` (which creates the `campus_events_db` database, tables, and sample seed data).
4. Open `config/db.php` and update your local database connection constants:
   ```php
   define('DB_HOST', 'localhost');
   define('DB_USER', 'your_mysql_username'); // e.g., 'root' on default local XAMPP
   define('DB_PASS', 'your_mysql_password'); // e.g., '' on default local XAMPP
   define('DB_NAME', 'campus_events_db');
   ```
   > **Note:** `config/db.php` is listed in `.gitignore` so local credentials are never committed to version control. On request startup, `config/db.php` also runs safe schema-alignment checks (`ALTER TABLE` / `CREATE TABLE IF NOT EXISTS user_notifications`).

---

## 10. How to Run the Project in XAMPP

1. Ensure **Apache** and **MySQL** are running in XAMPP Control Panel.
2. Open your browser and visit:
   - **Home Page:** `http://localhost/campus_events/`
   - **Student Login:** `http://localhost/campus_events/auth/login.php?portal=student`
   - **Admin Login:** `http://localhost/campus_events/auth/login.php?portal=admin`
   - **Student Registration:** `http://localhost/campus_events/auth/register.php`
3. Optional: If using the sample seed data from `schema.sql`, demo seed accounts are included in `schema.sql` (`admin@campus.edu`, `rahul@student.edu`, `priya@student.edu` — update or remove seed accounts before any shared/production deployment).

---

## 11. Future Scope

Potential enhancements planned for future iterations (not yet implemented):

- QR-code scanning integration at the gate check-in desk alongside the 4-digit PIN.
- Automated email/SMS reminders via SMTP or messaging APIs.
- CSV/PDF export reports for event attendance, competition scoreboards, and club rosters.
- Role-based sub-admins for individual club leads and faculty advisors.

---

## 12. Author Information

- **Author:** `[Your Full Name]`
- **Roll Number / Course:** `[Your Roll Number / Department]`
- **Institution:** `[Your College / University Name]`
- **GitHub:** [https://github.com/nishika-28007/CampusPulse](https://github.com/nishika-28007/CampusPulse)
