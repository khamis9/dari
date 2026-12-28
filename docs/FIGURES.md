# Figures

Every amount and count the app shows: what it means and how it is computed. Keep it up to date when a figure changes;
`tests/Feature/FiguresAgreeTest.php` checks that the same figure is the same everywhere.

## Terms

All money is USD in integer cents. "Today", "this month" and "this year" are Beirut's. Periods include their last day.

- **Balance** of a property: all its charges minus all its payments, whatever their dates (a future-dated expense counts
  at once). Above zero it owes; below zero it is in credit.
- **Owed by clients**: the sum of the balances above zero. A credit does not reduce what others owe.
- **Client balance**: the sum of the balances of the client's properties. Here a credit does offset, so over several
  properties it is labelled **Net balance**.
- **Left on an installment**: its amount minus the rent payments recorded on it.
- **Overdue rent**: what is left on installments due before today.
- **Due or overdue** (services): active services with an open date in the next 7 days, or already past.
- **Due soon** (rent): unpaid installments due today or in the next 7 days. Overdue ones are not in it.
- **Running** (leases): today is within the term, renewed for later or not. **Upcoming**: starts after today.

## Admin

| Page | Label | How it is computed |
|---|---|---|
| Home | Outstanding across properties | Owed by clients. Rent is not in it |
| Home | Plus overdue rent | Overdue rent of all leases; hidden when there is none |
| Home | Collected in (month) | Client payments + rent payments dated this month |
| Home | Properties owing, x of y | Properties with a balance above zero, of all units and standalone properties |
| Home | Properties managed | Buildings + standalone properties |
| Home | Property card: units; due / All settled | Units in it; the sum of their balances above zero |
| Home | Services due, Rent due | Expected cost of each due service; per lease, the overdue rent, or else what is left on the next installment |
| Home (desktop) | Latest payments | The last 5 payments by date, client payments and rent together; rent is marked "Rent" |
| Dashboard | Total owed | Client accounts (owed by clients) + Overdue rent |
| Dashboard | Collected in (month) | Client accounts + Rent, the same as on Home |
| Dashboard | Rent due in (month); Paid so far; Left | Installments due this month; what was paid on them, at any date; what is left on them |
| Dashboard, Client accounts | Owed now; x of y properties | As on Home |
| | Held as credit | Sum of the balances below zero, without the minus |
| | Charged in (month / year) | Shares of the expenses dated in it |
| | Collected from clients in (month / year) | Client payments dated in it, without rent |
| | Clients; Buildings; Units in buildings; Other properties | Client accounts; buildings; units; standalone properties |
| | Owing the most | The 5 highest balances |
| Dashboard, Rentals | Active leases; starting later | Running leases; upcoming leases |
| | Overdue rent; installments | Overdue rent; how many installments it is |
| | Still to collect this month | The same as Left |
| | Rent collected in (month / year) | Rent payments dated in it |
| Dashboard, Renewals | Leases, next 60 days; Client contracts, next 30 days | Not renewed, with a renewal date up to then or already past |
| Dashboard, Maintenance | Open maintenance requests; urgent; one per status | Requests not completed or closed |
| | Completed, not closed; Costs not charged | Completed requests; the cost of requests without an expense |
| Dashboard, Services | Active; due or overdue; done in (year) | Services going on; due or overdue; jobs done this year |
| | Cost of work done in (year); Done, not charged | Amounts of jobs done this year; amounts of jobs done, at any date, without an expense |
| Dashboard, Petty cash | With admins; Owed to admins | Sum of the holders' balances above zero; below zero |
| | Awaiting approval; Given; Spent | Spendings to approve; money given; approved spendings only |
| Building | Units; Total area; Due | Units; the sum of their areas; the sum of their balances above zero |
| Building | Units, Expenses, Payments tabs | Each unit's balance; each expense's total; every payment of its units |
| Property | Balance; Charge / Payment rows; Balance after | The balance; its charges and payments, which add up to it; the balance after each row, in the statement's order |
| Clients | x clients · y owing; Net balance | Client accounts; those with a client balance above zero; client balance |
| Client | Balance (Net balance over several properties); property rows; yearly fee | Client balance; each property's balance, a credit with its minus; the contract's fee |
| Expense | Total; shares | The expense's amount; each share. Shares always add up to the total |
| New expense | Total (manual) | Sum of the amounts typed |
| Payment forms | Full balance; All that is left | The property's balance; what is left on the installment |
| Receipts | Rows | Client payments and rent payments |
| Rentals | x current leases · y with rent overdue; filters | Running leases, as Active leases on the Dashboard; leases with overdue rent. Upcoming leases are under their own filter; Past is those whose term is over |
| Rentals, Tenant | Overdue / Next due | All the overdue rent of the lease; when nothing is late, what is left on the next installment |
| Lease | Rent overdue / Next payment; Collected; Whole lease | As above; all its rent payments; all its installments |
| Lease | Installments: amount, Paid, left | The installment; its payments; the difference |
| Maintenance | x open requests · y new; cost | Not completed or closed; just sent; the cost, once charged the amount of its expense |
| Services, Tracking | x active services · y due or overdue; to approve | Active services; due or overdue (Dates: contracts and leases to renew too); spendings to approve |
| Service | Usual cost; each job; Charged | The usual cost; the job's amount; the amount of its expense |
| Petty cash | In hand / The company owes; awaiting approval; Balance after | Given minus approved spendings; spendings to approve; the balance after each entry |

## Client

| Page | Label | How it is computed |
|---|---|---|
| Home | Amount due / Balance, per property | The property's balance |
| Home | Rent collected this year | Rent payments of the property's leases dated this year |
| Property | Amount due / Balance; rows | The balance; its charges and payments, which add up to it |
| Property | Rent collected: This year, In total | Rent payments dated this year; all of them, which are the rows below |
| Expense | Your share; Building total | The property's share; the expense's amount |
| Maintenance request | Charged to you | The property's share of the request's expense |

## Tenant

| Page | Label | How it is computed |
|---|---|---|
| Home, Lease | Rent overdue / Next rent payment | All the overdue rent of the lease; when nothing is late, what is left on the next installment |
| Lease | Rent per year; installments; payments | The lease's yearly rents; each installment with what was paid and is left; each payment |

## Building responsible, owners' union

Only for a building where the admin turned on "Can see the building's accounts". Off, no amount is shown at all.

| Page | Label | How it is computed |
|---|---|---|
| Home (portfolio) | Due | What the building's units owe, credits left out, as on the admin's building page |
| Building | Amount due; Balance, per unit | The same; the unit's full balance, the same the admin and the client see |
| Building | Expenses; Payments | The building's own expenses; its units' payments |
| Expense | Total; each unit's share | The expense's amount; the shares add up to it |

A balance can include amounts that are not building expenses (a contract fee, a unit's own repair). They are in the
figure and never listed. The building responsible appointed by the company and the building keeper see no amounts.

## PDFs

| Document | Figures |
|---|---|
| Receipt, rent receipt | The payment's amount, in figures and in words |
| Statement of account | Opening balance (all before the first day) + charges − payments = closing balance, called Net balance when it covers several properties. By default from 1 January to today, or to the latest charge or payment when one is dated later, so that it closes at the balance on the page |

## WhatsApp

| Text | Figures |
|---|---|
| Payment receipt | The amount paid; the property's balance now |
| Balance reminder | The property's balance now; from a client's page, each property that owes |
| Contract renewal | The yearly fee |
| Rent reminder | All the overdue rent of the lease, with the oldest late date; when nothing is late, what is left on the next installment |
| Rent receipt | The amount paid; what is left on that installment |

## Notifications

The amount is the one at the moment it was sent; editing the record later does not change it.

| Notification | Figures |
|---|---|
| Client: new expense | The property's share |
| Client: monthly balance | Sum of the balances above zero, and each of them |
| Client: contract renewal | The yearly fee |
| Tenant: rent due | What is left on that one installment |
| Tenant and admin: rent overdue | All the overdue rent of the lease, with the oldest late date; one for a lease, however many installments went late at once |
| Admin: payment recorded; petty cash to approve; follow-up due | The payment; the spending; the expected cost |
| Bell | Unread notifications |
