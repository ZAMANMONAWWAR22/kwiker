# Kwiker — Implementation Plan

## Reference Images Analysed
| File | Contents |
|---|---|
| `reference/admin.png` | Admin dashboard step-by-step (12 screens) |
| `reference/admin2.png` | Admin dashboard actual app screenshots + Filters panel |
| `reference/user.png` | Seeker portal — 9-screen booking flow |
| `reference/technician.png` | Technician portal — 8-screen job management flow |
| `reference/app.png` | Payment flow overview: **User → Admin → Technician** |

## Payment Flow (from app.png)
- User pays **directly to Admin** (not to Technician)
- Admin manages payments and assigns payout to Technician
- `earnings` table already tracks: `total_amount`, `platform_fee`, `technician_payout`

---

## What's Already Done ✅
| File | Description |
|---|---|
| `kwiker.sql` | Unified `users` (role column) + `technicians` + `seeks` + `bookings` + `earnings` + `reviews` + `coupons` + `cities` schema with 50-booking sample data |
| `login.php` | Shared login page for Admin / Seeker / Technician (role tabs) |
| `config/db.php` | PDO MySQL connection |
| `config/auth.php` | Session helpers: `requireAdmin()`, `requireUser()`, `requireTechnician()` |
| `admin/dashboard.php` | Full admin dashboard — 12 sections, Chart.js charts |
| `admin/logout.php` | Session destroy + redirect |
| `assets/css/admin.css` | Admin dashboard styles (CSS variables, responsive) |
| `assets/css/login.css` | Login page styles |
| `assets/js/dashboard.js` | Chart.js initialisation (reads `window.KWIKER_DATA`) |

---

## Phase 1 — Shared Infrastructure
> Reused by all three portals.

| Step | File | Description |
|---|---|---|
| 1.1 | `kwiker.sql` — ADD tables | Add `notifications` and `booking_timeline` tables |
| 1.2 | `includes/admin-sidebar.php` | Extract sidebar from `admin/dashboard.php` into reusable include |
| 1.3 | `includes/admin-header.php` | Extract top header into reusable include |
| 1.4 | `assets/css/seeker.css` | Seeker portal styles (mobile-first, same blue theme) |
| 1.5 | `assets/css/technician.css` | Technician portal styles |

### New SQL Tables (Step 1.1)

**`booking_timeline`** — one row per status change, powers the 5-step Track Booking stepper
```sql
id, booking_id, status, note, changed_by_user_id, created_at
```

**`notifications`** — alerts for technicians and seekers
```sql
id, user_id, title, body, type, reference_id, is_read, created_at
```

---

## Phase 2 — Admin Secondary Pages
> All pages share sidebar/header from Phase 1. All include the Filters panel (from `admin2.png`).

| Step | File | Screens from Reference |
|---|---|---|
| 2.1 | `admin/bookings.php` | Bookings list table + **Filters panel** (Date Range, Category, Technician, Status, Payment Mode) + assign technician inline |
| 2.2 | `admin/technicians.php` | Technicians list — name, rating, jobs, earnings, city, status toggle (active / blocked) |
| 2.3 | `admin/users.php` | Seekers list — name, phone, city, bookings count, status toggle |
| 2.4 | `admin/services.php` | Service categories + services CRUD (add / edit / delete) |
| 2.5 | `admin/earnings.php` | Earnings page — platform fee vs. technician payout, date-range filter, per-booking breakdown |
| 2.6 | `admin/reviews.php` | Reviews list — booking, seeker, technician, star rating, comment |
| 2.7 | `admin/coupons.php` | Coupon CRUD — add / edit / expire, usage stats |
| 2.8 | `admin/reports.php` | Printable / exportable summary: bookings, revenue, top techs by period |

---

## Phase 3 — Seeker Portal
> Follows the exact 9-screen flow from `reference/user.png`.

| Step | File | Screen from Reference |
|---|---|---|
| 3.1 | `seeker/dashboard.php` | **Home** — "Hi, Rahul", search bar, Popular Services grid (AC / Fridge / WM / TV icons), "Why Choose Kwiker" trust badges, recent bookings strip |
| 3.2 | `seeker/book/step1-appliance.php` | **Select Appliance** — full icon grid of all service categories |
| 3.3 | `seeker/book/step2-issue.php` | **Describe Issue** — checkboxes for sub-issues of selected category + free-text details textarea |
| 3.4 | `seeker/book/step3-datetime.php` | **Select Date & Time** — month calendar (JS) + time slot buttons |
| 3.5 | `seeker/book/step4-technicians.php` | **Available Technicians** — filtered by category + city + date, shows rating / jobs / rate, "Book" button |
| 3.6 | `seeker/book/step5-confirm.php` | **Booking Confirmed** — success card, booking number, service / tech / date summary, "Track Booking" CTA |
| 3.7 | `seeker/bookings.php` | **My Bookings** — list with status badges (Completed / In Progress / Pending / Cancelled) and amounts |
| 3.8 | `seeker/track.php` | **Track Booking** — 5-step progress stepper (Confirmed → Assigned → On the Way → In Progress → Completed), technician card, Call button |
| 3.9 | `seeker/profile.php` | **Profile** — name, phone, city, address, change password, logout |

**Booking session state** (`$_SESSION['booking']`):
```
step1: category_id
step2: service_id, issue_notes
step3: scheduled_date, time_slot
step4: technician_id
step5: insert → bookings table, clear session
```

---

## Phase 4 — Technician Portal
> Follows the 8-screen flow from `reference/technician.png`.

| Step | File | Screen from Reference |
|---|---|---|
| 4.1 | `technician/dashboard.php` | **Home** — "Hi, Ravi", today's stat pills (New / In Progress / Completed / Total), earnings today, Today's Jobs list |
| 4.2 | `technician/jobs.php` | **My Jobs** — tab filter (All / New / In Progress / Completed / Cancelled), job cards |
| 4.3 | `technician/job-detail.php` | **Job Detail** — customer name / phone, service + sub-issue, address, amount, "Start Job" / "Reschedule" buttons, digital signature pad |
| 4.4 | `technician/job-inprogress.php` | **In Progress** — live JS timer, customer / service summary, payment amount, "Complete Job" button |
| 4.5 | `technician/earnings.php` | **Earnings** — today / this month totals, area chart, date-wise earnings list |
| 4.6 | `technician/notifications.php` | **Notifications** — new booking assigned, job status changes, profile alerts |
| 4.7 | `technician/profile.php` | **Profile** — name, phone, category, city, rating display, avatar upload |

---

## Phase 5 — AJAX API Endpoints
> Called by JS in seeker and technician portals.

| Step | File | Method | Used By |
|---|---|---|---|
| 5.1 | `api/available-technicians.php` | GET | Seeker step 4 — category + city + date → JSON list of technicians |
| 5.2 | `api/create-booking.php` | POST | Seeker step 5 — full booking data → inserts row, returns `booking_no` |
| 5.3 | `api/update-job-status.php` | POST | Technician — `booking_id` + new status → updates booking + inserts `booking_timeline` row + fires notification |
| 5.4 | `api/booking-track.php` | GET | Seeker track page — `booking_no` → returns timeline steps + technician info |
| 5.5 | `api/mark-notification-read.php` | POST | Technician — `notification_id` → marks read |

---

## Phase 6 — SQL Additions
> Add to `kwiker.sql` before building Phase 3/4.

```sql
-- booking_timeline: one row per status change
CREATE TABLE booking_timeline (
    id                  INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    booking_id          INT UNSIGNED NOT NULL,
    status              ENUM('pending','in_progress','completed','cancelled') NOT NULL,
    note                TEXT DEFAULT NULL,
    changed_by_user_id  INT UNSIGNED DEFAULT NULL,
    created_at          TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (booking_id)         REFERENCES bookings(id) ON DELETE CASCADE,
    FOREIGN KEY (changed_by_user_id) REFERENCES users(id)   ON DELETE SET NULL
);

-- notifications: push-style alerts
CREATE TABLE notifications (
    id           INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id      INT UNSIGNED NOT NULL,
    title        VARCHAR(150) NOT NULL,
    body         TEXT DEFAULT NULL,
    type         ENUM('booking','payment','system','review') DEFAULT 'booking',
    reference_id INT UNSIGNED DEFAULT NULL,
    is_read      TINYINT(1) DEFAULT 0,
    created_at   TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
);
```

---

## Execution Order (Recommended)
```
Phase 1  →  shared infrastructure (SQL additions + includes + CSS)
Phase 2  →  admin secondary pages (manage data before testing portals)
Phase 6  →  SQL additions (needed before seeker/tech portals)
Phase 5  →  API endpoints (needed by seeker/tech portals)
Phase 3  →  seeker portal
Phase 4  →  technician portal
```

Admin pages come first so you can manage bookings, assign technicians, and change statuses — all required to test the seeker and technician portals end-to-end.

---

## Directory Structure (Final)
```
kwiker/
├── plan.md
├── kwiker.sql
├── login.php
├── config/
│   ├── db.php
│   └── auth.php
├── includes/
│   ├── admin-sidebar.php       [Phase 1]
│   └── admin-header.php        [Phase 1]
├── admin/
│   ├── dashboard.php           ✅ done
│   ├── logout.php              ✅ done
│   ├── bookings.php            [Phase 2.1]
│   ├── technicians.php         [Phase 2.2]
│   ├── users.php               [Phase 2.3]
│   ├── services.php            [Phase 2.4]
│   ├── earnings.php            [Phase 2.5]
│   ├── reviews.php             [Phase 2.6]
│   ├── coupons.php             [Phase 2.7]
│   └── reports.php             [Phase 2.8]
├── seeker/
│   ├── dashboard.php           [Phase 3.1]
│   ├── bookings.php            [Phase 3.7]
│   ├── track.php               [Phase 3.8]
│   ├── profile.php             [Phase 3.9]
│   └── book/
│       ├── step1-appliance.php [Phase 3.2]
│       ├── step2-issue.php     [Phase 3.3]
│       ├── step3-datetime.php  [Phase 3.4]
│       ├── step4-technicians.php [Phase 3.5]
│       └── step5-confirm.php  [Phase 3.6]
├── technician/
│   ├── dashboard.php           [Phase 4.1]
│   ├── jobs.php                [Phase 4.2]
│   ├── job-detail.php          [Phase 4.3]
│   ├── job-inprogress.php      [Phase 4.4]
│   ├── earnings.php            [Phase 4.5]
│   ├── notifications.php       [Phase 4.6]
│   └── profile.php             [Phase 4.7]
├── api/
│   ├── available-technicians.php  [Phase 5.1]
│   ├── create-booking.php         [Phase 5.2]
│   ├── update-job-status.php      [Phase 5.3]
│   ├── booking-track.php          [Phase 5.4]
│   └── mark-notification-read.php [Phase 5.5]
├── assets/
│   ├── css/
│   │   ├── login.css           ✅ done
│   │   ├── admin.css           ✅ done
│   │   ├── seeker.css          [Phase 1.4]
│   │   └── technician.css      [Phase 1.5]
│   └── js/
│       └── dashboard.js        ✅ done
└── reference/
    ├── admin.png
    ├── admin2.png
    ├── user.png
    ├── technician.png
    └── app.png
```
