# Manual tests

A hand-run check of every screen and flow on the FEUP server (NF7), for all three roles.
Use it alongside the automated suites (`composer test`, `npx playwright test`), which run locally.

## How to run

- **Where:** the public FEUP URL. Record it and the browser versions at the end of this file.
- **Data:** start from the seed (`psql -f db/schema.sql -f db/seed.sql`). Sections A–F change data, so run them in order.
  Order numbers and times below are the seed's.
- **Accounts:** the seed accounts with the documented demo password: `admin.01`, `pharm.01`, `pharm.04`,
  `nurse.im01` (Internal Medicine), `nurse.sur02` (Surgery), `nurse.onc01` (Oncology), `nurse.ort05` (inactive).
- **Two people at once:** where a test says "second window", use a private window or a second browser, so the
  sessions are separate.
- **Browsers:** sections A–H in desktop Chrome. Section I repeats the key flows at 360 px. Section J repeats
  them in Safari (macOS and, if available, iPhone).
- **Checked:** change `[ ]` to `[x]` when the check passes. If it fails, write `Fail` with a short note
  (and the UX review # if you file one). Leave `[ ]` for checks not run.

## A. Sign-in and access (M9, NF3)

| #   | Req | Role | Steps | Expected | Checked |
|-----|-----|------|-------|----------|---------|
| A1  | M9  | –    | Open the site URL while signed out | Sign-in page; nothing else reachable | [x] |
| A2  | M9  | –    | Sign in with an empty username and password | "Enter your username" and "Enter your password" under the fields | [x] |
| A3  | M9  | –    | Sign in with a wrong password, then with an unknown username | The same "Username or password is incorrect" both times | [x] |
| A4  | M9  | –    | Sign in as `nurse.ort05` (inactive) | Same generic error; not signed in | [x] |
| A5  | M9  | all  | Sign in as each of `nurse.im01`, `pharm.01`, `admin.01` | Lands on My ward's orders / Queue / Catalog; menu shows only that role's screens; username shown | [x] |
| A6  | M9  | nurse | While signed in as a nurse, type `/pharmacy/queue.php` and `/admin/users.php` in the address bar | "This page belongs to another role" page, with the menu; no data | [x] |
| A7  | M9  | pharmacist | Type `/ward/orders.php` and `/admin/medications.php` | Same refusal page | [x] |
| A8  | M9  | admin | Type `/ward/new-order.php` and `/pharmacy/order.php?id=1004` | Same refusal page | [x] |
| A9  | M9  | all  | Sign out | "You have signed out."; Back button does not show the previous page's data | [x] |
| A10 | M9  | nurse | Sign in as a nurse and leave the tab idle 10+ min (polling pages included), then click a link | Back at sign-in with "Your session expired, please sign in again" | [x] |
| A11 | M9  | pharmacist | Same with a pharmacist after 10 min (should still work), then after 30+ min | Still signed in at 10 min; signed out after 30 | [x] |
| A12 | NF3 | any  | Open a form, wait for the session to expire or open the form in two tabs and sign out in one, then submit the other | "This form has expired" page with "Go back, reload the page and try again." | [x] |
| A13 | M9  | any  | Change password: wrong current password; two different new ones; fewer than 10 characters; same as current | One clear message per field: "Current password is incorrect", "The two passwords do not match", "Use at least 10…", "Choose a password different…" | [x] |
| A14 | M9  | any  | Change password correctly; sign out; sign in with the new one | "Your password has been changed."; new password works, old one doesn't. (Change it back afterwards.) | [x] |
| A15 | NF9 | any  | Open `/ward/order.php?id=abc` and `/pharmacy/order.php?id=999999` | Friendly "Order not found" page with a way back; no PHP error or stack trace | [x] |

## B. Nurse – ordering (M1, S1, S7)

Signed in as `nurse.im01` unless stated.

| #   | Req | Steps | Expected | Checked |
|-----|-----|-------|----------|---------|
| B1  | M1  | Open New order | Catalog of active medications with "in pharmacy stock" quantity and stock label; Ranitidine (inactive) absent; "Your order" says no medications added yet | [x] |
| B2  | S7  | Look at the pager under the catalog | "Showing 1–10 of 13", "Page 1 of 2", Previous unavailable; Next shows items 11–13 and becomes unavailable | [x] |
| B3  | S7  | On page 2, type "amox" in Search medications | Back to page 1: 2 results, both buttons unavailable, "Showing 1–2 of 2" | [x] |
| B4  | S7  | Search "zzz" | "No medications match your search."; no pager or summary | [x] |
| B5  | M1  | Add Paracetamol, change its quantity, add a medication from page 2 | Both in "Your order"; the catalog item says "N in your order"; still marked after changing page | [x] |
| B6  | M1  | Submit with an empty "Your order" (remove all lines) | "Add at least one medication" | [x] |
| B7  | M1  | Enter quantity 0, a negative number, and a very large number, then submit | "Enter a whole number from 1 to …"; nothing submitted | [x] |
| B8  | M1  | Add Ceftriaxone (out of stock) | Warning "Pharmacy has none in stock now; this item may stay pending"; submit still allowed | [x] |
| B9  | S1  | Tick Urgent and submit without a reason, then with 3 characters | "Enter a reason of 5 to 200 characters"; urgent fields kept | [x] |
| B10 | S1, M1 | Submit an urgent order with a reason | Order page: new number, Submitted, Urgent label with the reason, "Ordered today at HH:MM" | [x] |
| B11 | M1  | While on New order, ask the admin (second window) to deactivate a medication you added, then submit | Clear message that the item is "No longer available to order"; rest of the order kept | [x] |
| B12 | M1  | Without JavaScript (browser setting), open New order | Full list, no pager; adding and submitting still work | [x] |

## C. Nurse – my ward's orders (M5, S6, NF1, NF8)

| #   | Req | Steps | Expected | Checked |
|-----|-----|-------|----------|---------|
| C1  | M5  | Open My ward's orders as `nurse.im01` | Only Internal Medicine orders (1001, 1006 and B10's); urgent on top of open orders; every time has a day ("Today", "Yesterday" or a date) | [x] |
| C2  | NF8 | Hover a time | Full date and time as a tooltip (e.g. "Saturday 22 November 2026, 15:00") | [x] |
| C3  | M5  | Open order 1001 | Items with ordered, sent and pending quantities; timeline with label · time · username; "Sent today at…" | [x] |
| C4  | M5  | As `nurse.sur02`, open order 1007 | "Closed – not fully supplied", the close reason, and "Not supplied" quantities; read-only note | [x] |
| C5  | M5  | As `nurse.im01`, open `/ward/order.php?id=1004` (Surgery's) | "This order belongs to another ward." | [x] |
| C6  | S6  | Status = Open, tick Urgent only, Filter | URL has `status=open&urgent=1`; only urgent open orders; reload keeps the filter; Clear resets | [x] |
| C7  | S6  | As `nurse.onc01`, Status = Closed + Urgent only | "No orders match." | [x] |
| C8  | S6  | Edit the URL to `?status=cancelled&urgent=yes` | Redirects to the plain list | [x] |
| C9  | NF1 | Keep My ward's orders open; in a second window a pharmacist starts preparing and ships one of this ward's orders | The status changes within about 5 s without a reload; the filter stays | [x] |
| C10 | NF1 | Same while viewing that order's detail page | Status, sent quantities and timeline update within 5 s; keyboard focus is not lost | [x] |
| C11 | M5  | Empty state: sign in as a nurse of a ward with no orders (every seed ward with a nurse has one, so use the Neurology nurse created in F4, and run this after section F) | "No orders in the last 7 days." | [x] |

## D. Pharmacist – queue and order (M2, M3, M4, S2, S2b, NF1, NF2)

Signed in as `pharm.01` unless stated.

| #   | Req | Steps | Expected | Checked |
|-----|-----|-------|----------|---------|
| D1  | M2  | Open Queue | Open orders only; urgent first, then oldest first; count of open orders; each with ward, "Received today at…", status | [x] |
| D2  | M2, NF1 | Keep the queue open; a nurse submits an order in a second window | It appears within 5 s in the right place, without a reload | [x] |
| D3  | S2  | Open a Submitted order (1004) | Items table with disabled "To send" fields, disabled Confirm shipment and "Start preparing first"; Close order available | [x] |
| D4  | S2  | Start preparing | Status In preparation; timeline adds "In preparation · … · pharm.01"; stays on the order; fields enabled | [x] |
| D5  | M3  | Confirm with every "To send" empty or 0 | "Enter a quantity to send for at least one item" | [x] |
| D6  | M3  | Enter more than the stock or more than pending | "Enter a whole number from 0 to N" / "Only N in stock now"; nothing shipped | [x] |
| D7  | M3  | Confirm a full shipment | Back to the Queue with a message naming the order; order gone from the queue; status Sent | [x] |
| D8  | M3, M8 | As admin, open the stock page of a shipped medication | Stock reduced by the amount sent; a shipment movement with order number and pharmacist | [x] |
| D9  | M4  | Start preparing another order; send only part | Partially sent; stays in the queue at its original place; pending quantities shown | [x] |
| D10 | M4  | On a Partially sent order: Start preparing again and send the rest | Sent; timeline shows each step | [x] |
| D11 | S2b | Start preparing 1004 (or a new order); Stop preparing | Back to Submitted (or Partially sent if something was shipped); same queue place; timeline "Stopped preparing · … · pharm.01" | [x] |
| D12 | S2b | Open order 1005 | Timeline shows "Stopped preparing · … · pharm.04" from the seed | [x] |
| D13 | M4  | Close order without a reason, then with one | Reason required; then Closed, leaves the queue, stock unchanged; the nurse sees "Closed – not fully supplied" | [x] |
| D14 | M4  | Close is a disclosure: open it with the keyboard | Danger-styled confirm button; the warning text "The order leaves the queue…" | [x] |
| D15 | NF2, ADR | `pharm.01` and `pharm.04` open the same order (In preparation); `pharm.04` ships first; `pharm.01` then confirms | `pharm.01` sees "This order changed since you opened it…" and the new values; nothing shipped twice | [x] |
| D16 | NF1 | Same as D15, but `pharm.01` just waits on the order page | The status banner says the order changed, within 5 s | [x] |
| D17 | NF2 | Two pharmacists ship the last units of the same medication on two different orders at the same time | One succeeds; the other gets "Only N in stock now"; stock never below 0 | [x] |
| D18 | S2  | Crafted request: on a Submitted order, enable the button with the browser dev tools and submit | Refused with a message; status unchanged | [x] |
| D19 | M2  | Empty state: close or ship every open order (end of the session) | Queue says "No pending orders" | [x] |

## E. Administrator – catalog and stock (M7, M8, S3, S4)

Signed in as `admin.01`.

| #   | Req | Steps | Expected | Checked |
|-----|-----|-------|----------|---------|
| E1  | S3  | Open Catalog | "N medications low or out of stock"; Low and Out of stock labels in words, not colour alone; inactive listed last | [x] |
| E2  | S4  | Next, Previous, "Showing", Page X of Y | 10 per page; Previous and Next unavailable at the ends | [x] |
| E3  | S4  | Search "AMOX" + Stock status Low, Search; reload; Back | URL has the filter; Amoxicillin only; reload keeps it; Back returns to the previous page | [x] |
| E4  | S4  | Search "zzz" | "No medications match."; no pager; Clear resets | [x] |
| E5  | S4  | `?page=99`, `?page=abc` | Redirects to the last page / page 1 | [x] |
| E6  | M7  | Add medication with empty fields, a strength over 40 characters, a negative minimum | One message per field; "Please correct the errors below."; values kept | [x] |
| E7  | M7  | Add a valid medication | Back to the catalog with "Medication added."; it appears; nurses can order it | [x] |
| E8  | M7  | Edit a medication used in orders: try to change name or form | Locked: "Used in orders – deactivate and add a new medication to change this" | [x] |
| E9  | M7  | Edit from a filtered catalog page, Save | Back to the catalog as it was, with a message naming the medication | [x] |
| E10 | M7  | Deactivate a medication | "Inactive" in the catalog, last; gone from New order | [x] |
| E11 | M7  | Two admins edit the same medication; the second saves later | "This medication changed since you opened it…" | [x] |
| E12 | M8  | Stock page: record a delivery of 0, of text, then of 50 | Errors for the first two; then stock +50 and a history row with admin and time | [x] |
| E13 | M8  | Record a correction to the current count | "No change to record" | [x] |
| E14 | M8  | Correction without a reason; then with a reason and a new count | Reason required; then stock set, history shows the difference and reason | [x] |
| E15 | M8  | Open the correction form; a pharmacist ships that medication; submit | "Stock changed since you opened this form (now N). Please recount." | [x] |
| E16 | M8  | Stock page of the new medication from E7 | "No stock movements yet." | [x] |

## F. Administrator – user accounts (M6, S5)

| #   | Req | Steps | Expected | Checked |
|-----|-----|-------|----------|---------|
| F1  | S5  | Open User accounts; filter Role = Pharmacist, search "pharm.0" | `pharm.01`, `pharm.04` only; filter in the URL | [x] |
| F2  | S5  | Search "zzz" | "No accounts match." | [x] |
| F3  | M6  | Create account: invalid username, taken username, nurse without a ward, pharmacist with a ward | One message per field ("Use 3 to 40 characters…", "This username is already taken", "Choose a ward for a nurse", "Only nurses have a ward") | [x] |
| F4  | M6  | Create a nurse account for Neurology (a ward with no orders, used again in C11) | Account page shows the 12-character temporary password once; reload → no longer shown | [x] |
| F5  | M6  | Create an account and wait over 60 s before the account page loads (e.g. Back then reload later) | Password not shown; reset needed (ADR-015) | [x] |
| F6  | M6  | Sign in as the new nurse with the temporary password | Forced to Change password; other pages unreachable until done | [x] |
| F7  | M6  | Change the new nurse's ward while they are signed in (second window) | Their next click signs them out; existing orders keep the old ward | [x] |
| F8  | M6  | Save without changes | "No change" message | [x] |
| F9  | M6  | Reset password (disclosure) while the user is signed in elsewhere | New temporary password shown once; the user's session ends | [x] |
| F10 | M6  | Deactivate (disclosure, danger button) | Back to the list as it was; "… deactivated."; their session ends; they can't sign in | [x] |
| F11 | M6  | Reactivate | Active again; can sign in | [x] |
| F12 | M6  | Try to deactivate the last active administrator (`admin.01`); try Reset password on your own account | Both refused ("Use Change password for your own account") | [x] |

## G. Errors and robustness (NF3, NF9)

| #   | Req | Steps | Expected | Checked |
|-----|-----|-------|----------|---------|
| G1  | NF9 | Any unknown URL, e.g. `/nothing.php` | Server's not-found page or a friendly page; no stack trace | [x] |
| G2  | NF3 | Type `<script>alert(1)</script>` as a close reason, urgent reason, medication strength and search text | Shown as text everywhere it appears; no alert | [x] |
| G3  | NF3 | Open `config.local.php`, `/src/`, `/db/seed.sql` and `/.git/` in the browser | Not served | [x] |
| G4  | NF3 | Check the response headers of a signed-in page (dev tools) | `Cache-Control: no-store`; session cookie HttpOnly | [x] |
| G5  | NF9 | Submit a form with a field removed in dev tools | A validation message or "Something went wrong" page; nothing saved half-way | [x] |
| G6  | NF6 | Time each main page (dev tools Network) | Under 1 s each | [x] |

## H. Keyboard and accessibility (NF5), desktop Chrome

| #   | Req | Steps | Expected | Checked |
|-----|-----|-------|----------|---------|
| H1  | NF5 | On each screen, press Tab from the top | "Skip to content" first; visible focus ring on every link, button and field, never hidden behind labels | [ ] |
| H2  | NF5 | New order by keyboard only: search, page with Enter and Space, add, change quantity, submit | Possible without a mouse; focus stays on Previous/Next when paging | [ ] |
| H3  | NF5 | Pharmacy order by keyboard: Start preparing, fill "To send", Confirm; Close order disclosure | All reachable; the "Start preparing first" hint is read with the disabled button (screen reader, see H5) | [ ] |
| H4  | NF5 | Each screen: one main heading; every status is a word (not only a colour) | Yes on every screen | [ ] |
| H5  | NF5 | VoiceOver (macOS: Cmd+F5) on New order and on the Queue | Field labels read; "Showing…" announced after paging; the queue update doesn't steal focus | [ ] |
| H6  | NF5 | Zoom the browser to 200 % on each screen | Nothing cut off or overlapping | [ ] |

## I. Phone width, 360 px (NF4)

Chrome device toolbar at 360 × 740, or a real Android phone. Repeat for each role.

| #   | Req | Steps | Expected | Checked |
|-----|-----|-------|----------|---------|
| I1  | NF4 | Sign-in, Change password | No sideways scrolling; fields full width | [x] |
| I2  | NF4 | Nurse: New order (search, page, add, urgent, submit) | Catalog and "Your order" stack; pager visible under the items; buttons at least 44 px | [x] |
| I3  | NF4 | Nurse: My ward's orders with filters; order detail with timeline | Filters stack; tables scroll inside their box with a shadow, not the whole page | [x] |
| I4  | NF4 | Pharmacist: Queue; order detail with Start preparing, Confirm, Stop preparing, Close order | All usable; "Start preparing first" hint visible next to or under the button | [x] |
| I5  | NF4 | Admin: Catalog with filters and pages; Edit medication; Stock page | No sideways page scroll; usernames and Edit links tappable | [x] |
| I6  | NF4 | Admin: User accounts, Create account, account page with temporary password | Password readable in full; disclosures usable | [x] |
| I7  | NF4 | Error pages: refusal page, "Order not found", form expired | Readable at 360 px with the menu | [x] |
| I8  | NF4 | Folder-tab navigation for each role | All items reachable; current one marked | [x] |

## J. Safari (macOS, and iPhone if available)

| #   | Req | Steps | Expected | Checked |
|-----|-----|-------|----------|---------|
| J1  | NF5 | Tab from the top of any page (turn on Safari ▸ Settings ▸ Advanced ▸ "Press Tab to highlight each item" first) | "Skip to content" reachable; focus visible on links and buttons | [ ] |
| J2  | NF4 | Dropdowns on Catalog, User accounts and My ward's orders filters (#31) | Same height as the text fields and buttons beside them | [ ] |
| J3  | S7  | New order: page with the mouse and the keyboard | Paging works; "Showing…" updates | [ ] |
| J4  | S2, S2b | Pharmacist flow: Start preparing → Confirm (partial) → Start preparing → Stop preparing → Close | Same results as in Chrome | [ ] |
| J5  | NF1 | Queue and ward order list update without a reload (second window in Chrome) | Within 5 s | [ ] |
| J6  | NF8 | Times and their tooltip | Day shown; tooltip with the full date | [ ] |
| J7  | NF4 | iPhone: New order, Queue, order detail, Catalog | No zoom on focusing a field; no sideways scroll; buttons easy to tap | [ ] |
| J8  | M9  | iPhone: sign out, then Back | Signed-in page not shown again | [ ] |

## Run details

| Item | Value |
|------|-------|
| Server URL | https://gnomo.fe.up.pt/~up202603524/pharmaflow/public/ |
| Commit tested | de9299d (last app change; later commits are docs only) |
| Desktop Chrome version | Not used (tested in Safari) |
| Safari version (macOS) | |
| iPhone model and iOS version | |
| Android phone (if used) | |
| Tested by | Maria Silaghi |
