EDUTRUST - UPGRADED WEB DESIGN & DEVELOPMENT PROJECT (POSTGRESQL)
==================================================================

TECH STACK INCLUDED:
- HTML5 & CSS3 (Custom styling + responsive layout)
- Bootstrap 5.3.3 & Bootstrap Icons
- JavaScript & jQuery 3.7.1 (AJAX live search, real-time polling, Toast notifications)
- PHP 8.x with PDO (pgsql) + CSRF protection + password_hash / password_verify
- PostgreSQL 13+ (Relational tables, CHECK constraints, Triggers, Views, Indexes)

STEP-BY-STEP POSTGRESQL SETUP:
1. Install PostgreSQL and ensure the PostgreSQL service is running on port 5432.
2. Open pgAdmin 4 or psql terminal.
3. Create database:
      CREATE DATABASE edutrust_db;
4. Connect to edutrust_db and run:
      database/edutrust_pg.sql
   (In psql: \c edutrust_db  then  \i database/edutrust_pg.sql)
5. Update credentials in config/database.php if your PostgreSQL username/password differs.
6. Place the project folder inside your PHP server root (e.g., C:\xampp\htdocs\EduTrust_PostgreSQL_Upgraded\)
   and ensure extension=pdo_pgsql and extension=pgsql are enabled in php.ini.
7. Open in browser:
      http://localhost/EduTrust_PostgreSQL_Upgraded/

DEMO ACCOUNTS (Password for all: password):
- Admin:   admin@edutrust.test
- Owner:   owner@edutrust.test
- Student: student@edutrust.test
