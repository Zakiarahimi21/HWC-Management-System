# AUW Health & Wellness Center Management System

A PHP-based web application for managing student health services, appointments, inventory, prescriptions, medical records, and administrative workflows for the AUW Health & Wellness Center.

## Features

- Secure authentication and role-based access for admins, doctors, nurses, and students
- Appointment scheduling and patient management
- Medical record and prescription handling
- Inventory management for medicines, supplies, and equipment
- Admin dashboards for monitoring records and system activity
- Responsive web interface for desktop and mobile use

## Technology Stack

- PHP
- MySQL / MariaDB
- PDO for database access
- Bootstrap and custom CSS for the user interface

## Project Structure

- `index.php` – public landing page
- `login.php` / `register.php` – authentication pages
- `admin_dashboard.php`, `doctor_dashboard.php`, `nurse_dashboard.php`, `student_dashboard.php` – role-based dashboards
- `appointments.php`, `medical_records.php`, `prescriptions.php`, `inventory.php` – core system modules
- `config.php` – database configuration
- `hwc_managment_system (8).sql` – database schema backup

## Setup Instructions

1. Install XAMPP or a similar local PHP + MySQL environment.
2. Place this project in the web root, for example:
   - `C:/xampp/htdocs/hwc_managment_system`
3. Create a MySQL database named `hwc_managment_system`.
4. Import the SQL file:
   - `hwc_managment_system (8).sql`
5. Update database credentials in `config.php` if needed.
6. Start Apache and MySQL from XAMPP.
7. Open the application in your browser:
   - `http://localhost/hwc_managment_system/`

## Default Access

The system is intended to be configured with user accounts created through the registration and admin management flow. Admin access can be granted through the database or the admin management interface after setup.

## Notes

This project was developed as a campus health management system and is ready for local deployment and further extension.

## License

This project is available for educational and development purposes.
