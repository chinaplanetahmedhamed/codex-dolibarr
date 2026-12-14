# M146 | Customer order balance in the staff statement

Ahmed Hamed owns the workflow. Codex implements and verifies the pilot locally and on Backup ERP, 2026-12-14.
Baseline `codex/customer-home-statements`, `912bb6c11e060d47f07c0383b2a20cbb06d851eb`, Dolibarr source 24.0.1.
Scope is the existing Operations staff account screen, print and XLSX. Ahmed authorized the nine runtime files on Backup ERP only. No customer publication, production release or import.

## Acceptance

- Show the balance of a confirmed customer order using its agreed total less payments allocated to that order. USD 50,000 less USD 30,000 leaves USD 20,000. A company payment of USD 34,000 or 50,000 does not change it. Another customer receipt of USD 10,000 leaves USD 10,000.
- Staff continue recording actual customer expenses through the existing spent allocation even when cash runs negative. No loan, second expense or second demand. Distinguish cash coverage from remaining order value. Keep original currencies separate.
- Use existing entity, customer, project and finance access plus native order, invoice and bank read access. Do not infer order allocation from a shared project, text reference or payment to a supplier. Show review where source evidence conflicts.
- Verify numbers, rights, missing data, duplicate links, payment reversals, source failure, export, RTL and mobile with isolated synthetic fixtures. No financial records, module settings, schema or accounting entries change. No migration or double-entry impact. Reverting scoped code restores the previous UI.

## Staff workflow

From Boards open the customer statement or the project statement. Expand Payment details to see the linked invoice, payment, date and amount. Follow the references to the existing Dolibarr records. Use the existing draft and post workflow for an expense paid for the customer. This release does not post a supplier payment or mirror it automatically. The operating cash position is shown under orders and is never added to the customer's order balance.

The new section requires a staff session, the existing statement and scope permissions, enabled native modules and order, invoice and bank read access. Printing and Excel still require the export right. A task view does not inherit a whole order. No public route or cash publication setting changes.

- Source is the confirmed customer order total including tax, less confirmed positive payment allocations on its uniquely linked invoices with bank evidence through the current day. One order can have several invoices. Split payments use only the relevant invoice allocation. No supplier-side sum enters the calculation. An excess appears separately.
- Use the order currency. Original values and cent precision are required. Independent order balances are not combined. This is an order remainder, not an aging report or an amount necessarily due today.
- Check the invoice link, receipt evidence and currency on a Review row. Missing or shared invoice links, adjustments, applied credits, mixed currencies, pending or future payments and inconsistent evidence withhold the balance. An active project receipt on the Board must have a current payment review matching the native amount and day. An unmatched manual receipt or refund flags the project, including when the existing finance link is off. A proof reference alone cannot assign an order. Unallocated cash stays separate.
- No Finens database, files, passwords or source code were imported. This is the read-only pilot. No new settings, permission grants, financial write commands or migrations were introduced.

## Local verification and next decision

- PHP 8.3 and 8.4 ran 40 order tests each using SQLite in memory. Covered 50,000/30,000, expense independence, further payment, duplicate and shared links, split receipts, missing evidence, overpayment, currencies, roles, read-only repeatability, source failure and monetary values in the generated XLSX.
- The CLI test harness runs the actual account route with a synthetic bootstrap, native rights stubs and isolated data. Playwright exercised 36 combinations across Arabic and English, 390px and 1366px, including unavailable, review, print and restricted states. External access and denied export were checked. These are not authenticated ERP sessions.
- Run `php deploy/tests/test_m146_order_balance.php` and `node deploy/tests/test_m146_account_ui.cjs` with Playwright and Chromium available. The latter accepts CHROME_BIN and PHP. Existing M144 home, M141 staff and M142 supplier checks were also exercised.

## Backup ERP · 2026-12-14

- Released the nine Operations files from `83cfe40364db29b98d51ec19f167701b40e2f48e` on `codex/customer-home-statements`. Verified the isolated application, database and mail targets, six originals, three new paths, eight unchanged dependencies and the application settings. The scoped recovery archive has SHA-256 `23f5206e5d6d132a15f7ea2c34c31b69e41373f97394b0add03c54b21ac12191`. Only revert the scoped files, preserving all financial history.
- The candidate, installed files and separate verification run each passed 40 PHP checks, 18 bilingual route, print, access and export checks and a temporary MariaDB test with synthetic actors. The balances were USD 20,000, 20,000 and 10,000 in the three acceptance cases. The bank restriction withheld the results. No persistent test customer or financial entries were created.
- The three versioned HTTPS assets matched the commit. Both unauthenticated routes returned the login form without staff content.
- Ahmed permitted read-only checks with existing backup customers. A signed-in staff session opened Boards and customer statements. Empty and review states behaved as expected. A validated order matched its native reference and tax-inclusive total. The statement withheld unverified payment and balance values for invoice-link review. The synthetic USD 50,000 case remains separate.
- English and Arabic statement and print text matched with explicit language selection at 1366 and 390 CSS pixels. The phone menu exposed both exports. In an English session, forcing Arabic on the statement URL alone does not persist into the print link. This behavior also exists on the baseline. Chrome did not confirm the XLSX download. Restricted-user browser acceptance remains pending.
- The existing Customer Center financial portfolio page was accessible and unchanged. M146 does not integrate the Finens dashboard, treasury operations, receipts or navigation. Ahmed and Finance can review allocation cases before any production decision.
