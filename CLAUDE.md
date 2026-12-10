Building Manager

Mobile-first web app for a property manager in Beirut who manages the common areas of residential buildings. He uses it mainly from his phone. Owners log in to see what they owe and read announcements.

Stack
Laravel (latest) + Livewire starter kit + Tailwind
SQLite locally, MySQL in production: keep all queries and migrations DB-agnostic
Pest for tests
No paid APIs. WhatsApp is done with wa.me links only.
Users and login
Two roles: admin (the manager) and owner.
Login with phone number OR username, plus password. No email required.
Admin creates owner accounts. No public registration.
One owner can own more than one apartment and sees all of them under one login.
Data
Building: name, address, photo, notes.
Apartment: building, number/label, floor, area in m2, owner.
Expense: building, title, amount (USD), date, notes.
Charge: an apartment's share of one expense.
Payment: apartment, amount (USD), date, method (cash for now), notes.
Announcement: building (or one owner, for a personal announcement), title, body, date.
Announcement photos: up to 6 per announcement (gallery, "before" and "after" sets). Private files: only those who may read the announcement see them. Deleting the announcement deletes them.
Business rules
Currency: USD only. Store money as integer cents.
Each expense has a split mode, chosen when it is added and then fixed: "By area" or "Manual".
By area: split across the building's apartments by area: share = amount * apartment_area / total_building_area.
Manual: the admin picks apartments and types the exact amount for each; the total is their sum. Editing changes amounts only, for the apartments originally charged. Owners see their share without an area explanation.
Rounding: round each share to the cent, then add the leftover cents to the largest apartment so shares always sum exactly to the expense.
Apartment balance = sum(charges) - sum(payments). Owners pay in cash, any time, any amount.
Editing an expense re-splits it ONLY over the apartments originally charged, using their saved area snapshots (charges.area, expenses.total_area). Apartments added later, or areas changed later, never affect an existing expense. Deleting an expense removes its charges.
Owners see each expense in detail: title, date, total, and their share.
Admin screens
Home: grid of buildings, 2 per row, photo + name.
Building page: details, apartments list with balances, expenses, payments, announcements.
Add/edit buildings (with photo), apartments, owners, expenses, payments, announcements.
After recording a payment: a button that opens WhatsApp with a receipt message to the owner.
Each apartment: a WhatsApp reminder button with the owner's current balance.
Owner screens
Balance per apartment, expenses with their share, payment history, announcements.
UI rules
Mobile-first. Design for a 375px wide screen first; desktop is secondary.
Arabic and English with a language switch. Arabic is RTL: use logical Tailwind classes (ms-, me-, ps-, pe-, start-, end-).
All UI strings go through Laravel translation files (lang/en, lang/ar). No hardcoded text.
Large tap targets, simple forms, no tables that need horizontal scrolling on phones.
Working rules
Build only what is described here. Do not add features that are not listed; ask first.
After every task: run the FULL test suite (php artisan test) and fix anything that fails.
Keep responses short: summarize what changed, do not paste whole files back.