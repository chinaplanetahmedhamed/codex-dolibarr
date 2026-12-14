# M147 · Unified financial center

Ahmed Hamed owns the workflow. Codex implements and checks the replacement staff interface on the existing Customer Center financial_portfolio.php route, starting at 83cfe403 on codex/customer-home-statements. Ahmed approved local work and a verified Backup ERP release only on 14 December 2026.

Use Finens as a visual and navigation reference. Reuse the existing bank lines, customer summaries, Boards, supplier, invoice, office and logistics workflows and their own permissions. Keep independent currencies, allocations, operating funds and order balances separate. No new ledger, posting endpoint, migration, portal activation or permissions. Preserve the existing system of record and restore only versioned code on rollback.

Acceptance covers staff access, scoped links, as-of dates, currency, bank totals and failure handling, desktop and phone in both languages, print, refresh and existing M146 calculations. Keep customer details out of evidence.

## Staff use

Choose the account and as-of date for the bank balance and month-to-date credits, debits and net movement. These include internal transfers. Select a transaction to open its native record. The chart uses operation dates from the selected month. Customer funds are reported separately. Invoice status follows the existing customer summary service, which uses current open status. The date filter does not reconstruct historical invoice statuses.

Use Customer accounts to search or filter by currency, late invoices or funding gap. Choose Statement to open the current invoice, order and payment view for one customer. Use Account actions to open the funds ledger, Boards ledger and other authorized destinations. Expand a name in the customer list to see commitments by currency. A funding gap is an operational measure and must never be added to the remaining order balance. Use Reports to print the per-currency breakdown. USD valuation uses configured current rates and is withheld for incomplete rates.

Customer Center write access remains required for this route. External users are excluded. Bank access requires the bank module and read rights. Native customer scope restricts the rows and the Operations workspace service controls project links. Office, receipts, settlement, shipment and supplier actions open existing workflows that recheck rights. The interface refreshes visible data every 45 seconds with backoff on failed connections. It does not post transactions.

Verification commands include php deploy/tests/test_m147_center.php, php deploy/tests/test_m147_route.php and node deploy/tests/test_m147_ui.cjs with Playwright and CHROME_BIN. Synthetic fixtures cover disabled rights, empty, mixed currencies, future and closed accounts, lookup, report, menu, date and refresh behavior.

## Backup ERP verification on 14 December 2026

The four runtime files initially matched `d727d36f418e8ce30c9dc5b3d5a4dc4b8abca36e` on `codex/customer-home-statements`. The release started at `bcfb2fcf`. Revision `c9d93299` corrected navigation under the two-row ERP toolbar. Revision `38c5132d` made the drawer scroll on short screens. Revision `d727d36f` corrected the primary Statement link in the overview and full customer list. A staff browser check reconciled the billed, paid and outstanding amounts to the same customer's partially paid invoice in both languages. The server checked all four files, 19 unchanged dependencies, both served assets, 22 financial cases and the route fixtures. HTTPS checks matched both asset hashes. Anonymous page and snapshot requests showed login without portfolio data.

An authenticated staff session exercised all six account choices, refresh, customer details, order balances, Boards, office expenses, suppliers, logistics, invoices and receipts. Overview, customer accounts and reports passed in Arabic and English at 320, 390 and 1366 CSS pixels in desktop Chrome. Limited and external role checks used fixtures. Date navigation, touch, keyboard and print layout were exercised with synthetic data. No business records were posted and no production changes were made.

Code recovery uses verified snapshots in reverse order, from `d727d36f` to `38c5132d` to `c9d93299` to `bcfb2fcf`. The original snapshot preserves the previous page and the absence of the three new files. Verify the current files against each release before reverting it. Preserve the database and any subsequent edits.

## Shared invoice details on 14 December 2026

Ahmed separately authorized the repair of the existing staff and customer invoice detail page on Backup ERP only. Both the invoice reference and View details reached the same page and failed with HTTP 500 because the public payment note helper was absent. Revision `bb375a8b` updates only `custom/chinaplanetcustomercenter/invoice.php` at runtime. It reads the optional customer-facing note when present, leaves missing notes blank and keeps line and payment amounts in the currency used by the invoice list. It does not copy internal notes or post entries.

The server verified a recoverable copy of the original page, six unchanged dependencies, login and settings. Eight synthetic cases in `deploy/tests/test_m147_invoice_details.php` passed locally on PHP 8.3 and 8.4 and on Backup ERP before and after installation. These cover staff, customer, missing note field, incorrect customer or entity, draft, denied access and currency. The older M003 logistics action assertion also fails on the unchanged baseline. No shipping code was changed.

An authenticated staff session opened the same invoice from both links and reconciled the project, direct payment and outstanding amount. Arabic and English checks at 320, 390 and 1366 CSS pixels showed no page overflow. A read-only check confirmed that the sampled record had a payment and project but no invoice lines or linked customer order. The detail page correctly warned about absent lines. The invoice list still has low contrast in the column headers. Anonymous HTTPS returned the login page without the invoice reference or balance. External user access was tested with fixtures only.

The invoice release has an independent rollback snapshot. Verify the installed hash and archive before restoring the original invoice page. Preserve financial records and the separate Financial Center files. No database, permission, setting or production changes were made.

## Unified staff statement

Ahmed Hamed approved a single staff view of customer invoices, orders and payments. Codex owns implementation and verification from `60c0196f` on `codex/customer-home-statements`, limited to local testing and Backup ERP. The existing Financial Center route uses native customer scope, Customer Center invoice helpers, payment allocations and Operations statement and order services. Invoice amounts stay separate by currency. Neither linked orders nor Boards cash change an invoice balance. No accounting entries, new rights, migrations or customer portal changes.

### Staff workflow and acceptance

In Overview or Customer accounts, select Statement. The existing Financial Center URL accepts only an authorized customer for the account view. The page shows current invoices, direct payments, applied credit and outstanding invoice amounts by currency, independently of the treasury date. Use Record type and the search box to find an order, invoice, project reference or payment. Search and record type narrow the rows while the currency selector also narrows the totals. Follow an invoice reference in the invoice, order or payment section to open its details. Account actions retains scoped access to operational destinations. The funds ledger remains the fallback for users without the unified statement link.

The invoice section includes direct invoices. Partial payments appear once per allocation, deposits are identified separately, and orders link only through authorized native relations. A closed invoice with a settlement difference is flagged for review. Boards movements are from the posted staff statement and can represent the same receipt. Never add these figures to invoice totals. A failed data source displays an unavailable state. The statement requires the existing staff route, native invoice and customer visibility and Customer Center read rights. Operations enforces its own statements, order, bank and project permissions. This view never publishes a customer ledger.

On 14 December 2026 Codex installed four files from `21f7326f` on Backup ERP only. The controller verified the four originals, 28 unchanged dependencies, two assets, settings and synthetic tests before and after installation. The local package passed a recovery rehearsal. Tests in deploy/tests/test_m147_account.php cover the order example, company-funded expenses, direct invoices, duplicate links, split receipts, currencies, applied credit, closed settlements, scope and failure. M147 checks passed on PHP 8.3 and 8.4. Chrome tests covered both languages at 320, 390 and 1366 CSS pixels.

An authenticated Backup ERP staff session followed Statement from the customer list and reconciled a direct invoice, project, payment and outstanding balance. Search, refresh, receipt-to-invoice navigation, return, scoped actions and six language/width combinations were checked. Anonymous page and snapshot requests served login without statement data. Both HTTPS asset hashes matched. Limited users and linked-order cases were checked with isolated fixtures. Production and business records were untouched. For a rollback verify the release-specific archive and current hashes, then restore this four-file snapshot before any older Financial Center snapshots.

### 14 December 2026 · Board expenses

Owner Ahmed Hamed. Codex is the sole writer. Remove the staff Finance Allocation Center and open the normal expense draft directly from the customer or project Board. Reuse the same action in Financial Center, the existing scoped Boards service and separate posting permission. Preserve native receipts, focused finance tools, historical movements and the unified statement. No data migration, automatic bank entry, portal change or production release. Accept on Backup ERP only after isolated draft, access, navigation, language, responsive layout and recovery checks.

### Staff navigation follow-up

Ahmed Hamed requested a simpler daily payment path and a review of related links. Codex owns this staff-only change. Keep one statement link per customer, open expenses on Boards and payment collection on an eligible native invoice. Separate deposit, reservation, settlement and correction tasks from daily navigation. Preserve finance-only access, native checks, the audit trail and all existing customer records. No new posting endpoint, accounting rule, menu database update, module reactivation, or production change.

### Backup acceptance · 14 December 2026

The two code releases are on `codex/customer-home-statements` in the Dolibarr repository. Each release keeps its own manifest of the previous and new file hashes. Production, stored menus, grants, accounting rules, portal visibility and business records were unchanged.

| Order | Commit | Scope | Verified originals | Pinned dependencies | Served assets |
| --- | --- | --- | ---: | ---: | ---: |
| 1 | `036a2981` | Board expense drafts, legacy bookmark handling and four separate accounting tools | 12 | 30 | 7 |
| 2 | `de4a4b8f` | Customer actions, invoice collection links and grouped deposit tools | 6 | 39 | 7 |

Boards owns the draft, its project and card allocation, permission checks, idempotency, posting and audit. The simple form creates a single expense draft and requires a rate for other currencies. The optional shipment number is a reference. It creates no shipment or bank link. The existing editor handles other movements and splits. A duplicate save returned the same draft in SQLite. A different customer's project, read-only edits and unauthorized posting were denied. Posting changed the test ledger once. No hosted customer was used for a write.

The daily statement, Receive payment, Add expense and Customer board actions are scoped by customer and permissions. The customer selection has one statement link. Additional tools include Board and funds ledgers, transaction review, shipments and deposit reconciliation. The account summary no longer repeats available, overdue and funding gap inside the expanded detail. A scoped old allocation bookmark opens the Board ledger. The former managed funds URL opens eligible open invoices for collection, or the statement without collection rights. Staff with only specialized rights keep their existing tools. The Dolibarr module's installed menu title may still appear outside the simplified interface. No module activation or database menu rewrite was performed.

Authenticated checks covered 11 menu destinations, 5 customer tools, 4 separate accountant tools and the bank transaction list. Checks included customer and project Board entry, cancel, currency fields, both legacy links, a customer without open invoices, and a partially paid invoice with a matching native amount due and Enter payment action. Arabic and English layouts were exercised at 320, 390 and 1366 CSS pixels. Anonymous requests on five routes served login. Seven HTTPS assets matched the pinned files. Limited-role and posting checks used synthetic data. The older critical workflow check still expects Create Export Document on project operations. An isolated comparison with `f03189e3` produced the identical single failure and 17 passes. Export was outside this change.

Rollback both updates in reverse order only after verifying hashes and independent archives. Use the matching release controller and preserve all business data. The local isolated rehearsals restored all 12 and 6 files respectively. Evidence and manifests are under `outputs/M147-finance-center/boards` and `outputs/M147-finance-center/simple` in the shared workspace.
