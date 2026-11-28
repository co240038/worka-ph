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

### Prerequisites

- PHP 8.0 or later with the MySQLi extension enabled.
- MySQL 8 or MariaDB 10.6 or later.
- The MySQL command-line client.
- Internet access in the browser for Tailwind CSS CDN styles.

### 1. Initialize the database

Choose a local database user with permission to create the `worka_ph` database, or run the import with an administrator account. From the project root:

```sh
mysql -u root -p < worka_ph.sql
```

The script creates `worka_ph` (when it does not already exist), creates the application tables and rating trigger, and seeds the default job categories. It does not create demo accounts or job listings.

For a database reset in a disposable local environment, drop and recreate it before importing:

```sh
mysql -u root -p -e "DROP DATABASE IF EXISTS worka_ph;"
mysql -u root -p < worka_ph.sql
```

Do not run the reset command against a database containing work you need to keep.

### 2. Configure the connection

The application reads `DB_HOST`, `DB_USER`, `DB_PASS`, `DB_NAME`, and optional `DB_PORT` environment variables. It falls back to `localhost`, `root`, an empty password, `worka_ph`, and port `3306` for a minimal local setup.

PowerShell, using placeholders rather than checked-in credentials:

```powershell
$env:DB_HOST = "127.0.0.1"
$env:DB_USER = "worka_local"
$env:DB_PASS = "replace-with-a-local-password"
$env:DB_NAME = "worka_ph"
```

macOS/Linux shells:

```sh
export DB_HOST=127.0.0.1
export DB_USER=worka_local
export DB_PASS='replace-with-a-local-password'
export DB_NAME=worka_ph
```

Environment variables apply to the PHP process. Never commit real credentials or put secrets in a shell command that will be shared.

### 3. Start the application

From the project root:

```sh
php -S 127.0.0.1:8000
```

Open <http://127.0.0.1:8000>. On Windows, PowerShell can run the PHP command directly when PHP is on `PATH`.

## Database and CI verification

The schema import can be smoke-tested against MariaDB:

```sh
mysql -u root -p -e "DROP DATABASE IF EXISTS worka_ph;"
mysql -u root -p < worka_ph.sql
mysql -u root -p -e "USE worka_ph; SHOW TABLES;"
```

GitHub Actions runs PHP syntax checks and imports `worka_ph.sql` into a disposable MariaDB service. It does not require application credentials or expose database secrets.

## Scope and limitations

This is an academic project prototype, not a production-ready employment service. The proposal notes that the platform requires internet access and does not provide in-app payments or formal background checks. Review and harden the application before any public deployment.

## Project credits

The March 2026 proposal credits the following team members and roles:

- Angela H. Aquino - Website Tester
- Kennett David B. Lao - Project Manager
- Khayr T. Majid - Backend Developer
- Shabib Ahmad H. Masillam - Timeline Keeper and UI/UX Designer

The proposal identifies the project as coursework for Server-Side Scripting, BSCS-II, at ALMA Tech.

## License

No license is currently specified. Public availability of this repository does not grant permission to reuse or redistribute the project; rights remain with the project contributors unless they add a license.
