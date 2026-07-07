# AUW Health & Wellness Center Management System

A professional **Healthcare Management System** developed for the **Asian University for Women (AUW)** to digitize and streamline campus healthcare services. The system enables efficient management of appointments, patient records, prescriptions, inventory, and administrative operations through a secure, role-based web application.

---

## Overview

The AUW Health & Wellness Center Management System provides an integrated platform for healthcare professionals, administrators, and students. It replaces manual workflows with a centralized digital solution, improving operational efficiency, data accessibility, and patient care.

---

## Key Features

### Authentication & Authorization
- Secure user authentication
- Role-based access control (RBAC)
- Separate dashboards for Administrators, Doctors, Nurses, and Students
- Session management and access protection

### Appointment Management
- Appointment booking and scheduling
- Appointment status tracking
- Patient queue management

### Electronic Medical Records
- Patient medical history
- Clinical notes and diagnoses
- Treatment records
- Secure record management

### Prescription Management
- Prescription creation and management
- Prescription history
- Medication tracking

### Inventory Management
- Medicine inventory
- Medical supplies management
- Equipment tracking
- Stock monitoring

### Administrative Dashboard
- User management
- Healthcare activity monitoring
- System overview
- Record management

### User Interface
- Responsive design
- Mobile-friendly layout
- Clean and intuitive user experience
- Bootstrap-based frontend

---

## Technology Stack

| Technology | Purpose |
|------------|---------|
| PHP | Backend Development |
| MySQL / MariaDB | Relational Database |
| PDO | Secure Database Access |
| HTML5 | Markup |
| CSS3 | Styling |
| Bootstrap | Responsive User Interface |
| JavaScript | Client-side Functionality |

---

## Project Structure

```
AUW-Health-Wellness-System/
│
├── index.php
├── login.php
├── register.php
├── config.php
│
├── admin_dashboard.php
├── doctor_dashboard.php
├── nurse_dashboard.php
├── student_dashboard.php
│
├── appointments.php
├── medical_records.php
├── prescriptions.php
├── inventory.php
│
├── assets/
│   ├── css/
│   ├── js/
│   └── images/
│
└── hwc_managment_system (8).sql
```

---

## Installation

### Prerequisites

- PHP 8.x or later
- MySQL / MariaDB
- Apache Web Server
- XAMPP (recommended)

### Setup

1. Clone the repository.

```bash
git clone https://github.com/your-username/AUW-Health-Wellness-System.git
```

2. Move the project folder to your web server directory.

```
C:\xampp\htdocs\
```

3. Create a database named:

```sql
HWC_Management_System
```

4. Import the provided SQL file:

```
hwc_managment_system (8).sql
```

5. Configure the database connection inside:

```
config.php
```

6. Start Apache and MySQL.

7. Open the application:

```
http://localhost/hwc_managment_system/
```

---

## User Roles

- Administrator
- Doctor
- Nurse
- Student

Each user role is provided with dedicated functionality and permission-based access to the system.

---

## Core Modules

- Authentication & Authorization
- Appointment Management
- Electronic Medical Records
- Prescription Management
- Inventory Management
- User Management
- Administrative Dashboard

---

## Future Enhancements

- Email notifications
- SMS appointment reminders
- Digital medical reports (PDF)
- REST API integration
- Analytics dashboard
- Audit logging
- Multi-language support

---

## Project Status

Completed and ready for local deployment. The system can be extended with additional healthcare modules and integrations based on institutional requirements.

---

## Author

**Developed by Zakia Rahimi**

---

## License

This project is intended for educational, academic, and software development purposes.
