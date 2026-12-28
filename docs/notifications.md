# Notifications

Admins, owners, tenants and concierges get notifications. Each one is saved in the app (bell or Notifications tab, and a
notifications page) and, when turned on for a device, also sent to that phone or computer (Web Push).

## Events

| Event | Who | Text (owner's language) | Opens |
|---|---|---|---|
| Announcement created | Owners with an apartment in its building (once each) | The announcement title | The announcement |
| Personal announcement created | That owner only | The announcement title | The announcement |
| Expense created (not edited or deleted) | Each owner charged, once per charged apartment | `New expense: <title>, your share $x for apartment <label>` | The owner's share of the expense |
| Last day of every month, 10:00 Beirut | Owners whose apartments owe (balance > 0); settled and credit apartments are skipped | `Your balance is $x`, listing the apartments when several owe | The apartment, or the owner home when several owe |
| Maintenance request moved to another status | Whoever sent it (client, tenant or building contact) | `Your maintenance request for <property>: <status>` | The request |

## Admin notifications

Sent to every active admin except the one who did the action, in each admin's own language. Each admin can turn
each type off in Settings > Notifications (`users.muted_alerts` keeps what is off, so all, new types too, start on).

| Type (switch) | When | Opens |
|---|---|---|
| New maintenance requests | A client, tenant or building contact sends one | The request |
| Payments recorded | A payment or rent payment is recorded (not edited): amount, property, who collected it | The property or lease |
| Overdue rent | Daily rent command, once per installment | The lease |
| Renewals in 30 days | Daily rent and contract commands, once per renewal date | The lease or client |
| Follow-up payments due | Daily at 09:00 Beirut (`notifications:follow-ups`), for services of type Follow-up: 7 days before the due date, and on the due date if still unpaid. Once each | The service |
| Petty cash to approve | An admin records a spending, or corrects a rejected one | The spending |

Admins open them at `/admin/notifications` (bell in the phone header and at the top of desktop pages); the
"Turn on notifications" card is on the admin home. Deleting a payment, lease or request deletes its notifications.
A follow-up's are removed once it is paid (or its service is cancelled), a spending's once it is approved or rejected.

**Adding a type:** a case in `app/Enums/AdminAlert.php` (label, description, tag, icon), a class in
`app/Notifications/Admin/` extending `AdminNotification` (params, render, url), its text in both
`notification-texts.php`, and one `::sendFor()` call where the thing happens.

Texts are in `lang/{en,ar}/notification-texts.php`, rendered in the owner's saved language (Arabic when none
is saved yet, `User::preferredLocale()`). Code: `app/Notifications/`, `app/Console/Commands/SendMonthlyReminders.php`.

## Delivery: one cron entry (setup: `docs/DEPLOY.md`)

Notifications are queued on the `database` queue (`QUEUE_CONNECTION=database`). `routes/console.php`
schedules both the monthly reminder and a short-lived queue worker (`queue:work --stop-when-empty`, every
minute), so the server needs a single cron entry, which also works on shared hosting:

```
* * * * * cd /path/to/app && php artisan schedule:run >> /dev/null 2>&1
```

- Reminder time: `MONTHLY_REMINDER_AT` in `.env` (24-hour, Beirut time, default `10:00`). It uses the
  scheduler's `lastDayOfMonth()`, so it runs on the 28th, 29th, 30th or 31st as the month requires.
- Check what is scheduled: `php artisan schedule:list`. Run it by hand: `php artisan notifications:monthly-reminder`.
- Locally, instead of cron: `php artisan schedule:work` (or just `php artisan queue:work` to send pending notifications).

## Web Push setup

1. Generate a VAPID key pair once per environment: `php artisan webpush:vapid` (writes `VAPID_PUBLIC_KEY`
   and `VAPID_PRIVATE_KEY` to `.env`). Never commit real keys; changing them invalidates every subscription.
   On Windows, PHP may need `OPENSSL_CONF` pointing at an `openssl.cnf` to create the keys, e.g. with Herd:
   `$env:OPENSSL_CONF = "$HOME\.config\herd\bin\php85\extras\ssl\openssl.cnf"`.
2. `VAPID_SUBJECT`: the site's https URL or a `mailto:` address (defaults to `APP_URL`). Apple rejects `localhost`.
3. Push needs HTTPS in production (`localhost` is allowed while developing).

Without VAPID keys the app still works: notifications stay in-app and the "Turn on notifications" card is hidden.

Subscriptions are stored per user and device (`push_subscriptions`); a device used by another owner moves to
whoever saves it last. A push answered with 404 or 410 deletes that subscription. Logging out turns the
device's notifications off (the owner's own subscription for it is deleted, then the browser drops it), so a
shared phone never keeps showing the previous owner's balance.

An announcement with photos puts its first one in the phone notification (Android and desktop show it;
iPhone does not). The picture is a signed link, valid 7 days, that works only while that owner may read
the announcement.

Deleting an announcement, an expense or a maintenance request deletes its notifications (they store
`announcement_id` / `expense_id` / `maintenance_request_id`); deleting a user deletes theirs and their subscriptions.
The service worker (`public/sw.js`) only shows pushes and opens their page on tap; it caches nothing.

### iPhone and iPad

Safari delivers Web Push only to a web app added to the Home Screen (iOS 16.4+). In Safari the owner home
shows how to add it instead of the button; once opened from the Home Screen, the button appears.
