# M147 · Unified financial center

Ahmed Hamed owns the workflow. Codex implements and checks the replacement staff interface on the existing Customer Center financial_portfolio.php route, starting at 83cfe403 on codex/customer-home-statements. Ahmed approved local work and a verified Backup ERP release only on 14 December 2026.

Use Finens as a visual and navigation reference. Reuse the existing bank lines, customer summaries, Boards, supplier, invoice, office and logistics workflows and their own permissions. Keep independent currencies, allocations, operating funds and order balances separate. No new ledger, posting endpoint, migration, portal activation or permissions. Preserve the existing system of record and restore only versioned code on rollback.

Acceptance covers staff access, scoped links, as-of dates, currency, bank totals and failure handling, desktop and phone in both languages, print, refresh and existing M146 calculations. Keep customer details out of evidence.

## Staff use

Choose the account and as-of date for the bank balance and month-to-date credits, debits and net movement. These include internal transfers. Select a transaction to open its native record. The chart uses operation dates from the selected month. Customer funds are reported separately. Invoice status follows the existing customer summary service, which uses current open status. The date filter does not reconstruct historical invoice statuses.

Use Customer accounts to search or filter by currency, late invoices or funding gap. Expand a name for the per-currency obligations and available destinations. Open the statement to review verified order balances. A funding gap is an operational measure and must never be added to the remaining order balance. Use Reports to print the per-currency breakdown. USD valuation uses configured current rates and is withheld for incomplete rates.

Customer Center write access remains required for this route. External users are excluded. Bank access requires the bank module and read rights. Native customer scope restricts the rows and the Operations workspace service controls project links. Office, receipts, settlement, shipment and supplier actions open existing workflows that recheck rights. The interface refreshes visible data every 45 seconds with backoff on failed connections. It does not post transactions.

Verification commands include php deploy/tests/test_m147_center.php, php deploy/tests/test_m147_route.php and node deploy/tests/test_m147_ui.cjs with Playwright and CHROME_BIN. Synthetic fixtures cover disabled rights, empty, mixed currencies, future and closed accounts, lookup, report, menu, date and refresh behavior.
