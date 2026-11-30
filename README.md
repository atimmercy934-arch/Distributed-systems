# School Portal

School Portal is a PHP and MySQL web application for communication and academic record management across three roles: administrators, teachers, and parents. It uses server-rendered PHP pages, PDO/MySQL, PHP sessions, and a responsive interface built with embedded CSS and JavaScript.

## Features

### Administrator

- Sign in and manage the administrator account.
- View school-wide dashboard totals for:
  - Active teachers
  - Active parents
  - Active students
  - Classes
  - Messages
  - Announcements
  - Parent/student links
  - Active enrollments
  - Grades
- Create, search, update, activate/deactivate, and remove teacher records.
- Create, search, update, activate/deactivate, and remove parent records.
- Create, search, update, and remove student records.
- Create, update, search, and delete classes.
- Bulk-enroll students in classes.
- Transfer active enrollments or update/remove enrollment records.
- Assign and remove teachers from classes, including subject and homeroom assignments.
- Link and unlink parents and students, set relationships, and designate a primary parent.
- Review grades recorded across the school.
- View an activity/audit feed covering messages, announcements, assignments, and enrollments.
- Send notifications to individual or grouped recipients.
- Update the administrator profile and password.

### Teacher

- Register and sign in to a teacher account.
- View a personal dashboard with:
  - Assigned class count
  - Active student count
  - Unread parent messages
  - Published announcements
  - Recorded grade count
  - Recent parent messages
  - Upcoming assignments
  - Recent grades
- View assigned classes and their rosters.
- Create assignments for assigned classes.
- Post class announcements with optional expiration dates.
- Record attendance by class and date for present, absent, late, and excused statuses.
- Add and delete grades for enrolled students.
- Send and receive threaded messages with parents.
- Start conversations for a student and an associated parent.
- View notifications.
- Update the profile and password.

### Parent

- Register and sign in to a parent account.
- View a dashboard with linked children, announcements, unread messages, assignments, and recent grades.
- View all linked children and drill down to each child's classes, grades, attendance, assignments, and announcements.
- View grades and calculated percentage scores.
- View assignment details and due dates.
- View attendance history and status totals.
- Read announcements relevant to the parent's active enrollments.
- Send and receive messages with teachers.
- View notifications.
- Update profile details, preferred language, and password.

### Shared application behavior

- Separate role-based login and registration pages.
- Session-based role authorization for every role dashboard and protected page.
- Password hashing with PHP `password_hash()` and verification with `password_verify()`.
- Responsive side navigation and mobile sidebar controls.
- Search and filtering for administrative and academic records.
- Empty states and success/error feedback throughout the interface.
- Server-side escaping of rendered values with `htmlspecialchars()`.
- PDO prepared statements for parameterized database operations.
- UTF-8 database communication.

## Technology stack

| Area | Technology |
| --- | --- |
| Server-side language | PHP 8.2 or later |
| Database | MySQL or MariaDB |
| PHP database API | PDO MySQL |
| Web server | Apache (XAMPP supported) |
| Frontend | HTML, CSS, vanilla JavaScript |
| Authentication | PHP sessions and `password_hash()` |

The project does not require Composer or Node.js packages. No separate asset directory or build process is currently used; page styles and scripts are embedded in the PHP files.

## Project structure

```text
school-portal/
├── index.php                 # Role-selection landing page
├── logout.php                # Ends the PHP session
├── admin/
│   ├── login.php             # Administrator sign-in
│   ├── register.php          # Invited administrator registration
│   ├── dashboard.php         # Administrator overview
│   ├── teachers.php          # Teacher CRUD
│   ├── parents.php           # Parent CRUD
│   ├── students.php          # Student CRUD
│   ├── classes.php           # Class CRUD
│   ├── enroll_students.php   # Student enrollment management
│   ├── assign_teachers.php   # Class/teacher assignments
│   ├── link_parents.php      # Parent/student links
│   ├── grades_overview.php   # School grade review
│   ├── notifications.php     # Notification management
│   ├── audit_log.php         # Recent activity feed
│   └── profile.php           # Administrator profile and password
├── teacher/
│   ├── login.php
│   ├── register.php
│   ├── dashboard.php
│   ├── classes.php
│   ├── student_view.php
│   ├── assignments.php
│   ├── announcements.php
│   ├── attendance.php
│   ├── grades.php
│   ├── conversations.php
│   ├── conversation_view.php
│   ├── notifications.php
│   └── profile.php
└── parent/
    ├── login.php
    ├── register.php
    ├── dashboard.php
    ├── children.php
    ├── child_view.php
    ├── assignments.php
    ├── attendance.php
    ├── grades.php
    ├── announcements.php
    ├── conversations.php
    ├── conversation_view.php
    ├── notifications.php
    └── profile.php
```

## Database setup

The application expects a MySQL database named `school_portal`. Every PHP page connects with:

- Host: `localhost`
- Database: `school_portal`
- Charset: `utf8mb4`
- User: `root`
- Password: empty

Import [school_portal.sql](school_portal.sql) to create the `school_portal` database, tables, indexes, foreign keys, and sample data.

```sql
CREATE DATABASE IF NOT EXISTS school_portal
  CHARACTER SET utf8mb4
  COLLATE utf8mb4_unicode_ci;
```

The easiest setup is to import the dump through phpMyAdmin:

1. Open `http://localhost/phpmyadmin/`.
2. Select **Import**.
3. Choose `school_portal.sql`.
4. Leave the import format as **SQL** and run it.

The dump also contains `CREATE DATABASE` and `USE` statements, so it can be imported directly through the MySQL command line:

```bat
C:\xampp\mysql\bin\mysql.exe -u root -p < school_portal.sql
```

The application queries the following core tables:

| Table | Purpose |
| --- | --- |
| `admins` | Administrator accounts and login records |
| `teachers` | Teacher accounts, staff numbers, and activity state |
| `parents` | Parent accounts, phone numbers, and preferred language |
| `students` | Student names, admission numbers, and active state |
| `classes` | Class names and academic years |
| `class_teachers` | Teacher-to-class assignments, subject, and homeroom flag |
| `enrollments` | Student-to-class membership and status |
| `parent_student` | Parent/student relationship and primary-contact state |
| `assignments` | Homework titles, descriptions, and due dates |
| `announcements` | Published class announcements and expiration dates |
| `attendance` | Daily student attendance status |
| `grades` | Student scores, subjects, assessment names, and terms |
| `conversations` | Teacher/parent/student message threads |
| `messages` | Conversation messages and read timestamps |
| `notifications` | Role-specific recipient notifications |

A compatible schema must also provide these important relationships:

- `class_teachers.class_id` and `class_teachers.teacher_id`
- `enrollments.student_id` and `enrollments.class_id`
- `parent_student.parent_id` and `parent_student.student_id`
- `assignments.class_id` and `assignments.teacher_id`
- `announcements.class_id` and `announcements.teacher_id`
- `attendance.student_id`, `attendance.class_id`, and `attendance.recorded_by`
- `grades.student_id`, `grades.class_id`, and `grades.teacher_id`
- `conversations.student_id`, `conversations.teacher_id`, and `conversations.parent_id`
- `messages.conversation_id`, `messages.sender_type`, `messages.sender_id`, and `messages.read_at`
- `notifications.recipient_type`, `notifications.recipient_id`, and `notifications.is_read`

Use foreign keys, appropriate unique constraints, and indexes where possible. In particular, attendance should have a unique key across `student_id`, `class_id`, and `attendance_date` because the application uses `ON DUPLICATE KEY UPDATE`.

## XAMPP setup

1. Install XAMPP for Windows.
2. Start **Apache** and **MySQL** from the XAMPP Control Panel.
3. Copy this project to:

   ```text
   C:\xampp\htdocs\comms\school-portal
   ```

4. Create the `school_portal` database and required tables in phpMyAdmin or MySQL.
5. Open:

   ```text
   http://localhost/comms/school-portal/
   ```

If XAMPP PHP is not in the command-line path, its executable is typically available at:

```text
C:\xampp\php\php.exe
```

## Registration and invite codes

The application is opened through [index.php](index.php), which provides links for administrator, teacher, and parent sign-in.

Administrator and teacher registration are intentionally protected by invite-code constants:

- Administrator invite code: `SCHOOL-ADMIN-2025`
- Teacher invite code: `SCHOOL-TEACHER-2025`

These values are defined in:

- [admin/register.php](admin/register.php)
- [teacher/register.php](teacher/register.php)

Change them before deployment. They should be moved out of source code into environment/configuration variables in a production version.

Parent registration is open. Password requirements differ in the source:

- Parent: at least 6 characters
- Administrator and teacher: at least 8 characters

## Database configuration changes

Database settings are currently repeated directly in each PHP file. To run under a database user other than `root`, update the PDO connection in every page or refactor all pages to a shared configuration file such as `config/database.php`.

Example shared configuration shape:

```php
$pdo = new PDO(
    'mysql:host=localhost;dbname=school_portal;charset=utf8mb4',
    'your_database_user',
    'your_database_password',
    [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ]
);
```

Do not commit real database credentials to source control.

## Role and route summary

| Role | Entry point | Main home |
| --- | --- | --- |
| Administrator | `admin/login.php` | `admin/dashboard.php` |
| Teacher | `teacher/login.php` | `teacher/dashboard.php` |
| Parent | `parent/login.php` | `parent/dashboard.php` |

Protected pages check `$_SESSION['role']` and redirect users who do not have the matching role. Sign-out is handled by [logout.php](logout.php).

## Main data workflows

### Student enrollment

An administrator creates students and classes, then assigns students to active enrollments. Moving a student to a new class marks the previous active enrollment as transferred. Teachers only see active students in classes assigned to them.

### Parent visibility

An administrator links a parent to a student through `parent_student`. The parent dashboard, grades, attendance, assignments, and announcements then display only data associated with those linked children and their active classes.

### Messaging

Teachers create conversations for a parent, student, and themselves. Both teacher and parent conversation pages can send messages. Incoming unread messages are counted in dashboards and conversation lists.

### Academic records

Teachers record grades and attendance for students in their assigned classes. Parents can view those records for their linked children, while administrators can review school-wide grade summaries and activity.

### Announcements and assignments

Teachers select one of their assigned classes and create announcements or assignments. Parents see records when their linked student is actively enrolled in the relevant class. Announcements with an expiration date are excluded after it passes.

## Development notes

- All current pages are plain PHP pages without an MVC framework or routing system.
- Pages combine database access, application logic, HTML, CSS, and JavaScript.
- Database queries are role-filtered in PHP and should be expanded with authorization checks whenever new pages are added.
- The application uses `:has()` in one attendance interface; modern browsers provide the best visual behavior.
- The application is responsive, with a collapsible sidebar below 860 px.
- Dynamic values are generally rendered with `htmlspecialchars()`.
- No automated test suite or migration system is included.

## Security before production

Before deploying outside a local development environment:

- Replace hardcoded database credentials and invite codes.
- Create a least-privilege MySQL account instead of using `root`.
- Keep database configuration and secrets outside public web folders.
- Add CSRF tokens to state-changing forms.
- Add stronger server-side validation and authorization checks to all POST actions.
- Consider rate limiting failed login attempts.
- Use HTTPS and secure PHP session cookie settings.
- Configure Apache/PHP error display for production.
- Add database migrations and seed scripts.
- Back up MySQL databases and uploaded data regularly.
- Add automated tests for authentication, authorization, enrollment, grades, attendance, and messaging.
