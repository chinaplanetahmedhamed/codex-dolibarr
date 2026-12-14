# M147 · Unified financial center

Ahmed Hamed owns the workflow. Codex implements and checks the replacement staff interface on the existing Customer Center financial_portfolio.php route, starting at 83cfe403 on codex/customer-home-statements. Ahmed approved local work and a verified Backup ERP release only on 14 December 2026.

Use Finens as a visual and navigation reference. Reuse the existing bank lines, customer summaries, Boards, supplier, invoice, office and logistics workflows and their own permissions. Keep independent currencies, allocations, operating funds and order balances separate. No new ledger, posting endpoint, migration, portal activation or permissions. Preserve the existing system of record and restore only versioned code on rollback.

Acceptance covers staff access, scoped links, as-of dates, currency, bank totals and failure handling, desktop and phone in both languages, print, refresh and existing M146 calculations. Keep customer details out of evidence.

## Staff use

Choose the account and as-of date for the bank balance and month-to-date credits, debits and net movement. These include internal transfers. Select a transaction to open its native record. The chart uses operation dates from the selected month. Customer funds are reported separately. Invoice status follows the existing customer summary service, which uses current open status. The date filter does not reconstruct historical invoice statuses.

Use Customer accounts to search or filter by currency, late invoices or funding gap. Statement opens the existing customer statement and invoice summary. Expand a name for the per-currency obligations and available destinations. Choose Orders & payments for confirmed orders and posted Boards entries. An invoice and its payment can exist without a confirmed order in that view. A funding gap is an operational measure and must never be added to the remaining order balance. Use Reports to print the per-currency breakdown. USD valuation uses configured current rates and is withheld for incomplete rates.

Customer Center write access remains required for this route. External users are excluded. Bank access requires the bank module and read rights. Native customer scope restricts the rows and the Operations workspace service controls project links. Office, receipts, settlement, shipment and supplier actions open existing workflows that recheck rights. The interface refreshes visible data every 45 seconds with backoff on failed connections. It does not post transactions.

Verification commands include php deploy/tests/test_m147_center.php, php deploy/tests/test_m147_route.php and node deploy/tests/test_m147_ui.cjs with Playwright and CHROME_BIN. Synthetic fixtures cover disabled rights, empty, mixed currencies, future and closed accounts, lookup, report, menu, date and refresh behavior.

## Backup ERP verification on 14 December 2026

The four runtime files match `d727d36f418e8ce30c9dc5b3d5a4dc4b8abca36e` on `codex/customer-home-statements`. The release started at `bcfb2fcf`. Revision `c9d93299` corrected navigation under the two-row ERP toolbar. Revision `38c5132d` made the drawer scroll on short screens. Revision `d727d36f` corrected the primary Statement link in the overview and full customer list. A staff browser check reconciled the billed, paid and outstanding amounts to the same customer's partially paid invoice in both languages. The server checked all four files, 19 unchanged dependencies, both served assets, 22 financial cases and the route fixtures. HTTPS checks matched both asset hashes. Anonymous page and snapshot requests showed login without portfolio data.

An authenticated staff session exercised all six account choices, refresh, customer details, order balances, Boards, office expenses, suppliers, logistics, invoices and receipts. Overview, customer accounts and reports passed in Arabic and English at 320, 390 and 1366 CSS pixels in desktop Chrome. Limited and external role checks used fixtures. Date navigation, touch, keyboard and print layout were exercised with synthetic data. No business records were posted and no production changes were made.

Code recovery uses verified snapshots in reverse order, from `d727d36f` to `38c5132d` to `c9d93299` to `bcfb2fcf`. The original snapshot preserves the previous page and the absence of the three new files. Verify the current files against each release before reverting it. Preserve the database and any subsequent edits.
