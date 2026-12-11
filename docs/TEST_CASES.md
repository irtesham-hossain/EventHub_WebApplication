# EventHub test cases

Run after a fresh import of `database/eventhub.sql`. Password for every demo account: `password123`.
Fill in the Result column.

| ID | Feature | Steps | Expected | Result |
|---|---|---|---|---|
| T1 | Login | Sign in with a wrong password | "Email or password is incorrect." | |
| T2 | Roles | As the student, open `/organizer/events.php` | Sent back to the student home | |
| T3 | API security | Signed out, open `/api/events.php` | `{"message":"Sign in first."}`, status 401 | |
| T4 | F3 | Organizer → Plan event → For CSE, semesters 2–4 → Find the best time | Heatmap and 3 slots; none on Fri/Sat or exam days | |
| T5 | F3 | Click a suggested slot | Date, times and the best-fit room are filled | |
| T6 | F2 | Change the time to overlap another event in the same room | Room shows "Taken" with the other event | |
| T7 | F2 | Seats above the room's capacity, Save | "… holds only N people" | |
| T8 | F2 | Two organizers save the same room and time (see section below) | Only one is saved | |
| T9 | F5 | Plan page: change type and seats | Show-up rate, limit and expected turnout update | |
| T10 | F1 | Save draft, look at Step 4 | Route: advisor → DoSA (plus Security if guest speaker) | |
| T11 | F1 | Event less than 5 days away → Send for approval | Refused with the lead-time message | |
| T12 | F1 | Advisor: Send back without a note | "At least 5 characters" | |
| T13 | F1 | Advisor approves, then DoSA approves | Event becomes Approved; organizer notified | |
| T14 | F1 | Advisor queue shows the programming contest | Marked overdue / escalated | |
| T15 | F5 | Student registers for the full careers seminar | Waitlisted with a position | |
| T16 | F5 | A registered student cancels | First waitlisted student is promoted and notified | |
| T17 | F8 | Student home → Picked for you | 3 events, each with a reason | |
| T18 | F8 | Events → "Only when I'm free" | Only events with no class clash | |
| T19 | F4 | Student offers a Winter Fest shift; organizer → Volunteers → Auto-assign | Shifts filled, nobody on overlapping shifts, hours spread shown | |
| T20 | F6 | Organizer → Check-in screen → Open | 6-character code, countdown from 30 | |
| T21 | F6 | Student types the code | "Checked in"; screen counter goes up | |
| T22 | F6 | Type an old code after 60 seconds | Refused | |
| T23 | F6 | Type 6 wrong codes quickly | "Too many wrong codes" | |
| T24 | F7 | Organizer closes check-in | Certificates issued to people who checked in only | |
| T25 | F7 | Student → My record | Hours by category within caps, timeline, codes | |
| T26 | F7 | Signed out, open `/verify.php` with a code | Shows name, event and hours | |
| T27 | Admin | Add a venue named `<b>X</b>` | Shown as plain text | |
| T28 | Admin | Delete a venue that events used | Deactivated instead of deleted | |
| T29 | Admin | Add a rule "seats ≥ 100 → Facilities" | New events of 100+ seats get a Facilities step | |
| T30 | Admin | Import a routine CSV line with day "Funday" | Nothing imported; line number shown | |
| T31 | F9 | Organizer → Materials → upload a PDF to "Online: Docker in one afternoon" as "Attended only" | Listed with size; registered students who have not attended see it locked | |
| T32 | F9 | Upload `evil.html`, or a text file renamed to `.png` | Refused: type not allowed / not a real image | |
| T33 | F9 | As a student not registered for the event, open `api/materials.php?download=<id>` | 403 "Register for the event to open this." | |
| T34 | F9 | Student (registered) → My workshops | Materials per event; attended-only items locked until attended | |
| T35 | F11 | Organizer → Plan event → Online | Room step replaced by Stream; best-time slots say "Online"; draft saves with no room | |
| T36 | F11 | Student without a place opens `live.php?event_id=18` | Sent home with "Register for the event to join the online room." | |
| T37 | F11 | Registered student in the open room plays the video for 2 minutes | "You: 2 min"; host's "Who is here" shows them; a check-in row is created | |
| T38 | F11 | Pause the video (or close the tab) for 5 minutes, then play again | The paused time is not counted | |
| T39 | F11 | Send 7 chat messages within 30 seconds; send `<b>hi</b>` | 7th refused (429); the tags show as text | |
| T40 | F10 | Organizer → Certificates → "Online: SQL basics workshop" | 3 of 8 qualify, each row with its reason (attendance %, missing or low score) | |
| T41 | F10 | Paste `2420105, 70` and `2420999 50` | One saved; the unknown id is reported with its line number | |
| T42 | F10 | Hold back a qualifying student with no note | Refused: a reason is required | |
| T43 | F10 | Issue certificates, then check one code on `/verify.php`; revoke it and check again | Valid, then "No certificate has this code" | |
| T45 | F7 | Student → My record → click a certificate → Print or save as PDF | One A4 landscape page "digitally issued by" the club, with hours and a QR code, no signature lines | |
| T46 | F7 | Scan the QR code with a phone | Opens the verify page, which shows "Valid certificate" for that student | |
| T44 | F10 | Close check-in of an event on the "review first" rule | No certificates issued; organizer told to review | |

## Testing T8 on real MySQL

1. XAMPP → **Shell** → `mysql -u root eventhub`
2. Hold the room's lock:
   ```sql
   START TRANSACTION;
   SELECT venue_id FROM venues WHERE venue_id = 4 FOR UPDATE;
   ```
3. In the browser, save an event in Lab 5024. The page keeps loading: it is waiting for the lock.
4. Type `COMMIT;` in the console. The browser finishes. Repeat with an `INSERT` of an overlapping
   event before `COMMIT` to see the second save refused with "That room is taken".
