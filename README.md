# NDK Local Job Platform

NDK Local Job Platform is a Laravel and Vue web application for job seekers, employers, and administrators. It supports job search and applications, employer listing management, candidate search, messaging, reviews, moderation, and manual billing workflows.

## Requirements

- PHP 8.2 or newer, with required Laravel extensions including PDO SQLite and `mbstring`
- Composer
- Node.js 20.19 or newer, or 22.12 or newer, and npm

## Run the application locally

Run these commands from the project root after extracting the ZIP.

### 1. Install PHP dependencies

```bash
composer install
```

### 2. Create the local environment file

macOS or Linux:

```bash
cp .env.example .env
```

Windows PowerShell:

```powershell
Copy-Item .env.example .env
```

The sample environment uses SQLite. Keep `DB_CONNECTION=sqlite`. The application uses `database/database.sqlite` by default; `DB_DATABASE` can be left unset.

### 3. Create the SQLite database and application key

```bash
php -r "file_exists('database/database.sqlite') || touch('database/database.sqlite');"
php artisan key:generate
```

### 4. Create the database tables and standard seed data

```bash
php artisan migrate --seed
```

This runs the database migrations and the standard seeder, which adds location and billing catalog data. Job-seeker and employer accounts can be registered through the application.

### 5. Install and build the frontend

```bash
npm ci
npm run build
```

### 6. Create an administrator account

```bash
php artisan admin:create
```

Follow the prompts. The administrator password must contain at least 12 characters. Sign in at `/admin/login`.

### 7. Start the web server

```bash
php artisan serve
```

Open [http://127.0.0.1:8000](http://127.0.0.1:8000). Register job-seeker and employer accounts at `/register`. Do not use real payment details; billing in this project uses manually submitted transfer evidence and administrator review.

### Optional: load fictional demonstration records

To add sample companies and job listings:

```bash
php artisan db:seed --class=DemoMarketplaceSeeder
```

To add sample job-seeker profiles:

```bash
php artisan db:seed --class=DemoJobSeekersSeeder
```

These seeders create fictional records for display and testing. They do not provide usable login credentials for the demo accounts.

### Optional: run the automated tests

```bash
php artisan test
```

The PHPUnit configuration uses an in-memory SQLite database. These tests do not verify MySQL compatibility.

### Troubleshooting

- If Laravel reports that the SQLite database file is missing, repeat step 3 and then run `php artisan migrate --seed`.
- If frontend assets are missing, run `npm ci` followed by `npm run build`.
- The sample environment writes mail to the application log instead of sending email. Check `storage/logs/laravel.log` when testing password-reset email behavior.
- If queued jobs need to be processed, start a second terminal in the project root and run `php artisan queue:work`.


