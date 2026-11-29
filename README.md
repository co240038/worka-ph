# WORKA PH - Job Matching Platform

WORKA PH is a PHP and MySQL web application that connects skilled and vocational workers with employers in Zamboanga City, Philippines. The project is designed around local job discovery, worker profiles, and direct applications.

The project proposal describes WORKA PH as a response to barriers faced by workers who depend on informal job-search channels and aligns the project with UN Sustainable Development Goal 8: Decent Work and Economic Growth.

## Features

- Separate registration and login flows for job seekers and employers.
- Job seeker profiles with skills, location, barangay, and ratings.
- Employer job postings with categories, pay, location, and optional closing dates.
- Job feed filters for categories and barangays.
- Job applications with employer review and accept/reject actions.
- Employer ratings and written reviews for workers, with average ratings maintained by a database trigger.

## Technology

- PHP 8.0 or later
- MySQL or a compatible MariaDB server
- PHP MySQLi extension (including `mysqlnd` for `mysqli_stmt::get_result()`)
- HTML, CSS, and Tailwind CSS loaded from its CDN

## Local setup

1. Install PHP, enable the MySQLi extension, and start a MySQL-compatible database server.
2. From the project root, import the schema and initial job categories:

   ```sh
   mysql -u root -p < worka_ph.sql
   ```

3. Update the database constants in `includes/db.php` to match your local database host, username, password, and database name. The checked-in `root`/blank-password values are local-development placeholders; do not use them for a deployed database.
4. Start PHP's built-in development server from the project root:

   ```sh
   php -S 127.0.0.1:8000
   ```

5. Open <http://127.0.0.1:8000> in a browser.

The schema creates the `worka_ph` database and seeds job categories. It does not create sample accounts or job listings. Tailwind is loaded from a CDN, so the browser needs internet access to load those styles.

## Scope and limitations

This is an academic project prototype, not a production-ready employment service. The proposal notes that the platform requires internet access and does not provide in-app payments or formal background checks. Review and harden the application before any public deployment.

## Project credits

### Historical March 2026 proposal credits

The March 2026 proposal credits the following team members and roles:

- Angela H. Aquino - Website Tester
- Kennett David B. Lao - Project Manager
- Khayr T. Majid - Backend Developer
- Shabib Ahmad H. Masillam - Timeline Keeper and UI/UX Designer

The proposal identifies the project as coursework for Server-Side Scripting, BSCS-II, at ALMA Tech.

### Actual team roles

- Angela H. Aquino - Project Leader, Project Manager, Full-stack Developer, and Website Tester
- Kennett David B. Lao - UI/UX Designer
- Khayr T. Majid - UI/UX Designer
- Shabib Ahmad H. Masillam - Full-stack Developer

## License

No license is currently specified. Public availability of this repository does not grant permission to reuse or redistribute the project; rights remain with the project contributors unless they add a license.
