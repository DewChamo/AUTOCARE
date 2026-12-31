# AutoCare AI — Smart Car Service Booking System

**Course:** IS1209 Agile Scrum Group Project  
**Group:** Group 02  
**Tech Stack:** HTML, CSS, PHP (XAMPP / Apache), MySQL, Python (Google Gemini API)  
**Repository:** [Group-02-Smart-Car-Service-Booking](https://github.com/DewChamo/Group-02-Smart-Car-Service-Booking)

## Overview
AutoCare AI is a web-based smart car service booking platform that allows vehicle owners to manage car profiles, get AI-powered service recommendations, book conflict-free service time slots, and receive live service status updates alongside an Admin Dashboard for service center staff.

## Team Members (Group 02)
| Member | Focus Area |
| :--- | :--- |
| D.C. Samarakoon | Product Owner & Documentation |
| N.V.O. Madhubhashani | Scrum Master & QA Testing |
| Y.C. Kandamby | AI Integration & Documentation |
| M.R.K. Fernando | Frontend / UI Design |
| M.N.F. Rizani | Backend & Database Integration |
| C.I.V. Kuruppu | Booking Logic, Notifications & Admin Panel |

## Key Features
* **Authentication & Role Management:** Customer and admin registration/login using PHP sessions and `password_hash()`.
* **Car Profile Management:** Add and delete vehicle profiles with make, model, year, mileage, driving habits, and last service history.
* **AI Service Recommendations:** `ai_recommend.py` analyzes vehicle details via the Google Gemini API (`gemini-2.0-flash`) with a built-in rule-based fallback so recommendations keep working offline or without an API key.
* **Time-Slot Booking & Double-Booking Prevention:** Interactive date-based slot availability showing green (Available) and red (Booked) slots, enforced by both PHP validation and a MySQL `UNIQUE KEY` constraint on `(booking_date, time_slot)`.
* **Admin Dashboard & Live Notifications:** Admins track booking metrics (`Total`, `Pending`, `In Progress`, `Ready`) and update appointment statuses, automatically creating real-time notifications on the customer dashboard.

## Included Service Packages
| Package | Duration | Price (LKR) |
| :--- | :--- | ---: |
| Basic Oil Change | 1 Hour | 8,500.00 |
| Full Engine Check-up & Service | 3 Hours | 22,000.00 |
| Tire Rotation & Alignment | 1.5 Hours | 6,500.00 |
| Brake & Suspension Inspection | 2 Hours | 12,000.00 |

## Project Structure
```text
smart_car_service/
├── database.sql        # MySQL schema & sample service packages
├── db.php              # Database connection & session initialization
├── index.php           # Entry redirect (Login / Dashboard / Admin)
├── style.css           # Shared UI styling
├── register.php        # User registration
├── login.php           # Customer & Admin login
├── logout.php          # Session logout
├── dashboard.php       # Car profiles, AI recommendations & live notifications
├── book_service.php    # Service booking & live slot availability
├── admin.php           # Admin stats, status management & customer overview
└── ai_recommend.py     # Python Gemini AI recommendation engine with fallback
```

## Local Setup (XAMPP)
1. Copy the `smart_car_service` folder into `C:\xampp\htdocs\`.
2. Start **Apache** and **MySQL** in the XAMPP Control Panel.
3. Open `http://localhost/phpmyadmin`, go to the **SQL** tab, paste the contents of `database.sql`, and click **Go** to create `smart_car_db`.
4. *(Optional)* Replace `"YOUR_GEMINI_API_KEY"` in `ai_recommend.py` with a valid Google Gemini API key from Google AI Studio. Without a key, the rule-based fallback runs automatically.
5. Open `http://localhost/smart_car_service/` in your browser to register and sign in.
6. To create an admin account, register a normal user first and run this query in phpMyAdmin:
   ```sql
   UPDATE users SET role = 'admin' WHERE email = 'admin@autocare.lk';
   ```

## Security Note
Keep `API_KEY = "YOUR_GEMINI_API_KEY"` as a placeholder before pushing changes to GitHub so no personal API keys are exposed publicly.
