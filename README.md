# EventHub

A campus event management system for Independent University, Bangladesh.
Group project for Web Application & Internet.

**Team:** Irtesham Hossain (2420891) · Maliha Rahman (2420913) · Md. Noman Paloan (2420957)

Built with PHP 8, MySQL, JavaScript (Fetch API) and Bootstrap on XAMPP.

---

## 1. Run it on XAMPP

1. Copy the `eventhub` folder to `C:\xampp\htdocs\eventhub`.
2. Start **Apache** and **MySQL** in the XAMPP control panel.
3. Open <http://localhost/phpmyadmin> → **Import** → choose `database/eventhub.sql` → **Go**.
4. Open <http://localhost/eventhub>.

Demo accounts (password for all: `password123`):

| Role | Email |
|---|---|
| Student | 2420913@iub.edu.bd (also 2420891@…, 2420957@…) |
| Organizer | cseclub@iub.edu.bd · robotics@iub.edu.bd · careerclub@iub.edu.bd |
| Approver | advisor@iub.edu.bd · dosa@iub.edu.bd · security@iub.edu.bd · facilities@iub.edu.bd |
| Admin | admin@iub.edu.bd |

The demo dates are relative to the day you import, so re-import the SQL file
before a demo to get fresh upcoming events.

**Already imported an older copy?** Import `database/upgrade_online_workshops.sql` once
to add features 9–11 without losing data (or re-import `eventhub.sql` for fresh demo data).

If the folder is not `htdocs/eventhub`, copy `config/config.local.example.php` to
`config/config.local.php` and set `BASE_URL`.

Optional: schedule `php C:\xampp\htdocs\eventhub\cron\jobs.php` every 15 minutes in
Windows Task Scheduler. Without it, the same jobs run on page loads at most every 5 minutes.

---

## 2. What is new

Today a club event runs on paper signatures, Facebook posts, a Google Form and a
paper sign-in sheet. EventHub joins those steps into one loop where each step
feeds the next:

**class routines decide the time → the room is checked and held → approvals are routed
by rules → past turnout sets the registration limit → a live code proves who came →
those check-ins correct the forecast and build each student's record.**

Every feature has a backend process. None of them just saves a form and shows it back.

---

## 3. The features (Input → Processing → Storage → Output)

| # | Feature | Owner | Input | Processing | Storage | Output |
|---|---|---|---|---|---|---|
| 1 | Rule-routed approval chain | Irtesham | Draft event (guest?, seats, end time, type) | Pre-checks; rules table tested with a fixed operator list; one step pending at a time with a deadline; reminder when overdue, escalation to admin 24 h later | `approval_rules`, `approval_steps`, `notifications` | Route, approver queue, status |
| 2 | Venue clash guard | Irtesham | Room, date, times, seats | Overlap test with setup buffer; best fit = smallest free room that fits; save inside a transaction with `SELECT … FOR UPDATE` | `venues`, `events` | Free / clash with the booked event, ranked rooms |
| 5 | Turnout forecast and waitlist | Irtesham | Category, seats; register/cancel | Show-up rate from past check-ins (fallback 0.70); limit = min(seats ÷ rate, seats × 1.4); locked count decides registered or waitlisted; cancellation promotes the earliest waitlisted | `events.reg_limit`, `registrations` | Expected turnout, limit, waitlist position |
| 3 | Best-time finder | Maliha | Audience (dept, semesters), length, seats | Slide a window over each working day; free students = total − enrolment of sections with a class overlapping it; skip weekends and exam days; rank, then check a room | `sections`, `class_sessions`, `exam_blocks` | Heatmap, top 3 slots with a room |
| 4 | Fair volunteer roster | Maliha | Shifts, who is available | Hardest shifts first; each place to the free volunteer with the fewest hours; no overlapping shifts | `shifts`, `shift_offers`, `shift_assignments` | Filled/needed, open places, hours spread |
| 8 | Explained recommendations | Maliha | Student's dept, semester, routine, past check-ins | Score each upcoming event with visible rules (dept +3, past category +2 each, free time +3 / class −2, this week +1, full −1); best rule is the reason | reads only | Top picks with a reason |
| 6 | Rotating-code check-in | Noman | Organizer opens check-in; student types the code | Code = HMAC-SHA256(event secret, 30-second window) as 6 characters; current or previous window accepted; registered or rostered only; once each; 5 wrong tries per minute | `events.checkin_secret`, `checkins` | Live code and countdown, live count |
| 7 | Verified record and certificates | Noman | Check-ins when check-in closes | Hours from event length (participants) or shift length (volunteers); unique code per certificate; per-category caps | `certificates` | Verified hours, timeline, public code check |
| 9 | Workshop materials | – | Files (slides, code, PDFs) or links; who may open each: everyone with a place, or attendees only | Type and size checks; saved under a random name in a folder the web server refuses to serve; every download checks registration / attendance; sent as an attachment with a fixed type | `event_materials`, `uploads/materials/` | Materials per event with lock reasons, download counts, student notifications |
| 10 | Certificate evaluation | – | Rule per event (check-in only, or review with minimum attendance % and pass mark); quiz scores typed or pasted; per-person Approve / Hold back | Attendance % from minutes in the online room (or check-in); first matching rule gives the verdict with a plain reason; issue to everyone eligible; revoke | `cert_reviews`, `events.cert_rule…`, `certificates` | Who qualifies and why, issued codes, students see their status |
| 11 | Online workshops in EventHub | – | Event marked Online; YouTube live link, Jitsi video call or Zoom/Meet link | Room opens 15 min before the start for people with a place; a beat every 30 s while the video plays / the call is joined adds only time inside the event; first counted minute = check-in; chat with rate limit; signed Jitsi room and JaaS JWT | `events.mode…`, `online_attendance`, `live_messages` | Live room with stream, chat, materials; host sees who is there and for how long |

---

## 4. REST API

All answers are JSON. POST, PUT and DELETE need the CSRF token in the `X-CSRF-Token`
header (`assets/js/api.js` adds it). Status codes: 200, 201, 401, 403, 404, 405, 409, 419, 422, 429.

| Endpoint | Methods | Feature | Owner |
|---|---|---|---|
| `api/events.php` | GET, POST, PUT, DELETE | events CRUD, uses 2 and 5 | Irtesham |
| `api/venues.php` | GET (+ `?suggest=1`), POST, PUT, DELETE | 2 | Irtesham |
| `api/rules.php` | GET, POST, PUT, DELETE | 1 | Irtesham |
| `api/approvals.php` | GET, POST (submit, decide) | 1 | Irtesham |
| `api/registrations.php` | GET, POST, DELETE | 5 | Irtesham |
| `api/timefinder.php` | GET (+ `?week=1`) | 3 | Maliha |
| `api/roster.php` | GET, POST, DELETE | 4 | Maliha |
| `api/recommend.php` | GET | 8 | Maliha |
| `api/routines.php` | GET, POST, DELETE | data for 3 | Maliha |
| `api/checkin.php` | GET, POST | 6 | Noman |
| `api/records.php` | GET (+ public `?code=`) | 7 | Noman |
| `api/notifications.php` | GET, POST | – | Noman |
| `api/materials.php` | GET (+ `?download=`, `?mine=1`), POST (multipart), PUT, DELETE | 9 | – |
| `api/certificates.php` | GET, PUT, POST (review, scores, issue, revoke) | 10 | – |
| `api/live.php` | GET, POST (beat, say, setup) | 11 | – |

Watch it in the viva: browser DevTools → **Network** → **Fetch/XHR**.

---

## 5. Folder layout

```
eventhub/
├── index.php login.php register.php logout.php verify.php
├── config/            settings and the PDO connection
├── includes/
│   ├── init.php       loaded first everywhere; loads every feature file
│   ├── functions.php  escaping, CSRF, time helpers, event_row(), notify()
│   ├── auth.php       login, sessions, roles
│   ├── api.php        JSON answers, status codes, CSRF header check
│   ├── layout.php     page shell and menu per role
│   └── features/      one file per feature: the processing lives here
├── api/               REST endpoints (JSON only)
├── student/ organizer/ approver/ admin/   pages per role
├── live.php           online workshop room (feature 11)
├── uploads/           workshop files (feature 9); .htaccess blocks direct access
├── assets/css/app.css design system
├── assets/js/         api.js (fetch), ui.js (safe DOM builder), one file per page
├── cron/jobs.php      reminders, escalations, closing past events
├── database/eventhub.sql   (+ upgrade_online_workshops.sql for older databases)
└── docs/              team split, test cases
```

---

## 6. Security

- Prepared statements for every query; PDO emulation off.
- Passwords with bcrypt (`password_hash`).
- CSRF token on every form and every API write.
- Role check on every page (`require_role`) and endpoint (`api_require_role`), plus ownership
  checks (an organizer only touches their own events, an advisor only their clubs).
- Output escaped with `e()` in PHP and `textContent` in JavaScript, never `innerHTML`.
- Check-in codes are HMAC-signed and expire in 30 seconds; wrong codes are rate-limited.
- Session ID regenerated on login.
- Uploaded files: allowed types only, size limit, random names without extensions, a folder
  the web server will not serve, and downloads only through an access check (sent as attachments, `nosniff`).
- Certificates: `certificate.php?code=` prints an A4 certificate in the club's name with a QR code
  that opens `verify.php` for that code (no signatures: it is digitally issued). The QR is drawn in the browser (`assets/vendor/qrcode`, MIT),
  so the code is never sent to an outside QR service. A revoked code stops verifying.
- Online rooms: only people with a place can enter; Jitsi room names are signed with the event secret.

---

## 7. Online workshops: choosing how to stream

| Option | Cost | Audience | Attendance measured | Setup |
|---|---|---|---|---|
| **YouTube live stream** (default) | Free | Any size | Yes, while the embedded video plays | Start an *Unlisted* live stream on YouTube, paste its link in the live room |
| **Jitsi video call** | JaaS free for up to 25 users a month, or your own Jitsi server | Small groups | Yes, while in the call | Set `JITSI_DOMAIN` (+ `JAAS_*` for JaaS) in `config.local.php` |
| **Zoom / Meet / Teams link** | Depends on the service | Any | No: show the check-in screen in the call so students check in with the code | Paste the meeting link |

`meet.jit.si` (the public Jitsi server) no longer allows being embedded in other sites, so Jitsi
is off until a JaaS account or your own server is configured. Online events default to the
"review first" certificate rule with 75% attendance; change it on the **Certificates** page.
