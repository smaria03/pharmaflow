# UX/UI review

Date: 2026-11-22. The review below is the baseline. The 17 rows marked **Fix** among #1–#23 were fixed in three batches, and #24–#29 in a fourth.
[Before and after](#before-and-after) at the end shows the result.

**Method.** Every screen of all three roles was captured with Playwright at desktop (1280 × 800) and phone
(360 × 740, touch, 2×) on freshly seeded data. Captures include error states (validation, wrong password, stale
order, not found, 403) and empty states (no pending orders, no ward orders, no stock history, no search results).
Screenshots are in [`docs/ux/before/desktop/`](ux/before/desktop/) and [`docs/ux/before/phone/`](ux/before/phone/),
with the same file names in both folders. Each page was also checked automatically for horizontal overflow, unlabelled
fields, the number of h1 elements and target size. Colour pairs were checked against WCAG 2.1. The screens were
compared with the Assignment 1 mockups (slides 7–11).

**Severity.** High: blocks or endangers a main task, or fails WCAG AA. Medium: slows the task, misleads,
or breaks consistency in a way users notice. Low: polish.

**Already good.** No horizontal page scroll at 360 px on any screen. Every page has exactly one h1, and every field has
a label. The skip link works. Status and stock badges always carry text, so meaning never depends on colour alone.
The focus ring is visible (5.0–5.5:1). Errors use `aria-invalid` and `aria-describedby`. All text colour pairs pass AA.

| #  | Screen | Issue | Found by | Severity | Proposed fix | Decision |
|----|--------|-------|----------|----------|--------------|----------|
| 1  | Manage account (user-edit), Pharmacy order detail | The `<details>` sections "Reset password", "Deactivate account" and "Close order" look like plain bold headings, with no arrow and no button styling, so nothing signals they can be clicked. Cause: `.confirm-action__summary` / `.close-order__summary` set `display: inline-flex`, which removes the native disclosure triangle. Once open, the destructive buttons "Confirm reset password", "Confirm deactivate" and "Confirm close order" use the same `button--secondary` style as "Save ward" and "Start preparing". (`59`, `61`, `32`, `34`) | me | High | Give the summary a visible affordance: a chevron (▸ when closed, ▾ when open, via `::before` and `[open]`), an outlined button-like box, and a hover state. Keep it 44 px tall and keep the focus ring. Add `.button--danger` (white on `#b42318`, 6.6:1; darker on hover) and use it for the three confirm buttons. Show the summary text of destructive actions in the danger colour too. | Fix |
| 2  | Pharmacy order detail (shipment table), User accounts, Ward order detail, Stock history (phone) | At 360 px the tables shrink their columns until words break letter by letter. "Paracetamol 500 mg tablet" runs vertically one letter per line, and the headings read "Userna me", "Ed it", "Ord ered", "Se nt". This makes the pharmacist's shipment table unusable on a phone. Cause: `body { overflow-wrap: anywhere }` lets each cell's min-content width fall to one character, so `.table-wrap` never needs to scroll. (`phone/32`, `phone/36`, `phone/56`, `phone/22`) | agent | High | Set `th, td { overflow-wrap: normal; }`, so words stay whole and the table scrolls inside `.table-wrap` as NF4 intends. Allow `break-word` only on the medication-name cell. Give the shipment table a `min-width` (around 36rem) so it scrolls rather than squashes. Optionally, below 480 px show each shipment item as a stacked card (name, then the numbers, then the "To send" input). | Fix |
| 3  | New order | "Add" gives no feedback. On a phone the new line appears about 1000 px below, off screen, and screen readers hear nothing because there is no live region. The nurse can't tell whether the tap worked and may tap again; a second Add is absorbed silently as a quantity update. (`phone/14`) | agent | Medium | Add a polite live region and a short visible message next to the button, e.g. "Added: Amoxicillin 500 mg × 20 (2 in your order)". On phone, also show a "Your order (2) ↓" link near the top of the catalog that jumps to the order section. | Fix |
| 4  | New order | The catalog is a scroll box inside a scrolling page (`max-height: 28rem`). On a phone this nested scroll traps the finger, and the box can show a half-visible row (`phone/14`: quantity and Add with no medication name). Nothing on desktop shows that more items are below (Ibuprofen is cut in half). | agent | Medium | Remove the `max-height` below 900 px so the list flows with the page, since the search box already filters it. On desktop keep the box but add a bottom fade or "Scroll for more" cue. | Fix |
| 5  | Pharmacy order detail | When "In stock" is lower than "Pending", nothing points it out, and the pharmacist has to compare columns to see the shipment will be partial. Mockup slide 9 highlighted the cell and said "Only 12 Amoxicillin in stock: 8 stay pending and the order becomes Partially sent." (`32`) | agent | Medium | Give short rows a warning tint plus text in the row ("8 short"). Show one note above "Confirm shipment" that says which items stay pending and the resulting status. This uses text, not colour alone. | Fix |
| 6  | Pharmacy order detail, New order, all forms with errors | After a failed submit, the top banner says "Please correct the errors below" but doesn't say which field. On the pharmacy page the field (Close order reason, To send) is one or two screens further down on a phone, and focus stays at the top. (`35`, `36`, `phone/35`) | agent | Medium | Turn the banner into an error summary that links to each invalid field (`<a href="#close-reason">Reason for closing: Enter a reason of 5 to 200 characters</a>`), and move focus to it on load. | Fix |
| 7  | Catalog and stock, User accounts | The row-header cells inherit the `th` column-header style (14 px, grey), so the medication name and the username (the most important column) are the smallest, greyest text in each row. The role or the number next to them reads as more important. (`50`, `56`) | agent | Medium | Add `tbody th { font-size: var(--font-size); color: var(--color-text); }` and keep the weight at 600. | Fix |
| 8  | Catalog and stock | Medication names take `width: 100%`, so the Stock and Edit links wrap onto two lines at every width. Each row is about 105 px tall, and 14 medications make an 1800 px page (mockup slide 10 had compact rows). | agent | Medium | Drop `width: 100%` and set `white-space: nowrap` on the actions so Stock and Edit sit side by side (the row is about 56 px). On phone keep them stacked but under the stock figure. | Fix |
| 9  | Queue, Ward order detail, Pharmacy order detail, Stock, Manage account | Adjacent cards touch with no gap (the queue's "Go to order #" card and the list card; the detail card and the Timeline card). "Back to …" links sit directly against a table or a button, with no space. On Manage account, "Back to user accounts" sits right under "Confirm deactivate" and looks like part of the destructive action. The back-link position is inconsistent: outside the card on the ward detail, inside it on the pharmacy detail. (`22`, `30`, `53`, `61`) | agent | Medium | Add `.card + .card { margin-top: var(--space-4); }` and a top margin on standalone back links. Use one rule for every detail screen: a "← Back to …" link above the h1. | Fix |
| 10 | All signed-in screens (phone) | The top bar takes about 210 px of a 740 px screen (28 %). Brand, then area · user · Change password, then Sign out, then the navigation each get a row. On the queue, little more than the first order is visible without scrolling. (`phone/10`, `phone/30`) | agent | Medium | Below 480 px put Sign out on the brand row, put area and username on one muted line, and move "Change password" into the account line as a smaller link (or behind a "username ▾" disclosure). Reduce vertical padding. | Fix |
| 11 | Ward order detail | Pending quantities aren't highlighted, and the summary "1 item still pending" doesn't say what happens next. Mockup slide 8 showed the pending cell in purple with "10 vials of Ceftriaxone are still pending. They stay in the pharmacy queue and ship when stock arrives." (`22`) | agent | Medium | Make the non-zero Pending cell bold in the Partially sent colour. Add an info note under the table, worded with item names and quantities as in the mockup. | Fix |
| 12 | New order | In "Your order" the stock badge stretches across the whole column (an "In stock" pill about 200 px wide), unlike the compact badges in the catalog beside it. Cause: `.order-line__info` is a flex column with the default `align-items: stretch`. (`14`) | agent | Low | Add `.order-line__info { align-items: flex-start; }`. | Won’t fix: cosmetic; the badge text is still correct and readable |
| 13 | New order | "Reason for urgency" is always visible, even when the order isn't urgent, so it reads as a required field. The Urgent checkbox uses the browser's blue, and the urgent state isn't signalled visually (the mockup showed an orange toggle and a tinted reason box). (`12`, `14`) | agent | Low | Hide the reason field until Urgent is ticked (the server still validates). Set `accent-color: var(--color-primary-strong)` on checkboxes. Give the reason box the warning tint when urgent. | Won’t fix: the hint already says “Required when urgent”; hiding the field needs JS state plus a no-JS fallback for little gain |
| 14 | Order detail (both), Stock, Edit medication, Manage account | On these sub-pages no navigation item is marked current, because the path match is exact, so users lose their place. Separately, the current-page underline (teal `#138a7e` on navy) is 2.9:1, below the 3:1 for non-text. Bold weight is also used, so the meaning isn't colour-only. (`32`, `53`, `61`) | agent | Low | Map each sub-page to its section (pharmacy order → Queue, ward order → My ward's orders, stock and medication-edit → Catalog, user-edit → User accounts). Make the underline white or a lighter teal (≥ 3:1). | Fix |
| 15 | Order not found (pharmacy) | The text says "Check the number, or go back to the queue", but the only link is "Go to the start page", and there is no field to try another number. (`31`) | agent | Low | Make the link "Back to the queue" and repeat the "Go to order #" form on this page. | Fix |
| 16 | Queue | The heading is just "Queue", with no count. The sort rule isn't explained. Mockup slide 9: "Pending orders (5)" and "Urgent always on top, then oldest first." (`30`) | agent | Low | Use the heading "Pending orders (5)", updated by the poll, and add the one-line legend under it. | Fix |
| 17 | Pharmacy order detail (finished order) | On a Sent, Closed or Cancelled order the action buttons simply disappear, and nothing says the order is read-only. (`40`) | agent | Low | Show an info line: "This order is Sent. It can no longer be changed." | Fix |
| 18 | Several | Standalone text links are 18 px tall, below the 24 px minimum (WCAG 2.5.8): "Back to the queue", "Back to my ward's orders", "Go to my start page", "Reload" in the update banner, and the empty-state "New order". On phone the users-table "Edit" link is 19 px wide. Every other control is 44 px. | agent | Low | Give these links the same `min-height: var(--touch-target); display: inline-flex` used for other links. Make the empty-state "New order" a button, as on the non-empty page. | Resolved by changing NF4 (ADR-016): buttons and form controls stay at 44 px; text links follow WCAG 2.2 SC 2.5.8 (at least 24 px, or inline in a sentence). The back links became 44 px in #9, and the phone Edit link was fixed by #2. Standalone links (table usernames, error-summary entries, "Go to my start page") are now 24 px. Links inside a sentence ("Reload", the empty-state "New order") stay inline, as SC 2.5.8 allows. Checked on every screen by `e2e/mobile` (NF4 target sizes). |
| 19 | Sign in, top bar (all) | The look differs from the mockups: a navy top bar instead of teal, no cross logo, and the sign-in card lacks "Accounts are created by the administrator. After sign-in you see only the screens for your role and ward." (`01`) | agent | Low | Keep the navy: white on the mockup teal is 4.2:1 and fails AA, so record that choice in DECISIONS.md. Add the logo mark and the sign-in help text. | Won’t fix, by design: white on the mockup teal is 4.2:1 and fails AA, so the navy bar stays |
| 20 | Manage account | "Ward" appears twice: as a read-only value in the details list and again as the editable select just below. (`59`) | agent | Low | Show Ward in the details list only for accounts where it isn't editable. | Won’t fix: the read-only value confirms the saved ward next to the select |
| 21 | Stock, detail cards | The last element's bottom margin adds to the card padding, so cards have more space at the bottom than the top (the "Current stock" card). (`53`) | agent | Low | Add `.card > :last-child { margin-bottom: 0; }`. | Won’t fix: a few pixels, cosmetic only |
| 22 | Update banner (pharmacy order) | The "Reload" link (`#0f766c` on the info blue `#dbeafe`) is exactly 4.50:1. It passes AA, but any change to either colour will fail it. (`37`) | agent | Low | Inside `.flash`, make links use the flash text colour (`#1e3a8a`, 9:1) with an underline. | Fix |
| 23 | CSS (all forms) | `.field--checkbox` is defined twice in `app.css`, with different box sizes (1.25 rem in "New order form", 1.5 rem in "Admin catalog"). The checkbox size depends on rule order. | agent | Low | Keep one definition in `/* Forms */`. | Fix |
| 24 | Every form | When a field has focus, its focus ring covers the bottom of the label or hint above it: "Stock below this level shows as Low" on Edit medication is cut off. The ring is 3 px plus a 2 px offset, so it reaches 5 px outside the field, but the gap to the label or hint is 4 px. An error message below a field sits at the same 4 px. (`80`, `phone/80`) | me | Medium | Keep the ring (NF5). Make the gap between label, hint, field and error at least 8 px everywhere, on every form at both widths. | Fix |
| 25 | All screens | Standalone links are underlined like links in body text: back links, order numbers in the queue and ward lists, usernames, Stock/Edit in the catalog, "Back to the catalog" next to Save, "Go to my start page", error-summary entries. (`81`, `82`) | me | Low | Standalone links: no underline at rest, keep the link colour, underline on hover and keyboard focus. Links inside a sentence keep the underline (WCAG 1.4.1). Mark every standalone link explicitly, and add a test that finds unmarked ones. | Fix |
| 26 | Top bar (all signed-in screens) | "Change password" is underlined; the other top-bar items (brand, navigation) aren't. (`83`) | me | Low | Same rule as #25: no underline at rest, underline on hover and focus. | Fix |
| 27 | Top bar navigation | The current section is marked by a white underline bar. A rounded "pill" in a lighter shade of the bar, with bold white text, would read more clearly, with a fainter hover on the other tabs. (`83`; options in [`docs/ux/options/`](ux/options/)) | me | Low | Choose one of options A, B or C (screenshots at desktop and 360 px). Keep `aria-current="page"` and bold text, so the colour is never the only cue; white text on the pill must be at least 4.5:1. | Fix: folder tabs, variation 1 chosen ([`27-tabs-1-filled-*`](ux/options/)) after rejecting pills A–C; variation 2 also kept for the record |
| 28 | Manage account (user-edit) | After "Save ward", "Deactivate" or "Reactivate", the admin stays on the account page. They expect to go back to User accounts with a success message, as Edit medication does (back to the catalog). Create account and Reset password must stay, because the temporary password is shown there once. (`84`) | me | Medium | Redirect those three actions to User accounts, with a flash message that names the account. Check every other form against the same rule; see the plan for the list. | Fix |
| 29 | Manage account | "Save ward" with the ward unchanged says "Ward changed." Nothing changed, and the nurse is correctly not signed out, but the message says otherwise. (`84`: the same ward was saved) | agent | Low | Say "No change: nurse.im01 is already in Internal Medicine." as an info message. The service reports whether the ward changed. | Fix |
| 30 | Catalog and stock | The stock-status filter offers All, Low, Out of stock and Inactive, but not "In stock", although "In stock" is shown as a badge. (`85`) | me | Low | Offer every badge status: All, In stock, Low, Out of stock, Inactive. "In stock" lists active medications only, like Low and Out of stock. | Fix |
| 31 | Every form (Safari) | In Safari the "Stock status" dropdown is about 23 px tall while the search field and the Search button are 44 px, and its label sits lower. Safari ignores `min-height` and padding on a native `<select>`, and the filter row aligned its fields to the bottom. The same affects every select: user filters, account role and ward, medication form. Chromium was not affected, which is why no test caught it. (`86`, `87`, WebKit) | me | Medium | Fields, dropdowns and buttons are 44 px; dropdowns get `appearance: none` with a drawn chevron; labels in a row are top-aligned and the button is level with the fields. Tests now run in Chromium and WebKit. | Fix |
| 32 | Every screen (Safari) | In Safari the first Tab skips "Skip to main content": by default Safari's Tab moves between form controls only, not links (unless "Press Tab to highlight each item" is on, or with Option+Tab). Found by running the existing suite in WebKit. (`88`, WebKit) | agent | Low | `tabindex="0"` on the skip link puts it in Safari's default Tab order, so it is the first stop there too. | Fix |
| 33 | Every screen with a time | Times from today show only "15:00", so the day is implicit and confusing around midnight ("23:50", then "00:10" for an order 20 minutes later); older ones show "21/11 23:51". (`90`, `91`) | me | Medium | One function for every screen: "Today 15:00", "Yesterday 21:40", "20 Nov 09:15" (with the year when it isn't this year); inside a sentence "Sent today at 15:00". Every time is a `<time datetime>` with the full date and time as a hover title. NF8 updated. | Fix |

Screenshot numbers in the Issue column refer to files in `docs/ux/before/desktop/` (or `phone/` when prefixed),
for example `61` = `61-admin-user-edit-confirm-open.png`.

## Before and after

The "after" screenshots are in [`docs/ux/after/`](ux/after/). They show the same states, with the same file names,
taken the same way on freshly seeded data.

| Finding | Before | After |
|---------|--------|-------|
| **#1** Disclosures look like headings; destructive confirmations look like normal buttons (Manage account, desktop) | ![before](ux/before/desktop/61-admin-user-edit-confirm-open.png) | ![after](ux/after/desktop/61-admin-user-edit-confirm-open.png) |
| **#2, #5** Shipment table broke words letter by letter; now it scrolls in its own box with an edge shadow, and the short item is flagged (Pharmacy order, 360 px) | ![before](ux/before/phone/32-pharm-order-urgent-submitted.png) | ![after](ux/after/phone/32-pharm-order-urgent-submitted.png) |
| **#3, #4, #10** No feedback on Add, catalog in a nested scroll box, five-row top bar; now "✓ 20 in your order", a sticky "Your order (2)" link, and a three-row top bar (New order, 360 px) | ![before](ux/before/phone/14-nurse-new-order-lines-stock-warning.png) | ![after](ux/after/phone/14-nurse-new-order-lines-stock-warning.png) |
| **#7, #8** Medication names small and grey, rows about 105 px tall; now names are the main text and rows about 60 px (Catalog, desktop) | ![before](ux/before/desktop/50-admin-catalog.png) | ![after](ux/after/desktop/50-admin-catalog.png) |

**How the fixes are tested.** The new tests are `e2e/mobile.spec.js` and `e2e/accessibility.spec.js`, plus
`Unit/OrderNotesTemplateTest`, `Unit/ErrorSummaryTemplateTest` and new cases in `OrderTest`, `RoleTest` and
`QueueListTemplateTest`. Each fix was tested first: the test failed, then passed. For #2, the "no word broken
mid-word" check measures every word in `<main>` on each role's screens. It catches a regression that the existing
"no horizontal scroll" test did not.

**Where the fix differs from the proposed fix.**
- #16: the count is in a summary line at the top of the polled list ("5 pending orders · Urgent first, then oldest
  first"), not in the h1. The h1 sits outside the polled region, and it stays "Queue" to match the navigation label.
- #2 also gained two things not in the proposed fix. Tables show an edge shadow when they can scroll sideways, and
  cells have less padding below 480 px so 4-column tables fit at 360 px.
- After #2, the phone users table hid "Edit" off to the right. The username now links to the account as well.

**Touch targets (NF4, #18).** NF4 originally asked for 44 px touch targets everywhere. It now asks for 44 px on
buttons and form controls, and for text links follows WCAG 2.2 SC 2.5.8: at least 24 px, or inline in a sentence
(ADR-016). Standalone links (table usernames, error-summary entries, "Go to my start page") were raised to 24 px. A
test now checks both rules on every role's screens and in the error states.

### #24–#29

| Finding | Before | After |
|---------|--------|-------|
| **#24** The focus ring covered the hint above the field; now 8 px clear (Edit medication, 360 px) | ![before](ux/before/phone/80-focus-ring-overlaps-hint.png) | ![after](ux/after/phone/80-focus-ring-overlaps-hint.png) |
| **#25, #26, #27** Standalone links and "Change password" were underlined; the current section had a white bar. Now links are underlined only on hover and focus, and the navigation is folder tabs (Catalog, desktop) | ![before](ux/before/desktop/81-catalog-standalone-links.png) | ![after](ux/after/desktop/81-catalog-standalone-links.png) |
| **#28, #29** Save ward stayed on the account page and said "Ward changed." although nothing changed. Now it returns to User accounts with "No change: nurse.im01 is already in Internal Medicine." (desktop) | ![before](ux/before/desktop/84-save-ward-stays-on-account.png) | ![after](ux/after/desktop/84-save-ward-stays-on-account.png) |

**How #24–#29 are tested.**
- `e2e/focus-and-links` (#24, #25, #26) and `e2e/accessibility` (#27):
  - **#24:** focuses every field on the main forms, error states included, and fails if the ring overlaps a label, hint or error.
  - **#25, #26:** classifies every link on each role's screens. Inside a sentence it must stay underlined; standalone it must carry `.link-standalone`, with no underline at rest and one on hover and keyboard focus.
  - **#27:** the current tab is the page colour, bold and `aria-current`, touches the page, and has a dark focus ring; every tab colour meets 4.5:1, measured from the rendered colours.
- `e2e/after-save` (#28, #29): the destination and message for every account and order action.
- `Integration/UserAccountActionsTest` (#29): saving the same ward reports "no change".

The rule for where forms go is recorded in SPEC section 10.

### #30–#32 and S6

#31 and #32 only show in Safari, so those screenshots come from WebKit. Since this round the whole e2e suite runs
in Chromium and WebKit, at desktop and 360 px.

| Finding | Before | After |
|---------|--------|-------|
| **#31** The dropdown was 23 px and its label sat lower; now one height and top-aligned labels (catalog, WebKit, desktop) | ![before](ux/before/desktop/86-webkit-catalog-filter-row.png) | ![after](ux/after/desktop/86-webkit-catalog-filter-row.png) |
| **#31** User filters at 360 px (WebKit) | ![before](ux/before/phone/87-webkit-users-filter-row.png) | ![after](ux/after/phone/87-webkit-users-filter-row.png) |
| **#30** The stock-status options, listed under the filter bar | ![before](ux/before/desktop/85-catalog-filter-options.png) | ![after](ux/after/desktop/85-catalog-filter-options.png) |
| **#32** The first Tab on the sign-in page (WebKit) | ![before](ux/before/desktop/88-webkit-first-tab.png) | ![after](ux/after/desktop/88-webkit-first-tab.png) |
| **S6** My ward's orders, filtered Open + Urgent only (360 px) | ![before](ux/before/phone/89-ward-orders-filters.png) | ![after](ux/after/phone/89-ward-orders-filters.png) |

**How these are tested.**
- **#30:** `Unit/Model/ListFilterTest` (In stock is active only; the options match the badges), `Integration/ListPagesTest` and `e2e/lists` (the dropdown's options).
- **#31:** `e2e/forms` measures every form row: equal heights, at least 44 px, filter labels on one top, the button level with the fields, and a checkbox level with the fields when they share a line. It failed in WebKit only, before the fix. The existing NF4 target-size test had also failed there, at 23 px.
- **#32:** the existing `e2e/smoke` test ("first Tab focuses the skip link") failed in WebKit and now passes.

### #33, and the screens changed by S2, S2b and S7

| Finding | Before | After |
|---------|--------|-------|
| **#33** The queue: "Received 02:41" without a day; now "Received today at 02:41" (desktop) | ![before](ux/before/desktop/90-times-queue.png) | ![after](ux/after/desktop/90-times-queue.png) |
| **#33** A closed order and its timeline: "Closed at 21/11 00:51"; now "Closed yesterday at 00:51", and "Yesterday 00:51" in the timeline (360 px) | ![before](ux/before/phone/91-times-ward-order-closed.png) | ![after](ux/after/phone/91-times-ward-order-closed.png) |

New screens, after only: S2, a submitted order with Confirm shipment disabled and "Start preparing first"
([`92`](ux/after/desktop/92-submitted-confirm-disabled.png)); S2b, "Stopped preparing" in the timeline of the
seeded order #1005 ([`93`](ux/after/desktop/93-stopped-preparing-timeline.png)); S7, the New order catalog in
pages ([`94`](ux/after/desktop/94-new-order-catalog-pages.png)).

**How #33 is tested.** `Unit/HelpersTest` checks the text around midnight in Europe/Lisbon (00:01 today against
23:59 yesterday, older dates, another year, and the summer case where 23:30 UTC is already today), the sentence
form, and the `<time>` markup. `e2e/queue`, `e2e/ward-orders` and `e2e/shipment` check the wording on the real
screens, and that queue times carry `datetime` and the full-date title.

