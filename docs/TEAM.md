# Who pushes what

Each member owns their files. **Only the owner edits a file**; ask the owner if you need a change.
That keeps merge conflicts away.

| | Irtesham Hossain (2420891) | Maliha Rahman (2420913) | Md. Noman Paloan (2420957) |
|---|---|---|---|
| **Features** | 1 Approval chain · 2 Venue clash guard · 5 Turnout forecast and waitlist | 3 Best-time finder · 4 Fair volunteer roster · 8 Recommendations | 6 Rotating-code check-in · 7 Verified record and certificates |
| **Course topic you lead** | API-based CRUD operation implementation | DOM manipulation and REST API consumption | CRUD operations using JavaScript and MySQL |
| **Branch** | `feature/irtesham` | `feature/maliha` | `feature/noman` |

## Irtesham: core + features 1, 2, 5

```
config/config.php  config/database.php  config/config.local.example.php
includes/init.php  includes/functions.php  includes/auth.php  includes/api.php
includes/features/approvals.php   includes/features/venues.php   includes/features/turnout.php
api/events.php  api/venues.php  api/rules.php  api/approvals.php  api/registrations.php
organizer/events.php  approver/queue.php  admin/setup.php
assets/js/api.js  assets/js/org-events.js  assets/js/approvals.js  assets/js/admin.js
cron/jobs.php  database/eventhub.sql  index.php  .gitignore  README.md
```

## Maliha: design + features 3, 4, 8

```
includes/layout.php  assets/css/app.css  assets/js/ui.js  assets/img/iub-campus.jpg
includes/features/timefinder.php  includes/features/roster.php  includes/features/recommend.php
api/timefinder.php  api/roster.php  api/recommend.php  api/routines.php
organizer/plan.php  organizer/roster.php  student/events.php
assets/js/plan.js  assets/js/roster.js  assets/js/student-events.js  assets/js/routines.js
```

## Noman: features 6, 7 + student and public pages

```
includes/features/checkin.php  includes/features/records.php
api/checkin.php  api/records.php  api/notifications.php
login.php  register.php  logout.php  verify.php
student/home.php  student/record.php  organizer/screen.php
assets/js/student-home.js  assets/js/student-record.js  assets/js/screen.js  assets/js/verify.js
docs/TEST_CASES.md  docs/TEAM.md
```
`assets/vendor/` (Bootstrap) goes in with Irtesham's first push.

## Features 9–11: not assigned yet

Workshop materials (9), certificate evaluation (10) and online workshops (11). Pick an owner for each:

```
includes/features/materials.php    api/materials.php     organizer/materials.php    student/workshops.php
assets/js/org-materials.js         assets/js/student-workshops.js   uploads/
includes/features/cert_review.php  api/certificates.php  organizer/certificates.php  assets/js/org-certificates.js
includes/features/live.php         api/live.php          live.php                   assets/js/live.js
database/upgrade_online_workshops.sql
```
They also touched files owned by others: online mode in `api/events.php`, `includes/features/venues.php`,
`approvals.php`, `turnout.php` (Irtesham); `timefinder.php`, `api/timefinder.php`, `plan.php/js`,
`student-events.js`, `layout.php`, `app.css`, `ui.js` (Maliha); `records.php`, `checkin.php`, `screen.js`,
`student-home.js` (Noman). Each owner should review those changes.

---

## Push order

The core must be on `main` first, because every page loads it.

1. **Irtesham** pushes the core straight to `main`: `config/`, `includes/` (not `features/`),
   `assets/vendor/`, `assets/js/api.js`, `database/`, `cron/`, `index.php`, `.gitignore`.
2. **Maliha** opens a pull request with the design: `includes/layout.php`, `assets/css/app.css`,
   `assets/js/ui.js`, `assets/img/`. Irtesham merges it.
3. Everyone then works on their own branch and pushes features in small commits.
   Each feature file is loaded only if it exists, so `main` keeps working while features arrive.
4. Each pull request is reviewed and merged by **another** member.

Some pages use another member's functions (for example, the Plan page calls the venue and
forecast APIs). They work fully once all three branches are merged.

## Git commands

```bash
# once, Irtesham
cd C:\xampp\htdocs\eventhub
git init
git add config includes/*.php assets/vendor assets/js/api.js database cron index.php .gitignore README.md
git commit -m "Core: config, database, auth, API helpers"
git branch -M main
git remote add origin https://github.com/<user>/eventhub.git
git push -u origin main

# once, Maliha and Noman
cd C:\xampp\htdocs
git clone https://github.com/<user>/eventhub.git

# every day, everyone
git checkout main
git pull
git checkout -b feature/<name>        # first time; afterwards: git checkout feature/<name> && git merge main
git add <only your files>
git commit -m "Feature 3: sliding-window free-student count"
git push -u origin feature/<name>
# then open a Pull Request on GitHub; another member merges it
```

Aim for 8–12 small commits each with clear messages.

---

## Viva: what each of you should be able to explain

**Irtesham**
- REST: one URL per resource, the method says the action (GET read, POST create, PUT update, DELETE remove).
- Status codes you return and why: 201 created, 409 room clash or duplicate, 422 validation, 419 CSRF, 403 not yours.
- Overlap rule `existing.start < new.end + buffer AND existing.end > new.start − buffer`, and why
  `SELECT … FOR UPDATE` on the venue row stops two organizers booking at the same moment.
- How a rule row becomes an approval step without `eval`; what the reminder/escalation job does.
- Forecast: rate = check-ins ÷ registrations; limit = min(seats ÷ rate, seats × 1.4); waitlist promotion.

**Maliha**
- Fetch → JSON → DOM: show `plan.js` calling three APIs and redrawing only one tile each time.
- Why `h()` and `textContent` instead of `innerHTML` (XSS).
- Best-time algorithm: sliding window, section busy if any class overlaps, free = total − busy enrolment,
  skip weekends and exam blocks, then check a room.
- Roster: hardest shift first, fewest hours first, no overlaps; why it is fair.
- Recommendation score rules and why the reason is shown.

**Noman**
- CRUD with JS + MySQL: check-in inserts a row, closing creates certificate rows, the record page reads them.
- Rotating code: HMAC of the 30-second window number with a secret per event; why a forwarded code stops working;
  grace window; rate limit.
- Why hours come only from check-ins; category caps.
- Public verification by code; what the screen polls every 2 seconds.
