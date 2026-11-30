# DCS Student Grade Portal

Web-based grade portal for the **Department of Computer Studies (DCS)**,
**North Eastern Mindanao State University (NEMSU) – Cantilan Campus**, Cantilan, Surigao del Sur.

Students log in with their **ID Number** and **last name** to view and print their grades.
The Registrar (admin) registers students, manages the prospectus, schedules, enrollment and grade encoding.

Built with **plain PHP 8 + MySQL (PDO) + HTML/CSS/vanilla JS**: no frameworks, no Composer and no build step, so it runs on **InfinityFree** free hosting.

---

## Features

### Student
- Login with ID Number (`YYYY-NNNNN`, input mask and server regex `^\d{4}-\d{5}$`) and password = **last name** (case-insensitive, stored hashed)
- Generic error message ("Invalid ID Number or Password."), **5 failed attempts lock the login for 5 minutes** (session + database)
- Dashboard with a profile card (initials avatar, name, ID, course, year, section, sex)
- **Current Semester Grades**: only the active term set by the registrar, with Total Units and an animated GPA
- **Grade History**: every term, grouped by School Year and Semester, in collapsible accordion cards, with a School Year/Semester filter
- **Print Grades**: choose any term and get an A4 **Report of Grades** laid out like the registrar COR

### Admin / Registrar
- Separate admin login. Default `admin` / `admin123`, and a **password change is forced on first login**
- Dashboard: students per course and per year level, students with incomplete grades in the active term, animated stat cards, a bar chart and recent grade changes
- **Students CRUD**: search, filters (course/year/section), pagination. The password is auto-set to the hashed last name and re-hashed when the last name changes. There is also a **Reset Password to Last Name** button
- **Subjects / Prospectus CRUD** per course, year level and semester (seeded with BSIT, BSCpE and BSCS)
- **Class Schedules** (Time / Days / Room) per subject, term and section, used on the printout
- **Enrollment**: enroll a student in a School Year + Semester, **Load subjects from prospectus**, and add or remove irregular subjects
- **Grade Encoding** by class list (SY → Sem → Course → Section → Subject) or per student
  - Only **1.0 – 5.0, one decimal**: invalid keystrokes (5.1, 6, 0.9, 1.25) are blocked instantly with a shake and a tooltip, the server validates again, and the database uses `DECIMAL(2,1)` with a `CHECK` constraint
  - Every change is written to **grade_logs** (old value, new value, admin, timestamp)
- **Settings**: active School Year and Semester, plus the registrar name, title and position for the printout

### Grade rules
| Grade | Remarks |
|---|---|
| blank | No Grade Yet |
| 1.0 – 3.0 | Passed |
| 3.1 – 4.9 | Conditional |
| 5.0 | Failed |

**GPA** = sum of the graded subjects' grades ÷ number of graded subjects, rounded to 2 decimals.
Example: (1.8+1.7+1.4+1.3+1.8+2.2+1.7+1.5) = 13.4 ÷ 8 = 1.675 → **1.68**.
The calculation uses integer arithmetic, so no floating-point rounding errors. If a completion grade (GCompl) is encoded, it replaces the original grade in the GPA.

### Security
PDO prepared statements everywhere · `htmlspecialchars` on all output · CSRF tokens on every form ·
`password_hash` / `password_verify` · `session_regenerate_id` on login · 30-minute idle timeout ·
students can only read their own records (the ID always comes from the session) · role-based page guards ·
`.htaccess` blocks `/config` and `/includes`, disables directory listing and sets a custom 404.

---

## Folder structure

```
htdocs/
├── index.php                 Student login
├── logout.php                Logout (students & admins)
├── 404.php                   Custom error page
├── database.sql              Schema + full prospectus + sample data
├── .htaccess                 Security rules / custom 404
├── .gitignore
├── README.md
├── assets/
│   ├── css/style.css         App styles (glassmorphism, animations, responsive)
│   ├── css/print.css         Report of Grades (A4, black & white)
│   ├── js/app.js             Loader, toasts, count-up, accordion, input masks, grade validator
│   └── img/logo.png, bg.png  NEMSU seal & campus photo (replace the placeholders)
├── config/
│   ├── config.example.php    Template (committed)
│   ├── config.php            Real credentials (git-ignored)
│   └── .htaccess             Deny all
├── includes/
│   ├── db.php                PDO connection
│   ├── auth.php              Sessions, timeout, lockout, role guards
│   ├── functions.php         Helpers: escaping, CSRF, validation, GPA
│   ├── grade_table.php       Reusable grades table
│   ├── header.php / footer.php
│   └── .htaccess             Deny all
├── student/
│   ├── dashboard.php         Profile + current semester grades
│   ├── history.php           All terms (accordion + filter)
│   ├── print.php             Printable Report of Grades
│   └── _student.php, _print_picker.php (partials)
├── admin/
│   ├── login.php, change_password.php, dashboard.php
│   ├── students.php, subjects.php, schedules.php
│   ├── enrollment.php, grades.php, settings.php
└── docs/screenshots/         Put README screenshots here
```

---

## Default accounts

| Role | Login | Password |
|---|---|---|
| Admin | `admin` | `admin123` (you must change it on first login) |
| Sample student | `2024-01364` | `NGOHO` (any letter case) |

The sample student (NGOHO, MARK JOSEPH HINAYON, BSIT 2 – INF2C) has grades for
1st Year (SY 2024-2025, both semesters) and 2nd Year 1st Sem (SY 2025-2026, GPA 1.68, 23 units).

---

## Local setup (XAMPP)

1. Install [XAMPP](https://www.apachefriends.org/) (PHP 8.x) and start **Apache** and **MySQL**.
2. Copy the contents of this `htdocs/` folder to `C:\xampp\htdocs\gradeportal\`.
3. Open `http://localhost/phpmyadmin` and **create a database** named `gradeportal` (collation `utf8mb4_unicode_ci`).
4. Select the database, open **Import**, choose `database.sql`, and click **Go**.
5. Copy `config/config.example.php` to `config/config.php` and set:
   ```php
   define('DB_HOST', '127.0.0.1');
   define('DB_NAME', 'gradeportal');
   define('DB_USER', 'root');
   define('DB_PASS', '');
   ```
6. Because the site is in a sub-folder, edit `.htaccess` and change
   `ErrorDocument 404 /404.php` to `ErrorDocument 404 /gradeportal/404.php` (do the same for 403).
7. Visit `http://localhost/gradeportal/` (student) and `http://localhost/gradeportal/admin/` (admin).

---

## Deploying to InfinityFree

1. **Create an account and a hosting account** at <https://www.infinityfree.com>, then open the **Control Panel (vPanel)**.
2. **Create the database:** go to *MySQL Databases*, type a name (e.g. `gradeportal`), and click *Create Database*.
   Write down the **MySQL Host** (`sqlXXX.infinityfree.com`), **Database name** (`if0_12345678_gradeportal`),
   **Username** (`if0_12345678`) and **Password** (your vPanel/hosting password, shown under *Account Details*).
3. **Import database.sql:** click *phpMyAdmin* next to the database, select it on the left, open *Import*, choose `database.sql` and click *Go*.
   The file has no `CREATE DATABASE`/`USE` lines, so it imports straight into your `if0_…` database.
4. **Edit the config:** copy `config/config.example.php` to `config/config.php` and fill in the four values from step 2.
   Set `APP_DEBUG` to `false`.
5. **Upload the files** into the `htdocs/` folder of your hosting account:
   - **File Manager** (*Control Panel → Online File Manager*): open `htdocs`, delete the default `index2.html`, and upload everything. A ZIP can be uploaded and then extracted.
   - **FTP** (FileZilla): use host `ftpupload.net`, your `if0_…` username and your hosting password, port 21, and upload into `/htdocs`.
   Make sure the hidden files `.htaccess`, `config/.htaccess` and `includes/.htaccess` are uploaded too.
6. **Add your images:** put the NEMSU seal at `htdocs/assets/img/logo.png` and the campus photo at `htdocs/assets/img/bg.png`.
7. Open `https://yourdomain.infinityfreeapp.com/admin/`, log in as `admin` / `admin123`, and **change the password**.
8. In **Settings**, set the active School Year and Semester and the registrar's name and title.

> **Notes for InfinityFree:** there is no cron, no shell and no reliable `mail()`, so this app uses none of them.
> Old login attempts are cleaned up automatically during logins. New domains can take a few minutes to start working and may need a hard refresh.
> MySQL `CHECK` constraints need MySQL 8.0.16+ or MariaDB 10.2+, and InfinityFree meets this.

---

## Putting the code on GitHub

```bash
cd htdocs
git init
git add .
git status            # config/config.php must NOT be listed (it is in .gitignore)
git commit -m "DCS Student Grade Portal"
git branch -M main
git remote add origin https://github.com/<your-username>/dcs-grade-portal.git
git push -u origin main
```

Anyone who clones the repository copies `config/config.example.php` to `config/config.php` and adds their own credentials.

---

## How to use (registrar workflow)

1. **Settings**: set the active School Year (e.g. `2025-2026`) and Semester.
2. **Students**: register a student (ID `YYYY-NNNNN`, names, sex, course, year, section). The password is their last name.
3. **Enrollment**: enroll the student in the term and tick **Load subjects from prospectus**.
4. **Class Schedules**: enter Time / Days / Room for the section's subjects (these appear on the printout).
5. **Grade Encoding**: pick SY → Sem → Course → Section → Subject and type the grades, or open a student's enrollment and encode all their subjects.
6. Students log in to view their grades and print the **Report of Grades**. Admins can print any student's report from the Enrollment page.

---

## Screenshots

Add images to `docs/screenshots/` and they will show here:

| Student login | Student dashboard |
|---|---|
| ![Login](docs/screenshots/login.png) | ![Dashboard](docs/screenshots/student-dashboard.png) |

| Grade history | Report of Grades (print) |
|---|---|
| ![History](docs/screenshots/grade-history.png) | ![Print](docs/screenshots/report-of-grades.png) |

| Admin dashboard | Grade encoding |
|---|---|
| ![Admin](docs/screenshots/admin-dashboard.png) | ![Grades](docs/screenshots/grade-encoding.png) |

---

## Tech notes

- PHP 8.0+ with the `pdo_mysql` and `mbstring` extensions (both are on by default on InfinityFree and XAMPP)
- The print layout uses `@page { size: A4; margin: 12mm; }` and `window.print()`, with no PDF library
- Animations respect `prefers-reduced-motion`
- Grade inputs use `type="text" inputmode="decimal"` (numeric keypad on phones). Browsers do not expose the half-typed text of a `type="number"` field, which makes it impossible to block keystrokes like `1.25` or `5.1` as they are typed

© North Eastern Mindanao State University – Cantilan Campus · Department of Computer Studies
