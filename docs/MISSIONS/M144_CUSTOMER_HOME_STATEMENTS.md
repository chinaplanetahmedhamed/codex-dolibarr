# M144 — Customer home and project statements

Owner: Ahmed Hamed. Executor: Codex. 2026-12-08 Asia/Shanghai.
Status: implemented and tested locally; runtime release pending. Production inspection was read-only; no release or customer cash activation.

## Request and diagnosis

Repair project-statement navigation and redesign the customer home around account statements, shipment status, project links and published documents. Authenticated live customer inspection reproduced a project link opening an empty generic statement. Read-only production inspection confirmed the staff cash feature enabled, customer cash activation absent, and no reviewed cash entries for the sampled project. Customer identities and transaction evidence remain outside Git.

## Design and implementation plan

Keep the current native PHP/Dolibarr bootstrap, navy/teal/gold portal identity and navigation. Replace the external home content with a compact welcome/action row, account summary by original currency, shipment status/ETA/free-time rows, project statement shortcuts and secondary document/order/invoice/report links. Reduce empty banners and duplicated cards. Customer Center owns presentation; Logistics owns shipment facts; Operations owns reviewed cash.

Use the existing reviewed-cash service when its three current feature gates allow customer publication. Otherwise show the existing approved invoice-credit history with an explicit publication notice; never combine the independent ledgers, publish unreviewed entries, show a misleading zero for unpublished cash or change feature flags. Project filters must verify native customer/entity ownership and persist in links. Fail closed for unknown or foreign projects. Preserve invoice-credit compatibility and staff routes.

Alternatives considered: cosmetic-only changes leave the empty statement defect; copying the staff ledger exposes unreviewed cash/private data. The selected implementation reconnects the existing approved projections and makes unavailable/unpublished states explicit. These are engineering choices within Ahmed's requested design, not additional approved financial rules.

## Verification plan

Synthetic scoped SQL/renderer tests: other customers/entities/hidden shipments, unpublished versus empty versus failed finance, feature-gate matrix, project URL/scoping, original currency separation, escaping and read-only behavior. Exercise the rendered external home and project statement on English/Arabic desktop/phone fixtures. PHP lint and scoped existing finance tests. Commit/push scoped code per Ahmed's GitHub rule. No real customer fixtures, source publication or local preview establishes production deployment.

## Result and acceptance — 2026-12-08

External home now prioritizes the statement and native shipment status, ETA, recorded arrival and free-time end. Active projects have separate Board/statement links. Secondary documents, invoices, orders, quotations and reports retain existing routes. The staff dashboard is unchanged.

The legacy statement validates the requested native project/customer/entity, filters movements, invoices and summary by that project, preserves project/language in currency links and omits consolidated funding shortcuts in a project view. It no longer shows a numeric zero when no published balance exists. Customer cash feature flags and finance approvals are unchanged.

Local evidence: 31 synthetic SQL/renderer checks, 10 HTTP scenarios, M029 native-customer-funds regression and existing multi-currency tests passed. PHP syntax and diff checks passed. The design detector reported no findings. Independent read-only review found and then verified fixes for cross-project unpaid invoices, legacy SQL failure appearing empty/partial, and a consolidated invoice shortcut in project context. M031's older source-contract test fails on an unchanged documents.php predicate; the same missing predicate was verified in the baseline. This is not reported as a new pass or silently fixed.

Browser fixture checks covered Arabic 390px RTL and desktop, English reviewed-cash/empty/failure states and mobile menu. Arabic project navigation retained its language and project identity; viewport bounds showed 390px content within390px. Financial examples, dates and customer names are synthetic. This is presentation/service acceptance, not signed-in native ERP or MariaDB acceptance. A fresh hosted staff/customer check on backup-ERP and explicit release approval remain necessary before deployment. No production financial rows, settings, documents, schema or services changed.

The canonical shared DESIGN.md was absent at inspection. This scoped page reuses the incumbent portal palette/components; no global redesign contract or skill update was introduced. See the scoped [design notes](../design/M144_CUSTOMER_HOME.md).
