# Workspace menu: staff test script

A short, plain-language script for trying the new workspace menu with 3 to 5 staff before switching a whole company over.
No technical knowledge is needed. Allow about 15 minutes per person.

## What the workspace menu is

- After you sign in you land on **Home**: a few key figures, a "Needs your attention" list and one tile for each app you can use (Sales, Purchases, Inventory, POS, HR and so on).
- The left sidebar then shows **only the app you are in**, not every page in the system.
- **Ctrl K** (or the search button) jumps to any page by name.
- Nothing is removed. Every page and every permission is the same as in the classic menu.

## Before you start (the person running the test)

1. Pick 3 to 5 staff with different jobs: **a cashier, an accountant, someone in HR, a manager**, and optionally one person who only uses a single app.
2. Do **not** switch the whole company yet. Each tester switches only their own browser:
   - open the profile menu (bottom of the sidebar) and choose **Try the workspace menu (beta)**, or
   - open this address once: `your-erp-address/workspace?nav=workspace`.
3. Ask each tester to note their answers on paper or in a message to you. **Nothing is sent from the screen.**

## What each person should try

Everyone:

1. Sign in and look at Home. Can you tell what needs your attention?
2. Press **Ctrl K**, type the name of a page you use every day (for example "invoice", "stock" or "leave"), and press Enter.
3. Open the app button at the top (the small grid) and move to another app. Use the keyboard (Tab, Enter, Esc) once.
4. Find **Use the classic menu** at the bottom of the sidebar. Click it, look around, then go back with **Try the workspace menu (beta)**.
5. Do your normal first task of the day.

Cashier (POS):
- Open POS from Home. Make a test sale or open the orders list. Is the till reachable in two clicks or fewer?
- Can you find a past order and the void option (if you have permission)?

Accountant:
- Open Sales, then Purchases, then Accounting. Find an invoice, a bill, a payment and a journal entry.
- Do the key figures on Home (receivables, payables) match what you expect?

HR:
- Open HR. Find an employee, a leave request and payroll.
- Does "Leave requests waiting for a decision" on Home match the leave list?

Manager:
- Check "Needs your attention". Do the counts look right? Click one and confirm it opens the matching list.
- Try the Sales, Purchases and Inventory dashboards.

Also try once on a **phone** (or a narrow browser window): can you open the menu, move between apps and read Home?

## What to note

For each person write down:

- Anything you looked for and could not find (page name and which app you expected it in).
- Anything that is in a surprising app.
- Any number on Home that looks wrong.
- Anything that was slower, more clicks, or more confusing than the classic menu.
- Whether you would rather use this menu or the classic one, and why.
- Any text that is cut off, overlaps, or looks odd on your screen.

## Deciding

- If most testers prefer the workspace menu and nobody is blocked, a company admin can make it the company default (see below).
- If a page is in the wrong app, report the page name. It is a one-line fix in the app grouping file, not a system change.

## Making it the company default (admin only)

1. Sign in as the company admin. Either open Home (`/workspace?home=1`) and use the **Menu for your company** box, or open **Settings > System Settings** and use the same **Menu for your company** box there.
2. Choose **Workspace menu**. It is saved at once (no Save Changes button needed).
3. People who have never chosen a menu for themselves now land on Home after sign-in and see the workspace menu. Anyone who has chosen **Use the classic menu** keeps the classic menu, because a person's own choice always wins.

## Rollback (go back to classic)

1. As the company admin, open Home and choose **Classic menu** in the **Menu for your company** box. This takes effect on the next page load for everyone who has not chosen a menu themselves.
2. Anyone can also go back on their own at any time with **Use the classic menu** at the bottom of the sidebar.
3. No data, permission or page is changed by any of this, so there is nothing else to undo.

## Notes for the person running the test

- On sign-in the person's own choice decides where they land: workspace goes to Home, classic goes straight to the classic dashboard (no stop on Home). If they have no choice, the company default decides. The choice is also kept as a small plain cookie named `wazely_nav` (one word, `classic` or `workspace`) so the server can see it; a browser that has not got the cookie yet is sent on from Home once, and the cookie is saved then.
- Home (workspace menu) has no sidebar and no figure boxes: the apps are first on the page. Inside an app the sidebar shows that app's pages.
- Recent pages are kept per person in the browser and only list pages that person can open now, so a shared till or office PC does not show one person's pages to another.
- A person's own choice is kept in their browser (per browser, not per account). Signing in from a new browser or a private window shows the company default.
- The company default is stored as one company setting named `workspace_nav_default`. Deleting that setting is the same as choosing Classic.
- Platform administrators and platform support staff always use their own menu.
